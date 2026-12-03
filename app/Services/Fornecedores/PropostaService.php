<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadContato;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\Proposta;
use App\Models\Fornecedores\PropostaVisualizacao;
use App\Models\Fornecedores\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Regras do Gerador de Propostas (008).
 *
 * Ciclo: rascunho → (gerar) pronta | aguardando_aprovacao → (admin aprova) pronta
 *        pronta → enviada (Copiar link / WhatsApp) → visualizada (1ª abertura do link)
 *        → aceita → paga | recusada | expirada (validade vencida) | cancelada.
 * Admin recusa o desconto → volta para rascunho com a observação.
 *
 * Ao emitir: número PROP-FORN-AAAA-NNNN (sequência travada no banco), token público, snapshot
 * congelado, atividade "proposta" no lead, lead → etapa "proposta" (se antes dela) e
 * valor_potencial = valor final. Paga → lead matriculado + inscrições/valor vendido
 * recalculados pela soma das propostas pagas.
 *
 * Até "pronta" a proposta pode ser editada (snapshot e PDF refeitos). Depois de enviada, nada muda.
 */
class PropostaService
{
    /** Etapas do lead que sobem para "proposta" quando uma proposta é emitida. */
    public const ETAPAS_ANTES_DA_PROPOSTA = ['novo', 'em_rota', 'contatado', 'interessado'];

    /** Robôs de prévia de link: a abertura é registrada, mas não conta como visualização. */
    public const ROBOS = ['whatsapp', 'facebookexternalhit', 'facebot', 'meta-externalagent', 'telegrambot', 'slackbot', 'slack-imgproxy',
        'twitterbot', 'linkedinbot', 'discordbot', 'skypeuripreview', 'googlebot', 'bingbot', 'applebot', 'bot/', 'crawler', 'spider',
        'preview', 'curl/', 'wget/', 'python-requests', 'headlesschrome'];

    public function __construct(
        private PropostaPrecoService $precos,
        private LeadService $leads,
        private AtividadeService $atividades,
        private PropostaPdfService $pdf,
    ) {}

    // ================================================================ permissões

    /** Vendedor vê as propostas dos leads dele (e as que ele assina); gestor e admin, todas. */
    public function podeVer(Usuario $u, Proposta $p): bool
    {
        if ($u->vePorTodos()) {
            return true;
        }
        $lead = $p->relationLoaded('lead') ? $p->lead : Lead::find($p->lead_id);

        return (int) $p->consultor_id === (int) $u->id || ($lead && (int) $lead->responsavel_id === (int) $u->id);
    }

    public function podeCriarPara(Usuario $u, Lead $lead): bool
    {
        return $u->vePorTodos() || (int) $lead->responsavel_id === (int) $u->id;
    }

    /** Escopo da lista para o usuário (mesma regra de podeVer). */
    public function escopo(Builder $q, Usuario $u): Builder
    {
        if ($u->vePorTodos()) {
            return $q;
        }

        return $q->where(fn ($w) => $w->where('forn_propostas.consultor_id', $u->id)
            ->orWhereIn('forn_propostas.lead_id', Lead::select('id')->where('responsavel_id', $u->id)));
    }

    // ================================================================ criar / editar / gerar

