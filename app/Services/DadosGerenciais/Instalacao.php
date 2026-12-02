<?php

namespace App\Services\DadosGerenciais;

use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Verifica se as tabelas de cada fase já foram criadas (os SQL de
 * database/dados-gerenciais são rodados à mão). Resultado guardado por request.
 */
class Instalacao
{
    public const FASE0 = [
        'dg_usuarios', 'dg_password_resets', 'dg_municipios', 'dg_cnpjs_proprios',
        'dg_regras_classificacao', 'dg_execucoes',
    ];

    public const FASE1 = [
        'dg_orgaos', 'dg_fornecedores', 'dg_coletas', 'dg_contratacoes', 'dg_contratacao_itens',
        'dg_resultados', 'dg_contratos', 'dg_valores', 'dg_resumos_municipio_ano',
    ];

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

    /** Esquece o que foi verificado (depois de rodar SQL no mesmo processo, ex.: testes). */
    public static function limpar(): void
    {
        self::$cache = [];
    }

    public static function fase0(): bool
    {
        return self::todas(self::FASE0);
    }

    public static function fase1(): bool
    {
        return self::fase0() && self::todas(self::FASE1);
    }

    /** Tabelas que faltam (para diagnóstico na tela de Integrações). */
    public static function faltando(): array
    {
        return array_values(array_filter(array_merge(self::FASE0, self::FASE1), fn ($t) => ! self::tem($t)));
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
