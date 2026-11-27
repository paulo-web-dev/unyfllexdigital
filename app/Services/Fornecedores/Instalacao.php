<?php

namespace App\Services\Fornecedores;

use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Verifica se as tabelas de cada fase já foram criadas (os SQL de
 * database/fornecedores são rodados à mão). Resultado guardado por request.
 */
class Instalacao
{
    public const FASE0 = ['forn_usuarios', 'forn_password_resets'];

    // Fase 1 = 002_fase1.sql + 003_fase1_ajustes.sql (forn_busca_contratacoes).
    public const FASE1 = ['forn_buscas', 'forn_contratacoes', 'forn_contratacao_itens', 'forn_empresas', 'forn_participacoes', 'forn_execucoes', 'forn_busca_contratacoes'];

    private static array $cache = [];

    public static function tem(string $tabela): bool
    {
        if (! array_key_exists($tabela, self::$cache)) {
            try {
                self::$cache[$tabela] = Schema::hasTable($tabela);
            } catch (Throwable) {
                self::$cache[$tabela] = false;
            }
        }

        return self::$cache[$tabela];
    }

    public static function fase0(): bool
    {
        return self::todas(self::FASE0);
    }

    public static function fase1(): bool
    {
        return self::todas(self::FASE1);
    }

    private static function todas(array $tabelas): bool
    {
        foreach ($tabelas as $t) {
            if (! self::tem($t)) {
                return false;
            }
        }

        return true;
    }
}
