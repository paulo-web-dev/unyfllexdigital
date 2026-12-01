<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Classes extends Model
{
    use HasFactory;

    protected $table = 'classes';

    protected static function boot()
    {
        parent::boot();

        static::updating(function ($model) {
            $model->log = Auth::check() ? Auth::user()->name : '';
        });

        static::creating(function ($model) {
            $model->log = Auth::check() ? Auth::user()->name : '';
        });
    }

    protected $fillable = [
        'course_id',
        'presencial_id',
        'unyflex',
        'title',
        'subtitle',
        'slug',
        'valor',
        'photo',
        'start_date',
        'end_date',
        'type',
        'workload',
        'live',
        'status',
        'confirmed',
        'id_polo',
        'polo',
        'incompany',
        'novidade',
        'cc',
        'mc',
        'cv',
        'express',
        'seminario',
        'brinde_modular',
        'info',
        'agenda',
        'cnpj',
        'log',
        'id_antiga',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'live'      => 'boolean',
        'express'   => 'boolean',
        'novidade'  => 'boolean',
        'incompany' => 'boolean',
        'cc'        => 'boolean',
        'mc'        => 'boolean',
        'cv'        => 'boolean',
        'seminario' => 'boolean',
        'confirmed' => 'boolean',
    ];

    // ── Preço de venda ────────────────────────────────────────────────────
    // Fonte única do preço da minissérie (páginas, carrinho e checkout).
    // Campanha ativa (config/promocao.php) → preço da campanha; senão classes.valor.

    // Os padrões abaixo repetem config/promocao.php: se a config não estiver
    // carregada (arquivo ausente ou config:cache antigo), o site não quebra.

    /** Preço da campanha (0 = sem campanha). */
    public static function precoCampanha(): float
    {
        return (float) config('promocao.preco', 199);
    }

    public static function campanhaAtiva(): bool
    {
        return self::precoCampanha() > 0;
    }

    /** Nº de parcelas sem juros anunciado (nunca menor que 1). */
    public static function parcelas(): int
    {
        return max(1, (int) config('promocao.parcelas', 10));
    }

    /** Preço para textos genéricos do site (sem curso específico). */
    public static function precoCatalogo(): float
    {
        return self::campanhaAtiva()
            ? self::precoCampanha()
            : (float) config('promocao.preco_padrao', 899);
    }

    /** Preço "de" (riscado) para textos genéricos; null sem campanha. */
    public static function precoDeCatalogo(): ?float
    {
        return self::campanhaAtiva() ? (float) config('promocao.preco_de', 899) : null;
    }

    /** $curso->preco_venda */
    public function getPrecoVendaAttribute(): float
    {
        return self::campanhaAtiva()
            ? self::precoCampanha()
            : (float) ($this->attributes['valor'] ?? 0);
    }

    /** $curso->price — alias usado por várias views (não existe coluna price). */
    public function getPriceAttribute(): float
    {
        return $this->preco_venda;
    }

    /** $curso->valor_de — preço riscado (só durante a campanha). */
    public function getValorDeAttribute(): ?float
    {
        return self::precoDeCatalogo();
    }

    public function panels()
    {
        return $this->hasMany(Panel::class, 'classes_id', 'id')
            ->with('video_lesson', 'material', 'questions', 'teachers')
            ->orderBy('start_time')
            ->orderBy('horario');
    }
}