    /**
     * Cria ou atualiza a proposta a partir do formulário.
     * $gerar = false → fica (ou volta) como rascunho, sem número.
     * $gerar = true  → emite: número, token, snapshot; pronta ou aguardando_aprovacao.
     *
     * $dados: lead_id, consultor_id, contato_ac, contato_id (010: contato do lead; o A/C vira o nome dele),
     *         participantes, participantes_nomes (array|texto),
     *         desconto_tipo (percentual|valor), desconto, validade (Y-m-d), observacao.
     */
    public function salvar(array $dados, Usuario $autor, bool $gerar, ?Proposta $proposta = null): Proposta
    {
        if ($proposta && ! $proposta->editavel()) {
            throw new InvalidArgumentException('Esta proposta já foi enviada e não pode mais ser alterada. Cancele e gere uma nova.');
        }
        $lead = Lead::with('empresa')->find($dados['lead_id'] ?? ($proposta?->lead_id));
        if (! $lead) {
            throw new InvalidArgumentException('Lead não encontrado.');
        }
        if (! $this->podeCriarPara($autor, $lead)) {
            throw new InvalidArgumentException('Você só pode gerar propostas para os seus leads.');
        }
        if ($lead->etapa === 'opt_out') {
            throw new InvalidArgumentException('Lead em opt-out: nenhuma proposta pode ser enviada.');
        }
        if ($lead->etapa === 'perdido') {
            throw new InvalidArgumentException('Lead perdido: reabra o lead (gestor ou administrador) antes de gerar a proposta.');
        }

        $consultor = $this->consultor($dados['consultor_id'] ?? null, $autor, $proposta);
        $regras = $this->precos->regras();
        $participantes = (int) ($dados['participantes'] ?? 0);
        if ($participantes < 1 || $participantes > 500) {
            throw new InvalidArgumentException('Informe de 1 a 500 participantes.');
        }
        $calc = $this->precos->calcular($participantes, ($dados['desconto_tipo'] ?? 'percentual') === 'valor' ? 'valor' : 'percentual',
            $dados['desconto'] ?? 0, $autor->papel, $regras);
        $validade = $this->precos->conferirValidade((string) ($dados['validade'] ?? $this->precos->validadePadrao($regras)), $regras);
        $nomes = $this->nomes($dados['participantes_nomes'] ?? []);
        if (count($nomes) > $participantes) {
            throw new InvalidArgumentException('Há mais nomes do que participantes.');
        }
        // A/C escolhido entre os contatos do lead (010). "Outro…" = texto livre, sem contato_id.
        $contatoAc = null;
        if (Instalacao::contatos() && ! empty($dados['contato_id'])) {
            $contatoAc = LeadContato::where('lead_id', $lead->id)->find((int) $dados['contato_id']);
            if (! $contatoAc) {
                throw new InvalidArgumentException('O contato escolhido não é deste lead.');
            }
            $dados['contato_ac'] = $contatoAc->nome;
        }

        if ($gerar && ! $proposta?->numero) {
            $this->garantirSequencia();
        }

        return DB::transaction(function () use ($proposta, $lead, $consultor, $autor, $calc, $validade, $nomes, $dados, $gerar, $regras, $contatoAc) {
            $p = $proposta ?? new Proposta(['criado_por' => $autor->id]);
            $p->fill([
                'lead_id' => $lead->id,
                'consultor_id' => $consultor->id,
                'contato_ac' => mb_substr(trim((string) ($dados['contato_ac'] ?? '')), 0, 150) ?: null,
                'participantes' => $calc['participantes'],
                'participantes_nomes' => $nomes ?: null,
                'valor_tabela' => PropostaPrecoService::reais($calc['tabela']),
                'desconto_percentual' => $calc['desconto_percentual'],
                'desconto_valor' => PropostaPrecoService::reais($calc['desconto']),
                'valor_final' => PropostaPrecoService::reais($calc['final']),
                'valor_pix' => PropostaPrecoService::reais($calc['pix']),
                'parcelas' => $calc['parcelas'],
                'valor_parcela' => PropostaPrecoService::reais($calc['parcela']),
                'validade' => $validade,
                'observacao' => mb_substr(trim((string) ($dados['observacao'] ?? '')), 0, 300) ?: null,
            ]);
            if (Instalacao::contatos()) {
                $p->forceFill(['contato_id' => $contatoAc?->id]);
            }

            if (! $gerar) {
                $p->status = 'rascunho';
                $p->save();

                return $p;
            }

            $primeiraEmissao = ! $p->numero;
            if ($primeiraEmissao) {
                $p->numero = $this->proximoNumero();
                $p->token = Str::random(48);
                $p->emitida_em = now();
            }
            $precisaAprovar = $calc['excede_limite'];
            $p->status = $precisaAprovar ? 'aguardando_aprovacao' : 'pronta';
            $p->aprovacao_status = $precisaAprovar ? 'pendente' : 'nao_requer';
            if ($precisaAprovar) {
                $p->aprovado_por = null;
                $p->aprovado_em = null;
            }
            $p->snapshot = $this->snapshot($p, $lead, $consultor, $regras, $calc);
            $p->pdf_caminho = null; // documento mudou: PDF antigo não vale mais
            $p->pdf_bytes = null;
            $p->pdf_gerado_em = null;
            $p->save();

            $this->registrarNoLead($p, $lead, $autor, $primeiraEmissao);

            return $p;
        }, 3);
    }

