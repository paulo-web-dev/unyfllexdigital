<?php

namespace App\Services\DadosGerenciais;

use Carbon\Carbon;
use DateTimeInterface;
use Throwable;

/** Formatação pt-BR das telas do ambiente Dados Gerenciais (datas dd/mm/aaaa, valores R$ 1.524,00). */
class Formatador
{
    /** 27/11/2026 — SEM conversão de fuso (campos DATE e datas locais do PNCP). */
    public static function data($valor, string $vazio = '—'): string
    {
        $c = self::carbon($valor);

        return $c ? $c->format('d/m/Y') : $vazio;
    }

    /** 27/11/2026 14:05 — TIMESTAMP da aplicação (UTC) convertido para Brasília. */
    public static function dataHora($valor, string $vazio = '—'): string
    {
        $c = Tempo::local(self::carbon($valor));

        return $c ? $c->format('d/m/Y H:i') : $vazio;
    }

    /** "hoje 14:05", "ontem 09:10", "27/11/2026 14:05" — timestamp da aplicação, em Brasília. */
    public static function quando($valor, string $vazio = '—'): string
    {
        $c = Tempo::local(self::carbon($valor));
        if (! $c) {
            return $vazio;
        }
        $hoje = Tempo::agora()->startOfDay();
        $dia = $c->copy()->startOfDay();
        $hora = $c->format('H:i');

        return match (true) {
            $dia->equalTo($hoje) => "hoje {$hora}",
            $dia->equalTo($hoje->copy()->subDay()) => "ontem {$hora}",
            default => $c->format('d/m/Y H:i'),
        };
    }

    /** R$ 1.524,00 */
    public static function moeda($valor, string $vazio = '—'): string
    {
        if ($valor === null || $valor === '') {
            return $vazio;
        }

        return 'R$ '.number_format((float) $valor, 2, ',', '.');
    }

    /** R$ 1,5 mi / R$ 820 mil / R$ 950,00 — para cards e eixos de gráfico. */
    public static function moedaCurta($valor, string $vazio = '—'): string
    {
        if ($valor === null || $valor === '') {
            return $vazio;
        }
        $v = (float) $valor;
        $abs = abs($v);

        return match (true) {
            $abs >= 1_000_000_000 => 'R$ '.number_format($v / 1_000_000_000, 1, ',', '.').' bi',
            $abs >= 1_000_000 => 'R$ '.number_format($v / 1_000_000, 1, ',', '.').' mi',
            $abs >= 10_000 => 'R$ '.number_format($v / 1_000, 0, ',', '.').' mil',
            default => self::moeda($v),
        };
    }

    /** 12.345 */
    public static function numero($valor, int $casas = 0): string
    {
        return number_format((float) $valor, $casas, ',', '.');
    }

    /** 12,5% (null/divisão por zero → vazio). */
    public static function percentual(?float $parte, ?float $todo, string $vazio = '—', int $casas = 1): string
    {
        if ($parte === null || ! $todo) {
            return $vazio;
        }

        return number_format($parte / $todo * 100, $casas, ',', '.').'%';
    }

    /** 12.345.678/0001-90 */
    public static function cnpj(?string $cnpj): string
    {
        $d = preg_replace('/\D/', '', (string) $cnpj);
        if (strlen($d) !== 14) {
            return (string) $cnpj;
        }

        return substr($d, 0, 2).'.'.substr($d, 2, 3).'.'.substr($d, 5, 3).'/'.substr($d, 8, 4).'-'.substr($d, 12, 2);
    }

    /** 1,2 s / 3 min 20 s / 1 h 10 min */
    public static function duracao(?int $ms): string
    {
        if ($ms === null) {
            return '—';
        }
        if ($ms < 1000) {
            return $ms.' ms';
        }
        $s = intdiv($ms, 1000);
        if ($s < 60) {
            return number_format($ms / 1000, 1, ',', '.').' s';
        }
        $h = intdiv($s, 3600);
        $m = intdiv($s % 3600, 60);
        $r = $s % 60;

        return $h > 0 ? "{$h} h {$m} min" : "{$m} min {$r} s";
    }

    /** "cerca de 1 h 10 min" a partir de segundos (estimativas). */
    public static function estimativa(int $segundos): string
    {
        if ($segundos < 60) {
            return 'menos de 1 min';
        }
        $h = intdiv($segundos, 3600);
        $m = (int) round(($segundos % 3600) / 60);
        if ($m === 60) {
            $h++;
            $m = 0;
        }

        return 'cerca de '.($h > 0 ? "{$h} h".($m ? " {$m} min" : '') : "{$m} min");
    }

    private static function carbon($valor): ?Carbon
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if ($valor instanceof DateTimeInterface) {
            return Carbon::instance($valor);
        }
        try {
            return Carbon::parse($valor);
        } catch (Throwable) {
            return null;
        }
    }
}
