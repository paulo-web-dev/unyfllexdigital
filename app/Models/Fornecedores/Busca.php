<?php

namespace App\Models\Fornecedores;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Busca de contratações no PNCP (Fase 1). Status: pendente → em_andamento → concluida | erro.
 * "Travada" é derivado: em_andamento (ou pendente já disparada) sem lote há mais de N minutos.
 *
 * progresso (JSON): { "<modalidade>": { "pagina": int, "total": int, "ok": bool } }
 */
class Busca extends Model
{
    public const PENDENTE = 'pendente';

    public const EM_ANDAMENTO = 'em_andamento';

    public const CONCLUIDA = 'concluida';

    public const ERRO = 'erro';

    protected $table = 'forn_buscas';

    protected $fillable = [
        'usuario_id', 'alvo_id', 'fonte', 'endpoint', 'uf', 'codigo_ibge', 'municipio_nome', 'data_inicial', 'data_final',
        'modalidade', 'modalidades', 'progresso', 'status', 'erro_mensagem', 'ultima_pagina_processada',
        'total_paginas', 'total_contratacoes', 'total_empresas_novas', 'iniciada_em', 'ultimo_lote_em', 'concluida_em',
    ];

    protected $casts = [
        'data_inicial' => 'date',
        'data_final' => 'date',
        'modalidade' => 'integer',
        'modalidades' => 'array',
        'progresso' => 'array',
        'ultima_pagina_processada' => 'integer',
        'total_paginas' => 'integer',
        'total_contratacoes' => 'integer',
        'total_empresas_novas' => 'integer',
        'iniciada_em' => 'datetime',
        'ultimo_lote_em' => 'datetime',
        'concluida_em' => 'datetime',
    ];

    public function alvo(): BelongsTo
    {
        return $this->belongsTo(Alvo::class, 'alvo_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function contratacoes(): BelongsToMany
    {
        // Todas as contratações que esta busca trouxe (inclusive as já encontradas por outra busca).
        return $this->belongsToMany(Contratacao::class, 'forn_busca_contratacoes', 'busca_id', 'contratacao_id');
    }

    public function execucoes(): HasMany
    {
        return $this->hasMany(Execucao::class, 'referencia_id')->where('referencia_tipo', 'busca');
    }

    public function estaAberta(): bool
    {
        return in_array($this->status, [self::PENDENTE, self::EM_ANDAMENTO], true);
    }

    /** Sem lote (ou sem início) há mais que o limite configurado. */
    public function estaTravada(): bool
    {
        if (! $this->estaAberta()) {
            return false;
        }
        $ref = $this->ultimo_lote_em ?? $this->iniciada_em ?? $this->updated_at;

        return $ref !== null && $ref->lt(now()->subMinutes((int) config('fornecedores.busca_travada_minutos', 30)));
    }

    public function scopeTravadas(Builder $q): Builder
    {
        $limite = now()->subMinutes((int) config('fornecedores.busca_travada_minutos', 30));

        return $q->whereIn('status', [self::PENDENTE, self::EM_ANDAMENTO])
            ->whereRaw('COALESCE(ultimo_lote_em, iniciada_em, updated_at) < ?', [$limite]);
    }

    /** Lista efetiva de modalidades percorridas. */
    public function listaModalidades(): array
    {
        $lista = $this->modalidades ?: ($this->modalidade ? [$this->modalidade] : config('fornecedores.pncp.modalidades_padrao'));

        return array_values(array_map('intval', $lista));
    }

    public function modalidadeLabel(): string
    {
        $nomes = config('fornecedores.pncp.modalidades');
        if ($this->modalidade) {
            return $nomes[$this->modalidade] ?? "Modalidade {$this->modalidade}";
        }

        return 'Padrão ('.implode(', ', $this->listaModalidades()).')';
    }

    /** Percentual estimado: páginas processadas / total conhecido (modalidades sem total contam como 0/1). */
    public function percentual(): int
    {
        if ($this->status === self::CONCLUIDA) {
            return 100;
        }
        $feito = 0;
        $total = 0;
        foreach ($this->listaModalidades() as $m) {
            $p = $this->progresso[(string) $m] ?? null;
            if (! $p) {
                $total += 1;

                continue;
            }
            $t = max(1, (int) ($p['total'] ?? 0));
            $total += $t;
            $feito += ! empty($p['ok']) ? $t : min($t, (int) ($p['pagina'] ?? 0));
        }

        return $total > 0 ? (int) floor(100 * $feito / $total) : 0;
    }

    public function localLabel(): string
    {
        return trim(($this->municipio_nome ?: 'UF inteira').' / '.$this->uf);
    }
}
