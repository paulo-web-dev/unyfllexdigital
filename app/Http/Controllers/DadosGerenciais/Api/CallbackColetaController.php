<?php

namespace App\Http\Controllers\DadosGerenciais\Api;

use App\Http\Controllers\Controller;
use App\Models\DadosGerenciais\Coleta;
use App\Services\DadosGerenciais\ColetaLoteService;
use App\Services\DadosGerenciais\ColetaService;
use App\Services\DadosGerenciais\FilaService;
use App\Services\DadosGerenciais\Instalacao;
use App\Services\DadosGerenciais\N8nService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Callbacks dos workflows n8n "coleta-municipio" e "coleta-uf" (/api/n8n/dados/*).
 * Todos aceitam "pncp_429": quantas respostas HTTP 429 o PNCP deu desde o último callback
 * (Fase 1.1: alimenta a redução automática da concorrência da fila).
 * Respostas: 401/503 segredo · 404 coleta inexistente · 409 coleta que não está mais ativa
 * (cancelada, concluída ou substituída por retomada — o n8n deve parar) · 422 payload inválido ·
 * 500 falha ao gravar (o n8n tenta de novo; os upserts são idempotentes).
 */
class CallbackColetaController extends Controller
{
    public function __construct(private N8nService $n8n, private ColetaService $coletas) {}

    /** POST /lote  {coleta_id, execucao_id, tipo: contratacoes|contratos, cursor, contratacoes[] | contratos[]} */
    public function lote(Request $request, ColetaLoteService $lotes): JsonResponse
    {
        if ($erro = $this->barrar($request)) {
            return $erro;
        }
        $tipo = (string) $request->input('tipo');
        if (! in_array($tipo, ['contratacoes', 'contratos'], true)) {
            return $this->resposta(422, 'tipo deve ser "contratacoes" ou "contratos".');
        }
        $lista = $request->input($tipo, []);
        if (! is_array($lista)) {
            return $this->resposta(422, "\"{$tipo}\" deve ser uma lista.");
        }
        $cursor = $request->input('cursor');
        $cursor = is_array($cursor) ? $cursor : null;

        [$coleta, $erro] = $this->coletaAtiva($request);
        if ($erro) {
            return $erro;
        }

        try {
            $r = $tipo === 'contratacoes'
                ? $lotes->contratacoes($coleta, $lista, $cursor)
                : $lotes->contratos($coleta, $lista, $cursor);
        } catch (Throwable $e) {
            Log::error('[dados] lote da coleta '.$coleta->id.': '.$e->getMessage());

            return $this->resposta(500, 'Falha ao gravar o lote: '.mb_substr($e->getMessage(), 0, 300));
        }

        $this->registrar429($request, $coleta);

        return response()->json(['ok' => true, 'coleta_id' => $coleta->id, 'tipo' => $tipo, 'recebidos' => count($lista)] + $r);
    }

    /** POST /coletas/{coleta}/recalcular — mercado: recalcula um bloco de municípios; repetir até restantes = 0. */
    public function recalcular(Request $request, int $coleta): JsonResponse
    {
        if ($erro = $this->barrar($request)) {
            return $erro;
        }
        $request->merge(['coleta_id' => $coleta]);
        [$registro, $erro] = $this->coletaAtiva($request);
        if ($erro) {
            return $erro;
        }
        if (! $registro->mercado()) {
            return $this->resposta(422, 'Só a coleta de mercado tem a etapa de recálculo.');
        }
        $this->registrar429($request, $registro);

        try {
            return response()->json(['ok' => true, 'coleta_id' => $registro->id] + $this->coletas->recalcularMercado($registro));
        } catch (Throwable $e) {
            Log::error('[dados] recálculo da coleta '.$coleta.': '.$e->getMessage());

            return $this->resposta(500, 'Falha ao recalcular: '.mb_substr($e->getMessage(), 0, 300));
        }
    }

    /** GET /coletas/{coleta}/orgaos?execucao_id= */
    public function orgaos(Request $request, int $coleta): JsonResponse
    {
        if ($erro = $this->barrar($request)) {
            return $erro;
        }
        $request->merge(['coleta_id' => $coleta]);
        [$registro, $erro] = $this->coletaAtiva($request);
        if ($erro) {
            return $erro;
        }

        try {
            return response()->json(['ok' => true] + $this->coletas->orgaosParaContratos($registro));
        } catch (Throwable $e) {
            Log::error('[dados] órgãos da coleta '.$coleta.': '.$e->getMessage());

            return $this->resposta(500, 'Falha ao listar os órgãos: '.mb_substr($e->getMessage(), 0, 300));
        }
    }

    /** POST /concluida  {coleta_id, execucao_id, resumo?} */
    public function concluida(Request $request): JsonResponse
    {
        if ($erro = $this->barrar($request)) {
            return $erro;
        }
        $coleta = Coleta::find((int) $request->input('coleta_id'));
        if (! $coleta) {
            return $this->resposta(404, 'Coleta não encontrada.');
        }
        if ($coleta->status === Coleta::CONCLUIDA) {
            return response()->json(['ok' => true, 'coleta_id' => $coleta->id, 'status' => $coleta->status, 'repetido' => true]);
        }
        [$coleta, $erro] = $this->coletaAtiva($request);
        if ($erro) {
            return $erro;
        }

        $this->registrar429($request, $coleta);

        try {
            $this->coletas->concluir($coleta, (array) $request->input('resumo', []));
        } catch (Throwable $e) {
            return $this->resposta(500, 'Falha ao concluir: '.mb_substr($e->getMessage(), 0, 300));
        }

        return response()->json(['ok' => true, 'coleta_id' => $coleta->id, 'status' => $coleta->fresh()->status]);
    }

    /** POST /erro  {coleta_id, execucao_id, mensagem, cursor?} */
    public function erro(Request $request): JsonResponse
    {
        if ($erro = $this->barrar($request)) {
            return $erro;
        }
        $coleta = Coleta::find((int) $request->input('coleta_id'));
        if (! $coleta) {
            return $this->resposta(404, 'Coleta não encontrada.');
        }
        // Erro de uma execução antiga (substituída) ou de coleta já encerrada: só registra.
        if (! $coleta->ativa() || ! $this->mesmaExecucao($request, $coleta)) {
            return response()->json(['ok' => true, 'ignorado' => true, 'status' => $coleta->status]);
        }

        $mensagem = trim((string) $request->input('mensagem', '')) ?: 'Erro não informado pelo n8n.';
        $this->registrar429($request, $coleta);
        $cursor = $request->input('cursor');
        $this->coletas->falhar($coleta, $mensagem, is_array($cursor) ? $cursor : null);

        return response()->json(['ok' => true, 'coleta_id' => $coleta->id, 'status' => Coleta::ERRO]);
    }

    // ── Apoio ───────────────────────────────────────────────────────────────

    private function registrar429(Request $request, Coleta $coleta): void
    {
        $n = (int) $request->input('pncp_429', 0);
        if ($n > 0 && Instalacao::fase11()) {
            app(FilaService::class)->registrar429($coleta, min($n, 1000));
        }
    }

    private function barrar(Request $request): ?JsonResponse
    {
        if ($falha = $this->n8n->validarCallback($request)) {
            return $this->resposta($falha[0], $falha[1]);
        }
        if (! Instalacao::fase1()) {
            return $this->resposta(503, 'Tabelas da Fase 1 não instaladas (database/dados-gerenciais/002_fase1.sql).');
        }

        return null;
    }

    /** @return array{0: ?Coleta, 1: ?JsonResponse} */
    private function coletaAtiva(Request $request): array
    {
        $id = (int) $request->input('coleta_id');
        if ($id <= 0) {
            return [null, $this->resposta(422, 'coleta_id obrigatório.')];
        }
        $coleta = Coleta::find($id);
        if (! $coleta) {
            return [null, $this->resposta(404, 'Coleta não encontrada.')];
        }
        if (! in_array($coleta->status, [Coleta::PENDENTE, Coleta::EM_ANDAMENTO], true)) {
            return [null, $this->resposta(409, 'Coleta '.$id.' não está ativa (status '.$coleta->status.'). Pare o workflow.')];
        }
        if (! $this->mesmaExecucao($request, $coleta)) {
            return [null, $this->resposta(409, 'Execução '.$request->input('execucao_id').' foi substituída por outra da mesma coleta. Pare o workflow.')];
        }

        return [$coleta, null];
    }

    /** execucao_id é opcional (curl manual); quando vem, tem de ser a execução atual da coleta. */
    private function mesmaExecucao(Request $request, Coleta $coleta): bool
    {
        $execucao = $request->input('execucao_id');

        return $execucao === null || $execucao === '' || (int) $execucao === (int) $coleta->execucao_id;
    }

    private function resposta(int $status, string $mensagem): JsonResponse
    {
        return response()->json(['ok' => false, 'erro' => $mensagem], $status);
    }
}
