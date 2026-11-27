<?php

namespace App\Http\Middleware\Fornecedores;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * forn.papel:admin,gestor — libera só os papéis listados. Usar depois de forn.auth.
 */
class Papel
{
    public function handle(Request $request, Closure $next, string ...$papeis): Response
    {
        $usuario = Auth::guard('fornecedores')->user();

        if (! $usuario || ! in_array($usuario->papel, $papeis, true)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Acesso não permitido para o seu papel.'], 403);
            }

            return response()->view('fornecedores.erro', [
                'codigo' => 403,
                'titulo' => 'Acesso restrito',
                'mensagem' => 'Esta área não está disponível para o seu papel. Se precisar de acesso, fale com o administrador.',
            ], 403);
        }

        return $next($request);
    }
}
