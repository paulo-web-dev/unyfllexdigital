<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\LpInscricao;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\Provedores\Normalizador;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pré-inscrição da LP "Seja Fornecedor" → CRM do Fornecedores.
 *
 * 1. receber(): grava forn_lp_inscricoes (status "recebida") ANTES de mexer no CRM.
 * 2. processar(): numa transação, localiza ou cria o lead e aplica as regras abaixo. Qualquer falha
 *    deixa a inscrição com status "erro" + forn_execucoes (tipo "lp"); a pessoa vê o obrigado mesmo assim.
 *
 * Qual lead (dedup), nesta ordem:
 *   (a) o lead da empresa do CNPJ informado;
 *   (b) um lead ABERTO com o mesmo WhatsApp de contato;
 *   (c) um lead ABERTO com o mesmo e-mail de contato.
 *   Se (a) existir e (b)/(c) apontarem para outro lead, usa (a) e a nota avisa (sem mesclar).
 *
 * Lead novo: etapa "novo", origem "lp", etiqueta "LP", responsável da LP, tarefa "Retornar
 * pré-inscrição da LP" agora, topo da rota de hoje (se houver). Lead existente: sem duplicar,
 * etiqueta + nota + tarefa; responsável mantido (só preenche se vazio); perdido reabre como
 * "interessado"; matriculado mantém a etapa; opt_out: SÓ a nota.
 * A atribuição ao responsável da LP ignora o limite de leads por vendedor da distribuição.
 */
class LpInscricaoService
{
    public const TAREFA = 'Retornar pré-inscrição da LP';

    private ?array $responsavelCache = null;

    public function __construct(
        private LeadService $leads,
        private ScoreService $score,
        private RotaService $rotas,
        private AtividadeService $atividades,
    ) {}

    /** Grava a inscrição como veio do formulário (já validado). null = não foi possível gravar (logado). */
    public function receber(array $dados, ?string $ip, ?string $userAgent): ?LpInscricao
    {
        try {
            $utms = [];
            foreach ([...LpInscricao::UTMS, 'fbclid'] as $k) {
                $v = trim((string) ($dados[$k] ?? ''));
                $utms[$k] = $v === '' ? null : mb_substr($v, 0, $k === 'fbclid' ? 500 : 255);
            }

            return LpInscricao::create([
                'form_id' => (string) config('lp_sejafornecedor.form_id'),
                'nome' => mb_substr(trim($dados['nome']), 0, 150),
                'email' => mb_strtolower(mb_substr(trim($dados['email']), 0, 190)),
                'whatsapp' => Normalizador::telefone($dados['whatsapp']) ?? preg_replace('/\D/', '', $dados['whatsapp']),
                'empresa' => mb_substr(trim($dados['empresa']), 0, 190),
                'cidade' => mb_substr(trim($dados['cidade']), 0, 120),
                'cnpj' => ($dados['cnpj'] ?? null) ? preg_replace('/\D/', '', $dados['cnpj']) : null,
                'plano' => $dados['plano'],
                'segmento' => ($s = trim((string) ($dados['segmento'] ?? ''))) === '' ? null : mb_substr($s, 0, 190),
                'ip' => $ip ? mb_substr($ip, 0, 45) : null,
                'user_agent' => $userAgent ? mb_substr($userAgent, 0, 500) : null,
                'consentimento_texto' => (string) config('lp_sejafornecedor.consentimento'),
                'consentimento_em' => now(),
                'status' => LpInscricao::RECEBIDA,
            ] + $utms);
        } catch (Throwable $e) {
            // Sem a tabela (007 não rodado) ou banco fora: os dados ficam no log para não se perderem.
            Log::error('[lp-sejafornecedor] pré-inscrição NÃO gravada: '.$e->getMessage(), [
                'dados' => array_diff_key($dados, ['_token' => 1, 'site' => 1]), 'ip' => $ip,
            ]);

            return null;
        }
    }

    /** Leva a inscrição ao CRM. Nunca lança exceção. */
    public function processar(LpInscricao $inscricao): void
    {
        try {
            if (! Instalacao::lp()) {
                throw new \RuntimeException('Banco do Fornecedores sem o 007_lp_sejafornecedor.sql.');
            }
            DB::transaction(fn () => $this->aplicar($inscricao));
        } catch (Throwable $e) {
            Log::error('[lp-sejafornecedor] inscrição '.$inscricao->id.' com erro no CRM: '.$e->getMessage());
            try {
                $inscricao->forceFill(['status' => LpInscricao::ERRO, 'erro' => mb_substr($e->getMessage(), 0, 500)])->save();
                $this->execucao(Execucao::ERRO, 'processar', $e->getMessage(), ['inscricao_id' => $inscricao->id, 'email' => $inscricao->email]);
            } catch (Throwable $e2) {
                Log::error('[lp-sejafornecedor] falha ao registrar o erro: '.$e2->getMessage());
            }
        }
    }

    // ------------------------------------------------------------------------

