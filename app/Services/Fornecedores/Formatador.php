<?php

namespace App\Services\Fornecedores;

use Carbon\Carbon;
use DateTimeInterface;
use Throwable;

/** Formatação pt-BR usada nas telas do ambiente Fornecedores. */
class Formatador
{
    /** 27/11/2026 */
    public static function data($valor, string $vazio = '—'): string
    {
        $c = self::carbon($valor);

        return $c ? $c->format('d/m/Y') : $vazio;
    }

    /** 27/11/2026 14:05 */
    public static function dataHora($valor, string $vazio = '—'): string
    {
        $c = self::carbon($valor);

        return $c ? $c->format('d/m/Y H:i') : $vazio;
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
