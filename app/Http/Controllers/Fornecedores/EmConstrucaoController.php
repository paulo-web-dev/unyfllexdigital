<?php

namespace App\Http\Controllers\Fornecedores;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** Telas do menu ainda não implementadas (abrem dentro do layout, com a fase prevista). */
class EmConstrucaoController extends Controller
{
    private const MODULOS = [
        'integracoes' => [
            'titulo' => 'Integrações', 'icone' => 'plug-zap', 'fase' => 3,
            'descricao' => 'Status das integrações e teste de conexão, sem exibir segredos.',
            'itens' => ['n8n: webhooks configurados e último callback recebido', 'Claude Platform: teste de conexão com chamada mínima', 'PNCP e provedor de CNPJ: disponibilidade das APIs'],
        ],
    ];

    public function __invoke(Request $request)
    {
        $chave = $request->route()->defaults['modulo'] ?? 'integracoes';

        return view('fornecedores.em-construcao', ['modulo' => self::MODULOS[$chave] ?? self::MODULOS['integracoes']]);
    }
}
