<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Rota diária de ligações de um vendedor. Status: rascunho → aberta (liberada) → concluida. */
class Rota extends Model
{
    public const RASCUNHO = 'rascunho';

    public const ABERTA = 'aberta';

    public const CONCLUIDA = 'concluida';

    protected $table = 'forn_rotas';

    protected $fillable = ['vendedor_id', 'data', 'status', 'meta_ligacoes', 'gerada_por', 'liberada_em'];

    protected $casts = [
        'data' => 'date',
        'meta_ligacoes' => 'integer',
        'liberada_em' => 'datetime',
    ];

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'vendedor_id');
    }

    /**
     * Itens SEM ordenação: use esta para count/max/groupBy/exists. Uma relação com orderBy
     * padrão quebra agregações no MySQL 8 com ONLY_FULL_GROUP_BY (erro 1055).
     */
    public function itens(): HasMany
    {
        return $this->hasMany(RotaItem::class, 'rota_id');
    }

    /** Itens na ordem de ligação — só para listar/iterar, nunca para agregar. */
    public function itensEmOrdem(): HasMany
    {
        return $this->itens()->orderBy('ordem')->orderBy('id');
    }

    public function statusLabel(): string
    {
        return ['rascunho' => 'Rascunho', 'aberta' => 'Liberada', 'concluida' => 'Concluída'][$this->status] ?? $this->status;
    }
}