    /** Depois do commit: gera o PDF (driver gotenberg) se a proposta estiver pronta. Nunca lança. */
    public function depoisDeSalvar(Proposta $p): ?string
    {
        if ($p->status !== 'pronta') {
            return null;
        }

        return $this->pdf->gerarSeConfigurado($p);
    }

    private function consultor($id, Usuario $autor, ?Proposta $proposta): Usuario
    {
        if (! $autor->vePorTodos()) {
            // vendedor assina as próprias propostas (numa edição, mantém o consultor original)
            return $proposta ? (Usuario::find($proposta->consultor_id) ?? $autor) : $autor;
        }
        if (! $id) {
            return $proposta ? (Usuario::find($proposta->consultor_id) ?? $autor) : $autor;
        }
        $c = Usuario::where('ativo', true)->find($id);
        if (! $c) {
            throw new InvalidArgumentException('Consultor inválido ou inativo.');
        }

        return $c;
    }

    private function nomes($entrada): array
    {
        $lista = is_array($entrada) ? $entrada : preg_split('/\R/', (string) $entrada);

        return array_values(array_slice(array_filter(array_map(fn ($n) => mb_substr(trim((string) $n), 0, 120), $lista), fn ($n) => $n !== ''), 0, 500));
    }

    /**
     * PROP-FORN-AAAA-NNNN. A linha do ano em forn_proposta_sequencias é travada (FOR UPDATE)
     * até o commit da transação que grava a proposta: duas emissões simultâneas nunca recebem o
     * mesmo número. O UNIQUE em forn_propostas.numero é a segunda barreira.
     */
    public function proximoNumero(): string
    {
        $ano = (int) Tempo::agora()->format('Y');
        if (DB::transactionLevel() === 0) {
            $this->garantirSequencia($ano);
        }

        return DB::transaction(function () use ($ano) {
            $ultimo = DB::table('forn_proposta_sequencias')->where('ano', $ano)->lockForUpdate()->value('ultimo');
            if ($ultimo === null) {
                throw new \RuntimeException("Sequência de propostas do ano {$ano} ausente.");
            }
            $novo = (int) $ultimo + 1;
            DB::table('forn_proposta_sequencias')->where('ano', $ano)->update(['ultimo' => $novo, 'updated_at' => now()]);

            return sprintf('PROP-FORN-%d-%04d', $ano, $novo);
        }, 5);
    }

    /**
     * Cria a linha do ano FORA da transação da proposta (autocommit): INSERT IGNORE dentro da
     * transação, seguido de FOR UPDATE, é o deadlock clássico quando duas emissões chegam juntas.
     */
    public function garantirSequencia(?int $ano = null): void
    {
        $ano ??= (int) Tempo::agora()->format('Y');
        DB::table('forn_proposta_sequencias')->insertOrIgnore(['ano' => $ano, 'ultimo' => 0, 'updated_at' => now()]);
    }

    /** Tudo o que o documento mostra, congelado agora. */
    public function snapshot(Proposta $p, Lead $lead, Usuario $consultor, array $regras, array $calc): array
    {
        $imersao = (array) config('imersao_sejafornecedor');
        unset($imersao['comercial']);
        $empresa = $lead->empresa_id ? $lead->empresa : null;

        return [
            'versao' => 1,
            'numero' => $p->numero,
            'emitida_em' => Tempo::local($p->emitida_em ?? now())->format('Y-m-d'),
            'validade' => is_string($p->validade) ? $p->validade : $p->validade?->toDateString(),
            'participantes' => $calc['participantes'],
            'participantes_nomes' => $p->participantes_nomes ?: [],
            'contato_ac' => $p->contato_ac,
            'observacao' => $p->observacao,
            'valores' => [ // centavos
                'tabela' => $calc['tabela'], 'desconto' => $calc['desconto'], 'desconto_percentual' => $calc['desconto_percentual'],
                'final' => $calc['final'], 'por_pessoa' => $calc['por_pessoa'], 'pix' => $calc['pix'], 'pix_aplicavel' => $calc['pix_aplicavel'],
                'pix_percentual' => $calc['pix_percentual'], 'parcelas' => $calc['parcelas'], 'parcela' => $calc['parcela'],
            ],
            'lead' => [
                'id' => $lead->id,
                'nome' => $lead->nome_exibido,
                'razao_social' => $empresa?->razao_social,
                'cnpj' => $empresa?->cnpj,
                'cidade' => $lead->cidade_exibida,
                'contato' => $lead->principal()?->nome ?? $lead->contato_nome,
            ],
            'consultor' => [
                'id' => $consultor->id,
                'nome' => $consultor->nome,
                'nome_curto' => self::nomeCurto($consultor->nome),
                'iniciais' => self::iniciais($consultor->nome),
                'telefone' => $consultor->telefone ? Formatador::telefone(preg_replace('/\D/', '', $consultor->telefone)) : null,
                'email' => $consultor->email,
            ],
            'comercial' => [
                'pix_percentual' => $calc['pix_percentual'],
                'pix_acumula_desconto' => (bool) $regras['pix_acumula_desconto'],
                'parcelas' => $calc['parcelas'],
                'formas_pagamento' => (array) $regras['formas_pagamento'],
            ],
            'imersao' => $imersao,
        ];
    }

