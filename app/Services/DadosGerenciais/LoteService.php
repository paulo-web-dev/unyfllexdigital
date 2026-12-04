<?php

namespace App\Services\DadosGerenciais;

use App\Models\DadosGerenciais\Coleta;
use App\Models\DadosGerenciais\ColetaLote;
use App\Models\DadosGerenciais\Municipio;
use App\Models\DadosGerenciais\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Criação dos lotes de coleta (Fase 1.1): prévia (quem entra e quem é pulado) e criação.
 *
 * Município: seleciona por UF, mesorregião, microrregião e filtro (todos, só clientes, só não
 * coletados no ano). Pula quem tem coleta ativa no ano (sempre: "forçar" nunca duplica coleta ativa)
 * e quem já tem coleta concluída no mesmo modo (a completa concluída também cobre a rápida).
 * Mercado: uma coleta por mês da UF no ano (até o mês corrente), com a mesma regra de pular.
 * Criar exige espaço em disco acima do mínimo (DiscoService::exigir).
 */
class LoteService
{
    public function __construct(private ColetaService $coletas, private FilaService $fila, private DiscoService $disco) {}

    // ── Municípios ──────────────────────────────────────────────────────────

    /** Municípios que o filtro seleciona (antes da regra de pular). */
    public function selecionar(array $f, int $ano): Collection
    {
        $q = Municipio::query();
        if (! empty($f['uf'])) {
            $q->where('uf', $f['uf']);
        }
        if (! empty($f['mesorregiao_id'])) {
            $q->where('mesorregiao_id', (int) $f['mesorregiao_id']);
        }
        if (! empty($f['microrregiao_id'])) {
            $q->where('microrregiao_id', (int) $f['microrregiao_id']);
        }
        $filtro = $f['filtro'] ?? 'todos';
        if ($filtro === 'clientes') {
            $q->where('cliente', true);
        } elseif ($filtro === 'nao_coletados') {
            $q->whereNotIn('codigo_ibge', Coleta::where('ano', $ano)->where('status', Coleta::CONCLUIDA)
                ->whereIn('modo', ['completa', 'rapida'])->whereNotNull('codigo_ibge')->select('codigo_ibge'));
        }

        return $q->orderBy('uf')->orderBy('nome')->get();
    }

    /**
     * @return array{entram: Collection, pulados: Collection} pulados: [municipio, motivo, coleta_id]
     */
    public function previa(array $f, int $ano, string $modo, bool $forcar): array
    {
        $this->coletas->validarAno($ano);
        $municipios = $this->selecionar($f, $ano);
        $ibges = $municipios->pluck('codigo_ibge');

        $ativas = Coleta::whereIn('codigo_ibge', $ibges)->where('ano', $ano)->whereIn('status', Coleta::ATIVOS)
            ->orderByDesc('id')->get(['id', 'codigo_ibge'])->unique('codigo_ibge')->keyBy('codigo_ibge');
        $concluidas = Coleta::whereIn('codigo_ibge', $ibges)->where('ano', $ano)->where('status', Coleta::CONCLUIDA)
            ->whereIn('modo', $modo === 'rapida' ? ['completa', 'rapida'] : ['completa'])
            ->orderByDesc('id')->get(['id', 'codigo_ibge', 'modo'])->unique('codigo_ibge')->keyBy('codigo_ibge');

        $entram = collect();
        $pulados = collect();
        foreach ($municipios as $m) {
            if ($a = $ativas->get($m->codigo_ibge)) {
                $pulados->push(['municipio' => $m, 'motivo' => 'coleta em andamento ou na fila', 'coleta_id' => $a->id]);
            } elseif (! $forcar && ($c = $concluidas->get($m->codigo_ibge))) {
                $pulados->push(['municipio' => $m, 'motivo' => 'já tem coleta '.(Coleta::MODOS[$c->modo] ?? $c->modo).' concluída em '.$ano, 'coleta_id' => $c->id]);
            } else {
                $entram->push($m);
            }
        }

        return ['entram' => $entram, 'pulados' => $pulados];
    }

