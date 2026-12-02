<?php

namespace App\Models\DadosGerenciais;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Contratação (compra) publicada no PNCP (dg_contratacoes). ano = ano da publicação no PNCP. */
class Contratacao extends Model
{
    public const ORIGENS = [
        'amparo' => 'Amparo legal', 'regra' => 'Regras', 'proprio' => 'CNPJ próprio', 'ia' => 'IA',
        'manual' => 'Manual', 'padrao' => 'Sem regra', 'contratacao' => 'Herdada da contratação',
    ];

    protected $table = 'dg_contratacoes';

    protected $fillable = [
        'numero_controle_pncp', 'coleta_id', 'orgao_id', 'codigo_ibge', 'ano', 'ano_compra', 'sequencial_compra', 'modalidade_id',
        'objeto', 'informacao_complementar', 'amparo_legal_codigo', 'amparo_legal_nome', 'valor_estimado', 'valor_homologado',
        'data_publicacao', 'situacao', 'categoria', 'categoria_origem', 'categoria_confianca', 'categoria_motivo',
        'revisado_por', 'revisado_em', 'vinculo_interno', 'observacao_interna', 'payload',
    ];

    protected $casts = [
        'ano' => 'integer',
        'payload' => 'array',
        'data_publicacao' => 'datetime',
        'revisado_em' => 'datetime',
        'valor_estimado' => 'decimal:2',
        'valor_homologado' => 'decimal:2',
        'categoria_confianca' => 'decimal:2',
    ];

    public function orgao(): BelongsTo
    {
        return $this->belongsTo(Orgao::class, 'orgao_id');
    }

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'codigo_ibge', 'codigo_ibge');
    }

    public function revisor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'revisado_por');
    }

    /** Sem orderBy padrão (agregações no MySQL 8 com ONLY_FULL_GROUP_BY); para listar use itensEmOrdem(). */
    public function itens(): HasMany
    {
        return $this->hasMany(ContratacaoItem::class, 'contratacao_id');
    }

    public function itensEmOrdem(): HasMany
    {
        return $this->itens()->orderBy('numero_item');
    }

    public function resultados(): HasMany
    {
        return $this->hasMany(Resultado::class, 'contratacao_id');
    }

    public function contratos(): HasMany
    {
        return $this->hasMany(Contrato::class, 'contratacao_id');
    }

    public function valores(): HasMany
    {
        return $this->hasMany(Valor::class, 'origem_id')->where('origem_tipo', 'contratacao');
    }

    /** Link público no portal do PNCP (formato a confirmar no navegador). */
    public function linkPncp(): ?string
    {
        $p = self::partesNumero($this->numero_controle_pncp);
        $cnpj = $p['cnpj'] ?? null;
        $ano = $this->ano_compra ?: ($p['ano'] ?? null);
        $seq = $this->sequencial_compra ?: ($p['sequencial'] ?? null);
        if (! $cnpj || ! $ano || ! $seq) {
            return null;
        }

        return strtr((string) config('dados_gerenciais.pncp.link_contratacao'), ['{cnpj}' => $cnpj, '{ano}' => $ano, '{sequencial}' => (int) $seq]);
    }

    /** "76206481000158-1-000006/2026" → [cnpj, tipo, sequencial, ano]. */
    public static function partesNumero(?string $numero): array
    {
        if ($numero && preg_match('/^(\d{14})-(\d+)-(\d+)\/(\d{4})$/', trim($numero), $m)) {
            return ['cnpj' => $m[1], 'tipo' => (int) $m[2], 'sequencial' => (int) $m[3], 'ano' => (int) $m[4]];
        }

        return [];
    }

    public function modalidadeNome(): string
    {
        return config('dados_gerenciais.pncp.modalidades.'.$this->modalidade_id) ?? '—';
    }
}
