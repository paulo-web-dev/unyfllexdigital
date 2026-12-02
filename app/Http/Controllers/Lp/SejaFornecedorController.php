<?php

namespace App\Http\Controllers\Lp;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lp\SejaFornecedorRequest;
use App\Services\Fornecedores\LpInscricaoService;

/**
 * LP "Seja Fornecedor para o Poder Público" (/sejafornecedor). Pública, sem login.
 * A pré-inscrição é gravada em forn_lp_inscricoes e levada ao CRM do Fornecedores
 * (LpInscricaoService). Erro no CRM não impede o obrigado: a inscrição fica registrada.
 * O obrigado NÃO recebe dados pessoais na URL: só um flash com o primeiro nome.
 */
class SejaFornecedorController extends Controller
{
    public function index()
    {
        return view('lp.sejafornecedor.index', ['c' => \App\Services\Fornecedores\LpSejaFornecedorConteudo::montar()]);
    }

    public function enviar(SejaFornecedorRequest $request, LpInscricaoService $servico)
    {
        $inscricao = $servico->receber($request->validated(), $request->ip(), $request->userAgent());
        if ($inscricao) {
            $servico->processar($inscricao);
        }

        $primeiroNome = mb_convert_case(mb_strtolower(strtok($request->validated('nome'), ' ') ?: ''), MB_CASE_TITLE);

        return redirect()->route('lp.sejafornecedor.obrigado')->with('lp_primeiro_nome', mb_substr($primeiroNome, 0, 40));
    }

    public function obrigado()
    {
        return response()
            ->view('lp.sejafornecedor.obrigado', ['primeiroNome' => session('lp_primeiro_nome')])
            ->header('X-Robots-Tag', 'noindex');
    }
}
