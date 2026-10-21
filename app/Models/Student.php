<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Student extends Model
{
    use HasFactory;

    protected $table = 'students';

    protected $fillable = [
        'name',
        'fingerprint',
        'cpf',
        'password',
        'email',
        'phone',
        'cnpj',
        'cep',
        'street',
        'house_number',
        'district',
        'city',
        'state',
        'photo',
        'status',
        'nascimento',
        'cargo',
        'entidade',
        'pos',
        'minisserie',
        'instagram',
        'avaliacao',
        'log',
    ];

    protected $hidden = ['password', 'fingerprint', 'created_at', 'updated_at'];

    protected $casts = [
        'nascimento' => 'date',
        'minisserie' => 'string',
        'avaliacao'  => 'string',
    ];

    // ── Relacionamentos ───────────────────────────────────────────────────

    public function user()
    {
        return $this->hasOne(User::class, 'student_id', 'id');
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class, 'student_id', 'id');
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class, 'student_id', 'id');
    }

    /** Assinatura vigente (ativa e dentro da validade), se houver. */
    public function assinaturaVigente(): ?Subscription
    {
        return $this->subscriptions()
            ->vigentes()
            ->orderByDesc('end_date')
            ->first();
    }

    /** True se o aluno é assinante ativo. */
    public function isAssinante(): bool
    {
        return $this->assinaturaVigente() !== null;
    }

    /**
     * students.id das contas de teste (matrícula ou assinatura com plano TESTE) — para
     * excluir dos KPIs do admin. Hoje: assinante-teste@ e aluno-teste@local.test.
     * Comparação BINARY: a collation ignora caixa, e há assinaturas reais com plano
     * "Teste"/"teste" (cortesias) que não devem sumir destes números.
     */
    public static function idsTeste(): array
    {
        return Enrollment::whereRaw('BINARY plano = ?', [Enrollment::PLANO_TESTE])->pluck('student_id')
            ->merge(Subscription::whereRaw('BINARY plano = ?', [Subscription::PLANO_TESTE])->pluck('student_id'))
            ->unique()->values()->all();
    }

    /** users.id das contas de teste (ver idsTeste()). */
    public static function userIdsTeste(): array
    {
        $ids = static::idsTeste();

        return $ids ? User::whereIn('student_id', $ids)->pluck('id')->all() : [];
    }
}