    public function criarMunicipios(array $f, int $ano, string $modo, bool $forcar, Usuario $usuario): ColetaLote
    {
        if (! array_key_exists($modo, Coleta::MODOS)) {
            throw new InvalidArgumentException('Modo inválido.');
        }
        $this->disco->exigir('criar o lote');
        $p = $this->previa($f, $ano, $modo, $forcar);
        if ($p['entram']->isEmpty()) {
            throw new InvalidArgumentException($p['pulados']->isEmpty()
                ? 'Nenhum município corresponde aos filtros.'
                : 'Nenhuma coleta criada: os '.$p['pulados']->count().' município(s) selecionados já têm coleta ativa ou concluída em '.$ano.'.');
        }

        $lote = DB::transaction(function () use ($f, $ano, $modo, $forcar, $usuario, $p) {
            $lote = ColetaLote::create([
                'usuario_id' => $usuario->id, 'tipo' => 'municipio', 'ano' => $ano, 'modo' => $modo, 'uf' => $f['uf'] ?? null,
                'descricao' => $this->descricao($f, $ano, $modo), 'filtro' => $this->filtroLimpo($f), 'forcar' => $forcar,
                'status' => ColetaLote::ATIVO, 'total' => $p['entram']->count(), 'pulados' => $p['pulados']->count(),
            ]);
            $pos = 0;
            foreach ($p['entram'] as $m) {
                Coleta::create([
                    'usuario_id' => $usuario->id, 'codigo_ibge' => $m->codigo_ibge, 'uf' => $m->uf, 'ano' => $ano, 'modo' => $modo,
                    'status' => Coleta::NA_FILA, 'etapa' => 'contratacoes', 'lote_id' => $lote->id, 'posicao_fila' => ++$pos,
                ]);
            }

            return $lote;
        });

        $this->fila->preencher();

        return $lote;
    }

    // ── Mercado ─────────────────────────────────────────────────────────────

    /** @return array{entram: array<int,int>, pulados: array<int,array{mes:int,motivo:string,coleta_id:int}>} */
    public function previaMercado(string $uf, int $ano, bool $forcar): array
    {
        $this->coletas->validarAno($ano);
        if (! in_array($uf, (array) config('dados_gerenciais.ufs', ['PR', 'SC']), true)) {
            throw new InvalidArgumentException('UF não atendida: '.$uf.'.');
        }
        $meses = array_map(fn ($j) => (int) substr($j['inicio'], 4, 2), $this->coletas->mesesContratacoes($ano));
        $existentes = Coleta::where('modo', 'mercado')->where('uf', $uf)->where('ano', $ano)
            ->whereIn('status', array_merge(Coleta::ATIVOS, [Coleta::CONCLUIDA]))->orderByDesc('id')->get(['id', 'mes', 'status']);

        $entram = [];
        $pulados = [];
        foreach ($meses as $mes) {
            $doMes = $existentes->where('mes', $mes);
            if ($a = $doMes->first(fn ($c) => in_array($c->status, Coleta::ATIVOS, true))) {
                $pulados[] = ['mes' => $mes, 'motivo' => 'coleta em andamento ou na fila', 'coleta_id' => $a->id];
            } elseif (! $forcar && ($c = $doMes->firstWhere('status', Coleta::CONCLUIDA))) {
                $pulados[] = ['mes' => $mes, 'motivo' => 'já coletado', 'coleta_id' => $c->id];
            } else {
                $entram[] = $mes;
            }
        }

        return ['entram' => $entram, 'pulados' => $pulados];
    }

