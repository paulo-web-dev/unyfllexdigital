<?php

namespace App\Models\DadosGerenciais;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Valor considerado (§7.1): uma linha por contratação/contrato avulso × fornecedor. Base de todos os totais. */
class Valor extends Model
{
    public const FONTES = [
        'contrato' => 'Contrato/empenho', 'resultado' => 'Resultado homologado', 'homologado' => 'Homologado (sem fornecedor)', 'estimado' => 'Só estimado',
    ];

    protected $table = 'dg_valores';

    protected $fillable = [
        'origem_tipo', 'origem_id', 'codigo_ibge', 'orgao_id', 'ano', 'fornecedor_id', 'tipo_pessoa', 'categoria', 'valor', 'fonte_valor', 'is_unyflex',
    ];

    protected $casts = ['is_unyflex' => 'boolean', 'valor' => 'decimal:2', 'ano' => 'integer'];

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class, 'fornecedor_id');
    }
}
