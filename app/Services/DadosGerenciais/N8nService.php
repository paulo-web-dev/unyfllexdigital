<?php

namespace App\Services\DadosGerenciais;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Integração com o n8n (ida e volta) do ambiente Dados Gerenciais. Falha fechado: sem
 * webhook/segredo configurado, não dispara e não aceita callback.
 */
class N8nService
{
    public const HEADER = 'X-Webhook-Secret';

    public function segredo(): string
    {
        return (string) config('dados_gerenciais.n8n.secret', '');
    }

    public function webhookColeta(): string
    {
        return (string) config('dados_gerenciais.n8n.webhook_coleta', '');
    }

    /** Webhook do workflow coleta-uf (coleta de mercado por UF, Fase 1.1). */
    public function webhookColetaUf(): string
    {
        return (string) config('dados_gerenciais.n8n.webhook_coleta_uf', '');
    }

    /** URL pública base dos callbacks (sem barra final). */
    public function callbackBase(): string
    {
        return rtrim((string) (config('dados_gerenciais.n8n.callback_base') ?: config('app.url')), '/');
    }

    public function callbackUrl(string $acao): string
    {
        return $this->callbackBase().'/api/n8n/dados/'.ltrim($acao, '/');
    }

    /** POST no webhook do n8n. Lança RuntimeException com mensagem legível em qualquer falha. */
    public function disparar(string $webhook, array $payload): array
    {
        if ($webhook === '') {
            throw new RuntimeException('Webhook do n8n não configurado (DADOS_N8N_WEBHOOK_COLETA / DADOS_N8N_WEBHOOK_COLETA_UF).');
        }
        if ($this->segredo() === '') {
            throw new RuntimeException('Segredo do n8n não configurado (DADOS_N8N_SECRET).');
        }

        try {
            $resp = Http::withHeaders([self::HEADER => $this->segredo()])
                ->acceptJson()
                ->timeout((int) config('dados_gerenciais.n8n.timeout', 20))
                ->post($webhook, $payload);
        } catch (Throwable $e) {
            throw new RuntimeException('Não foi possível contatar o n8n: '.$e->getMessage(), 0, $e);
        }

        if ($resp->failed()) {
            throw new RuntimeException('O n8n respondeu HTTP '.$resp->status().': '.mb_substr($resp->body(), 0, 300));
        }

        return (array) ($resp->json() ?? []);
    }

    /**
     * Valida o header do callback. null = OK; senão [status, mensagem].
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

    /**
     * Teste de conexão para a tela de Integrações: GET no host do webhook (sem disparar coleta).
     * Qualquer resposta HTTP conta como "alcançável".
     */
    public function testarConexao(): array
    {
        $webhook = $this->webhookColeta();
        if ($webhook === '' || $this->segredo() === '') {
            return ['ok' => false, 'mensagem' => 'webhook ou segredo não configurado.'];
        }
        $partes = parse_url($webhook);
        if (! $partes || empty($partes['host'])) {
            return ['ok' => false, 'mensagem' => 'URL do webhook inválida.'];
        }
        $base = ($partes['scheme'] ?? 'https').'://'.$partes['host'].(isset($partes['port']) ? ':'.$partes['port'] : '').'/healthz';

        try {
            $resp = Http::timeout(10)->get($base);

            return ['ok' => $resp->status() < 500, 'mensagem' => 'servidor do n8n respondeu HTTP '.$resp->status().' em '.$base.'.'];
        } catch (Throwable $e) {
            return ['ok' => false, 'mensagem' => 'servidor do n8n inalcançável: '.mb_substr($e->getMessage(), 0, 200)];
        }
    }
}
