<?php

namespace App\Services\DadosGerenciais;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * Fuso do módulo Dados Gerenciais. O app inteiro roda em UTC (config/app.php) e NÃO é alterado:
 * timestamps da aplicação são gravados em UTC e exibidos em Brasília. Datas que vêm do PNCP
 * (publicação, assinatura) já são locais e não são convertidas.
 */
class Tempo
{
    public const TZ = 'America/Sao_Paulo';

    public static function agora(): Carbon
    {
        return Carbon::now(self::TZ);
    }

    /** Ano corrente em Brasília (às 22h de 31/12 ainda é o ano velho). */
    public static function anoAtual(): int
    {
        return (int) self::agora()->year;
    }

    /** Converte um timestamp do banco (UTC) para Brasília. */
    public static function local($valor): ?Carbon
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        $c = $valor instanceof DateTimeInterface ? Carbon::instance($valor) : Carbon::parse($valor, 'UTC');

        return $c->copy()->setTimezone(self::TZ);
    }
}
