<?php

namespace App\Models\Fornecedores;

use App\Services\Fornecedores\Provedores\Normalizador;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lead = contato trabalhável pelo comercial. Uma empresa, um lead (UNIQUE empresa_id).
 * Desde a LP (007) o lead pode existir SEM empresa (empresa_id NULL): pré-inscrição sem CNPJ.
 * Nesse caso nome, cidade e telefone vêm do que a pessoa informou (contato_*, *_informada).
 * Nas telas use sempre $lead->nome_exibido, $lead->cidade_exibida e telefonesDeContato().
 */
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

    public const ORIGENS = ['pncp' => 'PNCP', 'lp' => 'LP', 'manual' => 'Manual'];

    protected $table = 'forn_leads';

    protected $fillable = [
        'empresa_id', 'origem_documento_id', 'etapa', 'score', 'motivo_score', 'responsavel_id', 'proxima_acao_em', 'motivo_perda',
        'valor_potencial', 'ultimo_contato_em', 'primeiro_atendimento_em', 'etapa_alterada_em',
        // LP (007)
        'origem', 'contato_nome', 'contato_email', 'contato_whatsapp', 'contato_whatsapp_invalido', 'empresa_nome_informada',
        'cidade_informada', 'segmento_informado', 'plano_interesse', 'lp_inscrito_em',
    ];

    protected $casts = [
        'score' => 'integer',
        'responsavel_id' => 'integer',
        'empresa_id' => 'integer',
        'proxima_acao_em' => 'datetime',
        'valor_potencial' => 'decimal:2',
        'ultimo_contato_em' => 'datetime',
        'primeiro_atendimento_em' => 'datetime',
        'etapa_alterada_em' => 'datetime',
        'contato_whatsapp_invalido' => 'boolean',
        'lp_inscrito_em' => 'datetime',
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

    /** Sem orderBy padrão (regra do MySQL 8 / ONLY_FULL_GROUP_BY). */
    public function etiquetas(): HasMany
    {
        return $this->hasMany(LeadEtiqueta::class, 'lead_id');
    }

    /** Sem orderBy padrão; para listar em ordem use inscricoesLpRecentes(). */
    public function inscricoesLp(): HasMany
    {
        return $this->hasMany(LpInscricao::class, 'lead_id');
    }

    public function inscricoesLpRecentes(): HasMany
    {
        return $this->inscricoesLp()->orderByDesc('created_at')->orderByDesc('id');
    }

    // ---------------------------------------------------------------- exibição (empresa > dados informados)

    /** Nome exibido: empresa (fantasia/razão) > empresa informada na LP > nome do contato. */
    protected function nomeExibido(): Attribute
    {
        return Attribute::get(function () {
            if ($this->empresa_id && $this->empresa) {
                return $this->empresa->nomeExibicao();
            }

            return $this->empresa_nome_informada ?: ($this->contato_nome ?: 'Lead #'.$this->id);
        });
    }

    /** Cidade exibida: município/UF da empresa > cidade informada na LP. null quando não há nada. */
    protected function cidadeExibida(): Attribute
    {
        return Attribute::get(function () {
            $e = $this->empresa_id ? $this->empresa : null;
            if ($e && $e->municipio) {
                return $e->municipio.($e->uf ? '/'.$e->uf : '');
            }
            if ($this->cidade_informada) {
                return $this->cidade_informada;
            }

            return $e?->uf ?: null;
        });
    }

    public function temEmpresa(): bool
    {
        return $this->empresa_id !== null && $this->empresa !== null;
    }

    public function ehDaLp(): bool
    {
        return $this->origem === 'lp';
    }

    // ---------------------------------------------------------------- telefones

    /** WhatsApp informado na LP, se for um número válido e não marcado como inválido. */
    public function contatoWhatsappValido(): ?string
    {
        if (! $this->contato_whatsapp || $this->contato_whatsapp_invalido) {
            return null;
        }

        return Normalizador::telefone($this->contato_whatsapp);
    }

    /**
     * Telefones utilizáveis, na ordem de preferência: primeiro o WhatsApp informado na LP
     * (contato principal), depois os telefones válidos da empresa. Sem duplicar.
     */
    public function telefonesDeContato(): array
    {
        $lista = [];
        if ($t = $this->contatoWhatsappValido()) {
            $lista[] = $t;
        }
        if ($this->empresa_id && $this->empresa) {
            foreach ($this->empresa->telefonesValidos() as $t) {
                if (! in_array($t, $lista, true)) {
                    $lista[] = $t;
                }
            }
        }

        return $lista;
    }

    public function telefonePrincipalDeContato(): ?string
    {
        return $this->telefonesDeContato()[0] ?? null;
    }

    /** Rótulo da origem de um número (para a tela de registro de contato). */
    public function origemTelefone(string $tel): string
    {
        return $tel === $this->contato_whatsapp ? 'WhatsApp (LP)' : 'Empresa';
    }

    /**
     * WhatsApp liberado depois de uma ligação atendida (opt-in exigido pela Meta) OU quando a
     * própria pessoa pediu contato pelo WhatsApp na pré-inscrição da LP (consentimento gravado).
     */
    public function podeWhatsapp(): bool
    {
        return ($this->primeiro_atendimento_em !== null || $this->lp_inscrito_em !== null) && $this->etapa !== 'opt_out';
    }

    /** Lead de LP cujo CNPJ informado está inativo na Receita: alerta na ficha, o vendedor decide. */
    public function alertaCnpjInativo(): bool
    {
        return $this->ehDaLp() && $this->temEmpresa() && $this->empresa->estaAtiva() === false;
    }

    // ---------------------------------------------------------------- etiquetas

    public function temEtiqueta(string $etiqueta): bool
    {
        return $this->relationLoaded('etiquetas')
            ? $this->etiquetas->contains('etiqueta', $etiqueta)
            : $this->etiquetas()->where('etiqueta', $etiqueta)->exists();
    }

    public function etiquetar(string $etiqueta, ?int $usuarioId = null): void
    {
        LeadEtiqueta::firstOrCreate(['lead_id' => $this->id, 'etiqueta' => mb_substr($etiqueta, 0, 40)], ['criado_por' => $usuarioId]);
        $this->unsetRelation('etiquetas');
    }

    // ---------------------------------------------------------------- etapas e escopos

    public function etapaLabel(): string
    {
        return self::ETAPAS[$this->etapa] ?? $this->etapa;
    }

    public function origemLabel(): string
    {
        return self::ORIGENS[$this->origem ?? 'pncp'] ?? (string) $this->origem;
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
