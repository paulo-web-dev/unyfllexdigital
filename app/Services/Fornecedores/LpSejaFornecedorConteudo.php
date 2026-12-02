<?php

namespace App\Services\Fornecedores;

/**
 * Dados da LP /sejafornecedor: o que é só da LP (config/lp_sejafornecedor.php) + os fatos do evento
 * (config/imersao_sejafornecedor.php) + preços, Pix e parcelas calculados da MESMA tabela do
 * gerador de propostas (PropostaPrecoService, com as sobrescritas de Configurações › Propostas).
 */
class LpSejaFornecedorConteudo
{
    public static function montar(): array
    {
        $lp = (array) config('lp_sejafornecedor');
        $im = (array) config('imersao_sejafornecedor');
        $regras = app(ConfigService::class)->comercial();
        $pixPct = (float) $regras['pix_percentual'];
        $parcelas = max(1, (int) $regras['parcelas']);
        $individual = PropostaPrecoService::tabelaCentavos(1, $regras);

        $planos = [];
        foreach ((array) $lp['planos'] as $chave => $plano) {
            $n = (int) $plano['participantes'];
            $t = PropostaPrecoService::tabelaCentavos($n, $regras);
            $pix = $t - (int) round($t * $pixPct / 100);
            $parcela = (int) round($t / $parcelas);
            $planos[$chave] = $plano + [
                'preco' => self::reais($t, false),
                'opcao' => $plano['rotulo_opcao'].' · R$ '.self::reais($t, false),
                'parcela' => $parcelas.'x de R$ '.self::reais($parcela),
                'pix' => 'R$ '.number_format($pix / 100, 2, ',', '.'),
                'por_pessoa' => 'R$ '.self::reais((int) round($t / $n)),
                'economia' => $n > 1 ? 'R$ '.self::reais($individual * $n - $t) : null,
            ];
        }
        $ind = $planos['individual'] ?? reset($planos);

        return $lp + [
            'imersao' => $im,
            'evento' => $im['evento'] + ['turma' => $lp['turma'], 'faq_dias' => $lp['faq_dias']],
            'planos_calc' => $planos,
            'pagamento' => [
                'parcelado' => $ind['parcela'],
                'pix' => $ind['pix'],
                'pix_desconto' => PropostaService::pct($pixPct).' de desconto',
                'parcelas' => $parcelas,
                'pix_percentual' => PropostaService::pct($pixPct),
                'nota' => 'Vagas limitadas. Em todos os planos: Pix com '.PropostaService::pct($pixPct).' de desconto ou até '.$parcelas
                    .'x sem juros no cartão, além de boleto ou depósito. Nota fiscal no CNPJ da empresa.',
            ],
        ];
    }

    /** 149000 → "1.490"; 14950 → "149,50" (sem centavos quando é valor redondo, como nos cards). */
    private static function reais(int $centavos, bool $centavosSeHouver = true): string
    {
        $redondo = $centavos % 100 === 0;

        return number_format($centavos / 100, ($redondo || ! $centavosSeHouver) ? 0 : 2, ',', '.');
    }
}
