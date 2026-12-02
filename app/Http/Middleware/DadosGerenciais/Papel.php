<?php

namespace App\Http\Middleware\DadosGerenciais;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * dg.papel:admin,gestor — libera só os papéis listados. Usar depois de dg.auth.
 * O papel "consulta" nunca entra em rota de escrita (todas ficam atrás de dg.papel:admin,gestor ou :admin).
 */
class Papel
{
    public function handle(Request $request, Closure $next, string ...$papeis): Response
    {
        $usuario = Auth::guard('dados')->user();

        if (! $usuario || ! in_array($usuario->papel, $papeis, true)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Acesso não permitido para o seu papel.'], 403);
            }

            return response()->view('dados.erro', [
                'codigo' => 403,
                'titulo' => 'Acesso restrito',
                'mensagem' => 'Esta área não está disponível para o seu papel. Se precisar de acesso, fale com o administrador.',
            ], 403);
        }

        return $next($request);
    }
}
