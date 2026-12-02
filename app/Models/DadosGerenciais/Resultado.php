<?php

namespace App\Models\DadosGerenciais;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Resultado (fornecedor homologado) de um item. PF/PE: sem fornecedor_id, sem nome, sem documento (LGPD). */
class Resultado extends Model
{
    protected $table = 'dg_resultados';

    protected $fillable = [
        'item_id', 'contratacao_id', 'fornecedor_id', 'tipo_pessoa', 'chave_fornecedor', 'quantidade_homologada',
        'valor_unitario_homologado', 'valor_total', 'data_resultado', 'situacao', 'cancelado',
    ];

    protected $casts = ['data_resultado' => 'date', 'cancelado' => 'boolean'];

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class, 'fornecedor_id');
    }
}
