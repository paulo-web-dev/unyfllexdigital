<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;

/**
 * Evento do webhook do Asaas que caiu no fluxo das propostas (009). event_id é UNIQUE:
 * o Asaas entrega "pelo menos uma vez", então o mesmo evento pode chegar de novo e é ignorado.
 */
class AsaasEvento extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'forn_asaas_eventos';

    protected $fillable = ['event_id', 'tipo', 'payment_id', 'pagamento_id', 'payload', 'resultado', 'processado_em'];

    protected $casts = [
        'pagamento_id' => 'integer',
        'payload' => 'array',
        'processado_em' => 'datetime',
    ];
}
