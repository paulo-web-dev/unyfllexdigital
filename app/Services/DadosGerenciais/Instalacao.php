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

    /** Fase 1.1 (003_fase1_1.sql): lotes, fila, 429, mercado por UF, regiões e cobertura. */
    public const FASE11 = ['dg_coleta_lotes', 'dg_fila_estado', 'dg_pncp_429'];

    public const FASE11_COLUNAS = [
        'dg_coletas' => ['lote_id', 'uf', 'mes', 'tentativas', 'proxima_tentativa_em', 'pncp_429'],
        'dg_municipios' => ['mesorregiao_id', 'microrregiao_id'],
        'dg_resumos_municipio_ano' => ['cobertura'],
        'dg_fila_estado' => ['ultima_volta_em'],
    ];

    private static array $cache = [];

    private static array $colunas = [];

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
        self::$colunas = [];
    }

    public static function coluna(string $tabela, string $coluna): bool
    {
        $k = $tabela.'.'.$coluna;
        if (! array_key_exists($k, self::$colunas)) {
            try {
                self::$colunas[$k] = self::tem($tabela) && Schema::hasColumn($tabela, $coluna);
            } catch (Throwable) {
                self::$colunas[$k] = false;
            }
        }

        return self::$colunas[$k];
    }

    /** Coleta em lote com fila, coleta de mercado por UF, regiões e cobertura (003_fase1_1.sql). */
    public static function fase11(): bool
    {
        if (! self::fase1() || ! self::todas(self::FASE11)) {
            return false;
        }
        foreach (self::FASE11_COLUNAS as $tabela => $cols) {
            foreach ($cols as $c) {
                if (! self::coluna($tabela, $c)) {
                    return false;
                }
            }
        }

        return true;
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
        return array_values(array_filter(array_merge(self::FASE0, self::FASE1, self::FASE11), fn ($t) => ! self::tem($t)));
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
