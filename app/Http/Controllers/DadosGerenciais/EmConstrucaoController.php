<?php

namespace App\Http\Controllers\DadosGerenciais;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** Telas do menu ainda não implementadas (abrem dentro do layout, com a fase prevista). */
class EmConstrucaoController extends Controller
{
    private const MODULOS = [
        'mercado' => [
            'titulo' => 'Mercado', 'fase' => 2,
            'descricao' => 'Onde está o dinheiro de capacitação que ainda não passa pela Unyflex.',
            'itens' => [
                'Municípios que compram capacitação e não compram da Unyflex',
                'Clientes que pararam de comprar (compraram num ano e não no seguinte)',
                'Ranking regional de concorrentes, com CNAE dos fornecedores',
                'Classificação por IA das contratações ambíguas',
                'Exportação CSV/XLSX da ficha do município',
            ],
        ],
    ];

    public function __invoke(Request $request)
    {
        $chave = $request->route()->defaults['modulo'] ?? 'mercado';

        return view('dados.em-construcao', ['modulo' => self::MODULOS[$chave] ?? self::MODULOS['mercado']]);
    }
}
