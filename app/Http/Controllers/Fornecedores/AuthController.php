<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\Instalacao;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Login, logout e redefinição de senha do ambiente Fornecedores (guard "fornecedores").
 * Rate limit igual ao App\Http\Controllers\AuthController: 5 tentativas por e-mail+IP, bloqueio de 60 s.
 */
class AuthController extends Controller
{
    private const TENTATIVAS = 5;

    private const BLOQUEIO_SEGUNDOS = 60;

    private function guard()
    {
        return Auth::guard('fornecedores');
    }

    public function showLogin()
    {
        if ($this->guard()->check()) {
            return redirect()->route('forn.dashboard');
        }

        return view('fornecedores.auth.login', ['instalado' => Instalacao::fase0()]);
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Informe seu e-mail.',
            'email.email' => 'E-mail inválido.',
            'password.required' => 'Informe sua senha.',
        ]);

        if (! Instalacao::fase0()) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'O ambiente ainda não foi instalado (rode database/fornecedores/001_fase0.sql).']);
        }

        $chave = 'forn|'.Str::lower($request->email).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($chave, self::TENTATIVAS)) {
            $segundos = RateLimiter::availableIn($chave);

            return back()->withInput($request->only('email'))
                ->withErrors(['email' => "Muitas tentativas. Tente novamente em {$segundos} segundos."]);
        }

        $ok = $this->guard()->attempt(
            ['email' => $request->email, 'password' => $request->password, 'ativo' => 1],
            $request->boolean('remember')
        );

        if (! $ok) {
            RateLimiter::hit($chave, self::BLOQUEIO_SEGUNDOS);

            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'E-mail ou senha incorretos, ou conta desativada.']);
        }

        RateLimiter::clear($chave);
        $request->session()->regenerate();

        try {
            $this->guard()->user()->forceFill(['ultimo_login_em' => now()])->save();
        } catch (Throwable $e) {
            Log::warning('[fornecedores] falha ao gravar ultimo_login_em: '.$e->getMessage());
        }

        return redirect()->intended(route('forn.dashboard'));
    }

    public function logout(Request $request)
    {
        // Só o guard fornecedores: não invalida a sessão inteira, para não derrubar
        // um login do AVA/admin aberto no mesmo navegador.
        $this->guard()->logout();
        $request->session()->regenerateToken();

        return redirect()->route('forn.login')->with('success', 'Você saiu do painel.');
    }

    public function showForgotPassword()
    {
        return view('fornecedores.auth.esqueci-senha');
    }

    public function sendResetLink(Request $request)
    {
        $request->validate(
            ['email' => ['required', 'email']],
            ['email.required' => 'Informe seu e-mail.', 'email.email' => 'E-mail inválido.']
        );

        if (! Instalacao::fase0()) {
            return back()->withErrors(['email' => 'O ambiente ainda não foi instalado.']);
        }

        try {
            $status = Password::broker('fornecedores')->sendResetLink($request->only('email'));
        } catch (Throwable $e) {
            Log::error('[fornecedores] falha ao enviar link de redefinição: '.$e->getMessage());

            return back()->withInput()->withErrors(['email' => 'Não foi possível enviar o e-mail agora. Tente novamente em instantes.']);
        }

        if ($status === Password::RESET_THROTTLED) {
            return back()->withInput()->withErrors(['email' => 'Aguarde um minuto antes de pedir um novo link.']);
        }

        // Mesma resposta para e-mail existente ou não (não revela quem tem conta).
        return back()->with('success', 'Se o e-mail estiver cadastrado, você receberá em instantes um link para redefinir a senha.');
    }

    public function showResetPassword(Request $request, string $token)
    {
        return view('fornecedores.auth.redefinir-senha', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'min:8', 'confirmed'],
        ], [
            'email.required' => 'Informe seu e-mail.',
            'email.email' => 'E-mail inválido.',
            'password.required' => 'Informe a nova senha.',
            'password.min' => 'A senha deve ter no mínimo 8 caracteres.',
            'password.confirmed' => 'As senhas não conferem.',
        ]);

        $usuarioRedefinido = null;

        $status = Password::broker('fornecedores')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (Usuario $usuario, string $senha) use (&$usuarioRedefinido) {
                $usuario->forceFill([
                    'password' => $senha, // cast "hashed"
                    'remember_token' => Str::random(60),
                ])->save();
                $usuarioRedefinido = $usuario;
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            $msg = match ($status) {
                Password::INVALID_TOKEN => 'Este link de redefinição é inválido ou expirou. Peça um novo.',
                Password::RESET_THROTTLED => 'Aguarde um minuto e tente novamente.',
                default => 'Não foi possível redefinir a senha. Confira o e-mail e peça um novo link.',
            };

            return back()->withInput($request->only('email'))->withErrors(['email' => $msg]);
        }

        if ($usuarioRedefinido && $usuarioRedefinido->ativo) {
            $this->guard()->login($usuarioRedefinido);
            $request->session()->regenerate();

            return redirect()->route('forn.dashboard')->with('success', 'Senha redefinida com sucesso!');
        }

        return redirect()->route('forn.login')->with('success', 'Senha redefinida. Faça login para continuar.');
    }
}
