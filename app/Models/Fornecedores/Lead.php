<?php

namespace App\Models\Fornecedores;

use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\Provedores\Normalizador;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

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
        // Propostas (008)
        'inscricoes_vendidas', 'valor_vendido',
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
        'inscricoes_vendidas' => 'integer',
        'valor_vendido' => 'decimal:2',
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

    /** Propostas do lead. Sem orderBy padrão; para listar use propostasRecentes(). */
    public function propostas(): HasMany
    {
        return $this->hasMany(Proposta::class, 'lead_id');
    }

    public function propostasRecentes(): HasMany
    {
        return $this->propostas()->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Contatos (pessoas) do lead (010). Sem orderBy padrão; para listar use contatosOrdenados(). */
    public function contatos(): HasMany
    {
        return $this->hasMany(LeadContato::class, 'lead_id');
    }

    /** Principal primeiro, depois na ordem de cadastro. */
    public function contatosOrdenados(): HasMany
    {
        return $this->contatos()->orderByDesc('principal')->orderBy('id');
    }

    public function contatoPrincipal(): HasOne
    {
        return $this->hasOne(LeadContato::class, 'lead_id')->where('principal', true);
    }

    /**
     * Contatos do lead, principal primeiro (vazio sem o 010). Usa a relação já carregada quando houver
     * (with('contatosOrdenados') nas listas, para não consultar por lead).
     */
    public function listaContatos(): Collection
    {
        if (! Instalacao::contatos() || ! $this->exists) {
            return collect();
        }
        if ($this->relationLoaded('contatos') && ! $this->relationLoaded('contatosOrdenados')) {
            return $this->getRelation('contatos')->sortBy([['principal', 'desc'], ['id', 'asc']])->values();
        }

        return $this->contatosOrdenados; // carrega uma vez e guarda na instância
    }

    /** Contato principal (sem o 010: null). */
    public function principal(): ?LeadContato
    {
        if (! Instalacao::contatos()) {
            return null;
        }
        if ($this->relationLoaded('contatoPrincipal') && ! $this->relationLoaded('contatosOrdenados')) {
            return $this->getRelation('contatoPrincipal');
        }

        return $this->listaContatos()->firstWhere('principal', true);
    }

    /** O contato (pessoa) dono de um número, se houver. */
    public function contatoDoTelefone(?string $tel): ?LeadContato
    {
        $tel = preg_replace('/\D/', '', (string) $tel);

        return $tel === '' ? null : $this->listaContatos()->first(fn (LeadContato $c) => $c->telefone === $tel);
    }

    /** Esquece os contatos carregados (depois de criar/editar/remover). */
    public function esquecerContatos(): static
    {
        return $this->unsetRelation('contatos')->unsetRelation('contatosOrdenados')->unsetRelation('contatoPrincipal');
    }

    /** Telefones válidos da empresa (Receita/enriquecimento). */
    public function telefonesDaEmpresa(): array
    {
        return $this->empresa_id && $this->empresa ? $this->empresa->telefonesValidos() : [];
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
     * Telefones utilizáveis, na ordem de preferência, sem duplicar:
     *   com o 010: contato principal → demais contatos com telefone válido → telefones válidos da empresa;
     *   sem o 010: WhatsApp informado na LP → telefones válidos da empresa.
     * Mesma regra em SQL: ConsultaService::condicaoTelefoneValido().
     */
    public function telefonesDeContato(): array
    {
        $lista = [];
        if (Instalacao::contatos()) {
            foreach ($this->listaContatos() as $c) {
                if (($t = $c->telefoneValido()) && ! in_array($t, $lista, true)) {
                    $lista[] = $t;
                }
            }
        } elseif ($t = $this->contatoWhatsappValido()) {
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
        if (Instalacao::contatos()) {
            return ($c = $this->contatoDoTelefone($tel)) ? $c->rotulo() : 'Empresa';
        }

        return $tel === $this->contato_whatsapp ? 'WhatsApp (LP)' : 'Empresa';
    }

    /**
     * WhatsApp liberado (opt-in exigido pela Meta) depois de QUALQUER ligação registrada (inclusive
     * "não atendeu" e "caixa postal"; regra de 01/12/2026) OU quando a própria pessoa pediu contato
     * pelo WhatsApp na pré-inscrição da LP (consentimento gravado). Nunca em opt-out.
     */
    public function podeWhatsapp(): bool
    {
        if ($this->etapa === 'opt_out') {
            return false;
        }

        return $this->lp_inscrito_em !== null || $this->primeiro_atendimento_em !== null || $this->temLigacaoRegistrada();
    }

    /** Cache por instância (propriedade comum, não atributo: o save() nunca tenta gravá-la). */
    private ?bool $temLigacaoCache = null;

    /** Já existe ligação registrada (qualquer resultado). Aceita withExists(... as tem_ligacao) pré-carregado na consulta. */
    public function temLigacaoRegistrada(): bool
    {
        if ($this->temLigacaoCache !== null) {
            return $this->temLigacaoCache;
        }
        if (array_key_exists('tem_ligacao', $this->attributes)) {
            return $this->temLigacaoCache = (bool) $this->attributes['tem_ligacao'];
        }
        if (! $this->exists) {
            return false;
        }

        return $this->temLigacaoCache = LeadAtividade::where('lead_id', $this->id)->where('tipo', 'ligacao')->exists();
    }

    public function marcarLigacaoRegistrada(): void
    {
        $this->temLigacaoCache = true;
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
