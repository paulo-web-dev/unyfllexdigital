<?php

namespace App\Models\DadosGerenciais;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Coleta = um município + um ano (dg_coletas).
 * status: na_fila → pendente → em_andamento → concluida | erro.  etapa: contratacoes → contratos → classificacao.
 * cursor: último ponto confirmado pelo Laravel (de onde o n8n retoma).
 */
class Coleta extends Model
{
    public const NA_FILA = 'na_fila';

    public const PENDENTE = 'pendente';

    public const EM_ANDAMENTO = 'em_andamento';

    public const CONCLUIDA = 'concluida';

    public const ERRO = 'erro';

    /** Status em que a coleta ainda ocupa o município+ano. */
    public const ATIVOS = [self::NA_FILA, self::PENDENTE, self::EM_ANDAMENTO];

    public const STATUS = [
        'na_fila' => 'Na fila', 'pendente' => 'Pendente', 'em_andamento' => 'Em andamento', 'concluida' => 'Concluída', 'erro' => 'Erro',
    ];

    public const ETAPAS = ['contratacoes' => 'Contratações', 'contratos' => 'Contratos', 'classificacao' => 'Classificação'];

    public const MODOS = ['completa' => 'Completa', 'rapida' => 'Rápida'];

    protected $table = 'dg_coletas';

    protected $fillable = [
        'usuario_id', 'execucao_id', 'codigo_ibge', 'ano', 'modo', 'status', 'etapa', 'cursor', 'grupo', 'posicao_fila',
        'erro_mensagem', 'total_contratacoes', 'total_contratos', 'total_orgaos', 'total_lotes', 'contadores',
        'iniciada_em', 'concluida_em', 'lote_recebido_em',
    ];

    protected $casts = [
        'ano' => 'integer',
        'cursor' => 'array',
        'contadores' => 'array',
        'iniciada_em' => 'datetime',
        'concluida_em' => 'datetime',
        'lote_recebido_em' => 'datetime',
        'total_contratacoes' => 'integer',
        'total_contratos' => 'integer',
        'total_orgaos' => 'integer',
        'total_lotes' => 'integer',
        'posicao_fila' => 'integer',
    ];

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'codigo_ibge', 'codigo_ibge');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function execucao(): BelongsTo
    {
        return $this->belongsTo(Execucao::class, 'execucao_id');
    }

    public function ativa(): bool
    {
        return in_array($this->status, self::ATIVOS, true);
    }

    public function travada(): bool
    {
        return self::travadaDados($this);
    }

    /** Pode ser retomada do cursor: travada ou com erro. */
    public function podeRetomar(): bool
    {
        return $this->status === self::ERRO || $this->travada();
    }

    /**
     * Pendente/em andamento sem sinal do n8n há mais de N minutos. Aceita model ou linha
     * do query builder (stdClass).
     */
    public static function travadaDados($c): bool
    {
        if (! in_array($c->status ?? null, [self::PENDENTE, self::EM_ANDAMENTO], true)) {
            return false;
        }
        $ultimo = $c->lote_recebido_em ?? $c->iniciada_em ?? $c->updated_at ?? null;
        if (! $ultimo) {
            return false;
        }
        $ultimo = $ultimo instanceof Carbon ? $ultimo : Carbon::parse($ultimo);

        return $ultimo->lt(now()->subMinutes((int) config('dados_gerenciais.coleta_travada_minutos', 30)));
    }

    /** Percentual aproximado (0–100) a partir do cursor. Contratações = 0–50%, contratos = 50–95%. */
    public function progresso(): int
    {
        if ($this->status === self::CONCLUIDA) {
            return 100;
        }
        $c = $this->cursor ?? [];
        $etapa = $c['etapa'] ?? $this->etapa;

        if ($etapa === 'contratacoes') {
            if (! isset($c['mes_idx'])) {
                return 0;
            }
            $meses = max(1, (int) ($c['total_meses'] ?? 12));
            $mods = max(1, (int) ($c['total_modalidades'] ?? 13));
            $feito = ((int) $c['mes_idx'] * $mods) + (int) ($c['modalidade_idx'] ?? 0) + 1;

            return (int) min(50, round($feito / ($meses * $mods) * 50));
        }
        if ($etapa === 'contratos') {
            $orgaos = max(1, (int) ($c['total_orgaos'] ?? ($this->total_orgaos ?: 1)));
            $meses = max(1, (int) ($c['total_meses'] ?? 15));
            $feito = (int) ($c['orgao_idx'] ?? 0) + (((int) ($c['mes_idx'] ?? -1)) + 1) / $meses;

            return (int) min(95, 50 + round($feito / $orgaos * 45));
        }

        return 97;
    }

    /** "Contratações · mês 3/12 · Pregão eletrônico · pág. 2/4" */
    public function descricaoCursor(): string
    {
        $c = $this->cursor ?? [];
        $etapa = $c['etapa'] ?? $this->etapa;
        $partes = [self::ETAPAS[$etapa] ?? $etapa];
        if ($etapa === 'contratacoes' && isset($c['mes_idx'])) {
            $partes[] = 'mês '.((int) $c['mes_idx'] + 1).'/'.($c['total_meses'] ?? '?');
            if (isset($c['modalidade'])) {
                $partes[] = config('dados_gerenciais.pncp.modalidades.'.$c['modalidade']) ?? 'modalidade '.$c['modalidade'];
            }
        }
        if ($etapa === 'contratos' && isset($c['orgao_idx'])) {
            $partes[] = 'órgão '.((int) $c['orgao_idx'] + 1).'/'.($c['total_orgaos'] ?? '?');
            if (isset($c['mes_idx'])) {
                $partes[] = 'mês '.((int) $c['mes_idx'] + 1).'/'.($c['total_meses'] ?? '?');
            }
        }
        if (isset($c['pagina'])) {
            $partes[] = 'pág. '.$c['pagina'].(isset($c['total_paginas']) ? '/'.$c['total_paginas'] : '');
        }

        return implode(' · ', $partes);
    }

    public function contador(string $chave): int
    {
        return (int) (($this->contadores ?? [])[$chave] ?? 0);
    }
}
