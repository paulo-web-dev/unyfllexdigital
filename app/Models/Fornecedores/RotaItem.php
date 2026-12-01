<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Item da rota: um lead a ligar. motivo_inclusao: lp | retorno | score | antigo | manual. */
class RotaItem extends Model
{
    protected $table = 'forn_rota_itens';

    protected $fillable = ['rota_id', 'lead_id', 'ordem', 'status', 'motivo_inclusao', 'atividade_id'];

    protected $casts = ['ordem' => 'integer'];

    public function rota(): BelongsTo
    {
        return $this->belongsTo(Rota::class, 'rota_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function atividade(): BelongsTo
    {
        return $this->belongsTo(LeadAtividade::class, 'atividade_id');
    }
}
