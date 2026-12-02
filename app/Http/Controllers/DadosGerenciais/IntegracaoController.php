<?php

namespace App\Http\Controllers\DadosGerenciais;

use App\Http\Controllers\Controller;
use App\Models\DadosGerenciais\Execucao;
use App\Services\DadosGerenciais\ColetaService;
use App\Services\DadosGerenciais\Instalacao;
use App\Services\DadosGerenciais\N8nService;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Integrações (só admin): status sem exibir segredo + teste de conexão do n8n e do PNCP. */
class IntegracaoController extends Controller
{
    public function index(N8nService $n8n)
    {
        return view('dados.integracoes', [
            'n8n' => [
                'segredo' => $n8n->segredo() !== '',
                'webhook' => $n8n->webhookColeta() !== '',
                'callback' => $n8n->callbackBase(),
            ],
            'ultima' => Instalacao::fase0() ? Execucao::where('workflow', ColetaService::WORKFLOW)->latest('id')->first() : null,
            'claude' => [
                'configurado' => (string) config('dados_gerenciais.anthropic.api_key') !== '',
                'modelo' => (string) config('dados_gerenciais.anthropic.model'),
            ],
            'faltando' => Instalacao::faltando(),
        ]);
    }

    /** POST /integracoes/testar/{n8n|pncp} */
    public function testar(string $alvo, N8nService $n8n)
    {
        if ($alvo === 'n8n') {
            $r = $n8n->testarConexao();

            return back()->with($r['ok'] ? 'success' : 'error', 'n8n: '.$r['mensagem']);
        }

        // PNCP: consulta pública mínima (contratações dos últimos 2 dias, pregão eletrônico).
        try {
            $resp = Http::timeout(20)->acceptJson()->get(config('dados_gerenciais.pncp.url_consulta').'/contratacoes/publicacao', [
                'dataInicial' => now()->subDays(2)->format('Ymd'), 'dataFinal' => now()->format('Ymd'),
                'codigoModalidadeContratacao' => 6, 'pagina' => 1, 'tamanhoPagina' => 10,
            ]);
            $ok = $resp->successful() || $resp->status() === 204;

            return back()->with($ok ? 'success' : 'error', $ok ? 'PNCP: API de consulta respondendo (HTTP '.$resp->status().').' : 'PNCP respondeu HTTP '.$resp->status().'.');
        } catch (Throwable $e) {
            return back()->with('error', 'PNCP: '.mb_substr($e->getMessage(), 0, 200));
        }
    }
}
