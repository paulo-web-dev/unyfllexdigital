<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\RotaItem;
use App\Models\Fornecedores\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Regras do funil do CRM. Toda mudança de etapa vira atividade "mudanca_etapa".
 *   - perdido exige motivo; só gestor/admin reabrem um perdido (volta para "contatado");
 *   - opt_out só sai por ação de admin; some de rotas, distribuição e exportação;
 *   - etapas fechadas (perdido, matriculado, opt_out) saem das rotas pendentes.
 */
class LeadService
{
    public function __construct(private ConfigService $config, private ScoreService $score) {}

    // ---------------------------------------------------------------- geração

    /** Cria (ou devolve) o lead da empresa. Respeita "incluir MEI" se $respeitarMei. */
    public function criarParaEmpresa(Empresa $empresa, bool $respeitarMei = true): ?Lead
    {
        if ($respeitarMei && $empresa->is_mei && ! $this->config->get('leads_incluir_mei')) {
            return null;
        }
        $lead = Lead::firstOrCreate(['empresa_id' => $empresa->id], ['etapa' => 'novo', 'etapa_alterada_em' => now()]);
        if ($lead->wasRecentlyCreated && $empresa->estaAtiva() === false) {
            $this->mudarEtapa($lead, 'perdido', null, 'CNPJ inativo');
        }
        $this->score->recalcular($lead);

        return $lead;
    }

    /** Gera leads para as empresas do filtro. Registra execução "crm". */
    public function gerar(Builder $empresas, Usuario $autor, string $descricaoFiltro = ''): array
    {
        $r = ['criados' => 0, 'ja_existiam' => 0, 'mei_ignorados' => 0];
        $incluirMei = (bool) $this->config->get('leads_incluir_mei');
        $ex = $this->abrirExecucao('gerar-leads', $autor);

        $empresas->clone()->reorder()->select('forn_empresas.*')->chunkById(500, function ($bloco) use (&$r, $incluirMei) {
            $existentes = Lead::whereIn('empresa_id', $bloco->pluck('id'))->pluck('empresa_id')->flip();
            foreach ($bloco as $empresa) {
                if (isset($existentes[$empresa->id])) {
                    $r['ja_existiam']++;

                    continue;
                }
                if ($empresa->is_mei && ! $incluirMei) {
                    $r['mei_ignorados']++;

                    continue;
                }
                $this->criarParaEmpresa($empresa, false);
                $r['criados']++;
            }
        }, 'forn_empresas.id', 'id');

        $this->fecharExecucao($ex, $r + ['filtro' => $descricaoFiltro]);

        return $r;
    }

    /** Geração automática de lead para empresa PJ nova (Configurações › liga/desliga). */
    public function automaticoParaNovaEmpresa(Empresa $empresa): void
    {
        if (Instalacao::fase2() && $this->config->get('leads_automaticos')) {
            $this->criarParaEmpresa($empresa);
        }
    }

    /**
     * Depois do enriquecimento: CNPJ inativo → perdido; score recalculado.
     * Lead de origem "lp" NÃO vira perdido (a pessoa pediu contato e pode ter digitado o CNPJ
     * errado): mantém a etapa, ganha uma nota e a ficha mostra o alerta "CNPJ informado está inativo".
     */
    public function aposEnriquecimento(Empresa $empresa): void
    {
        if (! Instalacao::tem('forn_leads')) {
            return;
        }
        $lead = Lead::where('empresa_id', $empresa->id)->first();
        if (! $lead) {
            return;
        }
        $lead->setRelation('empresa', $empresa);
        if ($empresa->estaAtiva() === false && ! in_array($lead->etapa, Lead::ETAPAS_FECHADAS, true)) {
            if ($lead->ehDaLp()) {
                $texto = 'CNPJ informado na LP está '.mb_strtolower((string) $empresa->situacao_cadastral).' na Receita. A etapa foi mantida: confirme o CNPJ com o contato.';
                if (! LeadAtividade::where('lead_id', $lead->id)->where('tipo', 'nota')->where('descricao', $texto)->exists()) {
                    LeadAtividade::create(['lead_id' => $lead->id, 'usuario_id' => null, 'tipo' => 'nota', 'descricao' => $texto, 'concluido_em' => now()]);
                }
            } else {
                $this->mudarEtapa($lead, 'perdido', null, 'CNPJ inativo');
            }
        }
        $this->score->recalcular($lead);
    }

