<?php

namespace App\Http\Controllers\Fornecedores\Api;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Contratacao;
use App\Models\Fornecedores\Documento;
use App\Models\Fornecedores\Execucao;
use App\Services\Fornecedores\AtaService;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\N8nService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Callbacks do workflow n8n atas-pncp (grupo api, limiter forn-n8n, X-Webhook-Secret).
 * O n8n só orquestra: pede a fila, lista anexos no PNCP e pede para processar cada documento.
 * Download, IA e gravação acontecem aqui.
 */
class CallbackAtasController extends Controller
{
    public function __construct(private N8nService $n8n, private AtaService $service) {}

    /** GET /api/n8n/fornecedores/atas/pendentes?limite=N */
    public function pendentes(Request $request): JsonResponse
    {
        if ($erro = $this->barrar($request)) {
            return $erro;
        }

        $limite = (int) ($request->query('limite') ?: config('fornecedores.atas.lote', 5));
        $r = $this->service->reservar($limite);

        return response()->json([
            'ok' => true,
            'execucao_id' => $r['execucao_id'],
            'total' => count($r['contratacoes']),
            'motivo' => $r['motivo'] ?? null, // ex.: limite diário atingido
            'contratacoes' => $r['contratacoes'],
            'callbacks' => [
                'arquivos' => $this->n8n->callbackUrl('atas/arquivos'),
                'documento' => $this->n8n->callbackUrl('atas/documento'),
                'final' => $this->n8n->callbackUrl('atas/final'),
            ],
        ]);
    }

    /** POST /api/n8n/fornecedores/atas/arquivos — lista de anexos de UMA contratação. */
    public function arquivos(Request $request): JsonResponse
    {
        if ($erro = $this->barrar($request)) {
            return $erro;
        }
        $v = Validator::make($request->all(), [
            'execucao_id' => ['nullable', 'integer'],
            'contratacao_id' => ['required', 'integer'],
            'ok' => ['required', 'boolean'],
            'status_http' => ['nullable', 'integer'],
            'erro' => ['nullable', 'string', 'max:2000'],
            'arquivos' => ['present', 'array', 'max:500'],
            'arquivos.*' => ['array'],
        ]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'erro' => 'Payload inválido.', 'detalhes' => $v->errors()], 422);
        }
        $c = Contratacao::find($request->integer('contratacao_id'));
        if (! $c) {
            return response()->json(['ok' => false, 'erro' => 'Contratação não encontrada.'], 404);
        }

        try {
            $r = $this->service->registrarArquivos($c, $this->execucao($request), $request->boolean('ok'),
                $request->filled('status_http') ? $request->integer('status_http') : null, $request->input('erro'), (array) $request->input('arquivos', []));
        } catch (Throwable $e) {
            Log::error('[fornecedores] atas/arquivos falhou: '.$e->getMessage(), ['exception' => $e]);

            return response()->json(['ok' => false, 'erro' => 'Falha ao registrar os anexos.'], 500);
        }

        return response()->json([
            'ok' => true,
            'contratacao_id' => $c->id,
            'atas_status' => $c->fresh()->atas_status,
            'documentos' => array_map(fn ($id) => ['documento_id' => $id], $r['documentos']),
        ]);
    }

    /** POST /api/n8n/fornecedores/atas/documento — baixa, extrai com IA e grava (síncrono). */
    public function documento(Request $request): JsonResponse
    {
        if ($erro = $this->barrar($request)) {
            return $erro;
        }
        $v = Validator::make($request->all(), [
            'execucao_id' => ['nullable', 'integer'],
            'documento_id' => ['required', 'integer'],
        ]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'erro' => 'Payload inválido.', 'detalhes' => $v->errors()], 422);
        }
        $doc = Documento::find($request->integer('documento_id'));
        if (! $doc) {
            return response()->json(['ok' => false, 'erro' => 'Documento não encontrado.'], 404);
        }

        // Download + IA podem levar minutos (o nó HTTP do n8n espera até 5 min).
        @set_time_limit(max(300, (int) config('fornecedores.anthropic.timeout', 180) * 3 + 60));
        $r = $this->service->processarDocumento($doc, $this->execucao($request));

        return response()->json(['ok' => true] + $r);
    }

    /** POST /api/n8n/fornecedores/atas/final */
    public function final(Request $request): JsonResponse
    {
        if ($erro = $this->barrar($request)) {
            return $erro;
        }
        $v = Validator::make($request->all(), [
            'execucao_id' => ['required', 'integer'],
            'erro_rodada' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'erro' => 'Payload inválido.', 'detalhes' => $v->errors()], 422);
        }
        $ex = $this->execucao($request);
        if (! $ex) {
            return response()->json(['ok' => false, 'erro' => 'Execução não encontrada.'], 404);
        }
        $this->service->finalizarRodada($ex, $request->input('erro_rodada'));

        return response()->json(['ok' => true, 'execucao_id' => $ex->id, 'status' => $ex->fresh()->status]);
    }

    private function execucao(Request $request): ?Execucao
    {
        return $request->integer('execucao_id')
            ? Execucao::whereKey($request->integer('execucao_id'))->where('tipo', 'atas')->first()
            : null;
    }

    private function barrar(Request $request): ?JsonResponse
    {
        if ($falha = $this->n8n->validarCallback($request)) {
            [$status, $msg] = $falha;

            return response()->json(['ok' => false, 'erro' => $msg], $status);
        }
        if (! Instalacao::fase3()) {
            return response()->json(['ok' => false, 'erro' => 'Fase 3 não instalada (database/fornecedores/005_fase3.sql).'], 503);
        }

        return null;
    }
}
