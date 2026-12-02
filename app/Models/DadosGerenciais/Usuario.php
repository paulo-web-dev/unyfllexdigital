<?php

namespace App\Models\DadosGerenciais;

use App\Notifications\DadosGerenciais\RedefinirSenha;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;

/**
 * Usuário do ambiente Dados Gerenciais (guard "dados", tabela dg_usuarios).
 * Independente de users/power e de forn_usuarios — nunca misturar.
 */
class Usuario extends Authenticatable
{
    use Notifiable;

    public const PAPEL_ADMIN = 'admin';

    public const PAPEL_GESTOR = 'gestor';

    public const PAPEL_CONSULTA = 'consulta';

    public const PAPEIS = [self::PAPEL_ADMIN, self::PAPEL_GESTOR, self::PAPEL_CONSULTA];

    protected $table = 'dg_usuarios';

    protected $fillable = ['nome', 'email', 'password', 'papel', 'ativo', 'ultimo_login_em'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'ativo' => 'boolean',
        'ultimo_login_em' => 'datetime',
        'password' => 'hashed',
    ];

    /** Usuário logado no guard dados (ou null). */
    public static function atual(): ?self
    {
        return Auth::guard('dados')->user();
    }

    public function temPapel(string ...$papeis): bool
    {
        return in_array($this->papel, $papeis, true);
    }

    public function isAdmin(): bool
    {
        return $this->papel === self::PAPEL_ADMIN;
    }

    /** Admin e gestor podem coletar, reclassificar e editar campos internos. Consulta só lê. */
    public function podeEditar(): bool
    {
        return $this->temPapel(self::PAPEL_ADMIN, self::PAPEL_GESTOR);
    }

    public function papelLabel(): string
    {
        return config('dados_gerenciais.papeis.'.$this->papel, ucfirst((string) $this->papel));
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
