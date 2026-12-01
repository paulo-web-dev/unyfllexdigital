<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pré-inscrição recebida pela LP "Seja Fornecedor". Gravada ANTES de mexer no CRM:
 * se a criação do lead falhar, a inscrição fica com status "erro" e nada se perde.
 * Guarda o consentimento de contato pelo WhatsApp (texto exibido, data/hora e IP).
 */
class LpInscricao extends Model
{
    public const UTMS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_id', 'utm_term', 'utm_content'];

    public const RECEBIDA = 'recebida';

    public const PROCESSADA = 'processada';

    public const ERRO = 'erro';

    protected $table = 'forn_lp_inscricoes';

    protected $fillable = [
        'form_id', 'nome', 'email', 'whatsapp', 'empresa', 'cidade', 'cnpj', 'plano', 'segmento',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_id', 'utm_term', 'utm_content', 'fbclid',
        'ip', 'user_agent', 'consentimento_texto', 'consentimento_em',
        'status', 'erro', 'lead_id', 'empresa_id', 'lead_novo',
    ];

    protected $casts = [
        'consentimento_em' => 'datetime',
        'lead_novo' => 'boolean',
        'lead_id' => 'integer',
        'empresa_id' => 'integer',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function planoLabel(): string
    {
        return config("lp_sejafornecedor.planos.{$this->plano}.rotulo", (string) $this->plano);
    }

    /** UTMs preenchidas (chave → valor), para o bloco "de onde veio". */
    public function utmsPreenchidas(): array
    {
        $r = [];
        foreach (self::UTMS as $u) {
            if ((string) $this->{$u} !== '') {
                $r[$u] = $this->{$u};
            }
        }

        return $r;
    }
}