    /** "Frederico Alberto Vieiria Weirich" → "Frederico Weirich". */
    public static function nomeCurto(string $nome): string
    {
        $p = preg_split('/\s+/', trim($nome));

        return count($p) > 1 ? $p[0].' '.end($p) : ($p[0] ?? '');
    }

    /** "Construtora Exemplo Ltda" → "Construtora Exemplo" (tira LTDA, ME, EPP, EIRELI, S/A no fim). */
    public static function empresaCurta(string $nome): string
    {
        $curto = $nome;
        do {
            $antes = $curto;
            $curto = trim((string) preg_replace('/[\s,.\-]+(ltda|me|epp|eireli|mei|s\/?a|s\.a)\.?$/iu', '', $curto));
        } while ($curto !== $antes && $curto !== '');

        return $curto !== '' ? $curto : $nome;
    }

    public static function iniciais(string $nome): string
    {
        $p = preg_split('/\s+/', trim(self::nomeCurto($nome)));

        return mb_strtoupper(mb_substr($p[0] ?? '', 0, 1).(count($p) > 1 ? mb_substr(end($p), 0, 1) : ''));
    }

    /** Atividade "proposta" + etapa + valor potencial (na emissão e em cada nova versão antes do envio). */
    private function registrarNoLead(Proposta $p, Lead $lead, Usuario $autor, bool $primeiraEmissao): void
    {
        $valor = PropostaPrecoService::brl(PropostaPrecoService::centavos($p->valor_final));
        $texto = ($primeiraEmissao ? 'Proposta gerada' : 'Proposta atualizada').": {$p->numero} · {$p->participantes} participante(s) · {$valor}"
            .($p->status === 'aguardando_aprovacao' ? ' · aguardando aprovação do desconto ('.self::pct($p->desconto_percentual).')' : '');
        LeadAtividade::create(['lead_id' => $lead->id, 'usuario_id' => $autor->id, 'tipo' => 'proposta', 'descricao' => $texto, 'concluido_em' => now()]);

        if (in_array($lead->etapa, self::ETAPAS_ANTES_DA_PROPOSTA, true)) {
            $this->leads->mudarEtapa($lead, 'proposta', $autor);
        }
        $lead->forceFill(['valor_potencial' => $p->valor_final])->save();
    }

    // ================================================================ aprovação (só admin)

    public function aprovar(Proposta $p, Usuario $admin, ?string $obs = null): void
    {
        $this->exigirAdmin($admin);
        if ($p->status !== 'aguardando_aprovacao') {
            throw new InvalidArgumentException('Esta proposta não está aguardando aprovação.');
        }
        DB::transaction(function () use ($p, $admin, $obs) {
            $p->forceFill(['status' => 'pronta', 'aprovacao_status' => 'aprovada', 'aprovado_por' => $admin->id, 'aprovado_em' => now(),
                'aprovacao_obs' => $obs ? mb_substr(trim($obs), 0, 500) : null])->save();
            $this->atividade($p, $admin, 'Desconto de '.self::pct($p->desconto_percentual)." aprovado por {$admin->nome}".($obs ? ': '.trim($obs) : ''));
        });
    }

