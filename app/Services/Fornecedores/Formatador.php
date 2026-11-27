<?php

namespace App\Services\Fornecedores;

use Carbon\Carbon;
use DateTimeInterface;
use Throwable;

/** Formatação pt-BR usada nas telas do ambiente Fornecedores. */
class Formatador
{
    /**
     * 27/11/2026 — SEM conversão de fuso. Para campos só de data (DATE) e para datas
     * "locais" vindas do PNCP (data_publicacao, já em horário de Brasília).
     */
    public static function data($valor, string $vazio = '—'): string
    {
        $c = self::carbon($valor);

        return $c ? $c->format('d/m/Y') : $vazio;
    }

    /** 27/11/2026 — data de um TIMESTAMP da aplicação (UTC) vista em Brasília. */
    public static function dia($valor, string $vazio = '—'): string
    {
        $c = Tempo::local(self::carbon($valor));

        return $c ? $c->format('d/m/Y') : $vazio;
    }

    /** 27/11/2026 14:05 — TIMESTAMP da aplicação (UTC) convertido para Brasília. */
    public static function dataHora($valor, string $vazio = '—'): string
    {
        $c = Tempo::local(self::carbon($valor));

        return $c ? $c->format('d/m/Y H:i') : $vazio;
    }

    /** 27/11/2026 14:05 — SEM conversão (datas/horas locais do PNCP). */
    public static function dataHoraLocal($valor, string $vazio = '—'): string
    {
        $c = self::carbon($valor);

        return $c ? $c->format('d/m/Y H:i') : $vazio;
    }

    /** "hoje 14:05", "ontem 09:10", "27/11 14:05" — timestamp da aplicação, em Brasília. */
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
            $dia->equalTo($hoje->copy()->addDay()) => "amanhã {$hora}",
            $c->year === $hoje->year => $c->format('d/m H:i'),
            default => $c->format('d/m/Y H:i'),
        };
    }

    /** (41) 99999-0000 / (41) 3333-0000 */
    public static function telefone(?string $tel): string
    {
        $d = preg_replace('/\D/', '', (string) $tel);

        return match (strlen($d)) {
            11 => sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 5), substr($d, 7)),
            10 => sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 4), substr($d, 6)),
            default => (string) $tel,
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

    /** 12.345 */
    public static function numero($valor, int $casas = 0): string
    {
        return number_format((float) $valor, $casas, ',', '.');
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

    /** 1,2 s / 3 min 20 s */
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
