<?php

namespace App\Http\Middleware\Fornecedores;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * forn.auth — exige login no guard "fornecedores" e conta ativa.
 * Não interfere no guard "web" (AVA/admin) da mesma sessão.
 */
class Autenticar
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('fornecedores');
        $usuario = $guard->user();

        if (! $usuario) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Não autenticado.'], 401);
            }

            return redirect()->guest(route('forn.login'));
        }

        if (! $usuario->ativo) {
            $guard->logout();
            $request->session()->regenerateToken();

            return redirect()->route('forn.login')
                ->withErrors(['email' => 'Sua conta está desativada. Fale com o administrador.']);
        }

        View::share('fornUsuario', $usuario);

        return $next($request);
    }
}
