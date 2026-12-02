<?php

// Bateria da Fase 1 do Dados Gerenciais (coleta, callbacks, valor considerado, classificação,
// resumo, LGPD, telas e papéis). Rodar SÓ por: php tests/dados-gerenciais/rodar.php

require __DIR__.'/_bootstrap.php';

use App\Models\DadosGerenciais\Coleta;
use App\Models\DadosGerenciais\Contratacao;
use App\Models\DadosGerenciais\Contrato;
use App\Models\DadosGerenciais\Execucao;
use App\Models\DadosGerenciais\Fornecedor;
use App\Models\DadosGerenciais\Municipio;
use App\Models\DadosGerenciais\ResumoMunicipioAno;
use App\Models\DadosGerenciais\Usuario;
use App\Services\DadosGerenciais\ClassificacaoService;
use App\Services\DadosGerenciais\Tempo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

function dg_cnpj(string $base12): string
{
    $calc = function (string $n, array $pesos) {
        $s = 0;
        foreach ($pesos as $i => $p) {
            $s += (int) $n[$i] * $p;
        }
        $r = $s % 11;

        return $r < 2 ? 0 : 11 - $r;
    };
    $d1 = $calc($base12, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
    $d2 = $calc($base12.$d1, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);

    return $base12.$d1.$d2;
}

function web(string $metodo, string $uri, array $dados = [], ?Usuario $u = null)
{
    $http = app(Illuminate\Contracts\Http\Kernel::class);
    Auth::guard('dados')->logout();
    if ($u) {
        Auth::guard('dados')->setUser($u);
    }
    $r = Illuminate\Http\Request::create($uri, $metodo, $dados, [], [], ['HTTP_ACCEPT' => 'text/html']);
    $resp = $http->handle($r);
    $http->terminate($r, $resp);

    return $resp;
}

function api(string $metodo, string $uri, array $payload = [], ?string $segredo = 'segredo-teste')
{
    $http = app(Illuminate\Contracts\Http\Kernel::class);
    $h = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '10.0.0.'.random_int(1, 250)];
    if ($segredo !== null) {
        $h['HTTP_X_WEBHOOK_SECRET'] = $segredo;
    }
    $r = $metodo === 'GET'
        ? Illuminate\Http\Request::create($uri, 'GET', $payload, [], [], $h)
        : Illuminate\Http\Request::create($uri, $metodo, [], [], [], $h, json_encode($payload));
    $resp = $http->handle($r);
    $http->terminate($r, $resp);

    return $resp;
}

function corpo($resp): array
{
    return json_decode($resp->getContent(), true) ?: [];
}

$IBGE = '4115804';
$ANO = Tempo::anoAtual();
$PREF = '76206481000158';
$CAMARA = '77814820000141';
$CEAP = '46415417000116';
$UNY = '55930096000189';
$OFICINA = dg_cnpj('112223330001');
$BRIGADA = dg_cnpj('445556660001');
$CPF = '12345678909';
$NOME_PF = 'FULANA DE TAL INSTRUTORA';

secao('Schema (SQL reais 001 + 002) e seeds');
dg_schema();
ok(App\Services\DadosGerenciais\Instalacao::fase1(), 'Instalacao::fase1() reconhece as tabelas');
ok(DB::table('dg_regras_classificacao')->count() === 29, 'seeds: 29 regras (2 amparo, 15 inclui, 12 exclui)');
ok(DB::table('dg_cnpjs_proprios')->where('cnpj', $UNY)->exists(), 'seed: CNPJ próprio UNYFLEX - UNYGOV');
DB::unprepared(file_get_contents($root.'/database/dados-gerenciais/001_fase0.sql'));
DB::unprepared(file_get_contents($root.'/database/dados-gerenciais/002_fase1.sql'));
ok(DB::table('dg_regras_classificacao')->count() === 29, 'SQL idempotente (rodar 2x não duplica)');

$admin = Usuario::create(['nome' => 'Admin Teste', 'email' => 'admin@teste.local', 'password' => 'senha-forte-1', 'papel' => 'admin', 'ativo' => true]);
$consulta = Usuario::create(['nome' => 'Consulta Teste', 'email' => 'consulta@teste.local', 'password' => 'senha-forte-1', 'papel' => 'consulta', 'ativo' => true]);
Municipio::create(['codigo_ibge' => $IBGE, 'nome' => 'Medianeira', 'uf' => 'PR', 'cliente' => true]);
Municipio::create(['codigo_ibge' => '4119905', 'nome' => 'Pérola d\'Oeste', 'uf' => 'PR', 'cliente' => true]);
Municipio::create(['codigo_ibge' => '4106902', 'nome' => 'Curitiba', 'uf' => 'PR', 'cliente' => false]);
// Ano anterior já "coletado" (resumo existente) para testar o recálculo de outro ano (decisão 12.1).
ResumoMunicipioAno::create(['codigo_ibge' => $IBGE, 'ano' => $ANO - 1]);

