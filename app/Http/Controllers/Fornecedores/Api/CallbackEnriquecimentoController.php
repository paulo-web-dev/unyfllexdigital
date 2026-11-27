<?php

namespace App\Http\Controllers\Fornecedores\Api;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Execucao;
use App\Services\Fornecedores\EnriquecimentoService;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\N8nService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Callbacks do workflow n8n enriquecimento-cnpj (grupo api, limiter forn-n8n).
 * O n8n nunca grava no MySQL: pede a fila aqui e devolve os resultados aqui.
 */
class CallbackEnriquecimentoController extends Controller
{
    public function __construct(private N8nService $n8n, private EnriquecimentoService $service) {}

    /** GET /api/n8n/fornecedores/enriquecimento/pendentes?limite=N */
    public function pendentes(Request $request): JsonResponse
    {
        if ($erro = $this->barrar($request)) {
            return $erro;
        }

        $limite = (int) ($request->query('limite') ?: config('fornecedores.cnpj.lote', 50));
        $reserva = $this->service->reservar($limite);
        $provedor = $this->service->provedor();

        return response()->json([
            'ok' => true,
            'execucao_id' => $reserva['execucao_id'],
            'provedor' => $provedor,
            'url_modelo' => (string) config('fornecedores.cnpj.urls.'.$provedor),
            'intervalo_ms' => $this->service->intervaloMs(),
            'lote_envio' => 10,
            'callback_resultado' => $this->n8n->callbackUrl('enriquecimento/resultado'),
            'total' => count($reserva['cnpjs']),
            'cnpjs' => $reserva['cnpjs'],
        ]);
    }

    /** POST /api/n8n/fornecedores/enriquecimento/resultado */
    public function resultado(Request $request): JsonResponse
    {
        if ($erro = $this->barrar($request)) {
            return $erro;
        }

        $v = Validator::make($request->all(), [
            'execucao_id' => ['nullable', 'integer'],
            'provedor' => ['required', 'string', 'in:'.implode(',', array_keys((array) config('fornecedores.cnpj.urls')))],
            'final' => ['sometimes', 'boolean'],
            'erro_rodada' => ['nullable', 'string', 'max:2000'],
            'resultados' => ['present', 'array', 'max:200'],
            'resultados.*.cnpj' => ['required', 'string', 'max:20'],
            'resultados.*.ok' => ['required', 'boolean'],
            'resultados.*.status_http' => ['nullable', 'integer'],
            'resultados.*.dados' => ['nullable', 'array'],
            'resultados.*.erro' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'erro' => 'Payload inválido.', 'detalhes' => $v->errors()], 422);
        }

        $execucao = $request->integer('execucao_id')
            ? Execucao::whereKey($request->integer('execucao_id'))->where('tipo', 'enriquecimento')->first()
            : null;

        try {
            $cont = $this->service->registrar($execucao, (string) $request->input('provedor'), (array) $request->input('resultados', []), $request->boolean('final'), $request->input('erro_rodada'));
        } catch (Throwable $e) {
            Log::error('[fornecedores] resultado de enriquecimento falhou: '.$e->getMessage(), ['exception' => $e]);

            return response()->json(['ok' => false, 'erro' => 'Falha ao gravar o lote.'], 500);
        }

        return response()->json(['ok' => true, 'execucao_id' => $execucao?->id] + $cont);
    }

    private function barrar(Request $request): ?JsonResponse
    {
        if ($falha = $this->n8n->validarCallback($request)) {
            [$status, $msg] = $falha;

            return response()->json(['ok' => false, 'erro' => $msg], $status);
        }
        if (! Instalacao::fase2()) {
            return response()->json(['ok' => false, 'erro' => 'Fase 2 não instalada (database/fornecedores/004_fase2.sql).'], 503);
        }

        return null;
    }
}
