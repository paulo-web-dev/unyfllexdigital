<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Contratação publicada no PNCP. Chave natural: numero_controle_pncp. */
class Contratacao extends Model
{
    protected $table = 'forn_contratacoes';

    protected $fillable = [
        'numero_controle_pncp', 'busca_id', 'orgao_cnpj', 'orgao_nome', 'ano_compra', 'sequencial_compra',
        'uf', 'municipio', 'codigo_ibge', 'modalidade', 'modalidade_nome', 'objeto', 'valor_estimado',
        'valor_homologado', 'data_publicacao', 'situacao', 'atas_processadas', 'payload',
        // Fase 3 (005_fase3.sql)
        'atas_status', 'atas_tentativas', 'atas_erro', 'atas_solicitado_em', 'atas_reservado_em', 'atas_processadas_em',
    ];

    public const ATAS_ROTULOS = [
        'pendente' => 'Na fila',
        'processando' => 'Processando',
        'ok' => 'Processadas',
        'sem_ata' => 'Sem ata no PNCP',
        'erro' => 'Erro',
        'pulada' => 'Pulada (sistema)', // Fase 3B: sistema que publica ata só com o vencedor
    ];

    protected $casts = [
        'ano_compra' => 'integer',
        'sequencial_compra' => 'integer',
        'modalidade' => 'integer',
        'valor_estimado' => 'decimal:2',
        'valor_homologado' => 'decimal:2',
        'data_publicacao' => 'datetime',
        'atas_processadas' => 'boolean',
        'payload' => 'array',
        'atas_tentativas' => 'integer',
        'atas_solicitado_em' => 'datetime',
        'atas_reservado_em' => 'datetime',
        'atas_processadas_em' => 'datetime',
    ];

    /** Primeira busca que encontrou esta contratação. */
    public function busca(): BelongsTo
    {
        return $this->belongsTo(Busca::class, 'busca_id');
    }

    /** Todas as buscas que trouxeram esta contratação (forn_busca_contratacoes). */
    public function buscas(): BelongsToMany
    {
        return $this->belongsToMany(Busca::class, 'forn_busca_contratacoes', 'contratacao_id', 'busca_id');
    }

    /** Filtra contratações vinculadas a uma busca. */
    public function scopeDaBusca($query, int $buscaId)
    {
        return $query->whereExists(fn ($q) => $q->from('forn_busca_contratacoes as bc')
            ->whereColumn('bc.contratacao_id', 'forn_contratacoes.id')
            ->where('bc.busca_id', $buscaId));
    }

    /** Itens SEM ordenação (segura para agregações no MySQL 8 com ONLY_FULL_GROUP_BY). */
    public function itens(): HasMany
    {
        return $this->hasMany(ContratacaoItem::class, 'contratacao_id');
    }

    /** Itens por número — só para listar/iterar, nunca para agregar. */
    public function itensEmOrdem(): HasMany
    {
        return $this->itens()->orderBy('numero_item');
    }

    public function participacoes(): HasMany
    {
        return $this->hasMany(Participacao::class, 'contratacao_id');
    }

    /** Documentos (anexos candidatos a ata) — sem ordenação (segura para agregar). */
    public function documentos(): HasMany
    {
        return $this->hasMany(Documento::class, 'contratacao_id');
    }

    /** Página da contratação no portal do PNCP. */
    public function urlPncp(): ?string
    {
        if (! $this->orgao_cnpj || ! $this->ano_compra || ! $this->sequencial_compra) {
            return null;
        }

        return "https://pncp.gov.br/app/editais/{$this->orgao_cnpj}/{$this->ano_compra}/{$this->sequencial_compra}";
    }

    public function modalidadeLabel(): string
    {
        return $this->modalidade_nome
            ?: (config('fornecedores.pncp.modalidades')[$this->modalidade] ?? ($this->modalidade ? "Modalidade {$this->modalidade}" : '—'));
    }
}