secao('Criar coleta pela tela (disparo no n8n)');
// Um único fake: o status do n8n é trocado via $GLOBALS['n8n_status'] (Http::fake repetido acumula stubs e o 1º vence).
$GLOBALS['n8n_status'] = 200;
Http::fake(fn ($req) => str_contains($req->url(), 'n8n.exemplo.test')
    ? Http::response($GLOBALS['n8n_status'] === 200 ? ['ok' => true] : 'falhou', $GLOBALS['n8n_status'])
    : Http::response('', 404));
$r = web('POST', '/dados/coletas', ['codigo_ibge' => $IBGE, 'ano' => $ANO, 'modo' => 'completa'], $admin);
$coleta = Coleta::latest('id')->first();
ok($r->getStatusCode() === 302 && $coleta && $coleta->status === Coleta::PENDENTE, 'POST /dados/coletas cria coleta pendente e redireciona');
$enviado = null;
Http::assertSent(function ($req) use (&$enviado) {
    if (str_contains($req->url(), 'n8n.exemplo.test')) {
        $enviado = $req;
    }

    return true;
});
ok($enviado && $enviado->hasHeader('X-Webhook-Secret', 'segredo-teste'), 'disparo leva o header X-Webhook-Secret');
$pl = $enviado ? $enviado->data() : [];
ok(($pl['coleta_id'] ?? null) === $coleta->id && ($pl['codigo_ibge'] ?? null) === $IBGE && ($pl['ano'] ?? null) === $ANO && array_key_exists('cursor', $pl) && $pl['cursor'] === null, 'payload: coleta_id, codigo_ibge, ano, cursor nulo');
ok(($pl['callbacks']['orgaos'] ?? '') === 'https://tunel.exemplo.test/api/n8n/dados/coletas/'.$coleta->id.'/orgaos' && count($pl['modalidades'] ?? []) === 13, 'payload: callbacks na URL pública + 13 modalidades');
ok(count($pl['meses'] ?? []) === (int) Tempo::agora()->month && end($pl['meses'])['fim'] <= Tempo::agora()->format('Ymd'), 'payload: meses do ano até hoje');
$exec = Execucao::find($coleta->execucao_id);
ok($exec && $exec->status === Execucao::RODANDO && $exec->workflow === 'coleta-municipio', 'execução n8n criada (rodando)');
$r = web('POST', '/dados/coletas', ['codigo_ibge' => $IBGE, 'ano' => $ANO, 'modo' => 'completa'], $admin);
ok(Coleta::count() === 1, 'não cria segunda coleta ativa para o mesmo município/ano');

secao('Segurança dos callbacks');
ok(api('POST', '/api/n8n/dados/lote', ['coleta_id' => $coleta->id, 'tipo' => 'contratacoes', 'contratacoes' => []], null)->getStatusCode() === 401, 'sem segredo → 401');
ok(api('POST', '/api/n8n/dados/lote', ['coleta_id' => $coleta->id, 'tipo' => 'contratacoes', 'contratacoes' => []], 'errado')->getStatusCode() === 401, 'segredo errado → 401');
config(['dados_gerenciais.n8n.secret' => '']);
ok(api('POST', '/api/n8n/dados/lote', ['coleta_id' => $coleta->id, 'tipo' => 'contratacoes', 'contratacoes' => []], '')->getStatusCode() === 503, 'segredo vazio na config → 503 (falha fechado)');
config(['dados_gerenciais.n8n.secret' => 'segredo-teste']);
ok(api('POST', '/api/n8n/dados/lote', ['coleta_id' => $coleta->id, 'tipo' => 'xyz'])->getStatusCode() === 422, 'tipo inválido → 422');
ok(api('POST', '/api/n8n/dados/lote', ['coleta_id' => $coleta->id, 'execucao_id' => 999999, 'tipo' => 'contratacoes', 'contratacoes' => []])->getStatusCode() === 409, 'execução diferente da atual → 409');
ok(api('POST', '/api/n8n/dados/lote', ['coleta_id' => 999999, 'tipo' => 'contratacoes', 'contratacoes' => []])->getStatusCode() === 404, 'coleta inexistente → 404');

