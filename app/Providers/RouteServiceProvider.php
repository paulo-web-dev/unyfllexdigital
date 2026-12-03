<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * Rota "home" após login bem-sucedido.
     * Era '/home' (inexistente) — corrigido para '/dashboard'.
     */
    public const HOME = '/dashboard';

    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Callbacks do n8n do ambiente Fornecedores (/api/n8n/fornecedores/*). Substitui o
        // limiter "api" só nessas rotas (ver routes/api.php). Com o segredo correto, a chave é o
        // hash do segredo (não o IP, que no n8n pode variar); sem ele, cai num balde por IP
        // bem menor, para que tentativas com segredo errado não usem o limite alto.
        RateLimiter::for('forn-n8n', function (Request $request) {
            $segredo = (string) config('fornecedores.n8n.secret', '');
            $recebido = (string) $request->header('X-Webhook-Secret', '');

            if ($segredo !== '' && $recebido !== '' && hash_equals($segredo, $recebido)) {
                return Limit::perMinute((int) config('fornecedores.n8n.rate_limit', 600))
                    ->by('forn-n8n:'.hash('sha256', $segredo));
            }

            return Limit::perMinute(30)->by('forn-n8n-ip:'.$request->ip());
        });

        // Callbacks do n8n do ambiente Dados Gerenciais (/api/n8n/dados/*). Mesma lógica do
        // "forn-n8n": com o segredo correto, balde alto pela chave do segredo; sem ele, 30/min por IP.
        RateLimiter::for('dg-n8n', function (Request $request) {
            $segredo = (string) config('dados_gerenciais.n8n.secret', '');
            $recebido = (string) $request->header('X-Webhook-Secret', '');

            if ($segredo !== '' && $recebido !== '' && hash_equals($segredo, $recebido)) {
                return Limit::perMinute((int) config('dados_gerenciais.n8n.rate_limit', 600))
                    ->by('dg-n8n:'.hash('sha256', $segredo));
            }

            return Limit::perMinute(30)->by('dg-n8n-ip:'.$request->ip());
        });

        // POST da pré-inscrição da LP "Seja Fornecedor": 5 envios por minuto por IP.
        // POST /proposta/{token}/pagar (Fornecedores · 009): cada POST pode criar cobrança no Asaas.
        RateLimiter::for('proposta-pagar', function (Request $request) {
            $token = (string) $request->route('token');

            return [
                Limit::perMinute((int) config('fornecedores.pagamentos.limite_ip_minuto', 10))->by('proposta-pagar:ip:'.$request->ip()),
                Limit::perHour((int) config('fornecedores.pagamentos.limite_token_hora', 20))->by('proposta-pagar:token:'.hash('sha256', $token)),
            ];
        });

        RateLimiter::for('lp-sejafornecedor', function (Request $request) {
            return Limit::perMinute((int) config('lp_sejafornecedor.limite_por_minuto', 5))
                ->by('lp-sejafornecedor:'.$request->ip())
                ->response(fn (Request $request, array $headers) => response()->view('lp.sejafornecedor.limite', [], 429, $headers));
        });

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