    public function criarMercado(string $uf, int $ano, bool $forcar, Usuario $usuario): ColetaLote
    {
        $this->disco->exigir('criar o lote');
        $p = $this->previaMercado($uf, $ano, $forcar);
        if (! $p['entram']) {
            throw new InvalidArgumentException('Nenhuma coleta criada: todos os meses de '.$uf.' em '.$ano.' já estão coletados ou na fila.');
        }

        $lote = DB::transaction(function () use ($uf, $ano, $forcar, $usuario, $p) {
            $lote = ColetaLote::create([
                'usuario_id' => $usuario->id, 'tipo' => 'mercado', 'ano' => $ano, 'modo' => 'mercado', 'uf' => $uf,
                'descricao' => 'Mercado '.$uf.' '.$ano.' · dispensa e inexigibilidade · '.count($p['entram']).' '.(count($p['entram']) === 1 ? 'mês' : 'meses'),
                'filtro' => ['uf' => $uf, 'forcar' => $forcar], 'forcar' => $forcar,
                'status' => ColetaLote::ATIVO, 'total' => count($p['entram']), 'pulados' => count($p['pulados']),
            ]);
            $pos = 0;
            foreach ($p['entram'] as $mes) {
                Coleta::create([
                    'usuario_id' => $usuario->id, 'codigo_ibge' => null, 'uf' => $uf, 'ano' => $ano, 'mes' => $mes, 'modo' => 'mercado',
                    'status' => Coleta::NA_FILA, 'etapa' => 'contratacoes', 'lote_id' => $lote->id, 'posicao_fila' => ++$pos,
                ]);
            }

            return $lote;
        });

        $this->fila->preencher();

        return $lote;
    }

    // ── Apoio ───────────────────────────────────────────────────────────────

    /** Regiões do IBGE disponíveis para os filtros: [uf => [id => nome]]. */
    public function regioes(string $nivel): array
    {
        $id = $nivel === 'micro' ? 'microrregiao_id' : 'mesorregiao_id';
        $nome = $nivel === 'micro' ? 'microrregiao' : 'mesorregiao';
        $r = [];
        $linhas = DB::table('dg_municipios')->whereNotNull($id)
            ->groupBy('uf', $id, $nome)->selectRaw("uf, {$id} as id, {$nome} as nome, COUNT(*) as n")
            ->orderBy('uf')->orderBy($nome)->get();
        foreach ($linhas as $l) {
            $r[$l->uf][(int) $l->id] = $l->nome.' ('.$l->n.')';
        }

        return $r;
    }

    private function descricao(array $f, int $ano, string $modo): string
    {
        $partes = [! empty($f['uf']) ? $f['uf'] : 'PR e SC'];
        if (! empty($f['mesorregiao_id'])) {
            $partes[] = 'meso '.(Municipio::where('mesorregiao_id', (int) $f['mesorregiao_id'])->value('mesorregiao') ?? $f['mesorregiao_id']);
        }
        if (! empty($f['microrregiao_id'])) {
            $partes[] = 'micro '.(Municipio::where('microrregiao_id', (int) $f['microrregiao_id'])->value('microrregiao') ?? $f['microrregiao_id']);
        }
        $partes[] = mb_strtolower(ColetaLote::FILTROS[$f['filtro'] ?? 'todos'] ?? 'todos');
        $partes[] = $ano;
        $partes[] = mb_strtolower(Coleta::MODOS[$modo] ?? $modo);

        return mb_substr(implode(' · ', $partes), 0, 255);
    }

    private function filtroLimpo(array $f): array
    {
        return array_filter([
            'uf' => $f['uf'] ?? null,
            'mesorregiao_id' => ! empty($f['mesorregiao_id']) ? (int) $f['mesorregiao_id'] : null,
            'microrregiao_id' => ! empty($f['microrregiao_id']) ? (int) $f['microrregiao_id'] : null,
            'filtro' => $f['filtro'] ?? 'todos',
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** Nome do mês para a tela: "mar/2025". */
    public static function mes(int $mes, int $ano): string
    {
        return (Coleta::MESES[$mes] ?? $mes).'/'.$ano;
    }
}
