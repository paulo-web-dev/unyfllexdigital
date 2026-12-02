<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Config;
use Throwable;

/**
 * Configurações editáveis do CRM (tabela forn_config). Os padrões ficam AQUI também, então
 * o módulo funciona mesmo sem as linhas do seed. Leitura guardada por request.
 */
class ConfigService
{
    public const PADROES = [
        'score_pesos' => [
            'perdeu' => 30, 'venceu' => 10, 'participacao_12m' => 3, 'participacao_12m_max' => 20,
            'porte_me_epp' => 15, 'sede_municipio' => 10, 'sede_uf' => 5, 'telefone' => 15, 'recente_60d' => 10,
            'perdeu_recente_ata' => 25,
            'origem_lp' => 40, // pré-inscrição na LP = demanda ativa
        ],
        'motivos_perda' => ['Sem interesse', 'Sem orçamento', 'Já fez o treinamento', 'Escolheu concorrente', 'Não participa mais de licitações', 'CNPJ inativo', 'Outro'],
        'dias_sem_contato' => 15,
        'limite_por_vendedor' => 200,
        'leads_automaticos' => false,
        'leads_incluir_mei' => true,
        'meta_ligacoes_padrao' => 40,
        'enriquecer_ufs' => [],
        'sede_codigo_ibge' => '4106902',
        'sede_uf' => 'PR',
        'sede_municipio_nome' => 'Curitiba', // proximidade de lead sem empresa (cidade digitada na LP)
        // Fase 3 — atas com IA
        'atas_automatico' => false,
        'atas_amostra_percentual' => 10,
        'atas_confianca_minima' => 70,
        // Fase 3B — filtros e freios de custo das atas, lead para perdedor recente
        'atas_incluir_homologacao' => false,
        'atas_sistemas_pular' => ['AZ INFORMATICA'],
        'atas_modalidades_auto' => [6, 4],
        'atas_limite_documentos_dia' => 30,
        'atas_limite_custo_dia_brl' => 15,
        'cotacao_dolar' => null, // vazio de propósito: sem cotação o modo automático não roda
        'leads_perdedor_ata' => true,
        'perdedor_recente_dias' => 60,
        // Propostas (008): sobrescritas do admin sobre config('imersao_sejafornecedor.comercial'). Ver comercial().
        'propostas' => [],
    ];

    private static ?array $cache = null;

    public function get(string $chave, $padrao = null)
    {
        $todos = $this->todos();

        return array_key_exists($chave, $todos) ? $todos[$chave] : ($padrao ?? (self::PADROES[$chave] ?? null));
    }

    /** Pesos do score mesclados com os padrões (chaves novas ganham valor mesmo em config antiga). */
    public function pesos(): array
    {
        return array_merge(self::PADROES['score_pesos'], (array) $this->get('score_pesos'));
    }

    public function todos(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $valores = self::PADROES;
        try {
            if (Instalacao::tem('forn_config')) {
                foreach (Config::all() as $linha) {
                    $valores[$linha->chave] = $linha->valor;
                }
            }
        } catch (Throwable) {
            // sem tabela/erro de leitura: ficam os padrões
        }

        return self::$cache = $valores;
    }

    /**
     * Regras comerciais do gerador de propostas: padrões do config/imersao_sejafornecedor.php
     * com as sobrescritas salvas em Configurações › Propostas (só as chaves conhecidas).
     */
    public function comercial(): array
    {
        $base = (array) config('imersao_sejafornecedor.comercial', []);
        $sobrescritas = array_intersect_key((array) $this->get('propostas', []), $base);

        return array_replace($base, $sobrescritas);
    }

    public function salvar(array $valores, ?int $usuarioId = null): void
    {
        foreach ($valores as $chave => $valor) {
            if (! array_key_exists($chave, self::PADROES)) {
                continue;
            }
            Config::updateOrCreate(['chave' => $chave], ['valor' => $valor, 'atualizado_por' => $usuarioId]);
        }
        self::$cache = null;
    }

    public function limpar(): void
    {
        self::$cache = null;
    }
}
