<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cobrança de uma proposta no Asaas (009). Criada sob demanda na página /proposta/{token}/pagar:
 * uma linha por forma/parcelas escolhida. Regras em App\Services\Fornecedores\PagamentoPropostaService.
 * Valores sempre em centavos.
 */
class Pagamento extends Model
{
    public const FORMAS = ['pix' => 'Pix', 'cartao' => 'Cartão', 'boleto' => 'Boleto'];

    public const STATUS = [
        'pendente' => 'Pendente',
        'paga' => 'Paga',
        'vencida' => 'Vencida',
        'cancelada' => 'Cancelada',
        'estornada' => 'Estornada',
        'chargeback' => 'Chargeback',
        'erro' => 'Erro',
    ];

    public const ALERTAS = [
        'estorno' => 'Estorno',
        'chargeback' => 'Chargeback',
        'vencida' => 'Boleto vencido',
        'removida' => 'Removida no Asaas',
        'duplicado' => 'Pagamento em duplicidade',
        'inconsistente' => 'Pago com a proposta fora do fluxo',
    ];

    /** Formas que mapeiam no billingType do Asaas. */
    public const BILLING = ['pix' => 'PIX', 'cartao' => 'CREDIT_CARD', 'boleto' => 'BOLETO'];

    protected $table = 'forn_pagamentos';

    protected $fillable = [
        'proposta_id', 'lead_id', 'forma', 'parcelas', 'valor_centavos', 'asaas_customer_id', 'asaas_payment_id',
        'asaas_installment_id', 'invoice_url', 'external_reference', 'status_asaas', 'status', 'vencimento', 'pago_em',
        'valor_pago_centavos', 'cancelado_em', 'cancelado_por', 'motivo_cancelamento', 'pagador_nome', 'pagador_cpf_cnpj',
        'pagador_email', 'pagador_telefone', 'alerta', 'alerta_em', 'alerta_resolvido_em', 'alerta_resolvido_por', 'erro',
    ];

    protected $casts = [
        'proposta_id' => 'integer',
        'lead_id' => 'integer',
        'parcelas' => 'integer',
        'valor_centavos' => 'integer',
        'valor_pago_centavos' => 'integer',
        'vencimento' => 'date',
        'pago_em' => 'datetime',
        'cancelado_em' => 'datetime',
        'cancelado_por' => 'integer',
        'alerta_em' => 'datetime',
        'alerta_resolvido_em' => 'datetime',
        'alerta_resolvido_por' => 'integer',
    ];

    public function proposta(): BelongsTo
    {
        return $this->belongsTo(Proposta::class, 'proposta_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function formaLabel(): string
    {
        $f = self::FORMAS[$this->forma] ?? (string) $this->forma;

        return $this->forma === 'cartao' ? "{$f} {$this->parcelas}x" : $f;
    }

    public function statusLabel(): string
    {
        return self::STATUS[$this->status] ?? (string) $this->status;
    }

    public function alertaLabel(): ?string
    {
        return $this->alerta ? (self::ALERTAS[$this->alerta] ?? $this->alerta) : null;
    }

    public function alertaAberto(): bool
    {
        return $this->alerta !== null && $this->alerta_resolvido_em === null;
    }

    public function pendente(): bool
    {
        return $this->status === 'pendente';
    }
}
