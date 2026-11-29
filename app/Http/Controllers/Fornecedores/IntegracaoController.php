<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Execucao;
use App\Services\Fornecedores\ClaudeService;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\N8nService;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Integrações (só admin): status sem exibir segredo + teste de conexão. */
class IntegracaoController extends Controller
{
    public function index(N8nService $n8n, ClaudeService $claude)
    {
        $ultimas = [];
        if (Instalacao::fase1()) {
            foreach (['busca-pncp', 'enriquecimento-cnpj', 'atas-pncp'] as $wf) {
                $ultimas[$wf] = Execucao::where('workflow', $wf)->latest('id')->first();
            }
            $ultimaIa = Execucao::where('tipo', 'ia')->latest('id')->first();
        }

        return view('fornecedores.integracoes', [
            'n8n' => [
                'segredo' => $n8n->segredo() !== '',
                'callback' => $n8n->callbackBase(),
                'webhooks' => [
                    'busca-pncp' => (bool) config('fornecedores.n8n.webhook_busca_pncp'),
                    'enriquecimento-cnpj' => (bool) config('fornecedores.cnpj.webhook'),
                    'atas-pncp' => (bool) config('fornecedores.atas.webhook'),
                ],
            ],
            'ultimas' => $ultimas,
            'claude' => [
                'configurado' => $claude->configurado(),
                'modelo' => $claude->modelo(),
                'effort' => (string) config('fornecedores.anthropic.effort'),
                'fallbacks' => (bool) config('fornecedores.anthropic.fallbacks') && in_array($claude->modelo(), ClaudeService::MODELOS_COM_FALLBACK, true),
                'preco' => [(float) config('fornecedores.anthropic.preco_entrada_milhao'), (float) config('fornecedores.anthropic.preco_saida_milhao')],
                'ultima' => $ultimaIa ?? null,
            ],
            'fase3' => Instalacao::fase3(),
        ]);
    }

    /** POST /integracoes/testar/{claude|pncp} */
    public function testar(string $alvo, ClaudeService $claude)
    {
        if ($alvo === 'claude') {
            if (! Instalacao::fase1()) {
                return back()->with('error', 'Rode os SQL da Fase 1: o teste grava uma linha em Execuções.');
            }
            $r = $claude->testarConexao();

            return back()->with($r['ok'] ? 'success' : 'error', 'Claude Platform: '.$r['mensagem']);
        }

        // PNCP: consulta pública mínima (1 registro), sem segredo.
        try {
            $resp = Http::timeout(20)->acceptJson()->get('https://pncp.gov.br/api/consulta/v1/contratacoes/publicacao', [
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
