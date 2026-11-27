<?php

namespace App\Http\Controllers\Fornecedores\Api;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Busca;
use App\Models\Fornecedores\Execucao;
use App\Services\Fornecedores\BuscaService;
use App\Services\Fornecedores\ColetaPncpService;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\N8nService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Callbacks do workflow n8n busca-pncp (grupo api: sem CSRF, sem sessão).
 * Header X-Webhook-Secret validado com hash_equals; segredo vazio na config = 503.
 * O n8n nunca grava no MySQL: tudo passa por aqui.
 */
class CallbackPncpController extends Controller
{
    public function __construct(
        private N8nService $n8n,
        private ColetaPncpService $coleta,
        private BuscaService $buscas,
    ) {}

    /** POST /api/n8n/fornecedores/lote — uma página de contratações (com itens e resultados). */
    public function lote(Request $request): JsonResponse
    {
        if ($erro = $this->barrar($request)) {
            return $erro;
        }

        $v = Validator::make($request->all(), [
            'busca_id' => ['required', 'integer'],
            'execucao_id' => ['nullable', 'integer'],
            'modalidade' => ['required', 'integer', 'min:1'],
            'pagina' => ['required', 'integer', 'min:0'],
            'total_paginas' => ['required', 'integer', 'min:0'],
            'contratacoes' => ['present', 'array'],
            'contratacoes.*' => ['array'],
            'contratacoes.*.itens' => ['sometimes', 'array'],
        ]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'erro' => 'Payload inválido.', 'detalhes' => $v->errors()], 422);
        }

        $busca = Busca::find($request->integer('busca_id'));
        if (! $busca) {
            return response()->json(['ok' => false, 'erro' => 'Busca não encontrada.'], 404);
        }

        try {
            $resultado = $this->coleta->processarLote($busca, $this->execucao($busca, $request), $request->all());
        } catch (Throwable $e) {
            Log::error("[fornecedores] lote da busca #{$busca->id} falhou: ".$e->getMessage(), ['exception' => $e]);

            // 500 → o n8n faz retry (o processamento é idempotente).
            return response()->json(['ok' => false, 'erro' => 'Falha ao gravar o lote.'], 500);
        }

        return response()->json(['ok' => true, 'busca_id' => $busca->id] + $resultado);
    }

    /** POST /api/n8n/fornecedores/concluida — fecha a busca e a execução. */
    public function concluida(Request $request): JsonResponse
    {
        if ($erro = $this->barrar($request)) {
            return $erro;
        }

        $v = Validator::make($request->all(), [
            'busca_id' => ['required', 'integer'],
            'execucao_id' => ['nullable', 'integer'],
            'mensagem' => ['nullable', 'string', 'max:2000'],
            'total_registros' => ['nullable', 'integer', 'min:0'],
        ]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'erro' => 'Payload inválido.', 'detalhes' => $v->errors()], 422);
        }

        $busca = Busca::find($request->integer('busca_id'));
        if (! $busca) {
            return response()->json(['ok' => false, 'erro' => 'Busca não encontrada.'], 404);
        }

        $this->coleta->concluir($busca, $this->execucao($busca, $request), $request->all());
        $busca->refresh();

        return response()->json([
            'ok' => true, 'busca_id' => $busca->id, 'status' => $busca->status,
            'total_contratacoes' => $busca->total_contratacoes, 'total_empresas_novas' => $busca->total_empresas_novas,
        ]);
    }

    /** POST /api/n8n/fornecedores/erro — marca busca e execução com erro. */
    public function erro(Request $request): JsonResponse
    {
        if ($erro = $this->barrar($request)) {
            return $erro;
        }

        $v = Validator::make($request->all(), [
            'busca_id' => ['required', 'integer'],
            'execucao_id' => ['nullable', 'integer'],
            'mensagem' => ['required', 'string', 'max:5000'],
            'modalidade' => ['nullable', 'integer'],
            'pagina' => ['nullable', 'integer'],
            'etapa' => ['nullable', 'string', 'max:100'],
        ]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'erro' => 'Payload inválido.', 'detalhes' => $v->errors()], 422);
        }

        $busca = Busca::find($request->integer('busca_id'));
        if (! $busca) {
            return response()->json(['ok' => false, 'erro' => 'Busca não encontrada.'], 404);
        }

        $this->coleta->registrarErro($busca, $this->execucao($busca, $request), $request->all());

        return response()->json(['ok' => true, 'busca_id' => $busca->id, 'status' => Busca::ERRO]);
    }

    /** Segredo + tabelas. Retorna a resposta de bloqueio, ou null se pode seguir. */
    private function barrar(Request $request): ?JsonResponse
    {
        if ($falha = $this->n8n->validarCallback($request)) {
            [$status, $msg] = $falha;

            return response()->json(['ok' => false, 'erro' => $msg], $status);
        }
        if (! Instalacao::fase1()) {
            return response()->json(['ok' => false, 'erro' => 'Tabelas da Fase 1 não instaladas (database/fornecedores/002_fase1.sql e 003_fase1_ajustes.sql).'], 503);
        }

        return null;
    }

    /** Execução indicada no payload (se for desta busca) ou a mais recente da busca. */
    private function execucao(Busca $busca, Request $request): ?Execucao
    {
        if ($id = $request->integer('execucao_id')) {
            $ex = Execucao::whereKey($id)->where('referencia_tipo', 'busca')->where('referencia_id', $busca->id)->first();
            if ($ex) {
                return $ex;
            }
        }

        return $this->buscas->execucaoAtual($busca);
    }
}
