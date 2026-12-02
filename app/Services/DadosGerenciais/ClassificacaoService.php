<?php

namespace App\Services\DadosGerenciais;

use App\Models\DadosGerenciais\Contratacao;
use App\Models\DadosGerenciais\Contrato;
use App\Models\DadosGerenciais\RegraClassificacao;
use App\Models\DadosGerenciais\Usuario;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Classificação de categoria (CONTEXTO §7.2), nesta ordem:
 *   1. amparo legal (código em dg_regras_classificacao tipo=amparo)           confiança 0,95
 *   2. regras de palavras (inclui soma peso; exclui subtrai e remove o trecho) confiança 0,5 + 0,1 × pontos (máx. 0,9)
 *   3. fornecedor com CNPJ próprio → capacitação                               confiança 0,80
 *   4. nada casou → outros (origem "padrao")
 * Manual sempre vence: categoria_origem = manual nunca é sobrescrita.
 * Contrato ligado a uma contratação herda a categoria dela (origem "contratacao").
 */
class ClassificacaoService
{
    private ?array $regras = null;

    public function __construct(private ValorService $valores, private ResumoService $resumos) {}

    /** Regras ativas agrupadas por tipo. */
    public function regras(bool $recarregar = false): array
    {
        if ($this->regras === null || $recarregar) {
            $this->regras = ['amparo' => [], 'inclui' => [], 'exclui' => []];
            foreach (RegraClassificacao::where('ativo', true)->orderByDesc('peso')->get() as $r) {
                if ($r->tipo === 'amparo') {
                    $this->regras['amparo'][trim((string) $r->termo)] = $r;
                } else {
                    $this->regras[$r->tipo][] = $r;
                }
            }
        }

        return $this->regras;
    }

    /**
     * @return array{0:string,1:string,2:?float,3:?string} [categoria, origem, confiança, motivo]
     */
    public function avaliar(?string $objeto, ?string $itens, ?int $amparo, bool $temProprio): array
    {
        $regras = $this->regras();

        if ($amparo !== null && isset($regras['amparo'][(string) $amparo])) {
            $r = $regras['amparo'][(string) $amparo];

            return [$r->categoria, 'amparo', 0.95, 'Amparo legal código '.$amparo];
        }

        $textos = ['objeto' => Texto::normalizar($objeto), 'item' => Texto::normalizar($itens)];
        $pontos = ['capacitacao' => 0, 'consultoria' => 0, 'outros' => 0];
        $motivos = ['capacitacao' => [], 'consultoria' => [], 'outros' => []];

        foreach ($regras['exclui'] as $r) {
            $casou = false;
            foreach ($this->campos($r->campo) as $campo) {
                if ($textos[$campo] !== '' && Texto::ocorrencias($textos[$campo], $r->termo) > 0) {
                    $casou = true;
                    $textos[$campo] = Texto::remover($textos[$campo], $r->termo);
                }
            }
            if ($casou && isset($pontos[$r->categoria])) {
                $pontos[$r->categoria] -= (int) $r->peso;
                $motivos[$r->categoria][] = '−'.$r->termo;
            }
        }

        foreach ($regras['inclui'] as $r) {
            foreach ($this->campos($r->campo) as $campo) {
                if ($textos[$campo] !== '' && Texto::ocorrencias($textos[$campo], $r->termo) > 0 && isset($pontos[$r->categoria])) {
                    $pontos[$r->categoria] += (int) $r->peso;
                    $motivos[$r->categoria][] = '+'.$r->termo;
                    break;
                }
            }
        }

        // Maior soma positiva; empate favorece capacitação (ordem do array).
        $melhor = null;
        foreach ($pontos as $cat => $p) {
            if ($p > 0 && ($melhor === null || $p > $pontos[$melhor])) {
                $melhor = $cat;
            }
        }
        if ($melhor !== null) {
            return [
                $melhor, 'regra', min(0.9, 0.5 + 0.1 * $pontos[$melhor]),
                mb_substr('Regras: '.implode(', ', $motivos[$melhor]), 0, 255),
            ];
        }

        if ($temProprio) {
            return ['capacitacao', 'proprio', 0.80, 'Fornecedor é CNPJ próprio'];
        }

        return ['outros', 'padrao', null, null];
    }

