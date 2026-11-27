<?php

namespace App\Services\Fornecedores\Provedores;

/**
 * BrasilAPI — GET https://brasilapi.com.br/api/cnpj/v1/{cnpj}
 * Campos conferidos numa resposta real (27/11/2026): descricao_situacao_cadastral ("ATIVA"),
 * cnae_fiscal / cnae_fiscal_descricao, codigo_porte (1/3/5) / porte, natureza_juridica,
 * data_inicio_atividade, municipio, uf, codigo_municipio_ibge, ddd_telefone_1/2, email,
 * opcao_pelo_mei. O campo "qsa" (sócios) é descartado.
 */
class BrasilApiNormalizador extends Normalizador
{
    public function normalizar(array $d): array
    {
        $d = self::semDadosPessoais($d);

        return $this->limpar([
            'razao_social' => self::texto($d['razao_social'] ?? null, 255),
            'nome_fantasia' => self::texto($d['nome_fantasia'] ?? null, 255),
            'situacao_cadastral' => self::texto(mb_strtoupper((string) ($d['descricao_situacao_cadastral'] ?? '')), 40),
            'cnae_principal' => self::texto($d['cnae_fiscal'] ?? null, 10),
            'cnae_descricao' => self::texto($d['cnae_fiscal_descricao'] ?? null, 255),
            'porte' => self::porte($d['codigo_porte'] ?? null, $d['porte'] ?? null),
            'natureza_juridica' => self::texto($d['natureza_juridica'] ?? null, 120),
            'data_abertura' => self::data($d['data_inicio_atividade'] ?? null),
            'municipio' => self::texto($d['municipio'] ?? null, 120),
            'uf' => self::texto(mb_strtoupper((string) ($d['uf'] ?? '')), 2),
            'codigo_ibge' => self::ibge($d['codigo_municipio_ibge'] ?? null),
            'telefone' => self::telefone($d['ddd_telefone_1'] ?? null),
            'telefone2' => self::telefone($d['ddd_telefone_2'] ?? null),
            'email' => self::email($d['email'] ?? null),
        ]) + ['is_mei' => ($d['opcao_pelo_mei'] ?? false) === true];
    }
}
