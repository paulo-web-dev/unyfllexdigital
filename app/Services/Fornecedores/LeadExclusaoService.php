<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\LeadEtiqueta;
use App\Models\Fornecedores\LpInscricao;
use App\Models\Fornecedores\Participacao;
use App\Models\Fornecedores\Rota;
use App\Models\Fornecedores\RotaItem;
use App\Models\Fornecedores\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Exclusão de lead (só admin), com confirmação digitando o nome exibido do lead.
 * Antes de apagar, grava um snapshot completo em forn_execucoes (tipo "crm", workflow "excluir-lead"),
 * no mesmo formato da mesclagem. Apaga atividades, etiquetas e itens de rota; as pré-inscrições da LP
 * ficam (lead_id = NULL). A empresa só é apagada junto quando foi criada pela LP (razão social
 * provisória), não tem participações e nenhum outro lead.
 */
class LeadExclusaoService
{
    public const WORKFLOW = 'excluir-lead';

    /** Compara o nome digitado com o nome exibido, sem diferenciar maiúsculas, acentos e espaços extras. */
    public static function confirmacaoConfere(Lead $lead, ?string $digitado): bool
    {
        $norm = fn ($s) => trim(preg_replace('/\s+/u', ' ', mb_strtolower(Str::ascii((string) $s))));

        return $norm($digitado) !== '' && $norm($digitado) === $norm($lead->nome_exibido);
    }

    public function excluir(Lead $lead, Usuario $autor, ?string $confirmacao): Execucao
    {
        if (! $autor->isAdmin()) {
            throw new InvalidArgumentException('Só administrador pode excluir lead.');
        }
        if (! self::confirmacaoConfere($lead, $confirmacao)) {
            throw new InvalidArgumentException('Para confirmar, digite exatamente o nome do lead: '.$lead->nome_exibido.'.');
        }
        if (Instalacao::propostas() && \App\Models\Fornecedores\Proposta::where('lead_id', $lead->id)->whereNotNull('numero')->exists()) {
            throw new InvalidArgumentException('Este lead tem proposta emitida (registro comercial): não pode ser excluído. Cancele as propostas e marque o lead como perdido.');
        }

        return DB::transaction(function () use ($lead, $autor) {
            $lead->load(['empresa', 'responsavel:id,nome']);
            $lp = Instalacao::lp();
            $atividades = LeadAtividade::where('lead_id', $lead->id)->orderBy('id')->get();
            $itens = RotaItem::where('lead_id', $lead->id)->orderBy('id')->get();
            $etiquetas = $lp ? LeadEtiqueta::where('lead_id', $lead->id)->orderBy('etiqueta')->pluck('etiqueta')->all() : [];
            $inscricoes = $lp ? LpInscricao::where('lead_id', $lead->id)->orderBy('id')->pluck('id')->all() : [];
            // 010: pessoas de contato (snapshot com o conteúdo; apagadas junto com o lead)
            $pessoas = Instalacao::contatos() ? \App\Models\Fornecedores\LeadContato::where('lead_id', $lead->id)->orderByDesc('principal')->orderBy('id')->get()
                ->map(fn ($c) => $c->only(['id', 'nome', 'cargo', 'telefone', 'tem_whatsapp', 'email', 'observacao', 'principal', 'telefone_invalido', 'criado_por']))->all() : [];
            $empresa = $lead->empresa;
            $apagarEmpresa = $empresa && $lp && $empresa->razao_social_provisoria
                && ! Participacao::where('empresa_id', $empresa->id)->exists()
                && ! Lead::where('empresa_id', $empresa->id)->where('id', '<>', $lead->id)->exists();

            // ---- snapshot ANTES de qualquer alteração (mesmo formato da mesclagem, chave "origem")
            $snapshot = [
                'por' => $autor->nome, 'por_id' => $autor->id, 'papel' => $autor->papel, 'em' => now()->toIso8601String(),
                'acao' => 'excluir',
                'origem' => [
                    'lead' => $lead->getAttributes(),
                    'nome_exibido' => $lead->nome_exibido,
                    'responsavel' => $lead->responsavel?->nome,
                    'empresa' => $empresa ? $empresa->only(['id', 'cnpj', 'razao_social', 'nome_fantasia', 'razao_social_provisoria']) + ['apagada' => $apagarEmpresa] : null,
                    'etiquetas' => $etiquetas,
                    'contatos' => [
                        'nome' => $lead->contato_nome, 'email' => $lead->contato_email, 'whatsapp' => $lead->contato_whatsapp,
                        'whatsapp_invalido' => (bool) $lead->contato_whatsapp_invalido,
                    ],
                    // Atividades são APAGADAS: o snapshot guarda o conteúdo, não só os ids.
                    'pessoas' => $pessoas,
                    'atividades_movidas' => $atividades->pluck('id')->all(),
                    'atividades' => $atividades->map(fn ($a) => $a->only(['id', 'usuario_id', 'tipo', 'resultado', 'descricao', 'agendado_para', 'concluido_em', 'created_at']))->all(),
                    'rota_itens' => $itens->map(fn ($i) => $i->only(['id', 'rota_id', 'ordem', 'status', 'motivo_inclusao', 'atividade_id']))->all(),
                    'inscricoes_lp' => $inscricoes,
                ],
            ];
            $ex = Execucao::create([
                'tipo' => 'crm', 'workflow' => self::WORKFLOW, 'status' => Execucao::RODANDO, 'iniciada_em' => now(),
                'referencia_tipo' => 'lead_excluido', 'referencia_id' => $lead->id,
                'resumo' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
            ]);

            // ---- apagar / desvincular
            LeadAtividade::where('lead_id', $lead->id)->delete();
            if ($pessoas) {
                \App\Models\Fornecedores\LeadContato::where('lead_id', $lead->id)->delete();
            }
            if (Instalacao::propostas()) {
                // só rascunhos (sem número) chegam aqui: proposta emitida bloqueia a exclusão
                \App\Models\Fornecedores\Proposta::where('lead_id', $lead->id)->whereNull('numero')->delete();
            }
            if ($lp) {
                LeadEtiqueta::where('lead_id', $lead->id)->delete();
                LpInscricao::where('lead_id', $lead->id)->update(['lead_id' => null]);
            }
            $rotas = $itens->pluck('rota_id')->unique()->all();
            RotaItem::where('lead_id', $lead->id)->delete();
            $lead->delete();

            if ($apagarEmpresa) {
                LpInscricao::where('empresa_id', $empresa->id)->update(['empresa_id' => null]);
                $empresa->delete();
            }

            // Rota liberada que ficou sem pendentes fecha, como no fluxo normal.
            foreach (Rota::whereIn('id', $rotas ?: [0])->where('status', Rota::ABERTA)->get() as $rota) {
                if (! $rota->itens()->where('status', 'pendente')->exists()) {
                    $rota->forceFill(['status' => Rota::CONCLUIDA])->save();
                }
            }

            $ex->resumo = json_encode($snapshot + ['resultado' => [
                'atividades' => $atividades->count(), 'etiquetas' => count($etiquetas), 'rota_itens' => $itens->count(), 'pessoas' => count($pessoas),
                'inscricoes_desvinculadas' => count($inscricoes), 'empresa_apagada' => $apagarEmpresa,
            ]], JSON_UNESCAPED_UNICODE);
            $ex->finalizar(Execucao::SUCESSO);

            return $ex;
        });
    }
}
