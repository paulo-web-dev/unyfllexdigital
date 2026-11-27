<?php

namespace App\Services\Fornecedores;

use Carbon\Carbon;
use DateTimeInterface;

/**
 * Fuso do módulo Fornecedores. O app inteiro roda em UTC (config/app.php) e NÃO é alterado:
 * os timestamps continuam gravados em UTC. Tudo o que depende de "hoje" (rota do dia,
 * agenda, atrasados, ligações de hoje, dashboard) e toda exibição de data/hora usa Brasília.
 *
 * Regra de ouro: o que vai para o banco é UTC (Tempo::paraUtc); o que vai para a tela é
 * America/Sao_Paulo (Tempo::local / Formatador).
 */
class Tempo
{
    public const TZ = 'America/Sao_Paulo';

    /** Agora, em Brasília. */
    public static function agora(): Carbon
    {
        return Carbon::now(self::TZ);
    }

    /** Data de hoje em Brasília (Y-m-d). Às 22h de Brasília ainda é "hoje", embora em UTC já seja amanhã. */
    public static function hoje(): string
    {
        return self::agora()->toDateString();
    }

    /** Início do dia (Brasília) convertido para UTC, para comparar com timestamps do banco. */
    public static function inicioDoDiaUtc(?string $dia = null): Carbon
    {
        return Carbon::parse(($dia ?? self::hoje()).' 00:00:00', self::TZ)->utc();
    }

    /** Fim exclusivo do dia (00:00 do dia seguinte, Brasília) em UTC. */
    public static function fimDoDiaUtc(?string $dia = null): Carbon
    {
        return self::inicioDoDiaUtc($dia)->addDay();
    }

    /** Converte uma data/hora digitada na tela (horário de Brasília) para UTC, para gravar. */
    public static function paraUtc(?string $local): ?Carbon
    {
        if ($local === null || trim($local) === '') {
            return null;
        }

        return Carbon::parse($local, self::TZ)->utc();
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

    /** Valor para <input type="datetime-local"> (Brasília). */
    public static function paraInput($valor): string
    {
        $c = self::local($valor);

        return $c ? $c->format('Y-m-d\TH:i') : '';
    }
}