    public function recusarAprovacao(Proposta $p, Usuario $admin, string $obs): void
    {
        $this->exigirAdmin($admin);
        if ($p->status !== 'aguardando_aprovacao') {
            throw new InvalidArgumentException('Esta proposta não está aguardando aprovação.');
        }
        $obs = trim($obs);
        if ($obs === '') {
            throw new InvalidArgumentException('Explique ao vendedor por que o desconto foi recusado.');
        }
        DB::transaction(function () use ($p, $admin, $obs) {
            $p->forceFill(['status' => 'rascunho', 'aprovacao_status' => 'recusada', 'aprovacao_obs' => mb_substr($obs, 0, 500),
                'aprovado_por' => $admin->id, 'aprovado_em' => now()])->save();
            $this->atividade($p, $admin, 'Desconto de '.self::pct($p->desconto_percentual)." recusado por {$admin->nome}: {$obs}");
        });
    }

    private function exigirAdmin(Usuario $u): void
    {
        if (! $u->isAdmin()) {
            throw new InvalidArgumentException('Só o administrador aprova descontos acima do limite.');
        }
    }

    // ================================================================ envio e visualização

    /** Copiar link / WhatsApp: pronta → enviada (as demais ficam como estão). */
    public function marcarEnviada(Proposta $p, Usuario $autor, string $canal): void
    {
        $this->atualizarExpiracao($p);
        if (in_array($p->status, ['rascunho', 'aguardando_aprovacao'], true)) {
            throw new InvalidArgumentException($p->status === 'rascunho' ? 'Gere a proposta antes de enviar.' : 'A proposta aguarda a aprovação do desconto.');
        }
        if (in_array($p->status, ['cancelada', 'expirada'], true)) {
            throw new InvalidArgumentException('Proposta '.mb_strtolower($p->statusLabel()).': gere uma nova.');
        }
        if ($p->status === 'pronta') {
            $p->forceFill(['status' => 'enviada', 'enviada_em' => now()])->save();
            $this->atividade($p, $autor, "Proposta {$p->numero} enviada ({$canal})");
        }
    }

    /** WhatsApp: marca enviada, registra o contato (mesma regra da ficha) e devolve a URL wa.me. */
    public function whatsapp(Proposta $p, Usuario $autor, ?string $telefone = null): string
    {
        $lead = $p->lead;
        // $telefone: número, ou "c:{id}" (contato, 010) / "e:{tel}" (empresa). Vazio: o contato do A/C, senão o principal.
        [$contato, $tel] = app(LeadContatoService::class)->resolver($lead, $telefone ?: ($p->contato_id ? 'c:'.$p->contato_id : null));
        if (! $tel && ! $telefone) {
            [$contato, $tel] = app(LeadContatoService::class)->resolver($lead, null); // A/C sem telefone: o principal
        }
        if (! $tel) {
            throw new InvalidArgumentException('O lead não tem telefone válido para WhatsApp.');
        }
        DB::transaction(function () use ($p, $autor, $lead, $tel, $contato) {
            $this->atividades->registrarWhatsapp($lead, $autor, $tel, $contato); // valida podeWhatsapp() e conta como contato
            $this->marcarEnviada($p, $autor, 'WhatsApp');
        });

        return 'https://wa.me/55'.$tel.'?text='.rawurlencode($this->mensagemWhatsapp($p, $contato?->nome));
    }

    /** $para: nome de quem recebe (contato escolhido); sem ele, o A/C da proposta. */
    public function mensagemWhatsapp(Proposta $p, ?string $para = null): string
    {
        $s = (array) $p->snapshot;
        $contato = $para ?: ($p->contato_ac ?: ($s['lead']['contato'] ?? null));
        $primeiro = $contato ? (preg_split('/\s+/', trim($contato))[0] ?? '') : '';

        return 'Olá'.($primeiro ? ", {$primeiro}" : '').'! Segue a proposta da '.config('imersao_sejafornecedor.nome')
            .' ('.($s['imersao']['evento']['datas_curtas'] ?? '').', '.($s['imersao']['evento']['cidade'] ?? '').') para '
            .($s['lead']['nome'] ?? 'a sua empresa').': '.$p->linkPublico();
    }

