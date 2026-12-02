<?php

namespace App\Models\Fornecedores;

use App\Services\Fornecedores\Tempo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Proposta comercial da Imersão Seja Fornecedor (008). O documento (web, impressão e PDF) é
 * montado SÓ a partir do snapshot, congelado na geração: mudar o config depois não altera
 * uma proposta já emitida. Regras e transições em App\Services\Fornecedores\PropostaService.
 */
class Proposta extends Model
{
    public const STATUS = [
        'rascunho' => 'Rascunho',
        'aguardando_aprovacao' => 'Aguardando aprovação',
        'pronta' => 'Pronta',
        'enviada' => 'Enviada',
        'visualizada' => 'Visualizada',
        'aceita' => 'Aceita',
        'paga' => 'Paga',
        'recusada' => 'Recusada',
        'expirada' => 'Expirada',
        'cancelada' => 'Cancelada',
    ];

    /** Ainda pode ser editada (o snapshot e o PDF são refeitos). Depois de enviada, nunca mais. */
    public const EDITAVEIS = ['rascunho', 'aguardando_aprovacao', 'pronta'];

    /** O cliente já recebeu (ou pode ter recebido) o link: documento congelado. */
    public const ENVIADAS = ['enviada', 'visualizada', 'aceita', 'paga', 'recusada', 'expirada'];

    /** Link público mostra o documento. */
    public const PUBLICAVEIS = ['pronta', 'enviada', 'visualizada', 'aceita', 'paga', 'recusada'];

    /** Vencem quando passa a validade. */
    public const EXPIRAVEIS = ['pronta', 'enviada', 'visualizada'];

    protected $table = 'forn_propostas';

    protected $fillable = [
        'numero', 'token', 'lead_id', 'consultor_id', 'criado_por', 'status', 'contato_ac', 'participantes', 'participantes_nomes',
        'valor_tabela', 'desconto_percentual', 'desconto_valor', 'valor_final', 'valor_pix', 'parcelas', 'valor_parcela',
        'validade', 'observacao', 'snapshot', 'aprovacao_status', 'aprovacao_obs', 'aprovado_por', 'aprovado_em',
        'pdf_caminho', 'pdf_bytes', 'pdf_gerado_em', 'emitida_em', 'enviada_em', 'aceita_em', 'paga_em', 'valor_pago',
        'forma_pagamento', 'recusada_em', 'motivo_recusa', 'cancelada_em', 'expirada_em', 'visualizacoes',
        'primeira_visualizacao_em', 'ultima_visualizacao_em',
    ];

    protected $hidden = ['token'];

    protected $casts = [
        'lead_id' => 'integer',
        'consultor_id' => 'integer',
        'criado_por' => 'integer',
        'participantes' => 'integer',
        'participantes_nomes' => 'array',
        'valor_tabela' => 'decimal:2',
        'desconto_percentual' => 'decimal:2',
        'desconto_valor' => 'decimal:2',
        'valor_final' => 'decimal:2',
        'valor_pix' => 'decimal:2',
        'parcelas' => 'integer',
        'valor_parcela' => 'decimal:2',
        'valor_pago' => 'decimal:2',
        'validade' => 'date',
        'snapshot' => 'array',
        'aprovado_por' => 'integer',
        'aprovado_em' => 'datetime',
        'pdf_bytes' => 'integer',
        'pdf_gerado_em' => 'datetime',
        'emitida_em' => 'datetime',
        'enviada_em' => 'datetime',
        'aceita_em' => 'datetime',
        'paga_em' => 'datetime',
        'recusada_em' => 'datetime',
        'cancelada_em' => 'datetime',
        'expirada_em' => 'datetime',
        'visualizacoes' => 'integer',
        'primeira_visualizacao_em' => 'datetime',
        'ultima_visualizacao_em' => 'datetime',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function consultor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'consultor_id');
    }

    public function aprovador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'aprovado_por');
    }

    /** Sem orderBy padrão (regra do MySQL 8 / ONLY_FULL_GROUP_BY). */
    public function registrosVisualizacao(): HasMany
    {
        return $this->hasMany(PropostaVisualizacao::class, 'proposta_id');
    }

    public function statusLabel(): string
    {
        return self::STATUS[$this->status] ?? (string) $this->status;
    }

    public function editavel(): bool
    {
        return in_array($this->status, self::EDITAVEIS, true);
    }

    public function foiEnviada(): bool
    {
        return in_array($this->status, self::ENVIADAS, true);
    }

    /** Venceu a validade (dia inteiro de Brasília) sem aceite. */
    public function venceu(): bool
    {
        return $this->validade !== null && $this->validade->toDateString() < Tempo::hoje();
    }

    public function linkPublico(): ?string
    {
        return $this->token ? route('proposta.publica', $this->token) : null;
    }

    /** Lista de nomes sem vazios. */
    public function nomes(): array
    {
        return array_values(array_filter(array_map('trim', (array) $this->participantes_nomes), fn ($n) => $n !== ''));
    }

    public function scopeAtivas(Builder $q): Builder
    {
        return $q->whereNotIn('status', ['cancelada']);
    }
}
