<?php

namespace App\Http\Controllers\Fornecedores\Api;

use App\Http\Controllers\Controller;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\N8nService;
use App\Services\Fornecedores\RecorrenteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Rodada diária das buscas recorrentes (workflow n8n buscas-recorrentes, X-Webhook-Secret). */
class CallbackRecorrenteController extends Controller
{
    public function __construct(private N8nService $n8n, private RecorrenteService $service) {}

    /** POST /api/n8n/fornecedores/recorrentes/rodar */
    public function rodar(Request $request): JsonResponse
    {
        if ($falha = $this->n8n->validarCallback($request)) {
            [$status, $msg] = $falha;

            return response()->json(['ok' => false, 'erro' => $msg], $status);
        }
        if (! Instalacao::fase3b()) {
            return response()->json(['ok' => false, 'erro' => 'Fase 3B não instalada (database/fornecedores/006_fase3b.sql).'], 503);
        }

        try {
            $r = $this->service->rodar();
        } catch (Throwable $e) {
            Log::error('[fornecedores] rodada recorrente falhou: '.$e->getMessage(), ['exception' => $e]);

            return response()->json(['ok' => false, 'erro' => 'Falha ao criar as buscas da rodada.'], 500);
        }

        return response()->json(['ok' => true] + $r);
    }
}
