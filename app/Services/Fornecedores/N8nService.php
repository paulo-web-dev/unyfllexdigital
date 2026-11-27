<?php

namespace App\Services\Fornecedores;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Integração com o n8n (ida e volta). Falha fechado: sem webhook/segredo configurado,
 * não dispara e não aceita callback.
 */
class N8nService
{
    public const HEADER = 'X-Webhook-Secret';

    public function segredo(): string
    {
        return (string) config('fornecedores.n8n.secret', '');
    }

    /** URL pública base dos callbacks (sem barra final). */
    public function callbackBase(): string
    {
        $base = (string) (config('fornecedores.n8n.callback_base') ?: config('app.url'));

        return rtrim($base, '/');
    }

    public function callbackUrl(string $acao): string
    {
        return $this->callbackBase().'/api/n8n/fornecedores/'.$acao;
    }

    /**
     * POST no webhook do n8n. Lança RuntimeException com mensagem legível em qualquer falha.
     */
    public function disparar(string $webhook, array $payload): array
    {
        if ($webhook === '') {
            throw new RuntimeException('Webhook do n8n não configurado (FORNECEDORES_N8N_WEBHOOK_BUSCA).');
        }
        if ($this->segredo() === '') {
            throw new RuntimeException('Segredo do n8n não configurado (FORNECEDORES_N8N_SECRET).');
        }

        try {
            $resp = Http::withHeaders([self::HEADER => $this->segredo()])
                ->acceptJson()
                ->timeout((int) config('fornecedores.n8n.timeout', 20))
                ->post($webhook, $payload);
        } catch (\Throwable $e) {
            throw new RuntimeException('Não foi possível contatar o n8n: '.$e->getMessage(), 0, $e);
        }

        if ($resp->failed()) {
            throw new RuntimeException('O n8n respondeu HTTP '.$resp->status().': '.mb_substr($resp->body(), 0, 300));
        }

        return (array) ($resp->json() ?? []);
    }

    /**
     * Valida o header do callback. Retorna null se OK, ou [status, mensagem] para responder.
     * Segredo vazio na config = 503 (falha fechado), nunca aceita.
     */
    public function validarCallback(Request $request): ?array
    {
        $esperado = $this->segredo();
        if ($esperado === '') {
            return [503, 'Callback desativado: segredo não configurado.'];
        }

        $recebido = (string) $request->header(self::HEADER, '');
        if ($recebido === '' || ! hash_equals($esperado, $recebido)) {
            return [401, 'Segredo inválido.'];
        }

        return null;
    }
}
