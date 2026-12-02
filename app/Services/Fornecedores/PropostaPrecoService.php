<?php

namespace App\Services\Fornecedores;

use App\Models\Fornecedores\Usuario;
use Carbon\Carbon;
use InvalidArgumentException;

/**
 * Preço da Imersão Seja Fornecedor e regras de desconto. Todo cálculo é em CENTAVOS (inteiros),
 * para o valor do resumo ao vivo, do banco e do PDF serem idênticos.
 *
 * Tabela (pacote por número de participantes): pontos conhecidos (1, 2, 5), interpolação linear
 * entre eles (3 e 4) e, depois do maior ponto, + "pessoa_extra" por participante. O preço por
 * pessoa nunca sobe com mais participantes (testado de 1 a 30).
 *
 * Valor final = tabela − desconto do vendedor. Pix = final − pix_percentual% (se "Pix acumula com
 * desconto" estiver desligado, o Pix só vale quando não houver desconto do vendedor).
 * Parcela = final ÷ parcelas (sem juros), arredondada.
 */
class PropostaPrecoService
{
    public function __construct(private ConfigService $config) {}

    public function regras(): array
    {
        return $this->config->comercial();
    }

    /** Preço de tabela (centavos) do pacote para $n participantes. */
    public static function tabelaCentavos(int $n, array $regras): int
    {
        if ($n < 1) {
            throw new InvalidArgumentException('Informe ao menos 1 participante.');
        }
        $pontos = [];
        foreach ((array) $regras['tabela'] as $qtd => $valor) {
            $pontos[(int) $qtd] = self::centavos($valor);
        }
        ksort($pontos);
        if (isset($pontos[$n])) {
            return $pontos[$n];
        }
        $qtds = array_keys($pontos);
        $max = end($qtds);
        if ($n > $max) {
            return $pontos[$max] + self::centavos($regras['pessoa_extra']) * ($n - $max);
        }
        // entre dois pontos conhecidos: interpolação linear
        $antes = max(array_filter($qtds, fn ($q) => $q < $n));
        $depois = min(array_filter($qtds, fn ($q) => $q > $n));
        $passo = ($pontos[$depois] - $pontos[$antes]) / ($depois - $antes);

        return (int) round($pontos[$antes] + $passo * ($n - $antes));
    }

    /** Limite de desconto (%) do papel. null = sem limite (admin). */
    public static function limitePercentual(?string $papel, array $regras): ?float
    {
        return match ($papel) {
            Usuario::PAPEL_ADMIN => null,
            Usuario::PAPEL_GESTOR => (float) $regras['desconto_max_gestor'],
            default => (float) $regras['desconto_max_vendedor'],
        };
    }

    /**
     * Calcula a proposta.
     *
     * @param  string  $descontoTipo  'percentual' | 'valor'
     * @param  float|string|null  $desconto  % (ex.: 10 ou "10,5") ou R$ (ex.: 279 ou "279,00")
     * @return array valores em centavos + desconto_percentual (2 casas) + flags
     */
    public function calcular(int $participantes, string $descontoTipo, $desconto, ?string $papel, ?array $regras = null): array
    {
        $regras ??= $this->regras();
        $tabela = self::tabelaCentavos($participantes, $regras);
        $informado = self::numero($desconto);
        if ($informado < 0) {
            throw new InvalidArgumentException('O desconto não pode ser negativo.');
        }

        if ($descontoTipo === 'valor') {
            $descCent = self::centavos($informado);
            $descPct = $tabela > 0 ? round($descCent / $tabela * 100, 2) : 0.0;
        } else {
            if ($informado >= 100) {
                throw new InvalidArgumentException('O desconto precisa ser menor que 100%.');
            }
            $descPct = round($informado, 2);
            $descCent = (int) round($tabela * $descPct / 100);
        }
        if ($descCent >= $tabela) {
            throw new InvalidArgumentException('O desconto não pode ser igual ou maior que o valor de tabela.');
        }

        $final = $tabela - $descCent;
        $pixPct = (float) $regras['pix_percentual'];
        $pixAplicavel = $pixPct > 0 && ((bool) $regras['pix_acumula_desconto'] || $descCent === 0);
        $pix = $pixAplicavel ? $final - (int) round($final * $pixPct / 100) : $final;
        $parcelas = max(1, (int) $regras['parcelas']);
        $limite = self::limitePercentual($papel, $regras);
        $limiteCent = $limite === null ? null : (int) round($tabela * $limite / 100);

        return [
            'participantes' => $participantes,
            'tabela' => $tabela,
            'desconto' => $descCent,
            'desconto_percentual' => $descPct,
            'final' => $final,
            'por_pessoa' => (int) round($final / $participantes),
            'pix' => $pix,
            'pix_aplicavel' => $pixAplicavel,
            'pix_percentual' => $pixPct,
            'parcelas' => $parcelas,
            'parcela' => (int) round($final / $parcelas),
            'limite_percentual' => $limite,
            'excede_limite' => $limiteCent !== null && $descCent > $limiteCent,
        ];
    }

    /** Tabela de 1 a $ate participantes (para o resumo ao vivo no navegador). */
    public function tabelaAte(int $ate = 30, ?array $regras = null): array
    {
        $regras ??= $this->regras();
        $t = [];
        for ($n = 1; $n <= $ate; $n++) {
            $t[$n] = self::tabelaCentavos($n, $regras);
        }

        return $t;
    }

    // ---------------------------------------------------------------- validade

    /** Validade padrão: hoje (Brasília) + validade_dias, limitada à última data de venda. */
    public function validadePadrao(?array $regras = null): string
    {
        $regras ??= $this->regras();
        $padrao = Tempo::agora()->startOfDay()->addDays((int) $regras['validade_dias']);
        $limite = Carbon::parse($regras['ultima_data_venda'], Tempo::TZ)->startOfDay();

        return ($padrao->gt($limite) ? $limite : $padrao)->toDateString();
    }

    /** Lança InvalidArgumentException se a validade for passada ou depois da última data de venda. */
    public function conferirValidade(string $data, ?array $regras = null): string
    {
        $regras ??= $this->regras();
        try {
            $d = Carbon::createFromFormat('Y-m-d', $data, Tempo::TZ)->startOfDay();
        } catch (\Throwable) {
            throw new InvalidArgumentException('Data de validade inválida.');
        }
        $limite = Carbon::parse($regras['ultima_data_venda'], Tempo::TZ)->startOfDay();
        if ($d->lt(Tempo::agora()->startOfDay())) {
            throw new InvalidArgumentException('A validade não pode ser uma data passada.');
        }
        if ($d->gt($limite)) {
            throw new InvalidArgumentException('A validade não pode passar de '.$limite->format('d/m/Y').', a última data de venda.');
        }

        return $d->toDateString();
    }

    // ---------------------------------------------------------------- utilitários

    public static function centavos($reais): int
    {
        return (int) round(self::numero($reais) * 100);
    }

    public static function reais(int $centavos): float
    {
        return round($centavos / 100, 2);
    }

    /** "1.234,56" | "1234.56" | 1234.56 → 1234.56 */
    public static function numero($v): float
    {
        if ($v === null || $v === '') {
            return 0.0;
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $s = preg_replace('/[^\d,.\-]/', '', (string) $v);
        if (str_contains($s, ',')) {
            $s = str_replace(['.', ','], ['', '.'], $s);
        }

        return is_numeric($s) ? (float) $s : 0.0;
    }

    /** R$ 1.234,56 a partir de centavos. */
    public static function brl(int $centavos): string
    {
        return 'R$ '.number_format($centavos / 100, 2, ',', '.');
    }
}