secao('Lote de contratações');
$orgPref = ['cnpj' => $PREF, 'razaoSocial' => 'MUNICIPIO DE MEDIANEIRA', 'esferaId' => 'M', 'poderId' => 'E'];
$unid = ['codigoIbge' => $IBGE, 'municipioNome' => 'Medianeira', 'ufSigla' => 'PR'];
$pub = fn ($m, $d) => sprintf('%d-%02d-%02dT10:00:00', $ANO, $m, $d);
$num = fn ($cnpj, $seq) => sprintf('%s-1-%06d/%d', $cnpj, $seq, $ANO);
$res = fn ($tipo, $ni, $nome, $q, $u, $seq = 1) => ['sequencialResultado' => $seq, 'tipoPessoa' => $tipo, 'niFornecedor' => $ni, 'nomeRazaoSocialFornecedor' => $nome,
    'porteFornecedorNome' => 'ME', 'naturezaJuridicaNome' => 'Sociedade Empresária Limitada', 'quantidadeHomologada' => $q, 'valorUnitarioHomologado' => $u,
    'valorTotalHomologado' => $q * $u, 'dataResultado' => $pub(3, 1), 'situacaoCompraItemResultadoNome' => 'Informado'];
$item = fn ($n, $desc, $q, $u, $resultados = null) => array_filter(['numeroItem' => $n, 'descricao' => $desc, 'materialOuServico' => 'S', 'quantidade' => $q,
    'valorUnitarioEstimado' => $u, 'valorTotal' => $q * $u, 'temResultado' => $resultados !== null, 'situacaoCompraItemNome' => 'Homologado', 'resultados' => $resultados], fn ($v) => $v !== null);
$contr = fn ($seq, $objeto, $mod, $hom, $est, $itens = [], $amparo = 1, $orgao = null, $mes = 3) => [
    'numeroControlePNCP' => $num(($orgao ?? $orgPref)['cnpj'], $seq), 'orgaoEntidade' => $orgao ?? $orgPref, 'unidadeOrgao' => $unid,
    'anoCompra' => $ANO, 'sequencialCompra' => $seq, 'modalidadeId' => $mod, 'objetoCompra' => $objeto, 'informacaoComplementar' => null,
    'amparoLegal' => ['codigo' => $amparo, 'nome' => 'Amparo '.$amparo], 'valorTotalEstimado' => $est, 'valorTotalHomologado' => $hom,
    'dataPublicacaoPncp' => $pub($mes, 10), 'situacaoCompraNome' => 'Divulgada no PNCP', 'itens' => $itens,
];
$A = $contr(6, 'Inscrição de servidores em evento', 9, 5794, 5794, [$item(1, 'Inscrição', 2, 2897, [$res('PJ', $CEAP, 'CEAP BRASIL LTDA', 2, 2897)])], 13);
$B = $contr(7, 'Inscrição em curso de licitações e contratos', 9, 4500, 4500, [$item(1, 'Vaga em curso', 3, 1500, [$res('PJ', $UNY, 'UNYFLEX - UNYGOV', 3, 1500)])], 1);
$C = $contr(8, 'Contratação de instrutor para treinamento de servidores', 8, 3000, 3000, [$item(1, 'Horas de instrutoria', 10, 300, [$res('PF', $CPF, $NOME_PF, 10, 300)])], 1);
$D = $contr(9, 'Aquisição de equipamentos de laboratório', 6, 90000, 90000, [], 1, ['cnpj' => '75101873000190', 'razaoSocial' => 'UNIVERSIDADE TECNOLOGICA FEDERAL DO PARANA', 'esferaId' => 'F', 'poderId' => 'E']);
$E = $contr(10, 'Aquisição de pneus para a frota', 6, 100000, 120000, [$item(1, 'Pneu 275/80', 100, 1200)]);
$F = $contr(11, 'Serviço de limpeza predial', 6, null, 50000, [$item(1, 'Limpeza', 12, 4166.67)]);
$G = $contr(12, 'Contratação de empresa para realização de concurso público', 8, 20000, 20000);
$H = $contr(13, 'Aquisição de material de expediente', 8, 1000, 1000, [], 1, ['cnpj' => $CAMARA, 'razaoSocial' => 'CAMARA MUNICIPAL DE MEDIANEIRA', 'esferaId' => 'M', 'poderId' => 'L']);

