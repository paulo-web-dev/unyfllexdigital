<?php

namespace App\Services\Fornecedores\Provedores;

/**
 * CNPJá (API aberta) — GET https://open.cnpja.com/office/{cnpj}
 * Campos conferidos numa resposta real (27/11/2026): company.name, alias, status.text ("Ativa"),
 * mainActivity.id/text, company.size.id (1/3/5), company.nature.text, founded,
 * address.city/state/municipality (IBGE), phones[{area,number}], emails[{ownership,address}],
 * company.simei.optant. company.members (sócios) é descartado.
 */
class CnpjaNormalizador extends Normalizador
{
    public function normalizar(array $d): array
    {
        $d = self::semDadosPessoais($d);
        $company = (array) ($d['company'] ?? []);
        $address = (array) ($d['address'] ?? []);
        $phones = array_values((array) ($d['phones'] ?? []));
        $emails = array_values((array) ($d['emails'] ?? []));

        // E-mail corporativo primeiro.
        usort($emails, fn ($a, $b) => (($a['ownership'] ?? '') === 'CORPORATE' ? 0 : 1) <=> (($b['ownership'] ?? '') === 'CORPORATE' ? 0 : 1));
        $fone = fn ($p) => is_array($p) ? self::telefone(($p['area'] ?? '').($p['number'] ?? '')) : null;

        return $this->limpar([
            'razao_social' => self::texto($company['name'] ?? null, 255),
            'nome_fantasia' => self::texto($d['alias'] ?? null, 255),
            'situacao_cadastral' => self::texto(mb_strtoupper((string) ($d['status']['text'] ?? '')), 40),
            'cnae_principal' => self::texto($d['mainActivity']['id'] ?? null, 10),
            'cnae_descricao' => self::texto($d['mainActivity']['text'] ?? null, 255),
            'porte' => self::porte($company['size']['id'] ?? null, $company['size']['acronym'] ?? null),
            'natureza_juridica' => self::texto($company['nature']['text'] ?? null, 120),
            'data_abertura' => self::data($d['founded'] ?? null),
            'municipio' => self::texto($address['city'] ?? null, 120),
            'uf' => self::texto(mb_strtoupper((string) ($address['state'] ?? '')), 2),
            'codigo_ibge' => self::ibge($address['municipality'] ?? null),
            'telefone' => $fone($phones[0] ?? null),
            'telefone2' => $fone($phones[1] ?? null),
            'email' => self::email($emails[0]['address'] ?? null),
        ]) + ['is_mei' => ($company['simei']['optant'] ?? false) === true];
    }
}
