<?php

namespace App\Services\DadosGerenciais;

use App\Models\DadosGerenciais\CnpjProprio;
use App\Models\DadosGerenciais\RegraClassificacao;
use App\Rules\CnpjValido;
use InvalidArgumentException;

/**
 * Configurações do ambiente (só admin): CNPJs próprios e regras de classificação.
 * Mudanças aqui valem para as PRÓXIMAS classificações; para refletir nos totais já
 * calculados, use "Reaplicar regras" (ClassificacaoService::reaplicarAno).
 */
class ConfiguracaoService
{
    public function criarCnpj(string $cnpj, string $nome): CnpjProprio
    {
        $numero = CnpjValido::normalizar($cnpj);
        if (! $numero || ! CnpjValido::valido($numero)) {
            throw new InvalidArgumentException('CNPJ inválido.');
        }
        if (CnpjProprio::where('cnpj', $numero)->exists()) {
            throw new InvalidArgumentException('Este CNPJ já está cadastrado.');
        }

        return CnpjProprio::create(['cnpj' => $numero, 'nome' => trim($nome), 'ativo' => true]);
    }

    public function alternarCnpj(CnpjProprio $cnpj): CnpjProprio
    {
        $cnpj->forceFill(['ativo' => ! $cnpj->ativo])->save();

        return $cnpj;
    }

    public function salvarRegra(array $d, ?RegraClassificacao $regra = null): RegraClassificacao
    {
        $tipo = $d['tipo'];
        $termo = trim(preg_replace('/\s+/', ' ', (string) $d['termo']));
        $campo = $tipo === 'amparo' ? 'amparo' : $d['campo'];

        if ($tipo === 'amparo' && ! ctype_digit($termo)) {
            throw new InvalidArgumentException('Para regra de amparo, informe o código numérico do amparo legal no PNCP (ex.: 13).');
        }
        if ($tipo !== 'amparo' && $campo === 'amparo') {
            throw new InvalidArgumentException('O campo "amparo legal" só vale para regras do tipo amparo.');
        }
        if ($tipo !== 'amparo' && Texto::normalizar(rtrim($termo, '*')) === '') {
            throw new InvalidArgumentException('O termo precisa ter letras ou números.');
        }

        $duplicada = RegraClassificacao::where(['tipo' => $tipo, 'termo' => $termo, 'campo' => $campo, 'categoria' => $d['categoria']])
            ->when($regra, fn ($q) => $q->where('id', '<>', $regra->id))
            ->exists();
        if ($duplicada) {
            throw new InvalidArgumentException('Já existe uma regra igual (mesmo tipo, termo, campo e categoria).');
        }

        $regra ??= new RegraClassificacao(['ativo' => true]);
        $regra->fill([
            'tipo' => $tipo,
            'termo' => $termo,
            'campo' => $campo,
            'categoria' => $d['categoria'],
            'peso' => (int) $d['peso'],
            'observacao' => isset($d['observacao']) && trim((string) $d['observacao']) !== '' ? trim($d['observacao']) : null,
        ])->save();

        return $regra;
    }

    public function alternarRegra(RegraClassificacao $regra): RegraClassificacao
    {
        $regra->forceFill(['ativo' => ! $regra->ativo])->save();

        return $regra;
    }
}
