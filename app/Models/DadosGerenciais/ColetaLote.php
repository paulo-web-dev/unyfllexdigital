<?php

namespace App\Models\DadosGerenciais;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lote de coletas (dg_coleta_lotes, Fase 1.1). tipo "municipio": uma coleta por município selecionado;
 * tipo "mercado": uma coleta por mês da UF. A fila (FilaService) dispara as coletas na_fila dos lotes
 * ativos respeitando a concorrência global.
 * status: ativo → pausado ⇄ ativo → concluido | cancelado.
 */
class ColetaLote extends Model
{
    public const ATIVO = 'ativo';

    public const PAUSADO = 'pausado';

    public const CANCELADO = 'cancelado';

    public const CONCLUIDO = 'concluido';

    public const STATUS = ['ativo' => 'Ativo', 'pausado' => 'Pausado', 'cancelado' => 'Cancelado', 'concluido' => 'Concluído'];

    public const FILTROS = ['todos' => 'Todos', 'clientes' => 'Só clientes', 'nao_coletados' => 'Só não coletados no ano'];

    protected $table = 'dg_coleta_lotes';

    protected $fillable = [
        'usuario_id', 'tipo', 'ano', 'modo', 'uf', 'descricao', 'filtro', 'forcar', 'status', 'total', 'pulados',
        'pausado_em', 'cancelado_em', 'concluido_em',
    ];

    protected $casts = [
        'ano' => 'integer',
        'filtro' => 'array',
        'forcar' => 'boolean',
        'total' => 'integer',
        'pulados' => 'integer',
        'pausado_em' => 'datetime',
        'cancelado_em' => 'datetime',
        'concluido_em' => 'datetime',
    ];

    public function coletas(): HasMany
    {
        return $this->hasMany(Coleta::class, 'lote_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function mercado(): bool
    {
        return $this->tipo === 'mercado';
    }

    public function aberto(): bool
    {
        return in_array($this->status, [self::ATIVO, self::PAUSADO], true);
    }
}
