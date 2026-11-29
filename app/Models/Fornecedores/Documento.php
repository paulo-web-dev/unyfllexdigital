<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Anexo do PNCP candidato a ata (Fase 3). Único por (contratacao_id, sequencial_documento).
 * O arquivo fica em storage/app/{config fornecedores.atas.pasta} (fora de public/).
 */
class Documento extends Model
{
    public const AGUARDANDO = 'aguardando';

    public const EXTRAIDO = 'extraido';

    public const SEM_PARTICIPANTES = 'sem_participantes';

    public const IGNORADO = 'ignorado';

    public const DUPLICADO = 'duplicado';

    public const ERRO = 'erro';

    /** Status que encerram o documento (erro só encerra quando esgota as tentativas). */
    public const FINAIS = [self::EXTRAIDO, self::SEM_PARTICIPANTES, self::IGNORADO, self::DUPLICADO];

    public const REVISAO_NAO_REQUER = 'nao_requer';

    public const REVISAO_PENDENTE = 'pendente';

    public const REVISAO_APROVADO = 'aprovado';

    public const REVISAO_REJEITADO = 'rejeitado';

    public const STATUS_ROTULOS = [
        self::AGUARDANDO => 'Aguardando',
        self::EXTRAIDO => 'Extraído',
        self::SEM_PARTICIPANTES => 'Sem participantes',
        self::IGNORADO => 'Ignorado',
        self::DUPLICADO => 'Duplicado',
        self::ERRO => 'Erro',
    ];

    public const REVISAO_ROTULOS = [
        self::REVISAO_NAO_REQUER => 'Não requer',
        self::REVISAO_PENDENTE => 'Pendente',
        self::REVISAO_APROVADO => 'Aprovado',
        self::REVISAO_REJEITADO => 'Rejeitado',
    ];

    protected $table = 'forn_documentos';

    protected $fillable = [
        'contratacao_id', 'sequencial_documento', 'tipo_documento_id', 'tipo', 'titulo', 'url_origem', 'caminho',
        'tamanho_bytes', 'hash_sha256', 'duplicado_de', 'tem_texto', 'ocr_usado', 'status_extracao', 'tentativas',
        'erro', 'tipo_identificado', 'json_extraido', 'alteracoes', 'totais', 'execucao_ia_id', 'custo_usd', 'tokens_entrada', 'tokens_saida', 'perdedores', 'revisao_status',
        'revisao_motivo', 'revisado_por', 'revisado_em', 'extraido_em',
    ];

    protected $casts = [
        'sequencial_documento' => 'integer',
        'tipo_documento_id' => 'integer',
        'tamanho_bytes' => 'integer',
        'duplicado_de' => 'integer',
        'tem_texto' => 'boolean',
        'ocr_usado' => 'boolean',
        'tentativas' => 'integer',
        'json_extraido' => 'array',
        'alteracoes' => 'array',
        'totais' => 'array',
        'execucao_ia_id' => 'integer',
        'custo_usd' => 'decimal:6',
        'tokens_entrada' => 'integer',
        'tokens_saida' => 'integer',
        'perdedores' => 'integer',
        'revisado_por' => 'integer',
        'revisado_em' => 'datetime',
        'extraido_em' => 'datetime',
    ];

    public function contratacao(): BelongsTo
    {
        return $this->belongsTo(Contratacao::class, 'contratacao_id');
    }

    public function revisor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'revisado_por');
    }

    public function execucaoIa(): BelongsTo
    {
        return $this->belongsTo(Execucao::class, 'execucao_ia_id');
    }

    /** Participações gravadas por este documento — sem ordenação (segura para agregar). */
    public function participacoes(): HasMany
    {
        return $this->hasMany(Participacao::class, 'documento_id');
    }

    public function finalizado(int $maxTentativas): bool
    {
        return in_array($this->status_extracao, self::FINAIS, true)
            || ($this->status_extracao === self::ERRO && $this->tentativas >= $maxTentativas);
    }

    public function statusLabel(): string
    {
        return self::STATUS_ROTULOS[$this->status_extracao] ?? (string) $this->status_extracao;
    }

    public function revisaoLabel(): string
    {
        return self::REVISAO_ROTULOS[$this->revisao_status] ?? (string) $this->revisao_status;
    }

    public function tituloExibicao(): string
    {
        return $this->titulo ?: 'Documento '.$this->sequencial_documento;
    }
}
