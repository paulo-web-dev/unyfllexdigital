<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\LeadEtiqueta;
use App\Models\Fornecedores\LpInscricao;
use App\Models\Fornecedores\RotaItem;
use App\Models\Fornecedores\Usuario;
use App\Rules\CnpjValido;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Lead sem empresa (pré-inscrição sem CNPJ) → vendedor informa o CNPJ na ficha.
 *   - Não existe lead daquela empresa: vincula (empresa criada com razão social provisória se for nova).
 *   - Já existe: oferece MESCLAR. O lead da empresa sobrevive; o outro é apagado depois de um
 *     snapshot completo gravado em forn_execucoes (tipo "crm", workflow "mesclar-leads").
 * Também serve para trocar o CNPJ de um lead da LP cujo CNPJ informado está inativo.
 */
class LeadVinculoService
{
    public const WORKFLOW_MESCLAR = 'mesclar-leads';

    public function __construct(private ScoreService $score, private AtividadeService $atividades) {}

    public function podeVincular(Lead $lead): bool
    {
        return Instalacao::lp() && $lead->etapa !== 'opt_out' && (! $lead->empresa_id || $lead->alertaCnpjInativo());
    }

    /**
     * @return array{status: 'vinculado'|'existe', empresa: Empresa, destino: ?Lead}
     */
    public function vincular(Lead $lead, string $cnpj, Usuario $autor): array
    {
        if (! $this->podeVincular($lead)) {
            throw new InvalidArgumentException('Este lead já está vinculado a uma empresa.');
        }
        $cnpj = (string) CnpjValido::normalizar($cnpj);
        if (! CnpjValido::valido($cnpj)) {
            throw new InvalidArgumentException('CNPJ inválido.');
        }
        if ($lead->empresa && $lead->empresa->cnpj === $cnpj) {
            throw new InvalidArgumentException('Este já é o CNPJ do lead.');
        }

        return DB::transaction(function () use ($lead, $cnpj, $autor) {
            $empresa = Empresa::where('cnpj', $cnpj)->first() ?? Empresa::create([
                'cnpj' => $cnpj,
                'razao_social' => $lead->empresa_nome_informada ?: null,
                'razao_social_provisoria' => (bool) $lead->empresa_nome_informada,
                'is_mei' => false,
                'enriquecimento_status' => Empresa::ENRIQ_PENDENTE,
            ]);

            $outro = Lead::where('empresa_id', $empresa->id)->where('id', '<>', $lead->id)->first();
            if ($outro) {
                return ['status' => 'existe', 'empresa' => $empresa, 'destino' => $outro];
            }

            $antes = $lead->empresa?->cnpjFormatado();
            $lead->forceFill(['empresa_id' => $empresa->id])->save();
            $lead->setRelation('empresa', $empresa);
            LeadAtividade::create([
                'lead_id' => $lead->id, 'usuario_id' => $autor->id, 'tipo' => 'nota', 'concluido_em' => now(),
                'descricao' => ($antes ? "CNPJ trocado: {$antes} → " : 'CNPJ vinculado: ').$empresa->cnpjFormatado().' ('.$empresa->nomeExibicao().')',
            ]);
            $this->score->recalcular($lead);

            return ['status' => 'vinculado', 'empresa' => $empresa, 'destino' => null];
        });
    }

    /** Vendedor só mescla para um lead da própria carteira (ou sem responsável); outro vendedor: gestor/admin. */
    public function podeMesclar(Lead $origem, Lead $destino, Usuario $autor): bool
    {
        if ($autor->vePorTodos()) {
            return true;
        }

        return (int) $origem->responsavel_id === (int) $autor->id
            && in_array((int) $destino->responsavel_id, [0, (int) $autor->id], true);
    }

