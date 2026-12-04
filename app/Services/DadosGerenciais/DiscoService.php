<?php

namespace App\Services\DadosGerenciais;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Espaço em disco para as coletas em lote (Fase 1.1, CONTEXTO §13.7).
 *
 * - Antes de criar ou retomar um lote (e antes de a fila despachar uma parte nova), o espaço livre
 *   do disco de DADOS_DISCO_CAMINHO (padrão: a pasta da aplicação) precisa ficar acima dos DOIS
 *   mínimos: DADOS_DISCO_MIN_PCT (15%) e DADOS_DISCO_MIN_GB (5 GB). Abaixo de qualquer um, recusa.
 * - Se não der para medir, recusa também (falha fechada); DADOS_DISCO_VERIFICAR=false desliga.
 * - O caminho medido precisa estar no MESMO disco do datadir do MySQL (em produção o código e o
 *   MySQL estão no mesmo host; se o MySQL for para outro disco/servidor, aponte o caminho para lá).
 * - tabelas(): tamanho atual das tabelas dg_ (information_schema, com as estatísticas atualizadas
 *   na hora quando o MySQL 8 permite; linhas do InnoDB são aproximadas).
 */
class DiscoService
{
    public function caminho(): string
    {
        return (string) (config('dados_gerenciais.disco.caminho') ?: base_path());
    }

    /** @return array{livre: float, total: float}|null bytes; null = não deu para medir */
    protected function espaco(string $caminho): ?array
    {
        $livre = @disk_free_space($caminho);
        $total = @disk_total_space($caminho);
        if ($livre === false || $total === false || $total <= 0) {
            return null;
        }

        return ['livre' => (float) $livre, 'total' => (float) $total];
    }

    public function situacao(): array
    {
        $verificar = (bool) config('dados_gerenciais.disco.verificar', true);
        $minPct = (float) config('dados_gerenciais.disco.minimo_percentual', 15);
        $minGb = (float) config('dados_gerenciais.disco.minimo_gb', 5);
        $caminho = $this->caminho();
        $e = $this->espaco($caminho);

        $s = [
            'verificar' => $verificar, 'caminho' => $caminho, 'medido' => $e !== null,
            'livre' => $e['livre'] ?? null, 'total' => $e['total'] ?? null,
            'pct_livre' => $e ? $e['livre'] / $e['total'] * 100 : null,
            'min_pct' => $minPct, 'min_bytes' => $minGb * 1024 ** 3,
            'suficiente' => true, 'motivo' => null,
        ];
        if (! $e) {
            $s['suficiente'] = ! $verificar;
            $s['motivo'] = 'não foi possível medir o espaço livre em '.$caminho.' (ajuste DADOS_DISCO_CAMINHO)';
        } elseif ($s['pct_livre'] < $minPct || $s['livre'] < $s['min_bytes']) {
            $s['suficiente'] = ! $verificar;
            $s['motivo'] = 'disco com '.self::bytes($s['livre']).' livres ('.number_format($s['pct_livre'], 1, ',', '.').'%), abaixo do mínimo de '
                .number_format($minPct, 0, ',', '.').'% e '.number_format($minGb, 0, ',', '.').' GB';
        }

        return $s;
    }

    /** Recusa (InvalidArgumentException) quando o espaço livre está abaixo do mínimo. */
    public function exigir(string $acao): void
    {
        $s = $this->situacao();
        if (! $s['suficiente']) {
            throw new InvalidArgumentException('Não é possível '.$acao.': '.$s['motivo'].'. Libere espaço antes de continuar.');
        }
    }

    /** Motivo do bloqueio da fila, ou null se há espaço (ou a verificação está desligada). */
    public function bloqueio(): ?string
    {
        $s = $this->situacao();

        return $s['suficiente'] ? null : $s['motivo'];
    }

    /** @return array{tabelas: array<int, object>, total: int} */
    public function tabelas(): array
    {
        try {
            try {
                DB::statement('SET SESSION information_schema_stats_expiry = 0');
            } catch (Throwable) {
                // MySQL < 8 / MariaDB: sem a variável; os números podem estar defasados.
            }
            $linhas = DB::select(
                "SELECT TABLE_NAME AS tabela, COALESCE(TABLE_ROWS, 0) AS linhas, COALESCE(DATA_LENGTH, 0) AS dados, COALESCE(INDEX_LENGTH, 0) AS indices
                   FROM information_schema.TABLES
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'dg\\_%'
                  ORDER BY (COALESCE(DATA_LENGTH, 0) + COALESCE(INDEX_LENGTH, 0)) DESC, TABLE_NAME"
            );
        } catch (Throwable) {
            return ['tabelas' => [], 'total' => 0];
        }
        $total = 0;
        foreach ($linhas as $l) {
            $l->linhas = (int) $l->linhas;
            $l->dados = (int) $l->dados;
            $l->indices = (int) $l->indices;
            $l->total = $l->dados + $l->indices;
            $total += $l->total;
        }

        return ['tabelas' => $linhas, 'total' => $total];
    }

    public static function bytes(?float $b): string
    {
        if ($b === null) {
            return '—';
        }
        foreach (['B', 'KB', 'MB', 'GB', 'TB'] as $i => $u) {
            if ($b < 1024 ** ($i + 1) || $u === 'TB') {
                $v = $b / 1024 ** $i;

                return number_format($v, $i === 0 || $v >= 100 ? 0 : 1, ',', '.').' '.$u;
            }
        }

        return '—';
    }
}
