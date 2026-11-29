<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Participação de uma empresa numa contratação/item.
 * Única por (empresa_id, contratacao_id, numero_item); numero_item = 0 significa a contratação inteira.
 */
class Participacao extends Model
{
    public const SITUACOES = ['vencedor', 'classificado', 'inabilitado', 'desclassificado', 'participante'];

    public const ORIGEM_API = 'api_pncp';

    public const ORIGEM_ATA = 'ata_ia';

    protected $table = 'forn_participacoes';

    protected $fillable = [
        'empresa_id', 'contratacao_id', 'numero_item', 'situacao', 'motivo', 'ordem_classificacao',
        'valor_proposta', 'valor_homologado', 'origem', 'revisado_por', 'documento_id',
    ];

    protected $casts = [
        'numero_item' => 'integer',
        'ordem_classificacao' => 'integer',
        'valor_proposta' => 'decimal:2',
        'valor_homologado' => 'decimal:2',
        'documento_id' => 'integer',
        'revisado_por' => 'integer',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(Documento::class, 'documento_id');
    }

    public function contratacao(): BelongsTo
    {
        return $this->belongsTo(Contratacao::class, 'contratacao_id');
    }
}