    private function aplicar(LpInscricao $i): void
    {
        $empresa = $i->cnpj ? $this->empresa($i) : null;

        $porEmpresa = $empresa ? Lead::where('empresa_id', $empresa->id)->first() : null;
        // Dedup pelo contato: o que a pessoa informou na pré-inscrição (contato_*) e, com o 010, as pessoas de contato do lead.
        $pessoa = fn (string $col, $valor) => fn ($w) => $w->whereExists(fn ($s) => $s->selectRaw('1')->from('forn_lead_contatos as lcd')
            ->whereColumn('lcd.lead_id', 'forn_leads.id')->where("lcd.{$col}", $valor));
        $porWhats = Lead::abertos()->where(fn ($w) => $w->where('contato_whatsapp', $i->whatsapp)
            ->when(Instalacao::contatos() && $i->whatsapp, fn ($x) => $x->orWhere($pessoa('telefone', $i->whatsapp))))->orderByDesc('id')->first();
        $porEmail = Lead::abertos()->where(fn ($w) => $w->where('contato_email', $i->email)
            ->when(Instalacao::contatos() && $i->email, fn ($x) => $x->orWhere($pessoa('email', mb_strtolower((string) $i->email)))))->orderByDesc('id')->first();

        $lead = $porEmpresa ?? $porWhats ?? $porEmail;
        // Lead achado pelo contato, mas de OUTRA empresa: esta empresa ganha um lead próprio.
        if ($lead && ! $porEmpresa && $empresa && $lead->empresa_id && $lead->empresa_id !== $empresa->id) {
            $lead = null;
        }
        $outros = collect([$porEmpresa, $porWhats, $porEmail])->filter()
            ->reject(fn (Lead $l) => $lead && $l->id === $lead->id)->unique('id')->values();

        $novo = ! $lead;
        $lead = $novo ? $this->criarLead($i, $empresa) : $this->atualizarLead($lead, $i, $empresa);
        if ($lead->etapa !== 'opt_out') {
            // 010: a pessoa vira contato do lead (principal se o lead não tiver nenhum; sem duplicar WhatsApp/e-mail)
            app(LeadContatoService::class)->daPreInscricao($lead, $i->nome, $i->whatsapp, $i->email);
        }

        $i->forceFill([
            'lead_id' => $lead->id, 'empresa_id' => $empresa?->id, 'lead_novo' => $novo,
            'status' => LpInscricao::PROCESSADA, 'erro' => null,
        ])->save();

        $this->nota($lead, $i, $novo, $outros);

        if ($lead->etapa === 'opt_out') {
            return; // opt-out: só a nota. Nada de etiqueta, tarefa, rota ou responsável.
        }

        $this->atividades->agendar($lead, $this->sistema($lead), now(), self::TAREFA);
        $lead->refresh();
        $this->score->recalcular($lead);
        $this->rotas->colocarNoTopo($lead);
    }

    /** Empresa do CNPJ informado: cria com a razão social PROVISÓRIA = empresa digitada; existente fica como está. */
    private function empresa(LpInscricao $i): Empresa
    {
        $empresa = Empresa::where('cnpj', $i->cnpj)->first();
        if (! $empresa) {
            $empresa = Empresa::create([
                'cnpj' => $i->cnpj,
                'razao_social' => $i->empresa,
                'razao_social_provisoria' => true,
                'is_mei' => false,
                'enriquecimento_status' => Empresa::ENRIQ_PENDENTE, // entra na fila de enriquecimento
            ]);
        }

        return $empresa;
    }

    private function criarLead(LpInscricao $i, ?Empresa $empresa): Lead
    {
        $resp = $this->responsavel();
        $lead = Lead::create([
            'empresa_id' => $empresa?->id,
            'origem' => 'lp',
            'etapa' => 'novo',
            'etapa_alterada_em' => now(),
            'responsavel_id' => $resp?->id,
            'contato_nome' => $i->nome,
            'contato_email' => $i->email,
            'contato_whatsapp' => $i->whatsapp,
            'empresa_nome_informada' => $i->empresa,
            'cidade_informada' => $i->cidade,
            'segmento_informado' => $i->segmento,
            'plano_interesse' => $i->plano,
            'lp_inscrito_em' => now(),
        ]);
        $lead->etiquetar((string) config('lp_sejafornecedor.etiqueta', 'LP'));

        return $lead;
    }

