<?php

namespace App\Models\DadosGerenciais;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContratacaoItem extends Model
{
    protected $table = 'dg_contratacao_itens';

    protected $fillable = [
        'contratacao_id', 'numero_item', 'descricao', 'material_ou_servico', 'quantidade', 'unidade_medida',
        'valor_unitario_estimado', 'valor_total', 'tem_resultado', 'situacao',
    ];

    protected $casts = ['tem_resultado' => 'boolean'];

    public function resultados(): HasMany
    {
        return $this->hasMany(Resultado::class, 'item_id');
    }
}