    public static function ehRobo(?string $ua): bool
    {
        $ua = mb_strtolower((string) $ua);
        if ($ua === '') {
            return true;
        }
        foreach (self::ROBOS as $r) {
            if (str_contains($ua, $r)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Abertura do link público. Usuário logado no painel: não registra nada. Robô de prévia:
     * registra sem contar. Pessoa: conta, e a 1ª abertura leva pronta/enviada → visualizada.
     */
    public function registrarVisualizacao(Proposta $p, ?string $ip, ?string $ua, bool $logadoNoPainel): void
    {
        if ($logadoNoPainel) {
            return;
        }
        $robo = self::ehRobo($ua);
        PropostaVisualizacao::create(['proposta_id' => $p->id, 'ip' => $ip ? mb_substr($ip, 0, 45) : null,
            'user_agent' => $ua ? mb_substr($ua, 0, 500) : null, 'robo' => $robo]);
        if ($robo) {
            return;
        }
        DB::transaction(function () use ($p) {
            $p->refresh();
            $agora = now();
            $dados = ['visualizacoes' => $p->visualizacoes + 1, 'ultima_visualizacao_em' => $agora];
            if (! $p->primeira_visualizacao_em) {
                $dados['primeira_visualizacao_em'] = $agora;
            }
            if (in_array($p->status, ['pronta', 'enviada'], true)) {
                $dados['status'] = 'visualizada';
                $dados['enviada_em'] = $p->enviada_em ?? $agora;
            }
            $p->forceFill($dados)->save();
            if (($dados['status'] ?? null) === 'visualizada') {
                $this->atividade($p, null, "Proposta {$p->numero} aberta pelo cliente pela primeira vez");
            }
        });
    }

    // ================================================================ desfecho

    public function aceitar(Proposta $p, Usuario $autor): void
    {
        $this->atualizarExpiracao($p);
        if (! in_array($p->status, ['pronta', 'enviada', 'visualizada'], true)) {
            throw new InvalidArgumentException('Só propostas prontas, enviadas ou visualizadas podem ser aceitas'.($p->status === 'expirada' ? ' (esta expirou).' : '.'));
        }
        DB::transaction(function () use ($p, $autor) {
            $p->forceFill(['status' => 'aceita', 'aceita_em' => now(), 'enviada_em' => $p->enviada_em ?? now()])->save();
            $this->atividade($p, $autor, "Proposta {$p->numero} aceita pelo cliente");
        });
    }

    /**
     * Inscrição confirmada. $valorPago null = valor final (ou o do Pix, se a forma for pix).
     * Lead → matriculado; inscrições e valor vendidos = soma das propostas pagas do lead.
     * $autor null = confirmação do sistema (pagamento pelo Asaas, 009); $origem entra no texto da atividade.
     */
    public function pagar(Proposta $p, ?Usuario $autor, ?string $forma = null, $valorPago = null, ?string $origem = null): void
    {
        $this->atualizarExpiracao($p);
        if (! in_array($p->status, ['pronta', 'enviada', 'visualizada', 'aceita', 'expirada'], true)) {
            throw new InvalidArgumentException('Esta proposta não pode ser marcada como paga ('.mb_strtolower($p->statusLabel()).').');
        }
        $formas = array_keys((array) (($p->snapshot['comercial']['formas_pagamento'] ?? null) ?: config('imersao_sejafornecedor.comercial.formas_pagamento')));
        if ($forma !== null && $forma !== '' && ! in_array($forma, $formas, true)) {
            throw new InvalidArgumentException('Forma de pagamento inválida.');
        }
        $padrao = $forma === 'pix' ? $p->valor_pix : $p->valor_final;
        $valor = ($valorPago === null || $valorPago === '') ? PropostaPrecoService::centavos($padrao) : PropostaPrecoService::centavos(PropostaPrecoService::numero($valorPago));
        if ($valor <= 0) {
            throw new InvalidArgumentException('Informe o valor pago.');
        }

        DB::transaction(function () use ($p, $autor, $forma, $valor, $origem) {
            $p->forceFill(['status' => 'paga', 'paga_em' => now(), 'valor_pago' => PropostaPrecoService::reais($valor),
                'forma_pagamento' => $forma ?: null, 'aceita_em' => $p->aceita_em ?? now(), 'enviada_em' => $p->enviada_em ?? now()])->save();
            $lead = $p->lead()->first();
            $this->atividade($p, $autor, "Inscrição confirmada: {$p->numero} · {$p->participantes} participante(s) · ".PropostaPrecoService::brl($valor)
                .($forma ? ' · '.(config('imersao_sejafornecedor.comercial.formas_pagamento')[$forma] ?? $forma) : '')
                .($origem ? " · {$origem}" : ''));
            if ($lead->etapa !== 'matriculado') {
                // lead perdido/opt-out (marcado depois da proposta): o pagamento prevalece, como mudança do sistema
                $this->leads->mudarEtapa($lead, 'matriculado', ($autor === null || in_array($lead->etapa, ['perdido', 'opt_out'], true)) ? null : $autor);
            }
            $this->recalcularVendas($lead);
        });
    }

    public function recusar(Proposta $p, Usuario $autor, string $motivo, bool $perderLead = false): void
    {
        $this->atualizarExpiracao($p);
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new InvalidArgumentException('Informe o motivo da recusa.');
        }
        if (! in_array($p->status, ['pronta', 'enviada', 'visualizada', 'aceita', 'expirada'], true)) {
            throw new InvalidArgumentException('Esta proposta não pode ser marcada como recusada ('.mb_strtolower($p->statusLabel()).').');
        }
        DB::transaction(function () use ($p, $autor, $motivo, $perderLead) {
            $p->forceFill(['status' => 'recusada', 'recusada_em' => now(), 'motivo_recusa' => mb_substr($motivo, 0, 500)])->save();
            $this->atividade($p, $autor, "Proposta {$p->numero} recusada pelo cliente: {$motivo}");
            $lead = $p->lead()->first();
            if ($perderLead && ! in_array($lead->etapa, Lead::ETAPAS_FECHADAS, true)) {
                $this->leads->mudarEtapa($lead, 'perdido', $autor, 'Recusou a proposta: '.$motivo);
            }
        });
    }

    public function cancelar(Proposta $p, Usuario $autor, ?string $motivo = null): void
    {
        if (in_array($p->status, ['paga', 'cancelada', 'recusada'], true)) {
            throw new InvalidArgumentException('Esta proposta não pode ser cancelada ('.mb_strtolower($p->statusLabel()).').');
        }
        DB::transaction(function () use ($p, $autor, $motivo) {
            $p->forceFill(['status' => 'cancelada', 'cancelada_em' => now()])->save();
            if ($p->numero) {
                $this->atividade($p, $autor, "Proposta {$p->numero} cancelada".($motivo ? ': '.trim($motivo) : ''));
            }
        });
    }

    /** Passou a validade sem aceite → expirada. Devolve true se mudou. */
    public function atualizarExpiracao(Proposta $p): bool
    {
        if (in_array($p->status, Proposta::EXPIRAVEIS, true) && $p->venceu()) {
            $p->forceFill(['status' => 'expirada', 'expirada_em' => now()])->save();

            return true;
        }

        return false;
    }

    /** Expira em lote (lista, dashboard, métricas). */
    public function expirarVencidas(): int
    {
        return Proposta::whereIn('status', Proposta::EXPIRAVEIS)->whereDate('validade', '<', Tempo::hoje())
            ->update(['status' => 'expirada', 'expirada_em' => now(), 'updated_at' => now()]);
    }

    /** inscricoes_vendidas e valor_vendido = soma das propostas pagas do lead. */
    public function recalcularVendas(Lead $lead): void
    {
        $pagas = Proposta::where('lead_id', $lead->id)->where('status', 'paga');
        $lead->forceFill([
            'inscricoes_vendidas' => (int) $pagas->clone()->sum('participantes'),
            'valor_vendido' => ($v = $pagas->clone()->sum('valor_pago')) > 0 ? round((float) $v, 2) : null,
        ])->save();
    }

    private function atividade(Proposta $p, ?Usuario $autor, string $texto): void
    {
        try {
            LeadAtividade::create(['lead_id' => $p->lead_id, 'usuario_id' => $autor?->id, 'tipo' => 'proposta', 'descricao' => mb_substr($texto, 0, 2000), 'concluido_em' => now()]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function pct($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',').'%';
    }
}
