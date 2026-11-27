<?php

namespace App\Console\Commands\Fornecedores;

use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\Instalacao;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Cria (ou promove) um administrador do ambiente Fornecedores.
 *   php artisan fornecedores:criar-admin
 *   php artisan fornecedores:criar-admin --nome="Fulano" --email=fulano@unyflex.com.br
 * A senha é sempre pedida de forma oculta (não vai para o histórico do shell),
 * a menos que se use --senha (desaconselhado).
 */
class CriarAdmin extends Command
{
    protected $signature = 'fornecedores:criar-admin
                            {--nome= : Nome do administrador}
                            {--email= : E-mail de login}
                            {--senha= : Senha (evite: fica no histórico do shell)}';

    protected $description = 'Cria o primeiro administrador do ambiente Fornecedores (tabela forn_usuarios).';

    public function handle(): int
    {
        if (! Instalacao::tem('forn_usuarios')) {
            $this->error('A tabela forn_usuarios não existe. Rode antes database/fornecedores/001_fase0.sql.');

            return self::FAILURE;
        }

        $nome = $this->option('nome') ?: $this->ask('Nome');
        $email = Str::lower(trim((string) ($this->option('email') ?: $this->ask('E-mail'))));
        $senha = $this->option('senha') ?: $this->secret('Senha (mínimo 8 caracteres)');

        $validador = Validator::make(compact('nome', 'email', 'senha'), [
            'nome' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'senha' => ['required', 'string', 'min:8'],
        ], [
            'nome.required' => 'Informe o nome.',
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'E-mail inválido.',
            'senha.required' => 'Informe a senha.',
            'senha.min' => 'A senha deve ter no mínimo 8 caracteres.',
        ]);

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $erro) {
                $this->error($erro);
            }

            return self::FAILURE;
        }

        if (! $this->option('senha')) {
            $confirmacao = $this->secret('Confirme a senha');
            if ($confirmacao !== $senha) {
                $this->error('As senhas não conferem.');

                return self::FAILURE;
            }
        }

        $existente = Usuario::where('email', $email)->first();
        if ($existente) {
            if (! $this->confirm("Já existe um usuário com {$email} (papel: {$existente->papel}). Promover a admin ativo e trocar a senha?", false)) {
                $this->warn('Nada foi alterado.');

                return self::SUCCESS;
            }
            $existente->forceFill(['nome' => $nome, 'papel' => Usuario::PAPEL_ADMIN, 'ativo' => true, 'password' => $senha])->save();
            $this->info("Usuário #{$existente->id} promovido a administrador.");

            return self::SUCCESS;
        }

        $usuario = Usuario::create([
            'nome' => $nome,
            'email' => $email,
            'password' => $senha,
            'papel' => Usuario::PAPEL_ADMIN,
            'ativo' => true,
        ]);

        $this->info("Administrador #{$usuario->id} criado: {$usuario->email}");
        $this->line('Acesse: '.route('forn.login'));

        return self::SUCCESS;
    }
}