    /** Classifica as contratações e os contratos avulsos de um município/ano (sem tocar nos manuais). */
    public function classificarMunicipioAno(string $ibge, int $ano): array
    {
        $this->regras(true);
        $unyflex = $this->valores->fornecedoresUnyflex(true);
        $mudou = ['contratacoes' => 0, 'contratos' => 0];

        Contratacao::query()
            ->where('codigo_ibge', $ibge)->where('ano', $ano)->where('categoria_origem', '<>', 'manual')
            ->with(['itens:id,contratacao_id,descricao', 'resultados:id,contratacao_id,fornecedor_id', 'contratos:id,contratacao_id,fornecedor_id'])
            ->chunkById(200, function ($lote) use ($unyflex, &$mudou) {
                foreach ($lote as $c) {
                    $temProprio = $c->resultados->contains(fn ($r) => $r->fornecedor_id && isset($unyflex[(int) $r->fornecedor_id]))
                        || $c->contratos->contains(fn ($k) => $k->fornecedor_id && isset($unyflex[(int) $k->fornecedor_id]));
                    [$cat, $origem, $conf, $motivo] = $this->avaliar(
                        trim($c->objeto.' '.$c->informacao_complementar),
                        $c->itens->pluck('descricao')->implode(' | '),
                        $c->amparo_legal_codigo !== null ? (int) $c->amparo_legal_codigo : null,
                        $temProprio
                    );
                    $c->forceFill(['categoria' => $cat, 'categoria_origem' => $origem, 'categoria_confianca' => $conf, 'categoria_motivo' => $motivo]);
                    if ($c->isDirty()) {
                        $c->save();
                        $mudou['contratacoes']++;
                    }
                }
            });

        // Contratos ligados herdam a categoria da contratação.
        DB::update("
            UPDATE dg_contratos k JOIN dg_contratacoes c ON c.id = k.contratacao_id
               SET k.categoria = c.categoria, k.categoria_origem = 'contratacao',
                   k.categoria_confianca = c.categoria_confianca, k.categoria_motivo = 'Herdada da contratação'
             WHERE c.codigo_ibge = ? AND c.ano = ?
               AND (k.categoria <> c.categoria OR k.categoria_origem <> 'contratacao')
        ", [$ibge, $ano]);

        Contrato::query()
            ->where('codigo_ibge', $ibge)->where('ano', $ano)->whereNull('contratacao_id')->where('categoria_origem', '<>', 'manual')
            ->chunkById(300, function ($lote) use ($unyflex, &$mudou) {
                foreach ($lote as $k) {
                    [$cat, $origem, $conf, $motivo] = $this->avaliar(
                        $k->objeto, null, null, $k->fornecedor_id && isset($unyflex[(int) $k->fornecedor_id])
                    );
                    $k->forceFill(['categoria' => $cat, 'categoria_origem' => $origem, 'categoria_confianca' => $conf, 'categoria_motivo' => $motivo]);
                    if ($k->isDirty()) {
                        $k->save();
                        $mudou['contratos']++;
                    }
                }
            });

        return $mudou;
    }

    /** Classifica + recalcula valores + resumo de um município/ano. */
    public function processarMunicipioAno(string $ibge, int $ano): array
    {
        $mudou = $this->classificarMunicipioAno($ibge, $ano);
        $mudou['valores'] = $this->valores->recalcularMunicipioAno($ibge, $ano);
        $this->resumos->recalcular($ibge, $ano);

        return $mudou;
    }

    /** Reaplica as regras em todos os municípios com dados no ano (tela Configurações). */
    public function reaplicarAno(int $ano): array
    {
        $municipios = DB::table('dg_contratacoes')->where('ano', $ano)->distinct()->pluck('codigo_ibge')
            ->merge(DB::table('dg_contratos')->where('ano', $ano)->distinct()->pluck('codigo_ibge'))
            ->unique()->values();

        $total = ['contratacoes' => 0, 'contratos' => 0, 'municipios' => 0];
        foreach ($municipios as $ibge) {
            $r = $this->processarMunicipioAno((string) $ibge, $ano);
            $total['contratacoes'] += $r['contratacoes'];
            $total['contratos'] += $r['contratos'];
            $total['municipios']++;
        }

        return $total;
    }

    /**
     * Reclassificação manual de uma contratação ("automatica" devolve para as regras).
     * Recalcula valores e resumo do município/ano.
     */
    public function reclassificarContratacao(Contratacao $c, string $categoria, Usuario $usuario): void
    {
        $this->validarCategoria($categoria);

        if ($categoria === 'automatica') {
            $c->forceFill(['categoria_origem' => 'padrao', 'revisado_por' => $usuario->id, 'revisado_em' => now()])->save();
        } else {
            $c->forceFill([
                'categoria' => $categoria, 'categoria_origem' => 'manual', 'categoria_confianca' => 1,
                'categoria_motivo' => 'Classificação manual', 'revisado_por' => $usuario->id, 'revisado_em' => now(),
            ])->save();
        }

        $this->processarMunicipioAno($c->codigo_ibge, (int) $c->ano);
    }

    /** Reclassificação manual de contrato SEM contratação ligada. */
    public function reclassificarContrato(Contrato $k, string $categoria, Usuario $usuario): void
    {
        if ($k->contratacao_id) {
            throw new InvalidArgumentException('Este contrato segue a categoria da contratação ligada: reclassifique a contratação.');
        }
        $this->validarCategoria($categoria);

        if ($categoria === 'automatica') {
            $k->forceFill(['categoria_origem' => 'padrao', 'revisado_por' => $usuario->id, 'revisado_em' => now()])->save();
        } else {
            $k->forceFill([
                'categoria' => $categoria, 'categoria_origem' => 'manual', 'categoria_confianca' => 1,
                'categoria_motivo' => 'Classificação manual', 'revisado_por' => $usuario->id, 'revisado_em' => now(),
            ])->save();
        }

        $this->processarMunicipioAno($k->codigo_ibge, (int) $k->ano);
    }

    private function validarCategoria(string $categoria): void
    {
        if ($categoria !== 'automatica' && ! array_key_exists($categoria, (array) config('dados_gerenciais.categorias'))) {
            throw new InvalidArgumentException('Categoria inválida.');
        }
    }

    private function campos(string $campo): array
    {
        return match ($campo) {
            'objeto' => ['objeto'],
            'item' => ['item'],
            default => ['objeto', 'item'],
        };
    }
}