$cur = ['etapa' => 'contratacoes', 'mes_idx' => 2, 'total_meses' => 12, 'modalidade_idx' => 8, 'total_modalidades' => 13, 'modalidade' => 9, 'pagina' => 1, 'total_paginas' => 1];
$r = api('POST', '/api/n8n/dados/lote', ['coleta_id' => $coleta->id, 'execucao_id' => $coleta->execucao_id, 'tipo' => 'contratacoes', 'cursor' => $cur, 'contratacoes' => [$A, $B, $C, $D, $E, $F, $G, $H]]);
$j = corpo($r);
ok($r->getStatusCode() === 200 && ($j['gravadas'] ?? null) === 7, 'lote aceito: 7 gravadas (a federal é descartada) · '.$r->getContent());
$coleta->refresh();
ok($coleta->status === Coleta::EM_ANDAMENTO && $coleta->etapa === 'contratacoes' && ($coleta->cursor['mes_idx'] ?? null) === 2 && $coleta->lote_recebido_em !== null, 'coleta em andamento com cursor e lote_recebido_em');
ok($coleta->contador('fora_da_esfera') === 1 && $coleta->contador('pessoa_fisica') === 1, 'contadores: 1 fora da esfera, 1 pessoa física');
$r = api('POST', '/api/n8n/dados/lote', ['coleta_id' => $coleta->id, 'execucao_id' => $coleta->execucao_id, 'tipo' => 'contratacoes', 'cursor' => $cur, 'contratacoes' => [$A, $B, $C, $D, $E, $F, $G, $H]]);
ok($r->getStatusCode() === 200 && Contratacao::count() === 7 && DB::table('dg_contratacao_itens')->count() === 5 && DB::table('dg_resultados')->count() === 3, 'reenvio idempotente: 7 contratações, 5 itens, 3 resultados');
ok(DB::table('dg_orgaos')->count() === 2 && DB::table('dg_orgaos')->where('cnpj', $CAMARA)->value('tipo') === 'camara' && DB::table('dg_orgaos')->where('cnpj', $PREF)->value('tipo') === 'prefeitura', 'órgãos: prefeitura e câmara, tipos inferidos');
$rPf = DB::table('dg_resultados')->where('tipo_pessoa', 'PF')->first();
ok($rPf && $rPf->fornecedor_id === null && $rPf->chave_fornecedor === 'PF:1', 'resultado PF sem fornecedor (chave técnica PF:1)');
ok(Fornecedor::count() === 2, 'fornecedores PJ: CEAP e Unyflex (PF não vira fornecedor)');

secao('Etapa de órgãos e contratos');
$r = api('GET', '/api/n8n/dados/coletas/'.$coleta->id.'/orgaos', ['execucao_id' => $coleta->execucao_id]);
$j = corpo($r);
ok($r->getStatusCode() === 200 && count($j['orgaos'] ?? []) === 2 && count($j['meses'] ?? []) >= 1, 'GET órgãos (modo completo): 2 órgãos + janelas mensais');
$coleta->refresh();
ok($coleta->etapa === 'contratos' && $coleta->total_orgaos === 2, 'coleta passa para a etapa de contratos');
ok(Contratacao::where('numero_controle_pncp', $A['numeroControlePNCP'])->value('categoria_origem') === 'amparo', 'GET órgãos já classifica (amparo 13 → capacitação)');

