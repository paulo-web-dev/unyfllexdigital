<?php

namespace App\Services\Fornecedores\Provedores;

/**
 * Converte a resposta crua de um provedor de CNPJ nas colunas de forn_empresas.
 * Regras comuns: nunca devolver QSA/sócios nem dado de pessoa física; telefones só dígitos
 * com DDD (10/11); e-mail validado; porte padronizado em ME | EPP | DEMAIS.
 */
abstract class Normalizador
{
    /** @return array<string, mixed> colunas de forn_empresas (só as que vieram preenchidas) */
    abstract public function normalizar(array $dados): array;

    public static function para(string $provedor): self
    {
        return match ($provedor) {
            'cnpja' => new CnpjaNormalizador,
            default => new BrasilApiNormalizador,
        };
    }

    /** Remove o que nunca pode ser gravado nem repassado (sócios = pessoas físicas). */
    public static function semDadosPessoais(array $dados): array
    {
        unset($dados['qsa'], $dados['members'], $dados['socios'], $dados['partners']);
        if (isset($dados['company']) && is_array($dados['company'])) {
            unset($dados['company']['members']);
        }

        return $dados;
    }

    public static function telefone($valor): ?string
    {
        $d = preg_replace('/\D/', '', (string) $valor);
        if (strlen($d) >= 12 && str_starts_with($d, '55')) {
            $d = substr($d, 2);
        }
        $d = ltrim($d, '0');
        if (! in_array(strlen($d), [10, 11], true) || (int) substr($d, 0, 2) < 11) {
            return null;
        }

        return $d;
    }

    public static function email($valor): ?string
    {
        $e = mb_strtolower(trim((string) $valor));

        return filter_var($e, FILTER_VALIDATE_EMAIL) ? mb_substr($e, 0, 190) : null;
    }

    /** Código de porte da Receita: 1 = ME, 3 = EPP, 5 = DEMAIS (0 = não informado). */
    public static function porte($codigo, $texto = null): ?string
    {
        $mapa = [1 => 'ME', 3 => 'EPP', 5 => 'DEMAIS'];
        if (isset($mapa[(int) $codigo])) {
            return $mapa[(int) $codigo];
        }
        $t = mb_strtoupper(trim((string) $texto));

        return match (true) {
            $t === '' => null,
            str_contains($t, 'MICRO') || $t === 'ME' => 'ME',
            str_contains($t, 'PEQUENO') || $t === 'EPP' => 'EPP',
            default => 'DEMAIS',
        };
    }

    public static function texto($v, int $max): ?string
    {
        if ($v === null || is_array($v)) {
            return null;
        }
        $s = trim((string) $v);

        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    public static function ibge($v): ?string
    {
        $d = preg_replace('/\D/', '', (string) $v);

        return strlen($d) === 7 ? $d : null;
    }

    public static function data($v): ?string
    {
        $s = trim((string) $v);

        return preg_match('/^\d{4}-\d{2}-\d{2}/', $s) ? substr($s, 0, 10) : null;
    }

    /** Remove chaves nulas (não apaga dado bom já gravado com um vazio do provedor). */
    protected function limpar(array $colunas): array
    {
        return array_filter($colunas, fn ($v) => $v !== null && $v !== '');
    }
}