    // ---------------------------------------------------------------- etapas

    /**
     * Muda a etapa aplicando as regras. $autor null = sistema. Lança InvalidArgumentException
     * com mensagem para o usuário quando a regra não permite.
     */
    public function mudarEtapa(Lead $lead, string $nova, ?Usuario $autor, ?string $motivo = null): ?LeadAtividade
    {
        if (! array_key_exists($nova, Lead::ETAPAS)) {
            throw new InvalidArgumentException('Etapa inválida.');
        }
        $atual = $lead->etapa;
        if ($atual === $nova) {
            return null;
        }
        if ($atual === 'opt_out' && $autor && ! $autor->isAdmin()) {
            throw new InvalidArgumentException('Lead em opt-out só pode sair dessa etapa por ação de um administrador.');
        }
        if ($atual === 'perdido' && $autor && ! $autor->vePorTodos()) {
            throw new InvalidArgumentException('Só gestor ou administrador pode reabrir um lead perdido.');
        }
        $motivo = $motivo !== null ? trim($motivo) : null;
        if ($nova === 'perdido' && ! $motivo) {
            throw new InvalidArgumentException('Informe o motivo da perda.');
        }

        return DB::transaction(function () use ($lead, $atual, $nova, $autor, $motivo) {
            $lead->forceFill([
                'etapa' => $nova,
                'etapa_alterada_em' => now(),
                'motivo_perda' => $nova === 'perdido' ? mb_substr($motivo, 0, 255) : null,
            ])->save();

            if (in_array($nova, Lead::ETAPAS_FECHADAS, true)) {
                $this->tirarDasRotas($lead);
            }

            $texto = (Lead::ETAPAS[$atual] ?? $atual).' → '.(Lead::ETAPAS[$nova] ?? $nova);
            if ($motivo) {
                $texto .= ' · '.$motivo;
            }
            if (! $autor) {
                $texto .= ' (automático)';
            }

            return LeadAtividade::create([
                'lead_id' => $lead->id,
                'usuario_id' => $autor?->id,
                'tipo' => 'mudanca_etapa',
                'descricao' => mb_substr($texto, 0, 2000),
                'concluido_em' => now(),
            ]);
        });
    }

    /** Gestor/admin reabre um perdido: volta para "contatado", com atividade registrada. */
    public function reabrir(Lead $lead, Usuario $autor, ?string $observacao = null): void
    {
        if ($lead->etapa !== 'perdido') {
            throw new InvalidArgumentException('Só leads perdidos podem ser reabertos.');
        }
        $this->mudarEtapa($lead, 'contatado', $autor, 'Reaberto'.($observacao ? ': '.$observacao : ''));
    }

    /** Remove o lead das rotas de hoje em diante que ainda não foram trabalhadas. */
    public function tirarDasRotas(Lead $lead): void
    {
        RotaItem::where('lead_id', $lead->id)->where('status', 'pendente')
            ->whereHas('rota', fn ($q) => $q->whereDate('data', '>=', Tempo::hoje()))
            ->delete();
    }

    // ---------------------------------------------------------------- carteira

    /** Atribui (ou remove, com null) o responsável. Opt-out não entra. Retorna quantos mudaram. */
    public function atribuir(Collection $leads, ?Usuario $vendedor, Usuario $autor): int
    {
        $n = 0;
        foreach ($leads as $lead) {
            if ($lead->etapa === 'opt_out' || $lead->responsavel_id === $vendedor?->id) {
                continue;
            }
            $antes = $lead->responsavel?->nome ?? 'sem responsável';
            $lead->forceFill(['responsavel_id' => $vendedor?->id])->save();
            $this->moverTarefasPendentes($lead, $vendedor?->id);
            LeadAtividade::create([
                'lead_id' => $lead->id, 'usuario_id' => $autor->id, 'tipo' => 'nota', 'concluido_em' => now(),
                'descricao' => 'Responsável: '.$antes.' → '.($vendedor?->nome ?? 'sem responsável'),
            ]);
            $n++;
        }

        return $n;
    }

