<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Contratacao;
use App\Models\Fornecedores\Documento;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\AtaService;
use App\Services\Fornecedores\ClaudeService;
use App\Services\Fornecedores\ConsultaService;
use App\Services\Fornecedores\Instalacao;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/** Atas com IA (Fase 3) — admin e gestor. Regra de negócio em AtaService. */
class AtaController extends Controller
{
    public const MAX_FILTRADAS = 200;

    public function __construct(private AtaService $service) {}

    /** GET /atas — documentos processados, com a fila de revisão primeiro. */
    public function index(Request $request, ClaudeService $claude)
    {
        if (! Instalacao::fase3()) {
            return view('fornecedores.atas.index', ['instalado' => false]);
        }

        $revisao = $request->query('revisao', 'pendente');
        $status = $request->query('status');
        $documentos = Documento::query()
            ->with('contratacao:id,numero_controle_pncp,orgao_nome,municipio,uf,objeto')
            ->when(array_key_exists((string) $revisao, Documento::REVISAO_ROTULOS), fn ($q) => $q->where('revisao_status', $revisao))
            ->when(array_key_exists((string) $status, Documento::STATUS_ROTULOS), fn ($q) => $q->where('status_extracao', $status))
            ->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $porRevisao = Documento::query()->selectRaw('revisao_status, COUNT(*) as total')->groupBy('revisao_status')->pluck('total', 'revisao_status');
        $porStatus = Documento::query()->selectRaw('status_extracao, COUNT(*) as total')->groupBy('status_extracao')->pluck('total', 'status_extracao');

        return view('fornecedores.atas.index', [
            'instalado' => true,
            'documentos' => $documentos,
            'revisao' => $revisao,
            'porRevisao' => $porRevisao,
            'porStatus' => $porStatus,
            'naFila' => $this->service->contarPendentes(),
            'iaConfigurada' => $claude->configurado(),
            'webhook' => (bool) config('fornecedores.atas.webhook'),
            'fase3b' => Instalacao::fase3b(),
            'uso' => $this->service->limiteDiario(),
            'retorno' => $this->service->retornoMes(),
            'automatico' => $this->service->automaticoAtivo(),
            'automaticoLigado' => (bool) app(\App\Services\Fornecedores\ConfigService::class)->get('atas_automatico'),
        ]);
    }

    public function show(Documento $documento)
    {
        abort_unless(Instalacao::fase3(), 404);
        $documento->load(['contratacao', 'revisor:id,nome', 'execucaoIa', 'participacoes.empresa:id,cnpj,razao_social,nome_fantasia']);

        return view('fornecedores.atas.show', [
            'd' => $documento,
            'c' => $documento->contratacao,
            'extraido' => (array) ($documento->json_extraido ?? []),
            'revisavel' => $documento->status_extracao === Documento::EXTRAIDO
                && in_array($documento->revisao_status, [Documento::REVISAO_PENDENTE, Documento::REVISAO_NAO_REQUER], true),
            'original' => $documento->duplicado_de ? Documento::find($documento->duplicado_de) : null,
        ]);
    }

    /** O PDF baixado (guardado fora de public/). */
    public function arquivo(Documento $documento)
    {
        abort_unless(Instalacao::fase3() && $documento->caminho && Storage::disk('local')->exists($documento->caminho), 404);

        return Storage::disk('local')->response($documento->caminho, 'documento-'.$documento->id.'.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function aprovar(Documento $documento)
    {
        abort_unless(Instalacao::fase3(), 503, 'Rode database/fornecedores/005_fase3.sql.');
        try {
            $n = $this->service->aprovar($documento, Usuario::atual());
        } catch (InvalidArgumentException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return back()->with('success', "Extração aprovada: {$n} participação(ões) marcada(s) como revisada(s).");
    }

    public function rejeitar(Request $request, Documento $documento)
    {
        abort_unless(Instalacao::fase3(), 503, 'Rode database/fornecedores/005_fase3.sql.');
        $dados = $request->validate(['observacao' => ['nullable', 'string', 'max:300']]);
        try {
            $n = $this->service->rejeitar($documento, Usuario::atual(), $dados['observacao'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return back()->with('success', "Extração rejeitada: {$n} alteração(ões) desfeita(s).");
    }

    /** POST /contratacoes/{contratacao}/atas */
    public function solicitar(Contratacao $contratacao)
    {
        abort_unless(Instalacao::fase3(), 503, 'Rode database/fornecedores/005_fase3.sql.');
        [$n, $disparou, $msg] = $this->service->solicitar([$contratacao->id]);

        return back()->with($disparou ? 'success' : ($n ? 'warning' : 'error'), $msg);
    }

    /** POST /contratacoes/atas — mesmos filtros da lista, até 200 contratações (as mais recentes). */
    public function solicitarFiltradas(Request $request, ConsultaService $consulta)
    {
        abort_unless(Instalacao::fase3(), 503, 'Rode database/fornecedores/005_fase3.sql.');
        $ids = $consulta->filtroContratacoes($request)
            ->whereNotIn('atas_status', AtaService::FINAIS_CONTRATACAO)
            ->orderByDesc('data_publicacao')->orderByDesc('id')
            ->limit(self::MAX_FILTRADAS)->pluck('id')->all();
        [$n, $disparou, $msg] = $this->service->solicitar($ids);

        return back()->with($disparou ? 'success' : ($n ? 'warning' : 'error'), "{$n} contratação(ões) na fila de atas (já processadas ficam de fora; máximo ".self::MAX_FILTRADAS." por vez). {$msg}");
    }
}
