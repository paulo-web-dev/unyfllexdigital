<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Execucao;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Claude Platform (Messages API) chamada direto pelo Http do Laravel — sem SDK (decisão do
 * CONTEXTO_FORNECEDORES.md §8). TODA chamada grava uma linha em forn_execucoes (tipo "ia")
 * com modelo, tokens, custo estimado, duração e erro, inclusive quando falha.
 *
 * - API version 2026-10-21: não envia temperature/top_p/top_k (seriam recusados).
 * - Saída estruturada: output_config.format = json_schema → a resposta é JSON válido no schema.
 * - Thinking: omitido (adaptativo por padrão nos modelos atuais); profundidade por output_config.effort.
 * - Recusa do classificador de segurança: com "fallbacks" ligado (e modelo que aceita), a própria
 *   API refaz no modelo de reserva (beta server-side-fallback-2026-07-01).
 */
class ClaudeService
{
    public const BETA_FALLBACK = 'server-side-fallback-2026-07-01';

    /** Modelos em que o parâmetro fallbacks:"default" é aceito. */
    public const MODELOS_COM_FALLBACK = ['claude-sonnet-5-5', 'claude-opus-5-5', 'claude-opus-5', 'claude-fable-5-1', 'claude-fable-5-2'];

    public function configurado(): bool
    {
        return (string) config('fornecedores.anthropic.api_key', '') !== '';
    }

    public function modelo(): string
    {
        return (string) config('fornecedores.anthropic.model', 'claude-sonnet-5-5');
    }

    /**
     * Uma chamada com resposta JSON no schema dado.
     *
     * @param  array  $conteudo  blocos de conteúdo da mensagem do usuário (document, text…)
     * @param  array  $ref  ['tipo' => 'documento', 'id' => 12, 'workflow' => 'extracao-ata']
     * @return array{dados: array, execucao: Execucao, modelo: string}
     *
     * @throws ClaudeFalhou com a execução (já gravada como erro) anexada
     */
    public function extrairJson(string $sistema, array $conteudo, array $schema, array $ref = []): array
    {
        $corpo = [
            'model' => $this->modelo(),
            'max_tokens' => max(256, (int) config('fornecedores.anthropic.max_tokens', 16000)),
            'system' => $sistema,
            'messages' => [['role' => 'user', 'content' => $conteudo]],
            'output_config' => [
                'effort' => $this->effort(),
                'format' => ['type' => 'json_schema', 'schema' => $schema],
            ],
        ];

        $r = $this->chamar($corpo, $ref + ['workflow' => 'extracao']);
        $texto = $r['texto'];
        $dados = json_decode($texto, true);
        if (! is_array($dados)) {
            $this->falhar($r['execucao'], 'A IA não devolveu JSON válido: '.mb_substr($texto, 0, 300));
        }

        return ['dados' => $dados, 'execucao' => $r['execucao'], 'modelo' => $r['modelo']];
    }

    /** Chamada mínima para a tela Integrações. Nunca lança. */
    public function testarConexao(): array
    {
        if (! $this->configurado()) {
            return ['ok' => false, 'mensagem' => 'FORNECEDORES_ANTHROPIC_API_KEY não configurada.', 'execucao_id' => null];
        }
        try {
            $r = $this->chamar([
                'model' => $this->modelo(),
                'max_tokens' => 512,
                'messages' => [['role' => 'user', 'content' => 'Responda apenas: ok']],
                'output_config' => ['effort' => 'low'],
            ], ['workflow' => 'teste-conexao']);

            return ['ok' => true, 'mensagem' => 'Conexão OK com '.$r['modelo'].'.', 'execucao_id' => $r['execucao']->id];
        } catch (ClaudeFalhou $e) {
            return ['ok' => false, 'mensagem' => $e->getMessage(), 'execucao_id' => $e->execucao?->id];
        }
    }

    // ------------------------------------------------------------------------