    /**
     * Distribui leads abertos sem responsável entre os vendedores ativos, em rodízio,
     * por score decrescente, respeitando o limite de leads abertos por vendedor.
     * Registra execução "crm". Retorna ['total' => n, 'por_vendedor' => [nome => n], 'sem_vaga' => n].
     */
    public function distribuir(Usuario $autor, ?Builder $filtro = null): array
    {
        $limite = max(1, (int) $this->config->get('limite_por_vendedor'));
        $vendedores = Usuario::where('papel', Usuario::PAPEL_VENDEDOR)->where('ativo', true)->orderBy('id')->get();
        $r = ['total' => 0, 'por_vendedor' => [], 'sem_vaga' => 0, 'limite' => $limite];
        if ($vendedores->isEmpty()) {
            throw new InvalidArgumentException('Não há vendedores ativos para distribuir.');
        }

        $ex = $this->abrirExecucao('distribuicao', $autor);
        $carga = Lead::abertos()->whereIn('responsavel_id', $vendedores->pluck('id'))
            ->groupBy('responsavel_id')->selectRaw('responsavel_id, COUNT(*) as n')->pluck('n', 'responsavel_id');
        $vagas = $vendedores->mapWithKeys(fn ($v) => [$v->id => max(0, $limite - (int) ($carga[$v->id] ?? 0))])->all();

        $q = ($filtro ?? Lead::query())->clone()->abertos()->whereNull('responsavel_id')->orderByDesc('score')->orderBy('id');
        $ids = array_keys($vagas);
        $i = 0;

        DB::transaction(function () use ($q, &$vagas, $ids, &$i, &$r, $vendedores, $autor) {
            foreach ($q->cursor() as $lead) {
                if (array_sum($vagas) === 0) {
                    $r['sem_vaga']++;

                    continue;
                }
                // próximo vendedor com vaga, em rodízio
                for ($t = 0; $t < count($ids); $t++) {
                    $vid = $ids[($i + $t) % count($ids)];
                    if ($vagas[$vid] > 0) {
                        break;
                    }
                }
                $i = (($i + $t) % count($ids)) + 1;
                $vagas[$vid]--;
                $lead->forceFill(['responsavel_id' => $vid])->save();
                $this->moverTarefasPendentes($lead, $vid);
                $nome = $vendedores->firstWhere('id', $vid)->nome;
                LeadAtividade::create([
                    'lead_id' => $lead->id, 'usuario_id' => $autor->id, 'tipo' => 'nota', 'concluido_em' => now(),
                    'descricao' => "Distribuído para {$nome} (rodízio)",
                ]);
                $r['por_vendedor'][$nome] = ($r['por_vendedor'][$nome] ?? 0) + 1;
                $r['total']++;
            }
        });

        $this->fecharExecucao($ex, $r);

        return $r;
    }

    /** Retornos ainda não feitos acompanham o novo responsável (aparecem na agenda dele). */
    private function moverTarefasPendentes(Lead $lead, ?int $vendedorId): void
    {
        if ($vendedorId) {
            LeadAtividade::where('lead_id', $lead->id)->where('tipo', 'tarefa')->whereNull('concluido_em')
                ->update(['usuario_id' => $vendedorId]);
        }
    }

    // ---------------------------------------------------------------- execuções "crm"

    public function abrirExecucao(string $workflow, Usuario $autor): Execucao
    {
        return Execucao::create([
            'tipo' => 'crm', 'workflow' => $workflow, 'status' => Execucao::RODANDO, 'iniciada_em' => now(),
            'referencia_tipo' => 'usuario', 'referencia_id' => $autor->id,
            'resumo' => json_encode(['por' => $autor->nome, 'papel' => $autor->papel], JSON_UNESCAPED_UNICODE),
        ]);
    }

    public function fecharExecucao(Execucao $ex, array $dados): void
    {
        $ex->resumo = json_encode($ex->resumoArray() + ['resultado' => $dados], JSON_UNESCAPED_UNICODE);
        $ex->finalizar(Execucao::SUCESSO);
    }
}
