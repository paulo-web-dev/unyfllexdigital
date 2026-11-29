<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Lead;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Score do lead (0–100), com pesos em Configurações (forn_config.score_pesos):
 *   perdeu         classificado/inabilitado/desclassificado em alguma licitação
 *   venceu         venceu alguma vez
 *   participacao_12m × n (até participacao_12m_max)  participações nos últimos 12 meses
 *   porte_me_epp   porte ME ou EPP
 *   sede_municipio / sede_uf   proximidade da SEDE da Unyflex (Configurações), pela cidade da
 *                  empresa vinda do enriquecimento; sem enriquecimento, pela localidadeFornecedor do PNCP
 *   telefone       tem telefone válido
 *   recente_60d    participou nos últimos 60 dias
 *   perdeu_recente_ata  inabilitada/desclassificada (lido em ata) dentro de "perdedor_recente_dias" (Fase 3B)
 * A soma é limitada a 100. CNPJ com situação diferente de ATIVA = 0.
 */
class ScoreService
{
    public function __construct(private ConfigService $config) {}

    /** Recalcula e grava o score de um lead. */
    public function recalcular(Lead $lead): Lead
    {
        $this->recalcularVarios(collect([$lead]));

        return $lead;
    }

    /** Recalcula em lote (sem N+1): 1 consulta agregada por bloco de 500 leads. */
    public function recalcularVarios(Collection $leads): int
    {
        $total = 0;
        foreach ($leads->chunk(500) as $bloco) {
            $bloco = new EloquentCollection($bloco->values()->all());
            $bloco->loadMissing('empresa');
            $estat = $this->estatisticas($bloco->pluck('empresa_id')->all());
            foreach ($bloco as $lead) {
                if (! $lead->empresa) {
                    continue;
                }
                [$score, $motivo] = $this->calcular($lead->empresa, $estat[$lead->empresa_id] ?? []);
                if ($lead->score !== $score || $lead->motivo_score !== $motivo) {
                    $lead->forceFill(['score' => $score, 'motivo_score' => $motivo])->save();
                }
                $total++;
            }
        }

        return $total;
    }

    /** @return array{0:int,1:string} [score, motivo] */
    public function calcular(Empresa $empresa, array $e): array
    {
        if ($empresa->estaAtiva() === false) {
            return [0, 'CNPJ '.mb_strtolower((string) $empresa->situacao_cadastral).' na Receita (score zerado)'];
        }

        $p = $this->config->pesos();
        $partes = [];
        $soma = 0;
        $somar = function (int $pontos, string $texto) use (&$partes, &$soma) {
            if ($pontos > 0) {
                $soma += $pontos;
                $partes[] = "{$texto} (+{$pontos})";
            }
        };

        $perdeu = (int) ($e['perdeu'] ?? 0);
        $venceu = (int) ($e['venceu'] ?? 0);
        $n12 = (int) ($e['part_12m'] ?? 0);

        if ($perdeu > 0) {
            $somar((int) $p['perdeu'], $perdeu === 1 ? 'Perdeu em 1 licitação' : "Perdeu em {$perdeu} licitações");
        }
        if (isset($p['perdeu_recente_ata']) && $empresa->perdeuRecentemente()) {
            $somar((int) $p['perdeu_recente_ata'], 'Inabilitada/desclassificada recentemente (ata)');
        }
        if ($venceu > 0) {
            $somar((int) $p['venceu'], $venceu === 1 ? 'Venceu 1 vez' : "Venceu {$venceu} vezes");
        }
        if ($n12 > 0) {
            $somar(min($n12 * (int) $p['participacao_12m'], (int) $p['participacao_12m_max']), "{$n12} participação(ões) em 12 meses");
        }
        if ($this->ehMeEpp($empresa->porte)) {
            $somar((int) $p['porte_me_epp'], 'Porte '.mb_strtoupper((string) $empresa->porte));
        }

        $sedeIbge = (string) $this->config->get('sede_codigo_ibge');
        $sedeUf = mb_strtoupper((string) $this->config->get('sede_uf'));
        if ($sedeIbge !== '' && $empresa->codigo_ibge === $sedeIbge) {
            $somar((int) $p['sede_municipio'], 'Mesmo município da sede');
        } elseif ($sedeUf !== '' && mb_strtoupper((string) $empresa->uf) === $sedeUf) {
            $somar((int) $p['sede_uf'], "Mesma UF da sede ({$sedeUf})");
        }

        if ($empresa->temTelefoneValido()) {
            $somar((int) $p['telefone'], 'Tem telefone');
        }
        if (! empty($e['recente'])) {
            $somar((int) $p['recente_60d'], 'Participou nos últimos 60 dias');
        }

        $score = max(0, min(100, $soma));
        $motivo = $partes ? implode(' · ', $partes) : 'Sem critérios pontuados';
        if ($soma > 100) {
            $motivo .= " · soma {$soma}, limitada a 100";
        }

        return [$score, mb_substr($motivo, 0, 600)];
    }

    private function ehMeEpp(?string $porte): bool
    {
        $t = mb_strtoupper(trim((string) $porte));

        return in_array($t, ['ME', 'EPP'], true) || str_contains($t, 'MICRO') || str_contains($t, 'PEQUENO');
    }

    /** empresa_id → [perdeu, venceu, part_12m, recente] */
    private function estatisticas(array $empresaIds): array
    {
        if (! $empresaIds) {
            return [];
        }
        // data_publicacao é a hora local do PNCP (Brasília) → compara com datas de Brasília.
        $limite12 = Tempo::agora()->subMonths(12)->format('Y-m-d H:i:s');
        $limite60 = Tempo::agora()->subDays(60)->format('Y-m-d H:i:s');

        $linhas = DB::table('forn_participacoes as p')
            ->join('forn_contratacoes as c', 'c.id', '=', 'p.contratacao_id')
            ->whereIn('p.empresa_id', $empresaIds)
            ->groupBy('p.empresa_id')
            ->selectRaw("p.empresa_id,
                COUNT(DISTINCT CASE WHEN p.situacao IN ('classificado','inabilitado','desclassificado') THEN p.contratacao_id END) as perdeu,
                COUNT(DISTINCT CASE WHEN p.situacao = 'vencedor' THEN p.contratacao_id END) as venceu,
                COUNT(DISTINCT CASE WHEN c.data_publicacao >= ? THEN p.contratacao_id END) as part_12m,
                MAX(CASE WHEN c.data_publicacao >= ? THEN 1 ELSE 0 END) as recente", [$limite12, $limite60])
            ->get();

        $r = [];
        foreach ($linhas as $l) {
            $r[$l->empresa_id] = (array) $l;
        }

        return $r;
    }
}
