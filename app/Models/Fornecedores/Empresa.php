<?php

namespace App\Models\Fornecedores;

use App\Services\Fornecedores\Formatador;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Empresa (pessoa jurídica) fornecedora. Chave natural: cnpj (14 dígitos, DV validado).
 * Enriquecimento (Fase 2): status pendente → processando → ok | erro | nao_encontrado.
 * NUNCA guardar quadro societário (QSA) nem dados de pessoa física (LGPD).
 */
class Empresa extends Model
{
    public const ENRIQ_PENDENTE = 'pendente';

    public const ENRIQ_PROCESSANDO = 'processando';

    public const ENRIQ_OK = 'ok';

    public const ENRIQ_ERRO = 'erro';

    public const ENRIQ_NAO_ENCONTRADO = 'nao_encontrado';

    protected $table = 'forn_empresas';

    protected $fillable = [
        'cnpj', 'razao_social', 'nome_fantasia', 'situacao_cadastral', 'cnae_principal', 'cnae_descricao',
        'porte', 'natureza_juridica', 'uf', 'municipio', 'codigo_ibge', 'data_abertura',
        'telefone', 'telefone2', 'telefone_invalido', 'telefone2_invalido', 'email', 'is_mei',
        'enriquecida_em', 'enriquecimento_status', 'enriquecimento_tentativas', 'fonte_enriquecimento',
        'enriquecimento_erro', 'enriquecimento_solicitado_em', 'enriquecimento_reservado_em',
        'ultima_perda_ata_em', // Fase 3B
        'razao_social_provisoria', // LP (007): nome digitado na pré-inscrição até chegar o dado oficial
    ];

    protected $casts = [
        'data_abertura' => 'date',
        'is_mei' => 'boolean',
        'telefone_invalido' => 'boolean',
        'telefone2_invalido' => 'boolean',
        'enriquecida_em' => 'datetime',
        'enriquecimento_tentativas' => 'integer',
        'enriquecimento_solicitado_em' => 'datetime',
        'enriquecimento_reservado_em' => 'datetime',
        'ultima_perda_ata_em' => 'date',
        'razao_social_provisoria' => 'boolean',
    ];

    /** Inabilitada/desclassificada (lido em ata) dentro da janela de "perdeu recentemente". */
    public function perdeuRecentemente(?int $dias = null): bool
    {
        $data = $this->ultima_perda_ata_em;
        if (! $data) {
            return false;
        }
        $dias ??= (int) app(\App\Services\Fornecedores\ConfigService::class)->get('perdedor_recente_dias');

        return $data->gte(\App\Services\Fornecedores\Tempo::agora()->startOfDay()->subDays(max(1, $dias)));
    }

    public function participacoes(): HasMany
    {
        return $this->hasMany(Participacao::class, 'empresa_id');
    }

    public function lead(): HasOne
    {
        return $this->hasOne(Lead::class, 'empresa_id');
    }

    public function cnpjFormatado(): string
    {
        return Formatador::cnpj($this->cnpj);
    }

    public function nomeExibicao(): string
    {
        return $this->nome_fantasia ?: ($this->razao_social ?: $this->cnpjFormatado());
    }

    /** Telefones utilizáveis (não marcados como inválidos), na ordem de preferência. */
    public function telefonesValidos(): array
    {
        $lista = [];
        if ($this->telefone && ! $this->telefone_invalido) {
            $lista[] = $this->telefone;
        }
        if ($this->telefone2 && ! $this->telefone2_invalido && $this->telefone2 !== $this->telefone) {
            $lista[] = $this->telefone2;
        }

        return $lista;
    }

    public function telefonePrincipal(): ?string
    {
        return $this->telefonesValidos()[0] ?? null;
    }

    public function temTelefoneValido(): bool
    {
        return $this->telefonePrincipal() !== null;
    }

    /** null = não enriquecida (não dá para afirmar). */
    public function estaAtiva(): ?bool
    {
        if (! $this->situacao_cadastral) {
            return null;
        }

        return mb_strtoupper(trim($this->situacao_cadastral)) === 'ATIVA';
    }

    public function scopeComTelefoneValido(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w
            ->where(fn ($a) => $a->whereNotNull('telefone')->where('telefone', '<>', '')->where('telefone_invalido', false))
            ->orWhere(fn ($b) => $b->whereNotNull('telefone2')->where('telefone2', '<>', '')->where('telefone2_invalido', false)));
    }
}
