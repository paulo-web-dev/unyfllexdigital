<?php

namespace App\Models\Fornecedores;

use App\Notifications\Fornecedores\RedefinirSenha;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;

/**
 * Usuário do ambiente Fornecedores (guard "fornecedores", tabela forn_usuarios).
 * Independente de users/power — nunca misturar com App\Models\User.
 */
class Usuario extends Authenticatable
{
    use Notifiable;

    public const PAPEL_ADMIN = 'admin';

    public const PAPEL_GESTOR = 'gestor';

    public const PAPEL_VENDEDOR = 'vendedor';

    public const PAPEIS = [self::PAPEL_ADMIN, self::PAPEL_GESTOR, self::PAPEL_VENDEDOR];

    protected $table = 'forn_usuarios';

    protected $fillable = [
        'nome', 'email', 'password', 'papel', 'telefone', 'ramal',
        'meta_ligacoes_dia', 'ativo', 'ultimo_login_em',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'ativo' => 'boolean',
        'meta_ligacoes_dia' => 'integer',
        'ultimo_login_em' => 'datetime',
        'password' => 'hashed',
    ];

    /** Usuário logado no guard fornecedores (ou null). */
    public static function atual(): ?self
    {
        return Auth::guard('fornecedores')->user();
    }

    public function temPapel(string ...$papeis): bool
    {
        return in_array($this->papel, $papeis, true);
    }

    public function isAdmin(): bool
    {
        return $this->papel === self::PAPEL_ADMIN;
    }

    public function isVendedor(): bool
    {
        return $this->papel === self::PAPEL_VENDEDOR;
    }

    /** Admin e gestor enxergam a base inteira; vendedor só o que é dele (leads/rotas — Fase 2). */
    public function vePorTodos(): bool
    {
        return $this->temPapel(self::PAPEL_ADMIN, self::PAPEL_GESTOR);
    }

    public function papelLabel(): string
    {
        return config('fornecedores.papeis.'.$this->papel, ucfirst((string) $this->papel));
    }

    public function getIniciaisAttribute(): string
    {
        $partes = preg_split('/\s+/', trim((string) $this->nome)) ?: [];
        $ini = mb_substr($partes[0] ?? '', 0, 1).(count($partes) > 1 ? mb_substr(end($partes), 0, 1) : '');

        return mb_strtoupper($ini ?: '?');
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new RedefinirSenha($token));
    }
}
