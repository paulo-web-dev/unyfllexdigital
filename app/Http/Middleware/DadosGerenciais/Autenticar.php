<?php

namespace App\Http\Middleware\DadosGerenciais;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * dg.auth — exige login no guard "dados" e conta ativa.
 * Não interfere nos guards "web" (AVA/admin) e "fornecedores" da mesma sessão.
 */
class Autenticar
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('dados');
        $usuario = $guard->user();

        if (! $usuario) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Não autenticado.'], 401);
            }

            return redirect()->guest(route('dg.login'));
        }

        if (! $usuario->ativo) {
            $guard->logout();
            $request->session()->regenerateToken();

            return redirect()->route('dg.login')
                ->withErrors(['email' => 'Sua conta está desativada. Fale com o administrador.']);
        }

        View::share('dgUsuario', $usuario);

        return $next($request);
    }
}
