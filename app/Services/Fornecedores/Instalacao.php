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

    // Fase 2 = 004_fase2.sql (tabelas do CRM + colunas de enriquecimento em forn_empresas).
    public const FASE2 = ['forn_leads', 'forn_lead_atividades', 'forn_rotas', 'forn_rota_itens', 'forn_config'];

    public const FASE2_COLUNAS_EMPRESA = [
        'telefone2', 'telefone_invalido', 'telefone2_invalido', 'situacao_cadastral', 'cnae_descricao',
        'natureza_juridica', 'codigo_ibge', 'enriquecimento_status', 'enriquecimento_tentativas',
        'fonte_enriquecimento', 'enriquecimento_erro', 'enriquecimento_solicitado_em', 'enriquecimento_reservado_em',
    ];

    public static function fase2(): bool
    {
        if (! array_key_exists('__fase2', self::$cache)) {
            self::$cache['__fase2'] = self::fase1() && self::todas(self::FASE2) && empty(self::colunasFaltando());
        }

        return self::$cache['__fase2'];
    }

    /** Colunas de enriquecimento ainda ausentes em forn_empresas. */
    public static function colunasFaltando(): array
    {
        try {
            $existentes = array_map('strtolower', Schema::getColumnListing('forn_empresas'));
        } catch (Throwable) {
            return self::FASE2_COLUNAS_EMPRESA;
        }

        return array_values(array_diff(self::FASE2_COLUNAS_EMPRESA, $existentes));
    }

    /** Conferência pós-SQL (para rodar no tinker depois do 004). */
    public static function diagnosticoFase2(): array
    {
        $tabelas = [];
        foreach (array_merge(self::FASE1, self::FASE2) as $t) {
            $tabelas[$t] = self::tem($t);
        }

        return [
            'ok' => self::fase2(),
            'tabelas_faltando' => array_keys(array_filter($tabelas, fn ($v) => ! $v)),
            'colunas_faltando_forn_empresas' => self::colunasFaltando(),
        ];
    }

    /** Limpa o cache por request (testes e comandos longos). */
    public static function limpar(): void
    {
        self::$cache = [];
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
