<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Item de uma contratação (mostra ao vendedor "o que a empresa vende"). */
class ContratacaoItem extends Model
{
    protected $table = 'forn_contratacao_itens';

    protected $fillable = [
        'contratacao_id', 'numero_item', 'descricao', 'quantidade', 'unidade_medida',
        'valor_unitario_estimado', 'valor_total', 'situacao', 'tem_resultado',
    ];

    protected $casts = [
        'numero_item' => 'integer',
        'quantidade' => 'decimal:4',
        'valor_unitario_estimado' => 'decimal:4',
        'valor_total' => 'decimal:2',
        'tem_resultado' => 'boolean',
    ];

    public function contratacao(): BelongsTo
    {
        return $this->belongsTo(Contratacao::class, 'contratacao_id');
    }
}