    /**
     * Mescla $origem (lead sem empresa) em $destino (lead da empresa). Grava o snapshot antes de apagar.
     * Retorna a execução com o snapshot.
     */
    public function mesclar(Lead $origem, Lead $destino, Usuario $autor): Execucao
    {
        if ($origem->id === $destino->id) {
            throw new InvalidArgumentException('Escolha outro lead para mesclar.');
        }
        if (! $destino->empresa_id) {
            throw new InvalidArgumentException('O lead de destino precisa ter empresa.');
        }
        if (! $this->podeVincular($origem)) {
            throw new InvalidArgumentException('Só um lead sem CNPJ (ou com CNPJ inativo da LP) pode ser mesclado.');
        }
        if (! $this->podeMesclar($origem, $destino, $autor)) {
            throw new InvalidArgumentException('O lead dessa empresa é de outro vendedor: peça a um gestor para mesclar.');
        }

        return DB::transaction(function () use ($origem, $destino, $autor) {
            $origem->load(['etiquetas', 'empresa']);
            $atividades = LeadAtividade::where('lead_id', $origem->id)->pluck('id')->all();
            $itens = RotaItem::where('lead_id', $origem->id)->get();
            $inscricoes = LpInscricao::where('lead_id', $origem->id)->pluck('id')->all();
            $propostas = Instalacao::propostas() ? \App\Models\Fornecedores\Proposta::where('lead_id', $origem->id)->pluck('id')->all() : [];

            // ---- snapshot ANTES de qualquer alteração
            $snapshot = [
                'por' => $autor->nome, 'por_id' => $autor->id, 'papel' => $autor->papel, 'em' => now()->toIso8601String(),
                'destino_id' => $destino->id, 'destino_nome' => $destino->nome_exibido,
                'origem' => [
                    'lead' => $origem->getAttributes(),
                    'nome_exibido' => $origem->nome_exibido,
                    'empresa' => $origem->empresa ? ['id' => $origem->empresa->id, 'cnpj' => $origem->empresa->cnpj, 'razao_social' => $origem->empresa->razao_social] : null,
                    'etiquetas' => $origem->etiquetas->pluck('etiqueta')->values()->all(),
                    'contatos' => [
                        'nome' => $origem->contato_nome, 'email' => $origem->contato_email, 'whatsapp' => $origem->contato_whatsapp,
                        'whatsapp_invalido' => (bool) $origem->contato_whatsapp_invalido,
                    ],
                    // 010: pessoas de contato da origem (movidas para o destino sem duplicar telefone)
                    'pessoas' => Instalacao::contatos() ? \App\Models\Fornecedores\LeadContato::where('lead_id', $origem->id)->orderBy('id')->get()
                        ->map(fn ($c) => $c->only(['id', 'nome', 'cargo', 'telefone', 'tem_whatsapp', 'email', 'observacao', 'principal', 'telefone_invalido']))->all() : [],
                    'atividades_movidas' => $atividades,
                    'rota_itens' => $itens->map(fn ($i) => $i->only(['id', 'rota_id', 'ordem', 'status', 'motivo_inclusao', 'atividade_id']))->all(),
                    'inscricoes_lp' => $inscricoes,
                    'propostas' => $propostas,
                ],
            ];
            $ex = Execucao::create([
                'tipo' => 'crm', 'workflow' => self::WORKFLOW_MESCLAR, 'status' => Execucao::RODANDO, 'iniciada_em' => now(),
                'referencia_tipo' => 'lead', 'referencia_id' => $destino->id,
                'resumo' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
            ]);

            // ---- atividades, inscrições, etiquetas
            LeadAtividade::where('lead_id', $origem->id)->update(['lead_id' => $destino->id]);
            LpInscricao::where('lead_id', $origem->id)->update(['lead_id' => $destino->id, 'empresa_id' => $destino->empresa_id]);
            if ($propostas) {
                \App\Models\Fornecedores\Proposta::whereIn('id', $propostas)->update(['lead_id' => $destino->id]);
            }
            foreach ($origem->etiquetas as $et) {
                $destino->etiquetar($et->etiqueta, $autor->id);
            }
            app(LeadContatoService::class)->mesclar($origem, $destino); // 010: pessoas de contato, sem duplicar telefone
            LeadEtiqueta::where('lead_id', $origem->id)->delete();

            // ---- rota: sem duplicar o lead na mesma rota
            $removidos = 0;
            foreach ($itens as $item) {
                if (RotaItem::where('rota_id', $item->rota_id)->where('lead_id', $destino->id)->exists()) {
                    $item->delete();
                    $removidos++;
                } else {
                    $item->forceFill(['lead_id' => $destino->id])->save();
                }
            }

            // ---- contatos vazios, datas e responsável
            $preencher = [];
            foreach (['contato_nome', 'contato_email', 'contato_whatsapp', 'empresa_nome_informada', 'cidade_informada', 'segmento_informado', 'plano_interesse'] as $c) {
                if (! $destino->{$c} && $origem->{$c}) {
                    $preencher[$c] = $origem->{$c};
                    if ($c === 'contato_whatsapp') {
                        $preencher['contato_whatsapp_invalido'] = (bool) $origem->contato_whatsapp_invalido;
                    }
                }
            }
            $max = fn ($a, $b) => $a && $b ? ($a->gt($b) ? $a : $b) : ($a ?: $b);
            $min = fn ($a, $b) => $a && $b ? ($a->lt($b) ? $a : $b) : ($a ?: $b);
            $preencher['lp_inscrito_em'] = $max($destino->lp_inscrito_em, $origem->lp_inscrito_em);
            $preencher['ultimo_contato_em'] = $max($destino->ultimo_contato_em, $origem->ultimo_contato_em);
            $preencher['primeiro_atendimento_em'] = $min($destino->primeiro_atendimento_em, $origem->primeiro_atendimento_em);
            if (! $destino->responsavel_id && $origem->responsavel_id) {
                $preencher['responsavel_id'] = $origem->responsavel_id;
            }
            $destino->forceFill($preencher)->save();
            if ($destino->responsavel_id) {
                LeadAtividade::where('lead_id', $destino->id)->where('tipo', 'tarefa')->whereNull('concluido_em')
                    ->update(['usuario_id' => $destino->responsavel_id]);
            }

            $nomeOrigem = $origem->nome_exibido;
            $origem->delete();

            LeadAtividade::create([
                'lead_id' => $destino->id, 'usuario_id' => $autor->id, 'tipo' => 'nota', 'concluido_em' => now(),
                'descricao' => "Lead #{$origem->id} ({$nomeOrigem}) mesclado neste por {$autor->nome}: "
                    .count($atividades).' atividade(s), '.count($inscricoes).' pré-inscrição(ões), '.$itens->count().' item(ns) de rota'
                    .($removidos ? " ({$removidos} repetido(s) removido(s))" : '').'. Histórico em Execuções #'.$ex->id.'.',
            ]);

            $this->atividades->recalcularProximaAcao($destino);
            if ($propostas) {
                app(PropostaService::class)->recalcularVendas($destino->fresh());
            }
            $this->score->recalcular($destino->fresh());

            $ex->resumo = json_encode($snapshot + ['resultado' => [
                'atividades' => count($atividades), 'inscricoes' => count($inscricoes), 'rota_itens' => $itens->count(), 'rota_itens_removidos' => $removidos,
            ]], JSON_UNESCAPED_UNICODE);
            $ex->finalizar(Execucao::SUCESSO);

            return $ex;
        });
    }

    /** Mesclagens que tiveram este lead como destino (histórico na ficha). */
    public static function historico(Lead $lead)
    {
        return Execucao::where('tipo', 'crm')->where('workflow', self::WORKFLOW_MESCLAR)
            ->where('referencia_tipo', 'lead')->where('referencia_id', $lead->id)
            ->orderByDesc('id')->limit(20)->get();
    }
}
