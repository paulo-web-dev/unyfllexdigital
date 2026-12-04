<?php

namespace App\Http\Controllers\DadosGerenciais;

use App\Http\Controllers\Controller;
use App\Models\DadosGerenciais\Coleta;
use App\Models\DadosGerenciais\ColetaLote;
use App\Models\DadosGerenciais\Execucao;
use App\Models\DadosGerenciais\Usuario;
use App\Services\DadosGerenciais\DiscoService;
use App\Services\DadosGerenciais\FilaService;
use App\Services\DadosGerenciais\Instalacao;
use App\Services\DadosGerenciais\LoteService;
use App\Services\DadosGerenciais\Tempo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Coletas em lote (Fase 1.1): prévia → criação, tela do lote e ações (pausar, retomar, cancelar,
 * reenviar as com erro) e "Voltar para N" da concorrência. Admin e gestor.
 */
class LoteController extends Controller
{
    public function __construct(private LoteService $lotes, private FilaService $fila) {}

    /** GET /coletas/lotes/novo — prévia: quem entra e quem é pulado, com o botão de criar. */
    public function previa(Request $request)
    {
        if (! Instalacao::fase11()) {
            return redirect()->route('dg.coletas.index')->with('error', 'Rode database/dados-gerenciais/003_fase1_1.sql para usar a coleta em lote.');
        }
        $d = $this->dados($request);

        try {
            $previa = $d['tipo'] === 'mercado'
                ? $this->lotes->previaMercado($d['uf'], $d['ano'], $d['forcar'])
                : $this->lotes->previa($d, $d['ano'], $d['modo'], $d['forcar']);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('dg.coletas.index')->with('error', $e->getMessage());
        }

        return view('dados.coletas.lotes.previa', [
            'd' => $d,
            'previa' => $previa,
            'limite' => $this->fila->limite(),
            'disco' => app(DiscoService::class)->situacao(),
            'segundosPorParte' => (int) config('dados_gerenciais.mercado.segundos_por_parte', 9000),
        ]);
    }

    /** POST /coletas/lotes */
    public function store(Request $request)
    {
        abort_unless(Instalacao::fase11(), 404);
        $d = $this->dados($request);

        try {
            $lote = $d['tipo'] === 'mercado'
                ? $this->lotes->criarMercado($d['uf'], $d['ano'], $d['forcar'], Usuario::atual())
                : $this->lotes->criarMunicipios($d, $d['ano'], $d['modo'], $d['forcar'], Usuario::atual());
        } catch (InvalidArgumentException $e) {
            return redirect()->route('dg.coletas.index')->with('error', $e->getMessage());
        }

        return redirect()->route('dg.coletas.lotes.show', $lote)
            ->with('success', "Lote criado: {$lote->total} coleta(s) na fila".($lote->pulados ? " ({$lote->pulados} pulada(s))" : '').'. Rodando até '.$this->fila->limite().' ao mesmo tempo.');
    }

    public function show(Request $request, ColetaLote $lote)
    {
        $status = $request->query('status');

        return view('dados.coletas.lotes.show', [
            'lote' => $lote->load('usuario:id,nome'),
            'painel' => $this->fila->painel($lote),
            'estado' => $this->fila->estado(),
            'limiteConfigurado' => $this->fila->limiteConfigurado(),
            'ultimaVolta' => $this->fila->ultimaVolta(),
            'semVolta' => $this->fila->semVolta(),
            'status' => $status,
            'coletas' => Coleta::where('lote_id', $lote->id)
                ->with('municipio:codigo_ibge,nome,uf')
                ->when(array_key_exists((string) $status, Coleta::STATUS), fn ($q) => $q->where('status', $status))
                ->orderByRaw("FIELD(status, 'em_andamento', 'pendente', 'erro', 'falhou', 'na_fila') DESC")
                ->orderBy('posicao_fila')
                ->paginate(50)->withQueryString(),
            'execucoes' => Execucao::where('referencia_tipo', 'lote')->where('referencia_id', $lote->id)->latest('id')->limit(10)->get(),
        ]);
    }

    public function pausar(ColetaLote $lote)
    {
        $this->fila->pausar($lote);

        return back()->with('success', 'Lote pausado: nenhuma coleta nova será disparada. As que estão rodando terminam normalmente.');
    }

    public function retomar(ColetaLote $lote)
    {
        try {
            $this->fila->retomar($lote);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Lote retomado.');
    }

    public function cancelar(ColetaLote $lote)
    {
        $n = $this->fila->cancelar($lote, Usuario::atual());

        return back()->with('success', "Lote cancelado ({$n} coleta(s) canceladas). As que estavam rodando param no próximo lote do n8n.");
    }

    public function reenviar(ColetaLote $lote)
    {
        if (in_array($lote->status, [ColetaLote::CANCELADO], true)) {
            return back()->with('error', 'Lote cancelado: crie um novo lote.');
        }
        try {
            $n = $this->fila->reenviarComErro($lote);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with($n ? 'success' : 'warning', $n ? "{$n} coleta(s) voltaram para a fila (continuam de onde pararam)." : 'Nenhuma coleta com erro ou que falhou neste lote.');
    }

    /** POST /coletas/fila/restaurar — botão "Voltar para N". */
    public function restaurarConcorrencia(Request $request)
    {
        $lote = $request->integer('lote') ?: null;
        $ok = $this->fila->restaurar('botão, por '.Usuario::atual()->nome, $lote);

        return back()->with($ok ? 'success' : 'warning', $ok ? 'Concorrência de volta para '.$this->fila->limiteConfigurado().'.' : 'A concorrência não estava reduzida.');
    }

    private function dados(Request $request): array
    {
        $ufs = (array) config('dados_gerenciais.ufs', ['PR', 'SC']);
        $v = $request->validate([
            'tipo' => ['required', Rule::in(['municipio', 'mercado'])],
            'ano' => ['required', 'integer', 'min:'.config('dados_gerenciais.ano_minimo'), 'max:'.Tempo::anoAtual()],
            'modo' => ['nullable', Rule::in(array_keys(Coleta::MODOS))],
            'uf' => ['nullable', Rule::in($ufs), Rule::requiredIf(fn () => $request->input('tipo') === 'mercado')],
            'mesorregiao_id' => ['nullable', 'integer'],
            'microrregiao_id' => ['nullable', 'integer'],
            'filtro' => ['nullable', Rule::in(array_keys(ColetaLote::FILTROS))],
            'forcar' => ['nullable', 'boolean'],
        ], ['uf.required' => 'Escolha a UF da coleta de mercado.']);

        return [
            'tipo' => $v['tipo'],
            'ano' => (int) $v['ano'],
            'modo' => $v['modo'] ?? 'completa',
            'uf' => $v['uf'] ?? null,
            'mesorregiao_id' => $v['mesorregiao_id'] ?? null,
            'microrregiao_id' => $v['microrregiao_id'] ?? null,
            'filtro' => $v['filtro'] ?? 'todos',
            'forcar' => (bool) ($v['forcar'] ?? false),
        ];
    }
}
