<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Abertura do link público de uma proposta. robo = prévia de link (WhatsApp etc.): registrada, não conta. */
class PropostaVisualizacao extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'forn_proposta_visualizacoes';

    protected $fillable = ['proposta_id', 'ip', 'user_agent', 'robo'];

    protected $casts = ['robo' => 'boolean', 'proposta_id' => 'integer'];

    public function proposta(): BelongsTo
    {
        return $this->belongsTo(Proposta::class, 'proposta_id');
    }
}