$k = fn ($seq, $compra, $tipoId, $tipoNome, $tipoPessoa, $ni, $nome, $objeto, $valor, $assin) => [
    'numeroControlePNCP' => sprintf('%s-2-%06d/%d', $PREF, $seq, (int) substr($assin, 0, 4)), 'numeroControlePncpCompra' => $compra,
    'orgaoEntidade' => $orgPref, 'unidadeOrgao' => $unid, 'tipoContrato' => ['id' => $tipoId, 'nome' => $tipoNome], 'tipoPessoa' => $tipoPessoa,
    'niFornecedor' => $ni, 'nomeRazaoSocialFornecedor' => $nome, 'objetoContrato' => $objeto, 'valorInicial' => $valor, 'valorGlobal' => $valor,
    'dataAssinatura' => $assin, 'dataVigenciaInicio' => $assin, 'dataVigenciaFim' => $assin, 'anoContrato' => (int) substr($assin, 0, 4),
    'sequencialContrato' => $seq, 'numeroContratoEmpenho' => 'CT-'.$seq, 'dataPublicacaoPncp' => $pub(6, 1),
    'niFornecedorSubContratado' => null, 'nomeFornecedorSubContratado' => null,
];
$compraY = sprintf('%s-1-%06d/%d', $PREF, 500, $ANO);
$contratos = [
    $k(1, $B['numeroControlePNCP'], 1, 'Contrato (termo inicial)', 'PJ', $UNY, 'UNYFLEX - UNYGOV', 'Curso de licitações', 4500, $ANO.'-03-20'),
    $k(2, $B['numeroControlePNCP'], 7, 'Empenho', 'PJ', $UNY, 'UNYFLEX - UNYGOV', 'Curso de licitações', 4500, $ANO.'-03-21'),
    $k(3, null, 7, 'Empenho', 'PF', $CPF, $NOME_PF, 'Palestra sobre saúde do servidor', 2000, $ANO.'-05-10'),
    $k(4, $compraY, 1, 'Contrato (termo inicial)', 'PJ', $OFICINA, 'OFICINA MECANICA LTDA', 'Manutenção de veículos', 8000, $ANO.'-06-01'),
    $k(5, $compraY, 7, 'Empenho', 'PJ', $OFICINA, 'OFICINA MECANICA LTDA', 'Manutenção de veículos', 8000, $ANO.'-06-02'),
    $k(6, sprintf('%s-1-%06d/%d', $PREF, 99, $ANO - 1), 1, 'Contrato (termo inicial)', 'PJ', $BRIGADA, 'BRIGADA TREINAMENTOS LTDA', 'Treinamento de brigada de incêndio', 7000, ($ANO - 1).'-12-15'),
];
$curK = ['etapa' => 'contratos', 'orgao_idx' => 1, 'orgao_cnpj' => $PREF, 'total_orgaos' => 2, 'mes_idx' => 5, 'total_meses' => 12, 'pagina' => 1, 'total_paginas' => 1];
$r = api('POST', '/api/n8n/dados/lote', ['coleta_id' => $coleta->id, 'execucao_id' => $coleta->execucao_id, 'tipo' => 'contratos', 'cursor' => $curK, 'contratos' => $contratos]);
ok($r->getStatusCode() === 200 && (corpo($r)['gravados'] ?? null) === 6, 'lote de contratos: 6 gravados');
ok(Contrato::where('contratacao_id', Contratacao::where('numero_controle_pncp', $B['numeroControlePNCP'])->value('id'))->count() === 2, 'contrato e empenho ligados à contratação B pelo nº da compra');
ok((int) Contrato::where('valor_global', 7000)->value('ano') === $ANO - 1, 'contrato sem contratação ligada usa o ano da assinatura ('.($ANO - 1).')');
$coleta->refresh();
ok(in_array($ANO - 1, $coleta->contadores['anos_afetados'] ?? [], true), 'coleta registra o outro ano afetado');

secao('Conclusão: classificação, valores (§7.1) e resumo');
$r = api('POST', '/api/n8n/dados/concluida', ['coleta_id' => $coleta->id, 'execucao_id' => $coleta->execucao_id, 'resumo' => ['lotes' => 2]]);
$coleta->refresh();
ok($r->getStatusCode() === 200 && $coleta->status === Coleta::CONCLUIDA && $coleta->concluida_em !== null, 'concluída · '.$r->getContent());
ok(Execucao::find($coleta->execucao_id)->status === Execucao::SUCESSO, 'execução finalizada com sucesso');
ok(Municipio::where('codigo_ibge', $IBGE)->value('ultima_coleta_em') !== null, 'município com ultima_coleta_em');
$cat = fn ($c) => Contratacao::where('numero_controle_pncp', $c['numeroControlePNCP'])->first();
ok($cat($A)->categoria === 'capacitacao' && $cat($A)->categoria_origem === 'amparo', 'A: capacitação por amparo');
ok($cat($B)->categoria === 'capacitacao' && $cat($B)->categoria_origem === 'regra', 'B: capacitação por regra ("inscrição", "curso")');
ok($cat($C)->categoria === 'capacitacao', 'C: capacitação ("treinamento")');
ok($cat($G)->categoria === 'outros', 'G: "concurso público" não vira capacitação');
ok($cat($E)->categoria === 'outros' && $cat($E)->categoria_origem === 'padrao', 'E: outros (sem regra)');

