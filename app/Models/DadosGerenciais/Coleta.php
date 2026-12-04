<?php

namespace App\Models\DadosGerenciais;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Coleta = um município + um ano (dg_coletas), ou, no modo "mercado" (Fase 1.1), uma UF + um mês
 * (codigo_ibge vazio, uf + mes preenchidos; só dispensa e inexigibilidade, sem contratos).
 * status: na_fila → pendente → em_andamento → concluida | erro (→ reenvio automático no lote) | falhou | cancelada.
 * etapa: contratacoes → contratos → classificacao (município) | contratacoes → recalculo (mercado).
 * cursor: último ponto confirmado pelo Laravel (de onde o n8n retoma).
 */
class Coleta extends Model
{
    public const NA_FILA = 'na_fila';

    public const PENDENTE = 'pendente';

    public const EM_ANDAMENTO = 'em_andamento';

    public const CONCLUIDA = 'concluida';

    public const ERRO = 'erro';

    /** Fase 1.1: cancelada pelo usuário (sozinha ou junto com o lote). */
    public const CANCELADA = 'cancelada';

    /** Fase 1.1: coleta de lote que esgotou os reenvios automáticos. */
    public const FALHOU = 'falhou';

    /** Status em que a coleta ainda ocupa o município+ano. */
    public const ATIVOS = [self::NA_FILA, self::PENDENTE, self::EM_ANDAMENTO];

    public const STATUS = [
        'na_fila' => 'Na fila', 'pendente' => 'Pendente', 'em_andamento' => 'Em andamento', 'concluida' => 'Concluída', 'erro' => 'Erro',
        'falhou' => 'Falhou', 'cancelada' => 'Cancelada',
    ];

    public const ETAPAS = ['contratacoes' => 'Contratações', 'contratos' => 'Contratos', 'classificacao' => 'Classificação', 'recalculo' => 'Recálculo por município'];

    /** Modos da coleta de um município (o modo "mercado" só existe dentro de um lote de mercado). */
    public const MODOS = ['completa' => 'Completa', 'rapida' => 'Rápida'];

    public const MODOS_TODOS = ['completa' => 'Completa', 'rapida' => 'Rápida', 'mercado' => 'Mercado (UF)'];

    public const MESES = [1 => 'jan', 2 => 'fev', 3 => 'mar', 4 => 'abr', 5 => 'mai', 6 => 'jun', 7 => 'jul', 8 => 'ago', 9 => 'set', 10 => 'out', 11 => 'nov', 12 => 'dez'];

    protected $table = 'dg_coletas';

    protected $fillable = [
        'usuario_id', 'execucao_id', 'codigo_ibge', 'ano', 'modo', 'status', 'etapa', 'cursor', 'grupo', 'posicao_fila',
        'erro_mensagem', 'total_contratacoes', 'total_contratos', 'total_orgaos', 'total_lotes', 'contadores',
        'iniciada_em', 'concluida_em', 'lote_recebido_em',
        // Fase 1.1 (003_fase1_1.sql)
        'lote_id', 'uf', 'mes', 'tentativas', 'proxima_tentativa_em', 'pncp_429',
    ];

    protected $casts = [
        'ano' => 'integer',
        'cursor' => 'array',
        'contadores' => 'array',
        'iniciada_em' => 'datetime',
        'concluida_em' => 'datetime',
        'lote_recebido_em' => 'datetime',
        'proxima_tentativa_em' => 'datetime',
        'mes' => 'integer',
        'tentativas' => 'integer',
        'pncp_429' => 'integer',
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

    public function lote(): BelongsTo
    {
        return $this->belongsTo(ColetaLote::class, 'lote_id');
    }

    public function mercado(): bool
    {
        return $this->modo === 'mercado';
    }

    /** "Medianeira - PR" ou "Mercado PR · mar/2025". */
    public function rotulo(): string
    {
        if ($this->mercado()) {
            return 'Mercado '.$this->uf.' · '.(self::MESES[(int) $this->mes] ?? $this->mes).'/'.$this->ano;
        }

        return ($this->municipio->nome_uf ?? $this->codigo_ibge).' · '.$this->ano;
    }

    public function ativa(): bool
    {
        return in_array($this->status, self::ATIVOS, true);
    }

    public function travada(): bool
    {
        return self::travadaDados($this);
    }

    /** Pode ser retomada do cursor: travada, com erro, que falhou ou cancelada. */
    public function podeRetomar(): bool
    {
        return in_array($this->status, [self::ERRO, self::FALHOU, self::CANCELADA], true) || $this->travada();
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

        if ($this->mercado()) {
            if ($etapa === 'recalculo') {
                $total = max(1, count((array) ($c['municipios'] ?? [])));

                return (int) min(99, 90 + round((int) ($c['feitos'] ?? 0) / $total * 9));
            }
            if (! isset($c['modalidade_idx'])) {
                return 0;
            }
            $mods = max(1, (int) ($c['total_modalidades'] ?? 2));
            $pag = max(1, (int) ($c['total_paginas'] ?? 1));
            $feito = (int) $c['modalidade_idx'] + min(1, (int) ($c['pagina'] ?? 1) / $pag);

            return (int) min(90, round($feito / $mods * 90));
        }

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
        if ($this->mercado() && $etapa === 'contratacoes' && isset($c['modalidade'])) {
            $partes[] = config('dados_gerenciais.pncp.modalidades.'.$c['modalidade']) ?? 'modalidade '.$c['modalidade'];
        } elseif ($etapa === 'recalculo' && isset($c['municipios'])) {
            $partes[] = 'município '.min(count((array) $c['municipios']), (int) ($c['feitos'] ?? 0)).'/'.count((array) $c['municipios']);
        } elseif ($etapa === 'contratacoes' && isset($c['mes_idx'])) {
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
