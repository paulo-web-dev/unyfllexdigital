<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Etiqueta de um lead (ex.: "LP"). Única por lead + etiqueta. */
class LeadEtiqueta extends Model
{
    protected $table = 'forn_lead_etiquetas';

    protected $fillable = ['lead_id', 'etiqueta', 'criado_por'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }
}