$v = fn ($c) => DB::table('dg_valores')->where('origem_tipo', 'contratacao')->where('origem_id', $cat($c)->id)->get();
ok($v($A)->count() === 1 && (float) $v($A)[0]->valor === 5794.0 && $v($A)[0]->fonte_valor === 'resultado', 'A: R$ 5.794,00 pelo resultado (2 × 2.897)');
ok($v($B)->count() === 1 && (float) $v($B)[0]->valor === 4500.0 && $v($B)[0]->fonte_valor === 'contrato' && (int) $v($B)[0]->is_unyflex === 1, 'B: contrato + empenho contam UMA vez (R$ 4.500,00), Unyflex');
ok($v($C)->count() === 1 && $v($C)[0]->tipo_pessoa === 'PF' && $v($C)[0]->fornecedor_id === null, 'C: valor de PF sem fornecedor');
ok($v($E)[0]->fonte_valor === 'homologado' && (float) $v($E)[0]->valor === 100000.0, 'E: homologado sem fornecedor');
ok($v($F)[0]->fonte_valor === 'estimado', 'F: só estimado');
$avY = DB::table('dg_valores')->where('origem_tipo', 'contrato')->whereIn('origem_id', Contrato::where('numero_controle_compra', $compraY)->pluck('id'))->get();
ok($avY->count() === 1 && (float) $avY[0]->valor === 8000.0, 'avulsos da mesma compra: contrato conta, empenho não');

$res = ResumoMunicipioAno::where('codigo_ibge', $IBGE)->where('ano', $ANO)->first();
ok($res !== null, 'resumo do ano criado');
ok((float) $res->total_contratado === 144294.0, 'total contratado = R$ 144.294,00 (estimado fora) · '.$res->total_contratado);
ok((float) $res->total_capacitacao === 15294.0, 'total capacitação = R$ 15.294,00 · '.$res->total_capacitacao);
ok((float) $res->total_unyflex === 4500.0 && (float) $res->total_unyflex_capacitacao === 4500.0, 'total Unyflex = R$ 4.500,00 (todo em capacitação)');
ok($res->qtd_contratacoes === 7 && $res->qtd_capacitacao === 4 && $res->qtd_contratos_avulsos === 3, 'contagens: 7 contratações, 4 de capacitação, 3 contratos avulsos');
ok($res->qtd_sem_fornecedor === 3 && $res->qtd_so_estimado === 1 && $res->qtd_orgaos === 2, 'cobertura: 3 sem fornecedor, 1 só estimado, 2 órgãos');
$res2 = ResumoMunicipioAno::where('codigo_ibge', $IBGE)->where('ano', $ANO - 1)->first();
ok((float) $res2->total_capacitacao === 7000.0, 'resumo do ano anterior (já existente) recalculado com o contrato de dezembro');
ok(api('POST', '/api/n8n/dados/lote', ['coleta_id' => $coleta->id, 'tipo' => 'contratos', 'contratos' => []])->getStatusCode() === 409, 'lote depois de concluída → 409 (n8n para)');
ok(api('POST', '/api/n8n/dados/concluida', ['coleta_id' => $coleta->id])->getStatusCode() === 200, 'concluída repetida → 200 idempotente');

secao('LGPD (pessoa física)');
$achou = false;
foreach (['dg_contratacoes', 'dg_contratacao_itens', 'dg_resultados', 'dg_contratos', 'dg_fornecedores', 'dg_valores', 'dg_coletas', 'dg_execucoes'] as $t) {
    foreach (DB::table($t)->get() as $linha) {
        $txt = json_encode($linha, JSON_UNESCAPED_UNICODE);
        if (str_contains($txt, $CPF) || str_contains($txt, 'FULANA')) {
            $achou = $t;
        }
    }
}
ok($achou === false, 'nome e CPF da pessoa física não aparecem em nenhuma tabela dg_'.($achou ? " (achado em {$achou})" : ''));

