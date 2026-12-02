<?php

namespace App\Services\DadosGerenciais;

use Illuminate\Support\Str;

/**
 * Normalização de texto para a classificação: minúsculas, sem acento, só letras e números
 * separados por um espaço. "Curso d'Água" → "curso d agua".
 * A busca é por PALAVRA INTEIRA: " curso " não casa dentro de " concurso ".
 */
class Texto
{
    public static function normalizar(?string $texto): string
    {
        $t = Str::lower(Str::ascii((string) $texto));
        $t = preg_replace('/[^a-z0-9]+/', ' ', $t);

        return trim((string) $t);
    }

    /**
     * Quantas vezes o termo aparece no texto (ambos já normalizados).
     * Termo terminado em * casa por prefixo de palavra ("capacit*").
     */
    public static function ocorrencias(string $textoNormalizado, string $termo): int
    {
        $prefixo = str_ends_with($termo, '*');
        $base = self::normalizar(rtrim($termo, '*'));
        if ($base === '') {
            return 0;
        }

        $padrao = '/(?<![a-z0-9])'.str_replace(' ', '\s+', preg_quote($base, '/')).($prefixo ? '[a-z0-9]*' : '').'(?![a-z0-9])/';

        return (int) preg_match_all($padrao, $textoNormalizado);
    }

    /** Remove todas as ocorrências do termo (usado pelas regras de exclusão). */
    public static function remover(string $textoNormalizado, string $termo): string
    {
        $prefixo = str_ends_with($termo, '*');
        $base = self::normalizar(rtrim($termo, '*'));
        if ($base === '') {
            return $textoNormalizado;
        }

        $padrao = '/(?<![a-z0-9])'.str_replace(' ', '\s+', preg_quote($base, '/')).($prefixo ? '[a-z0-9]*' : '').'(?![a-z0-9])/';

        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace($padrao, ' ', $textoNormalizado)));
    }
}
