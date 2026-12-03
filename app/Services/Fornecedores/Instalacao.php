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

    // Fase 3 = 005_fase3.sql (forn_documentos + colunas de fila em forn_contratacoes + documento_id).
    public const FASE3 = ['forn_documentos'];

    public const FASE3_COLUNAS = [
        'forn_contratacoes' => ['atas_status', 'atas_tentativas', 'atas_erro', 'atas_solicitado_em', 'atas_reservado_em', 'atas_processadas_em'],
        'forn_participacoes' => ['documento_id'],
    ];

    public static function fase3(): bool
    {
        if (! array_key_exists('__fase3', self::$cache)) {
            self::$cache['__fase3'] = self::fase2() && self::todas(self::FASE3) && empty(self::colunasFaltandoFase3());
        }

        return self::$cache['__fase3'];
    }

    /** Colunas da Fase 3 ainda ausentes, como "tabela.coluna". */
    public static function colunasFaltandoFase3(): array
    {
        $faltando = [];
        foreach (self::FASE3_COLUNAS as $tabela => $colunas) {
            try {
                $existentes = array_map('strtolower', Schema::getColumnListing($tabela));
            } catch (Throwable) {
                $existentes = [];
            }
            foreach (array_diff($colunas, $existentes) as $c) {
                $faltando[] = "{$tabela}.{$c}";
            }
        }

        return $faltando;
    }

    /** Conferência pós-SQL (para rodar no tinker depois do 005). */
    public static function diagnosticoFase3(): array
    {
        return [
            'ok' => self::fase3(),
            'fase2' => self::fase2(),
            'tabelas_faltando' => array_values(array_filter(self::FASE3, fn ($t) => ! self::tem($t))),
            'colunas_faltando' => self::colunasFaltandoFase3(),
        ];
    }

    // Fase 3B = 006_fase3b.sql (alvos das buscas recorrentes + colunas de custo/perda/origem).
    public const FASE3B_COLUNAS = [
        'forn_buscas' => ['alvo_id', 'endpoint'],
        'forn_documentos' => ['custo_usd', 'tokens_entrada', 'tokens_saida', 'perdedores'],
        'forn_empresas' => ['ultima_perda_ata_em'],
        'forn_leads' => ['origem_documento_id'],
    ];

    public static function fase3b(): bool
    {
        if (! array_key_exists('__fase3b', self::$cache)) {
            self::$cache['__fase3b'] = self::fase3() && self::tem('forn_alvos') && empty(self::colunasFaltandoFase3b());
        }

        return self::$cache['__fase3b'];
    }

    public static function colunasFaltandoFase3b(): array
    {
        $faltando = [];
        foreach (self::FASE3B_COLUNAS as $tabela => $colunas) {
            try {
                $existentes = array_map('strtolower', Schema::getColumnListing($tabela));
            } catch (Throwable) {
                $existentes = [];
            }
            foreach (array_diff($colunas, $existentes) as $c) {
                $faltando[] = "{$tabela}.{$c}";
            }
        }

        return $faltando;
    }

    /** Conferência pós-SQL (para rodar no tinker depois do 006). */
    public static function diagnosticoFase3b(): array
    {
        return [
            'ok' => self::fase3b(),
            'fase3' => self::fase3(),
            'tabela_forn_alvos' => self::tem('forn_alvos'),
            'colunas_faltando' => self::colunasFaltandoFase3b(),
        ];
    }

    // LP "Seja Fornecedor" = 007_lp_sejafornecedor.sql (lead sem empresa, etiquetas, pré-inscrições).
    public const LP = ['forn_lead_etiquetas', 'forn_lp_inscricoes'];

    public const LP_COLUNAS = [
        'forn_leads' => ['origem', 'contato_nome', 'contato_email', 'contato_whatsapp', 'contato_whatsapp_invalido',
            'empresa_nome_informada', 'cidade_informada', 'segmento_informado', 'plano_interesse', 'lp_inscrito_em'],
        'forn_empresas' => ['razao_social_provisoria'],
    ];

    /** O CRM só usa as colunas/tabelas da LP quando o 007 foi rodado (antes disso, tudo como antes). */
    public static function lp(): bool
    {
        if (! array_key_exists('__lp', self::$cache)) {
            self::$cache['__lp'] = self::fase2() && self::todas(self::LP) && empty(self::colunasFaltandoLp());
        }

        return self::$cache['__lp'];
    }

    public static function colunasFaltandoLp(): array
    {
        $faltando = [];
        foreach (self::LP_COLUNAS as $tabela => $colunas) {
            try {
                $existentes = array_map('strtolower', Schema::getColumnListing($tabela));
            } catch (Throwable) {
                $existentes = [];
            }
            foreach (array_diff($colunas, $existentes) as $c) {
                $faltando[] = "{$tabela}.{$c}";
            }
        }

        return $faltando;
    }

    /** Conferência pós-SQL (para rodar no tinker depois do 007). */
    public static function diagnosticoLp(): array
    {
        return [
            'ok' => self::lp(),
            'fase2' => self::fase2(),
            'tabelas_faltando' => array_values(array_filter(self::LP, fn ($t) => ! self::tem($t))),
            'colunas_faltando' => self::colunasFaltandoLp(),
        ];
    }

    // Propostas (008): gerador de propostas da Imersão Seja Fornecedor.
    public const PROPOSTAS = ['forn_propostas', 'forn_proposta_visualizacoes', 'forn_proposta_sequencias'];

    public const PROPOSTAS_COLUNAS = [
        'forn_leads' => ['inscricoes_vendidas', 'valor_vendido'],
    ];

    /** Menu, botões e telas de propostas só existem depois do 008 (e do 007, de que ele depende). */
    public static function propostas(): bool
    {
        if (! array_key_exists('__propostas', self::$cache)) {
            self::$cache['__propostas'] = self::lp() && self::todas(self::PROPOSTAS) && empty(self::colunasFaltandoPropostas());
        }

        return self::$cache['__propostas'];
    }

    public static function colunasFaltandoPropostas(): array
    {
        $faltando = [];
        foreach (self::PROPOSTAS_COLUNAS as $tabela => $colunas) {
            try {
                $existentes = array_map('strtolower', Schema::getColumnListing($tabela));
            } catch (Throwable) {
                $existentes = [];
            }
            foreach (array_diff($colunas, $existentes) as $c) {
                $faltando[] = "{$tabela}.{$c}";
            }
        }

        return $faltando;
    }

    /** Conferência pós-SQL (para rodar no tinker depois do 008). */
    public static function diagnosticoPropostas(): array
    {
        return [
            'ok' => self::propostas(),
            'lp' => self::lp(),
            'tabelas_faltando' => array_values(array_filter(self::PROPOSTAS, fn ($t) => ! self::tem($t))),
            'colunas_faltando' => self::colunasFaltandoPropostas(),
        ];
    }

    // Pagamentos (009): cobrança das propostas pelo Asaas.
    public const PAGAMENTOS = ['forn_pagamentos', 'forn_asaas_eventos'];

    public const PAGAMENTOS_COLUNAS = [
        'forn_leads' => ['asaas_customer_id'],
        'forn_empresas' => ['asaas_customer_id'],
    ];

    /** Página /pagar, cobranças no painel e o desvio no webhook só existem depois do 009 (e do 008). */
    public static function pagamentos(): bool
    {
        if (! array_key_exists('__pagamentos', self::$cache)) {
            self::$cache['__pagamentos'] = self::propostas() && self::todas(self::PAGAMENTOS) && empty(self::colunasFaltandoPagamentos());
        }

        return self::$cache['__pagamentos'];
    }

    public static function colunasFaltandoPagamentos(): array
    {
        $faltando = [];
        foreach (self::PAGAMENTOS_COLUNAS as $tabela => $colunas) {
            try {
                $existentes = array_map('strtolower', Schema::getColumnListing($tabela));
            } catch (Throwable) {
                $existentes = [];
            }
            foreach (array_diff($colunas, $existentes) as $c) {
                $faltando[] = "{$tabela}.{$c}";
            }
        }

        return $faltando;
    }

    /** Conferência pós-SQL (para rodar no tinker depois do 009). Não mostra a chave do Asaas. */
    public static function diagnosticoPagamentos(): array
    {
        $chave = (string) config('asaas.api_key');

        return [
            'ok' => self::pagamentos(),
            'propostas' => self::propostas(),
            'tabelas_faltando' => array_values(array_filter(self::PAGAMENTOS, fn ($t) => ! self::tem($t))),
            'colunas_faltando' => self::colunasFaltandoPagamentos(),
            'asaas_ambiente' => str_starts_with($chave, '$aact_prod_') ? 'producao' : (str_starts_with($chave, '$aact_hmlg_') ? 'sandbox' : ($chave === '' ? 'sem chave' : 'desconhecido')),
            'asaas_base_url' => (string) config('asaas.base_url'),
            'webhook_token_configurado' => (string) config('asaas.webhook_token') !== '',
        ];
    }

    // Contatos = 010_contatos.sql (vários contatos por lead).
    public const CONTATOS = ['forn_lead_contatos'];

    public const CONTATOS_COLUNAS = [
        'forn_lead_atividades' => ['contato_id', 'telefone', 'contato_rotulo'],
        'forn_propostas' => ['contato_id'],
    ];

    /** Bloco "Contatos", contato na ligação e A/C por contato só existem depois do 010 (e do 008). Sem ele, tudo como antes. */
    public static function contatos(): bool
    {
        if (! array_key_exists('__contatos', self::$cache)) {
            self::$cache['__contatos'] = self::lp() && self::propostas() && self::todas(self::CONTATOS) && empty(self::colunasFaltandoContatos());
        }

        return self::$cache['__contatos'];
    }

    public static function colunasFaltandoContatos(): array
    {
        $faltando = [];
        foreach (self::CONTATOS_COLUNAS as $tabela => $colunas) {
            try {
                $existentes = array_map('strtolower', Schema::getColumnListing($tabela));
            } catch (Throwable) {
                $existentes = [];
            }
            foreach (array_diff($colunas, $existentes) as $c) {
                $faltando[] = "{$tabela}.{$c}";
            }
        }

        return $faltando;
    }

    /** Conferência pós-SQL (para rodar no tinker depois do 010). */
    public static function diagnosticoContatos(): array
    {
        $r = [
            'ok' => self::contatos(),
            'lp' => self::lp(),
            'propostas' => self::propostas(),
            'tabelas_faltando' => array_values(array_filter(self::CONTATOS, fn ($t) => ! self::tem($t))),
            'colunas_faltando' => self::colunasFaltandoContatos(),
        ];
        if (self::tem('forn_lead_contatos')) {
            try {
                $r['contatos'] = \Illuminate\Support\Facades\DB::table('forn_lead_contatos')->count();
                $r['leads_com_contato'] = \Illuminate\Support\Facades\DB::table('forn_lead_contatos')->distinct()->count('lead_id');
                $r['leads_com_contato_da_pre_inscricao_sem_migrar'] = \Illuminate\Support\Facades\DB::table('forn_leads as l')
                    ->where(fn ($w) => $w->where('l.contato_whatsapp', '<>', '')->orWhere('l.contato_email', '<>', ''))
                    ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('forn_lead_contatos as c')->whereColumn('c.lead_id', 'l.id'))
                    ->count();
            } catch (Throwable $e) {
                $r['erro'] = $e->getMessage();
            }
        }

        return $r;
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