    private function atualizarLead(Lead $lead, LpInscricao $i, ?Empresa $empresa): Lead
    {
        if ($lead->etapa === 'opt_out') {
            return $lead;
        }

        $preencher = [];
        foreach ([
            'contato_nome' => $i->nome, 'contato_email' => $i->email, 'contato_whatsapp' => $i->whatsapp,
            'empresa_nome_informada' => $i->empresa, 'cidade_informada' => $i->cidade, 'segmento_informado' => $i->segmento,
        ] as $campo => $valor) {
            if (! $lead->{$campo} && $valor) {
                $preencher[$campo] = $valor;
            }
        }
        // Lead sem empresa achado pelo contato, e agora a pessoa informou o CNPJ: vincula.
        if (! $lead->empresa_id && $empresa) {
            $preencher['empresa_id'] = $empresa->id;
        }
        $lead->forceFill($preencher + ['plano_interesse' => $i->plano, 'lp_inscrito_em' => now()])->save();
        $lead->etiquetar((string) config('lp_sejafornecedor.etiqueta', 'LP'));

        if (! $lead->responsavel_id && ($resp = $this->responsavel())) {
            $lead->forceFill(['responsavel_id' => $resp->id])->save();
            LeadAtividade::where('lead_id', $lead->id)->where('tipo', 'tarefa')->whereNull('concluido_em')->whereNull('usuario_id')
                ->update(['usuario_id' => $resp->id]);
            LeadAtividade::create([
                'lead_id' => $lead->id, 'usuario_id' => null, 'tipo' => 'nota', 'concluido_em' => now(),
                'descricao' => 'Responsável: sem responsável → '.$resp->nome.' (pré-inscrição na LP)',
            ]);
        }

        if ($lead->etapa === 'perdido') {
            $this->leads->mudarEtapa($lead, 'interessado', null, 'Nova pré-inscrição na LP');
        }

        return $lead;
    }

    private function nota(Lead $lead, LpInscricao $i, bool $novo, $outros): void
    {
        $linhas = [
            ($novo ? 'Pré-inscrição na LP (lead criado)' : 'Nova pré-inscrição na LP').' · '.$i->planoLabel(),
            'Nome: '.$i->nome.' · WhatsApp: '.Formatador::telefone($i->whatsapp).' · E-mail: '.$i->email,
            'Empresa: '.$i->empresa.' · Cidade: '.$i->cidade.($i->cnpj ? ' · CNPJ: '.Formatador::cnpj($i->cnpj) : ' · sem CNPJ'),
        ];
        if ($i->segmento) {
            $linhas[] = 'Vende: '.$i->segmento;
        }
        if ($utm = $i->utmsPreenchidas()) {
            $linhas[] = 'Origem: '.collect($utm)->map(fn ($v, $k) => str_replace('utm_', '', $k).'='.$v)->implode(' · ');
        }
        if ($lead->etapa === 'opt_out') {
            $linhas[] = 'ATENÇÃO: lead em opt-out. Nenhum contato foi agendado; só um administrador pode tirá-lo do opt-out.';
        }
        foreach ($outros as $o) {
            $linhas[] = "Existe outro lead com o mesmo contato: #{$o->id} ({$o->nome_exibido}). Não foi mesclado automaticamente.";
        }

        LeadAtividade::create([
            'lead_id' => $lead->id, 'usuario_id' => null, 'tipo' => 'nota', 'concluido_em' => now(),
            'descricao' => mb_substr(implode("\n", $linhas), 0, 5000),
        ]);
    }

    /**
     * Usuário configurado em lp_sejafornecedor.responsavel_email, se existir e estiver ativo.
     * Senão: null + aviso em forn_execucoes (tipo "lp"); o dashboard mostra o alerta.
     */
    public function responsavel(): ?Usuario
    {
        if ($this->responsavelCache !== null) {
            return $this->responsavelCache[0];
        }
        $email = mb_strtolower(trim((string) config('lp_sejafornecedor.responsavel_email')));
        $u = $email !== '' ? Usuario::whereRaw('LOWER(email) = ?', [$email])->first() : null;
        if (! $u || ! $u->ativo) {
            $motivo = $email === '' ? 'LP_SEJAFORNECEDOR_RESPONSAVEL_EMAIL não configurado'
                : ($u ? "usuário {$email} está inativo" : "usuário {$email} não existe no Fornecedores");
            $this->execucao(Execucao::ERRO, 'responsavel', "Pré-inscrição sem responsável: {$motivo}.", ['email' => $email]);
            $u = null;
        }
        $this->responsavelCache = [$u];

        return $u;
    }

    /** Situação do responsável da LP, para o alerta do dashboard (checagem na hora, sem gravar nada). */
    public static function situacaoResponsavel(): ?string
    {
        $email = mb_strtolower(trim((string) config('lp_sejafornecedor.responsavel_email')));
        if ($email === '') {
            return 'LP_SEJAFORNECEDOR_RESPONSAVEL_EMAIL não está configurado.';
        }
        $u = Usuario::whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $u) {
            return "o usuário {$email} não existe no Fornecedores.";
        }

        return $u->ativo ? null : "o usuário {$email} está inativo.";
    }

    /** Autor das atividades de sistema: a tarefa vai para o responsável (ou fica sem dono). */
    private function sistema(Lead $lead): Usuario
    {
        return $lead->responsavel_id ? Usuario::find($lead->responsavel_id) : new Usuario(['nome' => 'Sistema (LP)']);
    }

    private function execucao(string $status, string $workflow, string $erro, array $dados): void
    {
        $ex = Execucao::create([
            'tipo' => 'lp', 'workflow' => 'lp-sejafornecedor:'.$workflow, 'status' => Execucao::RODANDO, 'iniciada_em' => now(),
            'referencia_tipo' => 'lp_inscricao', 'referencia_id' => $dados['inscricao_id'] ?? null,
            'resumo' => json_encode($dados, JSON_UNESCAPED_UNICODE),
        ]);
        $ex->finalizar($status, $erro);
    }
}
