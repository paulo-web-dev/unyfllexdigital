<?php

namespace App\Models\DadosGerenciais;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Contrato ou empenho do PNCP (dg_contratos). Ligado à contratação por numero_controle_compra.
 * ano: herdado da contratação ligada; sem ligação, ano da data de assinatura.
 */
class Contrato extends Model
{
    protected $table = 'dg_contratos';

    protected $fillable = [
        'numero_controle_pncp', 'numero_controle_compra', 'contratacao_id', 'coleta_id', 'orgao_id', 'codigo_ibge', 'ano',
        'fornecedor_id', 'tipo_pessoa', 'tipo_contrato_id', 'tipo_contrato', 'numero_contrato', 'ano_contrato', 'sequencial_contrato',
        'objeto', 'valor_inicial', 'valor_global', 'data_assinatura', 'vigencia_inicio', 'vigencia_fim', 'data_publicacao',
        'categoria', 'categoria_origem', 'categoria_confianca', 'categoria_motivo', 'revisado_por', 'revisado_em', 'payload',
    ];

    protected $casts = [
        'ano' => 'integer',
        'payload' => 'array',
        'data_assinatura' => 'date',
        'vigencia_inicio' => 'date',
        'vigencia_fim' => 'date',
        'data_publicacao' => 'datetime',
        'revisado_em' => 'datetime',
        'valor_inicial' => 'decimal:2',
        'valor_global' => 'decimal:2',
        'categoria_confianca' => 'decimal:2',
    ];

    public function contratacao(): BelongsTo
    {
        return $this->belongsTo(Contratacao::class, 'contratacao_id');
    }

    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class, 'orgao_id');
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class, 'fornecedor_id');
    }

    public function revisor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'revisado_por');
    }

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'codigo_ibge', 'codigo_ibge');
    }

    public function isEmpenho(): bool
    {
        return (int) $this->tipo_contrato_id === (int) config('dados_gerenciais.pncp.tipo_contrato_empenho', 7);
    }

    /** valorGlobal; sem ele, valorInicial. */
    public function valor(): ?float
    {
        $v = $this->valor_global ?? $this->valor_inicial;

        return $v === null ? null : (float) $v;
    }

    public function linkPncp(): ?string
    {
        $p = Contratacao::partesNumero($this->numero_controle_pncp);
        $cnpj = $p['cnpj'] ?? null;
        $ano = $this->ano_contrato ?: ($p['ano'] ?? null);
        $seq = $this->sequencial_contrato ?: ($p['sequencial'] ?? null);
        if (! $cnpj || ! $ano || ! $seq) {
            return null;
        }

        return strtr((string) config('dados_gerenciais.pncp.link_contrato'), ['{cnpj}' => $cnpj, '{ano}' => $ano, '{sequencial}' => (int) $seq]);
    }
}