secao('Reclassificação manual e reaplicação');
$g = $cat($G);
$r = web('POST', '/dados/contratacoes/'.$g->id.'/reclassificar', ['categoria' => 'capacitacao'], $admin);
$g->refresh();
ok($r->getStatusCode() === 302 && $g->categoria === 'capacitacao' && $g->categoria_origem === 'manual' && $g->revisado_por === $admin->id, 'reclassificação manual grava categoria, origem e revisor');
ok((float) ResumoMunicipioAno::where('codigo_ibge', $IBGE)->where('ano', $ANO)->value('total_capacitacao') === 35294.0, 'resumo recalculado na hora (+ R$ 20.000,00)');
$tot = app(ClassificacaoService::class)->reaplicarAno($ANO);
ok($cat($G)->categoria_origem === 'manual' && $cat($G)->categoria === 'capacitacao' && $tot['municipios'] === 1, 'reaplicar regras não mexe na classificação manual');
// Reprocessar (reenviar o lote) também não muda a manual nem os campos internos
$g->forceFill(['vinculo_interno' => 'Turma 12/2026', 'observacao_interna' => 'venda do Paulo'])->save();
$coleta2Ok = app(App\Services\DadosGerenciais\ColetaService::class);
$coleta->refresh();
$coleta2Ok->reprocessar($coleta);
$coleta->refresh();
api('POST', '/api/n8n/dados/lote', ['coleta_id' => $coleta->id, 'execucao_id' => $coleta->execucao_id, 'tipo' => 'contratacoes', 'cursor' => $cur, 'contratacoes' => [$G]]);
api('POST', '/api/n8n/dados/concluida', ['coleta_id' => $coleta->id, 'execucao_id' => $coleta->execucao_id]);
$g->refresh();
ok($g->categoria_origem === 'manual' && $g->vinculo_interno === 'Turma 12/2026' && $g->observacao_interna === 'venda do Paulo', 'reprocessar não apaga manual nem campos internos');
$r = web('POST', '/dados/contratacoes/'.$g->id.'/reclassificar', ['categoria' => 'automatica'], $admin);
ok($cat($G)->categoria === 'outros' && $cat($G)->categoria_origem === 'padrao', '"voltar para automática" reaplica as regras');

secao('Retomar, cancelar e fila "todos os clientes"');
$GLOBALS['n8n_status'] = 500;
$r = web('POST', '/dados/coletas', ['codigo_ibge' => '4106902', 'ano' => $ANO, 'modo' => 'rapida'], $admin);
$c3 = Coleta::where('codigo_ibge', '4106902')->latest('id')->first();
ok($c3 && $c3->status === Coleta::ERRO && str_contains((string) $c3->erro_mensagem, 'HTTP 500'), 'disparo com n8n fora do ar → coleta com erro legível');
$c3->forceFill(['cursor' => ['etapa' => 'contratos', 'orgao_idx' => 0, 'orgao_cnpj' => $PREF, 'mes_idx' => 3, 'pagina' => 1, 'total_paginas' => 1]])->save();
$GLOBALS['n8n_status'] = 200;
$antes = $c3->execucao_id;
$r = web('POST', '/dados/coletas/'.$c3->id.'/retomar', [], $admin);
$c3->refresh();
$ultimo = null;
Http::assertSent(function ($req) use (&$ultimo) {
    $ultimo = $req;

    return true;
});
ok($c3->status === Coleta::PENDENTE && $c3->execucao_id !== $antes && ($ultimo->data()['cursor']['mes_idx'] ?? null) === 3, 'retomar: nova execução e payload com o cursor gravado');
$r = web('POST', '/dados/coletas/'.$c3->id.'/cancelar', [], $admin);
ok($c3->fresh()->status === Coleta::ERRO && api('POST', '/api/n8n/dados/lote', ['coleta_id' => $c3->id, 'tipo' => 'contratos', 'contratos' => []])->getStatusCode() === 409, 'cancelar → lotes seguintes recebem 409');

$r = web('POST', '/dados/coletas/clientes', ['ano' => $ANO - 1, 'modo' => 'rapida'], $admin);
$fila = Coleta::whereNotNull('grupo')->orderBy('posicao_fila')->get();
ok($fila->count() === 2 && $fila[0]->status === Coleta::PENDENTE && $fila[1]->status === Coleta::NA_FILA, 'todos os clientes: 2 coletas, a 1ª dispara e a 2ª espera na fila');
api('POST', '/api/n8n/dados/erro', ['coleta_id' => $fila[0]->id, 'execucao_id' => $fila[0]->execucao_id, 'mensagem' => 'PNCP fora do ar']);
ok($fila[0]->fresh()->status === Coleta::ERRO && $fila[1]->fresh()->status === Coleta::PENDENTE, 'erro na 1ª → a 2ª da fila é disparada');
api('POST', '/api/n8n/dados/lote', ['coleta_id' => $fila[1]->id, 'execucao_id' => $fila[1]->fresh()->execucao_id, 'tipo' => 'contratacoes', 'contratacoes' => []]);
$rr = api('GET', '/api/n8n/dados/coletas/'.$fila[1]->id.'/orgaos', []);
ok(corpo($rr)['orgaos'] === [], 'modo rápido sem capacitação no ano → nenhum órgão para a etapa de contratos');
api('POST', '/api/n8n/dados/concluida', ['coleta_id' => $fila[1]->id]);
ok($fila[1]->fresh()->status === Coleta::CONCLUIDA, '2ª coleta da fila concluída');

