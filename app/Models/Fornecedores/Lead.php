<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Lead = empresa trabalhável pelo comercial. Uma empresa, um lead (UNIQUE empresa_id). */
class Lead extends Model
{
    public const ETAPAS = [
        'novo' => 'Novo',
        'em_rota' => 'Em rota',
        'contatado' => 'Contatado',
        'interessado' => 'Interessado',
        'proposta' => 'Proposta',
        'matriculado' => 'Matriculado',
        'perdido' => 'Perdido',
        'opt_out' => 'Opt-out',
    ];

    /** Etapas que não entram em rota, distribuição nem são "trabalháveis". */
    public const ETAPAS_FECHADAS = ['perdido', 'matriculado', 'opt_out'];

    protected $table = 'forn_leads';

    protected $fillable = [
        'empresa_id', 'origem_documento_id', 'etapa', 'score', 'motivo_score', 'responsavel_id', 'proxima_acao_em', 'motivo_perda',
        'valor_potencial', 'ultimo_contato_em', 'primeiro_atendimento_em', 'etapa_alterada_em',
    ];

    protected $casts = [
        'score' => 'integer',
        'responsavel_id' => 'integer',
        'proxima_acao_em' => 'datetime',
        'valor_potencial' => 'decimal:2',
        'ultimo_contato_em' => 'datetime',
        'primeiro_atendimento_em' => 'datetime',
        'etapa_alterada_em' => 'datetime',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'responsavel_id');
    }

    public function atividades(): HasMany
    {
        return $this->hasMany(LeadAtividade::class, 'lead_id');
    }

    public function etapaLabel(): string
    {
        return self::ETAPAS[$this->etapa] ?? $this->etapa;
    }

    /** WhatsApp só depois de pelo menos uma ligação atendida (opt-in exigido pela Meta). */
    public function podeWhatsapp(): bool
    {
        return $this->primeiro_atendimento_em !== null && $this->etapa !== 'opt_out';
    }

    public function scopeAbertos(Builder $q): Builder
    {
        return $q->whereNotIn('etapa', self::ETAPAS_FECHADAS);
    }

    public function scopeSemOptOut(Builder $q): Builder
    {
        return $q->where('etapa', '<>', 'opt_out');
    }
}
