<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida CNPJ (14 dígitos, com ou sem máscara) pelos dígitos verificadores.
 *
 * Como regra:    'cnpj' => ['required', new CnpjValido]
 * Como helper:   CnpjValido::valido('12.345.678/0001-95'); CnpjValido::normalizar($x) → '12345678000195' | null
 *
 * Observação: valida o formato numérico atual. O CNPJ alfanumérico (Receita, a partir de 2026)
 * não é aceito aqui — quando o PNCP passar a enviar, ampliar esta regra.
 */
class CnpjValido implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::valido((string) $value)) {
            $fail('O :attribute informado não é um CNPJ válido.');
        }
    }

    /** Só dígitos, com 14 posições; null se não der para normalizar. */
    public static function normalizar(?string $valor): ?string
    {
        $d = preg_replace('/\D/', '', (string) $valor);

        return strlen($d) === 14 ? $d : null;
    }

    public static function valido(?string $valor): bool
    {
        $cnpj = self::normalizar($valor);
        if ($cnpj === null || preg_match('/^(\d)\1{13}$/', $cnpj)) {
            return false;
        }

        $pesos1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $pesos2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        return self::digito(substr($cnpj, 0, 12), $pesos1) === (int) $cnpj[12]
            && self::digito(substr($cnpj, 0, 13), $pesos2) === (int) $cnpj[13];
    }

    private static function digito(string $base, array $pesos): int
    {
        $soma = 0;
        foreach ($pesos as $i => $peso) {
            $soma += (int) $base[$i] * $peso;
        }
        $resto = $soma % 11;

        return $resto < 2 ? 0 : 11 - $resto;
    }
}