secao('Telas (admin)');
$paginas = [
    '/dados', '/dados?ano='.($ANO - 1).'&escopo=todos', '/dados/municipios', '/dados/municipios?ordem=capacitacao&coletado=1',
    '/dados/contratacoes', '/dados/contratacoes?categoria=capacitacao&unyflex=1&ano='.$ANO, '/dados/contratacoes?sem_fornecedor=1&fornecedor=ceap',
    '/dados/contratacoes/'.$cat($A)->id, '/dados/contratos/'.Contrato::first()->id, '/dados/fornecedores', '/dados/fornecedores?categoria=todas&ano=',
    '/dados/fornecedores/'.Fornecedor::first()->id, '/dados/coletas', '/dados/coletas?municipio='.$IBGE, '/dados/coletas/'.$coleta->id,
    '/dados/execucoes', '/dados/execucoes/'.$coleta->execucao_id, '/dados/integracoes', '/dados/configuracoes', '/dados/usuarios', '/dados/mercado',
];
foreach (array_keys(App\Services\DadosGerenciais\ConsultaService::ABAS) as $aba) {
    $paginas[] = "/dados/municipios/{$IBGE}?ano={$ANO}&aba={$aba}";
}
$paginas[] = "/dados/municipios/4119905?ano={$ANO}";
foreach ($paginas as $p) {
    $r = web('GET', $p, [], $admin);
    $html = $r->getContent();
    ok($r->getStatusCode() === 200 && ! str_contains($html, 'gasto') && ! str_contains($html, 'valor pago'), "GET {$p} → ".$r->getStatusCode());
}
$html = web('GET', "/dados/municipios/{$IBGE}?ano={$ANO}&aba=resumo", [], $admin)->getContent();
ok(str_contains($html, 'R$ 15.294,00') || str_contains($html, 'R$ 15,3 mil') || str_contains($html, 'R$ 15 mil'), 'ficha mostra a capacitação em R$ pt-BR');
ok(str_contains($html, 'chart.umd.min.js') && str_contains($html, 'dg-graf-fornecedores'), 'ficha carrega o Chart.js e os dados do gráfico');
$json = web('GET', '/dados/municipios/buscar?q=Med', [], $admin)->getContent();
ok(str_contains($json, '"codigo_ibge":"4115804"') && str_contains($json, '"orgaos":2'), 'autocomplete devolve município + órgãos para a estimativa');

secao('Papel consulta (só leitura)');
ok(web('GET', '/dados/municipios/'.$IBGE.'?aba=capacitacao', [], $consulta)->getStatusCode() === 200, 'consulta lê a ficha');
$botao = 'aria-expanded="false">Reclassificar</button>';
ok(str_contains(web('GET', '/dados/municipios/'.$IBGE.'?aba=capacitacao&ano='.$ANO, [], $admin)->getContent(), $botao), 'admin vê o botão Reclassificar');
ok(! str_contains(web('GET', '/dados/municipios/'.$IBGE.'?aba=capacitacao&ano='.$ANO, [], $consulta)->getContent(), $botao)
    && ! str_contains(web('GET', '/dados/contratacoes/'.$cat($A)->id, [], $consulta)->getContent(), $botao), 'consulta não vê o botão Reclassificar (aba e detalhe)');
ok(! str_contains(web('GET', '/dados/contratacoes/'.$cat($A)->id, [], $consulta)->getContent(), 'name="vinculo_interno"'), 'consulta não vê o formulário de campos internos');
foreach ([['GET', '/dados/coletas'], ['POST', '/dados/coletas'], ['POST', '/dados/contratacoes/'.$cat($A)->id.'/reclassificar'], ['PUT', '/dados/municipios/'.$IBGE],
          ['POST', '/dados/fornecedores/'.Fornecedor::first()->id.'/concorrente'], ['GET', '/dados/usuarios'], ['GET', '/dados/configuracoes'], ['GET', '/dados/execucoes']] as [$m, $p]) {
    ok(web($m, $p, ['categoria' => 'outros'], $consulta)->getStatusCode() === 403, "consulta: {$m} {$p} → 403");
}
ok(web('GET', '/dados', [], null)->getStatusCode() === 302, 'sem login → redireciona para o login');

dg_fim();
