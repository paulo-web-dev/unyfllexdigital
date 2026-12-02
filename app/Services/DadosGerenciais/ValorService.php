<?php

namespace App\Services\DadosGerenciais;

use App\Models\DadosGerenciais\CnpjProprio;
use App\Models\DadosGerenciais\Contratacao;
use App\Models\DadosGerenciais\Contrato;
use App\Models\DadosGerenciais\Fornecedor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Valor considerado (CONTEXTO §7.1 + decisão 12.2), materializado em dg_valores.
 *
 * Por contratação, na ordem:
 *   1. contratos/empenhos ligados → por fornecedor, soma dos que NÃO são empenho; só sem nenhum
 *      deles, soma dos empenhos (evita contar contrato + empenho da mesma compra)  → fonte contrato
 *   2. resultados (não cancelados) → soma por fornecedor                         → fonte resultado
 *   3. valorTotalHomologado, fornecedor desconhecido                               → fonte homologado
 *   4. só valor estimado → fonte estimado, FORA dos totais (aparece com alerta)
 * Contratos sem contratação ligada entram por conta própria, com a mesma regra do empenho
 * agrupando pela compra (numero_controle_compra) e fornecedor.
 *
 * Recalcula sempre um município/ano inteiro (apaga e regrava): simples e sem resíduo.
 */
class ValorService
{
    private ?array $unyflex = null;

    /** IDs de dg_fornecedores que são CNPJ próprio ativo (chave = id). */
    public function fornecedoresUnyflex(bool $recarregar = false): array
    {
        if ($this->unyflex === null || $recarregar) {
            $cnpjs = CnpjProprio::ativos();
            $this->unyflex = $cnpjs
                ? Fornecedor::whereIn('cnpj', $cnpjs)->pluck('id')->mapWithKeys(fn ($id) => [(int) $id => true])->all()
                : [];
        }

        return $this->unyflex;
    }

    /** @return int linhas gravadas */
    public function recalcularMunicipioAno(string $ibge, int $ano): int
    {
        $unyflex = $this->fornecedoresUnyflex(true);
        $agora = now();
        $total = 0;

        DB::transaction(function () use ($ibge, $ano, $unyflex, $agora, &$total) {
            DB::table('dg_valores')->where('codigo_ibge', $ibge)->where('ano', $ano)->delete();

            Contratacao::query()
                ->where('codigo_ibge', $ibge)->where('ano', $ano)
                ->select(['id', 'codigo_ibge', 'orgao_id', 'ano', 'categoria', 'valor_estimado', 'valor_homologado'])
                ->with([
                    'contratos:id,contratacao_id,fornecedor_id,tipo_pessoa,tipo_contrato_id,valor_global,valor_inicial',
                    'resultados' => fn ($q) => $q->where('cancelado', false)->select(['id', 'contratacao_id', 'fornecedor_id', 'tipo_pessoa', 'valor_total']),
                ])
                ->chunkById(200, function ($lote) use ($unyflex, $agora, &$total) {
                    $linhas = [];
                    foreach ($lote as $c) {
                        array_push($linhas, ...$this->linhasContratacao($c, $unyflex, $agora));
                    }
                    $total += $this->inserir($linhas);
                });

            $avulsos = Contrato::query()
                ->where('codigo_ibge', $ibge)->where('ano', $ano)->whereNull('contratacao_id')
                ->get(['id', 'numero_controle_compra', 'codigo_ibge', 'orgao_id', 'ano', 'fornecedor_id', 'tipo_pessoa', 'tipo_contrato_id', 'valor_global', 'valor_inicial', 'categoria']);
            $total += $this->inserir($this->linhasAvulsos($avulsos, $unyflex, $agora));
        });

        return $total;
    }