    /** @return array{texto: string, execucao: Execucao, modelo: string} */
    private function chamar(array $corpo, array $ref): array
    {
        $execucao = Execucao::create([
            'tipo' => 'ia',
            'referencia_tipo' => $ref['tipo'] ?? null,
            'referencia_id' => $ref['id'] ?? null,
            'workflow' => $ref['workflow'] ?? null,
            'status' => Execucao::RODANDO,
            'iniciada_em' => now(),
            'modelo_ia' => $corpo['model'],
        ]);

        if (! $this->configurado()) {
            $this->falhar($execucao, 'IA não configurada (FORNECEDORES_ANTHROPIC_API_KEY vazia).');
        }

        $headers = [
            'x-api-key' => (string) config('fornecedores.anthropic.api_key'),
            'anthropic-version' => (string) config('fornecedores.anthropic.versao_api', '2026-10-21'),
        ];
        if ((bool) config('fornecedores.anthropic.fallbacks', true) && in_array($corpo['model'], self::MODELOS_COM_FALLBACK, true)) {
            $headers['anthropic-beta'] = self::BETA_FALLBACK;
            $corpo['fallbacks'] = 'default';
        }

        try {
            $resp = Http::withHeaders($headers)
                ->acceptJson()->asJson()
                ->timeout(max(10, (int) config('fornecedores.anthropic.timeout', 180)))
                ->retry(2, 3000, fn ($e) => $e instanceof ConnectionException
                    || ($e instanceof RequestException && in_array($e->response->status(), [429, 500, 502, 503, 504, 529], true)), false)
                ->post((string) config('fornecedores.anthropic.url'), $corpo);
        } catch (Throwable $e) {
            $this->falhar($execucao, 'Falha de conexão com a Claude Platform: '.$e->getMessage());
        }

        $json = (array) ($resp->json() ?? []);
        $this->registrarUso($execucao, $json, $resp);

        if ($resp->failed()) {
            $msg = (string) data_get($json, 'error.message', mb_substr($resp->body(), 0, 300));
            $this->falhar($execucao, 'Claude Platform respondeu HTTP '.$resp->status().': '.$msg);
        }

        $stop = (string) ($json['stop_reason'] ?? '');
        if ($stop === 'refusal') {
            $cat = data_get($json, 'stop_details.category');
            $this->falhar($execucao, 'A IA recusou o pedido'.($cat ? " (categoria: {$cat})" : '').'.');
        }
        if ($stop === 'max_tokens') {
            $this->falhar($execucao, 'Resposta da IA cortada por max_tokens (aumente FORNECEDORES_ANTHROPIC_MAX_TOKENS).');
        }

        $texto = '';
        foreach ((array) ($json['content'] ?? []) as $bloco) {
            if (($bloco['type'] ?? '') === 'text') {
                $texto .= (string) ($bloco['text'] ?? '');
            }
        }

        $execucao->finalizar(Execucao::SUCESSO);

        return ['texto' => trim($texto), 'execucao' => $execucao, 'modelo' => (string) ($json['model'] ?? $corpo['model'])];
    }

    private function registrarUso(Execucao $execucao, array $json, Response $resp): void
    {
        $u = (array) ($json['usage'] ?? []);
        $entrada = (int) ($u['input_tokens'] ?? 0) + (int) ($u['cache_creation_input_tokens'] ?? 0) + (int) ($u['cache_read_input_tokens'] ?? 0);
        $saida = (int) ($u['output_tokens'] ?? 0);
        $fallback = collect((array) ($u['iterations'] ?? []))->contains(fn ($i) => ($i['type'] ?? '') === 'fallback_message');

        $execucao->forceFill([
            'modelo_ia' => (string) ($json['model'] ?? $execucao->modelo_ia),
            'tokens_entrada' => $u ? $entrada : null,
            'tokens_saida' => $u ? $saida : null,
            'custo_estimado' => $u ? $this->custo($entrada, $saida) : null,
            'resumo' => json_encode(array_filter([
                'http' => $resp->status(),
                'request_id' => $resp->header('request-id') ?: null,
                'stop_reason' => $json['stop_reason'] ?? null,
                'fallback' => $fallback ?: null,
            ], fn ($v) => $v !== null), JSON_UNESCAPED_UNICODE),
        ])->save();
    }

    public function custo(int $entrada, int $saida): float
    {
        return round($entrada / 1e6 * (float) config('fornecedores.anthropic.preco_entrada_milhao', 2.0)
            + $saida / 1e6 * (float) config('fornecedores.anthropic.preco_saida_milhao', 10.0), 6);
    }

    private function effort(): string
    {
        $e = (string) config('fornecedores.anthropic.effort', 'medium');

        return in_array($e, ['low', 'medium', 'high', 'xhigh', 'max'], true) ? $e : 'medium';
    }

    private function falhar(Execucao $execucao, string $mensagem): never
    {
        $execucao->finalizar(Execucao::ERRO, $mensagem);

        throw new ClaudeFalhou($mensagem, $execucao);
    }
}