    private function linhasContratacao(Contratacao $c, array $unyflex, $agora): array
    {
        $base = [
            'origem_tipo' => 'contratacao', 'origem_id' => $c->id, 'codigo_ibge' => $c->codigo_ibge, 'orgao_id' => $c->orgao_id,
            'ano' => $c->ano, 'categoria' => $c->categoria, 'created_at' => $agora, 'updated_at' => $agora,
        ];

        // 1. Contratos/empenhos ligados
        if ($c->contratos->isNotEmpty()) {
            $linhas = [];
            foreach ($c->contratos->groupBy(fn ($k) => $this->chave($k->fornecedor_id, $k->tipo_pessoa)) as $grupo) {
                $valor = $this->somaSemDuplicarEmpenho($grupo);
                if ($valor > 0) {
                    $linhas[] = $this->linha($base, $grupo->first()->fornecedor_id, $grupo->first()->tipo_pessoa, $valor, 'contrato', $unyflex);
                }
            }
            if ($linhas) {
                return $linhas;
            }
        }

        // 2. Resultados
        if ($c->resultados->isNotEmpty()) {
            $linhas = [];
            foreach ($c->resultados->groupBy(fn ($r) => $this->chave($r->fornecedor_id, $r->tipo_pessoa)) as $grupo) {
                $valor = round((float) $grupo->sum(fn ($r) => (float) $r->valor_total), 2);
                if ($valor > 0) {
                    $linhas[] = $this->linha($base, $grupo->first()->fornecedor_id, $grupo->first()->tipo_pessoa, $valor, 'resultado', $unyflex);
                }
            }
            if ($linhas) {
                return $linhas;
            }
        }

        // 3. Homologado sem fornecedor  /  4. só estimado (fora dos totais)
        if ((float) $c->valor_homologado > 0) {
            return [$this->linha($base, null, null, (float) $c->valor_homologado, 'homologado', $unyflex)];
        }
        if ((float) $c->valor_estimado > 0) {
            return [$this->linha($base, null, null, (float) $c->valor_estimado, 'estimado', $unyflex)];
        }

        return [];
    }

    /** Contratos sem contratação na base: uma linha por contrato considerado. */
    private function linhasAvulsos(Collection $avulsos, array $unyflex, $agora): array
    {
        $linhas = [];
        $grupos = $avulsos->groupBy(fn ($k) => ($k->numero_controle_compra ?: 'contrato:'.$k->id).'|'.$this->chave($k->fornecedor_id, $k->tipo_pessoa));

        foreach ($grupos as $grupo) {
            $naoEmpenho = $grupo->reject(fn (Contrato $k) => $k->isEmpenho());
            foreach (($naoEmpenho->isNotEmpty() ? $naoEmpenho : $grupo) as $k) {
                $valor = (float) $k->valor();
                if ($valor <= 0) {
                    continue;
                }
                $base = [
                    'origem_tipo' => 'contrato', 'origem_id' => $k->id, 'codigo_ibge' => $k->codigo_ibge, 'orgao_id' => $k->orgao_id,
                    'ano' => $k->ano, 'categoria' => $k->categoria, 'created_at' => $agora, 'updated_at' => $agora,
                ];
                $linhas[] = $this->linha($base, $k->fornecedor_id, $k->tipo_pessoa, $valor, 'contrato', $unyflex);
            }
        }

        return $linhas;
    }

    /** Decisão 12.2: soma os que não são empenho; sem nenhum, soma os empenhos. */
    private function somaSemDuplicarEmpenho(Collection $contratos): float
    {
        $naoEmpenho = $contratos->reject(fn (Contrato $k) => $k->isEmpenho());
        $usar = $naoEmpenho->isNotEmpty() ? $naoEmpenho : $contratos;

        return round((float) $usar->sum(fn (Contrato $k) => (float) $k->valor()), 2);
    }

    private function chave($fornecedorId, $tipoPessoa): string
    {
        return $fornecedorId ? 'PJ:'.$fornecedorId : 'X:'.($tipoPessoa ?: '?');
    }

    private function linha(array $base, $fornecedorId, $tipoPessoa, float $valor, string $fonte, array $unyflex): array
    {
        return $base + [
            'fornecedor_id' => $fornecedorId,
            'tipo_pessoa' => $tipoPessoa,
            'valor' => round($valor, 2),
            'fonte_valor' => $fonte,
            'is_unyflex' => $fornecedorId && isset($unyflex[(int) $fornecedorId]) ? 1 : 0,
        ];
    }

    private function inserir(array $linhas): int
    {
        foreach (array_chunk($linhas, 500) as $parte) {
            DB::table('dg_valores')->insert($parte);
        }

        return count($linhas);
    }
}
