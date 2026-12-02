<?php

/*
| Bateria das Fases 0 e 1 (fundação + coleta PNCP) do módulo Fornecedores.
| NÃO rode direto: php tests/fornecedores/rodar.php --suite=fase1  (ver docs/fornecedores/TESTES.md)
*/

require __DIR__.'/_bootstrap.php';

use App\Models\Fornecedores\Busca;
use App\Models\Fornecedores\Contratacao;
use App\Models\Fornecedores\ContratacaoItem;
use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Participacao;
use App\Models\Fornecedores\Usuario;
use App\Rules\CnpjValido;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

forn_teste_schema(1);
// Relógio fixo ao meio-dia de Brasília: a bateria usa now() (UTC) como "hoje" e a validação usa o "hoje" de
// Brasília. Entre 21h e 24h (Brasília) os dois discordavam e "data final no futuro" derrubava a bateria.
Carbon\Carbon::setTestNow(Carbon\Carbon::parse(App\Services\Fornecedores\Tempo::hoje().' 12:00:00', 'America/Sao_Paulo'));

echo "== CnpjValido\n";
ok(CnpjValido::valido('11.222.333/0001-81'), 'CNPJ válido com máscara');
ok(CnpjValido::valido('11222333000181'), 'CNPJ válido sem máscara');
ok(! CnpjValido::valido('11222333000182'), 'DV errado rejeitado');
ok(! CnpjValido::valido('00000000000000'), 'repetido rejeitado');
ok(! CnpjValido::valido('123'), 'curto rejeitado');

echo "== Usuários e login\n";
$admin = Usuario::create(['nome' => 'Ana Admin', 'email' => 'ana@teste.local', 'password' => 'senha-forte-1', 'papel' => 'admin', 'ativo' => true]);
$vend = Usuario::create(['nome' => 'Vitor Vendedor', 'email' => 'vitor@teste.local', 'password' => 'senha-forte-2', 'papel' => 'vendedor', 'ativo' => true, 'meta_ligacoes_dia' => 40]);
ok(str_starts_with($admin->getRawOriginal('password') ?? $admin->password, '$2y$'), 'senha gravada com hash');
ok(Auth::guard('fornecedores')->validate(['email' => 'ana@teste.local', 'password' => 'senha-forte-1', 'ativo' => 1]), 'credenciais válidas no guard fornecedores');
ok(! Auth::guard('fornecedores')->validate(['email' => 'ana@teste.local', 'password' => 'errada', 'ativo' => 1]), 'senha errada recusada');

$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
function req($method, $uri, $data = [], $headers = []) {
    global $http;
    $r = Illuminate\Http\Request::create($uri, $method, $data, [], [], array_merge(['HTTP_ACCEPT' => 'text/html'], $headers));
    $resp = $http->handle($r);
    $http->terminate($r, $resp);
    return $resp;
}

$r = req('GET', '/fornecedores/login');
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Entrar no painel'), 'GET /fornecedores/login 200');
$r = req('GET', '/fornecedores');
ok($r->getStatusCode() === 302 && str_contains($r->headers->get('Location'), '/fornecedores/login'), 'dashboard sem login → redirect para forn.login');

// Notificação de reset (pt-BR) sem enviar e-mail
Notification::fake();
$r = req('POST', '/fornecedores/esqueci-senha', ['email' => 'ana@teste.local']);
Notification::assertSentTo($admin, App\Notifications\Fornecedores\RedefinirSenha::class);
ok(DB::table('forn_password_resets')->where('email', 'ana@teste.local')->exists(), 'token de reset gravado em forn_password_resets');
$r = req('POST', '/fornecedores/esqueci-senha', ['email' => 'naoexiste@teste.local']);
ok($r->getStatusCode() === 302, 'e-mail inexistente: mesma resposta (sem enumeração)');

Auth::guard('fornecedores')->login($vend);
echo "== Telas como VENDEDOR\n";
foreach (['/fornecedores' => 200, '/fornecedores/empresas' => 200, '/fornecedores/leads' => 200, '/fornecedores/buscas' => 403, '/fornecedores/usuarios' => 403, '/fornecedores/execucoes' => 403] as $uri => $esperado) {
    $r = req('GET', $uri);
    ok($r->getStatusCode() === $esperado, "GET $uri → $esperado (obtido {$r->getStatusCode()})");
}
$html = req('GET', '/fornecedores')->getContent();
ok(! str_contains($html, 'forn/buscas') && ! str_contains($html, '>Usuários<'), 'menu do vendedor esconde Buscas/Usuários');

Auth::guard('fornecedores')->login($admin);
echo "== Telas como ADMIN (base vazia)\n";
foreach (['/fornecedores', '/fornecedores/buscas', '/fornecedores/buscas/nova', '/fornecedores/contratacoes', '/fornecedores/empresas', '/fornecedores/execucoes', '/fornecedores/usuarios', '/fornecedores/usuarios/novo', '/fornecedores/usuarios/'.$vend->id.'/editar', '/fornecedores/integracoes', '/fornecedores/configuracoes', '/fornecedores/rotas', '/fornecedores/agenda'] as $uri) {
    $r = req('GET', $uri);
    ok($r->getStatusCode() === 200, "GET $uri → 200 (obtido {$r->getStatusCode()})");
    if ($r->getStatusCode() >= 500) { echo substr(strip_tags($r->getContent()), 0, 600), PHP_EOL; }
}

echo "== CRUD de usuário\n";
$r = req('POST', '/fornecedores/usuarios', ['nome' => 'Gil Gestor', 'email' => 'GIL@teste.local', 'papel' => 'gestor', 'telefone' => '(41) 99999-0000', 'ramal' => '201', 'meta_ligacoes_dia' => '30', 'ativo' => '1', 'password' => 'senha-gestor', 'password_confirmation' => 'senha-gestor']);
$gil = Usuario::where('email', 'gil@teste.local')->first();
ok($gil && $gil->papel === 'gestor' && $gil->telefone === '41999990000', 'gestor criado com e-mail minúsculo e telefone só dígitos');
$r = req('PUT', '/fornecedores/usuarios/'.$admin->id, ['nome' => 'Ana Admin', 'email' => 'ana@teste.local', 'papel' => 'vendedor', 'ativo' => '1']);
ok($admin->fresh()->papel === 'admin', 'admin não consegue remover o próprio papel de admin');

echo "== Busca: disparo n8n (fake)\n";
Http::fake(['n8n.exemplo.test/*' => Http::response(['ok' => true], 200)]);
$r = req('POST', '/fornecedores/buscas', ['uf' => 'PR', 'municipio_nome' => 'Curitiba', 'codigo_ibge' => '4106902', 'data_inicial' => now()->subDays(10)->toDateString(), 'data_final' => now()->toDateString()]);
$busca = Busca::latest('id')->first();
ok($busca && $busca->status === 'pendente', 'busca criada como pendente');
ok($busca->modalidades === [4, 5, 6, 7, 8], 'modalidades padrão 4–8');
$enviado = null;
Http::assertSent(function ($req) use (&$enviado) { $enviado = $req; return $req->hasHeader('X-Webhook-Secret', 'segredo-teste') && str_contains($req->url(), 'n8n.exemplo.test'); });
ok($enviado && $enviado['filtros']['data_inicial'] === now()->subDays(10)->format('Ymd'), 'datas enviadas em AAAAMMDD');
ok($enviado && $enviado['callbacks']['lote'] === 'https://tunel.exemplo.test/api/n8n/fornecedores/lote', 'callback_url usa FORNECEDORES_CALLBACK_URL');
$ex = Execucao::latest('id')->first();
ok($ex && $ex->status === 'rodando' && $ex->referencia_id === $busca->id, 'execução n8n registrada como rodando');

$r = req('POST', '/fornecedores/buscas', ['uf' => 'PR', 'municipio_nome' => 'Curitiba', 'codigo_ibge' => '3550308', 'data_inicial' => now()->subDays(10)->toDateString(), 'data_final' => now()->toDateString()]);
ok(Busca::count() === 1, 'IBGE de outra UF recusado');
$r = req('POST', '/fornecedores/buscas', ['uf' => 'PR', 'municipio_nome' => 'Curitiba', 'codigo_ibge' => '4106902', 'data_inicial' => now()->subDays(120)->toDateString(), 'data_final' => now()->toDateString()]);
ok(Busca::count() === 1, 'período > 90 dias recusado');

echo "== Callbacks\n";
function api($acao, $payload, $segredo = 'segredo-teste') {
    $h = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
    if ($segredo !== null) $h['HTTP_X_WEBHOOK_SECRET'] = $segredo;
    global $http;
    $r = Illuminate\Http\Request::create('/api/n8n/fornecedores/'.$acao, 'POST', [], [], [], $h, json_encode($payload));
    $resp = $http->handle($r); $http->terminate($r, $resp); return $resp;
}
ok(api('lote', ['busca_id' => $busca->id], null)->getStatusCode() === 401, 'sem header → 401');
ok(api('lote', ['busca_id' => $busca->id], 'errado')->getStatusCode() === 401, 'segredo errado → 401');
config(['fornecedores.n8n.secret' => '']);
ok(api('lote', ['busca_id' => $busca->id], '')->getStatusCode() === 503, 'segredo vazio na config → 503 (falha fechado)');
config(['fornecedores.n8n.secret' => 'segredo-teste']);

$lote = [
    'busca_id' => $busca->id, 'execucao_id' => $ex->id, 'modalidade' => 6, 'pagina' => 1, 'total_paginas' => 2,
    'contratacoes' => [[
        'numeroControlePNCP' => '76417005000186-1-000123/2026',
        'orgaoEntidade' => ['cnpj' => '76417005000186', 'razaoSocial' => 'MUNICIPIO DE CURITIBA'],
        'unidadeOrgao' => ['ufSigla' => 'PR', 'municipioNome' => 'Curitiba', 'codigoIbge' => '4106902'],
        'modalidadeId' => 6, 'modalidadeNome' => 'Pregão - Eletrônico', 'objetoCompra' => 'Aquisição de material de limpeza',
        'valorTotalEstimado' => 152400.5, 'valorTotalHomologado' => 120000, 'dataPublicacaoPncp' => now()->subDays(3)->toIso8601String(),
        'situacaoCompraNome' => 'Divulgada no PNCP', 'anoCompra' => 2026, 'sequencialCompra' => 123, 'srp' => true,
        'itens' => [
            ['numeroItem' => 1, 'descricao' => 'Detergente 500ml', 'quantidade' => 1000, 'valorTotal' => 2500, 'situacaoCompraItemNome' => 'Homologado', 'temResultado' => true,
             'resultados' => [
                ['niFornecedor' => '11222333000181', 'tipoPessoa' => 'PJ', 'nomeRazaoSocialFornecedor' => 'LIMPA BEM LTDA', 'valorUnitarioHomologado' => 2.1, 'quantidadeHomologada' => 1000, 'ordemClassificacaoSrp' => 1, 'porteFornecedorNome' => 'ME'],
                ['niFornecedor' => '11444777000161', 'tipoPessoa' => 'PJ', 'nomeRazaoSocialFornecedor' => 'BRILHO SA', 'valorUnitarioHomologado' => 2.3, 'quantidadeHomologada' => 1000, 'ordemClassificacaoSrp' => 2],
                ['niFornecedor' => '12345678909', 'tipoPessoa' => 'PF', 'nomeRazaoSocialFornecedor' => 'FULANO'],
                ['niFornecedor' => '11222333000182', 'tipoPessoa' => 'PJ', 'nomeRazaoSocialFornecedor' => 'CNPJ ERRADO'],
             ]],
            ['numeroItem' => 2, 'descricao' => 'Sabão em pó', 'quantidade' => 100, 'situacaoCompraItemNome' => 'Homologado',
             'resultados' => [['niFornecedor' => '11.222.333/0001-81', 'tipoPessoa' => 'PJ', 'nomeRazaoSocialFornecedor' => 'LIMPA BEM LTDA', 'valorUnitarioHomologado' => 9, 'situacaoCompraItemResultadoId' => 2]]],
        ],
    ]],
];
$r1 = api('lote', $lote);
$j1 = json_decode($r1->getContent(), true);
ok($r1->getStatusCode() === 200 && $j1['empresas_novas'] === 2, 'lote 1: 200, 2 empresas novas (lote: '.$r1->getContent().')');
ok($j1['descartados_pf'] === 1 && $j1['cnpj_invalidos'] === 1, 'PF descartado e CNPJ inválido contado');
$r2 = api('lote', $lote);
$j2 = json_decode($r2->getContent(), true);
ok(Contratacao::count() === 1 && ContratacaoItem::count() === 2 && Empresa::count() === 2 && Participacao::count() === 3, 'reenvio idempotente: 1 contratação, 2 itens, 2 empresas, 3 participações');
ok($j2['empresas_novas'] === 0 && Busca::find($busca->id)->total_empresas_novas === 2, 'reenvio não soma empresas novas em dobro');
$limpa = Empresa::where('cnpj', '11222333000181')->first();
ok(Participacao::where('empresa_id', $limpa->id)->where('numero_item', 2)->value('situacao') === 'participante', 'resultado cancelado → participante');
$brilho = Empresa::where('cnpj', '11444777000161')->first();
$pb = Participacao::where('empresa_id', $brilho->id)->first();
ok($pb->situacao === 'classificado' && (float) $pb->valor_homologado === 2300.0, 'SRP ordem 2 → classificado; valor = unitário × quantidade');
$b = Busca::find($busca->id);
ok($b->status === 'em_andamento' && $b->progresso['6']['pagina'] === 1 && $b->progresso['6']['ok'] === false, 'busca em andamento, progresso modalidade 6 = 1/2');

// Lote vazio de outra modalidade + página 2
api('lote', ['busca_id' => $busca->id, 'modalidade' => 8, 'pagina' => 1, 'total_paginas' => 0, 'contratacoes' => []]);
api('lote', ['busca_id' => $busca->id, 'modalidade' => 6, 'pagina' => 2, 'total_paginas' => 2, 'contratacoes' => []]);
$b->refresh();
ok($b->progresso['8']['ok'] === true && $b->progresso['6']['ok'] === true, 'modalidade sem resultado e página final marcadas ok');
ok(api('lote', ['busca_id' => 999999, 'modalidade' => 6, 'pagina' => 1, 'total_paginas' => 1, 'contratacoes' => []])->getStatusCode() === 404, 'busca inexistente → 404');
ok(api('lote', ['busca_id' => $busca->id])->getStatusCode() === 422, 'payload incompleto → 422');

$rc = api('concluida', ['busca_id' => $busca->id, 'execucao_id' => $ex->id, 'total_registros' => 1]);
$b->refresh(); $ex->refresh();
ok($rc->getStatusCode() === 200 && $b->status === 'concluida' && $ex->status === 'sucesso' && $ex->duracao_ms !== null, 'concluida fecha busca e execução');
ok(str_contains((string) $b->erro_mensagem, '4, 5, 7'), 'conclusão avisa modalidades sem confirmação (4,5,7)');
$res = $ex->resumoArray();
ok(($res['totais']['lotes'] ?? 0) === 3 && ($res['totais']['empresas_novas'] ?? -1) === 2, 'resumo da execução: 3 lotes, 2 empresas novas (sem contar reenvio)');

echo "== Valor homologado (formato real: sem valorTotalHomologado no resultado)\n";
$pl1 = Participacao::where('empresa_id', $limpa->id)->where('numero_item', 1)->first();
$pl2 = Participacao::where('empresa_id', $limpa->id)->where('numero_item', 2)->first();
ok((float) $pl1->valor_homologado === 2100.0, 'unitário 2,10 × quantidadeHomologada 1000 = R$ 2.100,00');
ok((float) $pl2->valor_homologado === 900.0, 'sem quantidadeHomologada: unitário 9 × quantidade do item 100 = R$ 900,00');
$lotePrio = $lote; $lotePrio['contratacoes'][0]['itens'] = [['numeroItem' => 3, 'descricao' => 'Item com desconto', 'quantidade' => 1000,
    'resultados' => [['niFornecedor' => '11222333000181', 'tipoPessoa' => 'PJ', 'nomeRazaoSocialFornecedor' => 'LIMPA BEM LTDA', 'valorTotalHomologado' => 1500, 'valorUnitarioHomologado' => 2, 'quantidadeHomologada' => 1000]]]];
api('lote', $lotePrio);
ok((float) Participacao::where('empresa_id', $limpa->id)->where('numero_item', 3)->value('valor_homologado') === 1500.0, 'valorTotalHomologado (R$ 1.500) tem prioridade sobre unitário × quantidade (R$ 2.000)');

echo "== Duas buscas com a mesma contratação (forn_busca_contratacoes)\n";
$busca2 = Busca::create(['usuario_id' => $admin->id, 'uf' => 'PR', 'codigo_ibge' => '4106902', 'municipio_nome' => 'Curitiba', 'data_inicial' => now()->subDays(5), 'data_final' => now(), 'modalidade' => 6, 'modalidades' => [6], 'progresso' => [], 'status' => 'pendente']);
$loteB2 = $lote; $loteB2['busca_id'] = $busca2->id; unset($loteB2['execucao_id']); $loteB2['total_paginas'] = 1;
$rb2 = api('lote', $loteB2);
$c1 = Contratacao::first();
ok($rb2->getStatusCode() === 200 && Contratacao::count() === 1, 'mesma contratação não duplica');
ok($c1->busca_id === $busca->id, 'forn_contratacoes.busca_id continua sendo a PRIMEIRA busca');
ok(DB::table('forn_busca_contratacoes')->count() === 2, 'vínculo gravado para as duas buscas');
ok(Busca::find($busca2->id)->total_contratacoes === 1 && Busca::find($busca->id)->total_contratacoes === 1, 'cada busca conta 1 contratação');
api('lote', $loteB2);
ok(DB::table('forn_busca_contratacoes')->count() === 2, 'reenvio não duplica o vínculo');
ok($busca2->contratacoes()->count() === 1 && $c1->buscas()->count() === 2, 'relações Busca::contratacoes e Contratacao::buscas pelo vínculo');
ok(Contratacao::daBusca($busca2->id)->count() === 1 && Contratacao::daBusca(999)->count() === 0, 'filtro ?busca usa o vínculo');
ok(str_contains(req('GET', '/fornecedores/contratacoes?busca='.$busca2->id)->getContent(), 'material de limpeza'), 'tela Contratações filtrada pela busca 2 mostra a contratação');
ok(str_contains(req('GET', '/fornecedores/contratacoes/'.$c1->id)->getContent(), 'Também em'), 'ficha mostra 1ª busca e "também em"');

echo "== Retomar / reprocessar / erro\n";
$r = req('POST', '/fornecedores/buscas/'.$busca->id.'/retomar');
ok(Busca::find($busca->id)->status === 'concluida', 'retomar busca concluída é recusado');
$r = req('POST', '/fornecedores/buscas/'.$busca->id.'/reprocessar');
$b->refresh();
ok($b->status === 'pendente' && $b->progresso === [] && Execucao::where('referencia_id', $busca->id)->count() === 2, 'reprocessar zera progresso e cria nova execução');
$ex2 = Execucao::latest('id')->first();
api('erro', ['busca_id' => $busca->id, 'execucao_id' => $ex2->id, 'mensagem' => 'PNCP respondeu 500', 'modalidade' => 6, 'pagina' => 3]);
$b->refresh(); $ex2->refresh();
ok($b->status === 'erro' && $ex2->status === 'erro' && str_contains($ex2->erro, 'página 3'), 'callback erro marca busca e execução');
$r = req('POST', '/fornecedores/buscas/'.$busca->id.'/retomar');
ok(Busca::find($busca->id)->status === 'pendente', 'retomar após erro volta para pendente');

// Disparo falhando (n8n fora do ar)
Http::swap(new Illuminate\Http\Client\Factory());
Http::fake(['n8n.exemplo.test/*' => Http::response('falhou', 500)]);
$r = req('POST', '/fornecedores/buscas', ['uf' => 'SC', 'municipio_nome' => 'Xanxerê', 'codigo_ibge' => '4219507', 'data_inicial' => now()->subDays(5)->toDateString(), 'data_final' => now()->toDateString(), 'modalidade' => '6']);
$bf = Busca::latest('id')->first();
ok($bf->uf === 'SC' && $bf->status === 'erro' && str_contains($bf->erro_mensagem, 'HTTP 500') && $bf->modalidades === [6], 'disparo com falha → busca em erro com mensagem');

echo "== Travada\n";
Busca::whereKey($busca->id)->update(['status' => 'em_andamento', 'ultimo_lote_em' => now()->subMinutes(45)]);
ok(Busca::find($busca->id)->estaTravada() && Busca::travadas()->count() === 1, 'busca sem lote há 45 min = travada');

echo "== Telas com dados (admin)\n";
$c = Contratacao::first();
foreach (['/fornecedores', '/fornecedores/buscas', '/fornecedores/buscas?status=travada', '/fornecedores/buscas/'.$busca->id, '/fornecedores/contratacoes', '/fornecedores/contratacoes?q=limpeza&uf=PR&modalidade=6', '/fornecedores/contratacoes/'.$c->id, '/fornecedores/empresas', '/fornecedores/empresas?situacao=vencedor&ordem=participacoes', '/fornecedores/empresas?busca='.$busca->id, '/fornecedores/empresas/'.$limpa->id, '/fornecedores/execucoes', '/fornecedores/execucoes?status=erro&tipo=n8n', '/fornecedores/execucoes/'.$ex->id, '/fornecedores/execucoes/'.$ex2->id] as $uri) {
    $r = req('GET', $uri);
    ok($r->getStatusCode() === 200, "GET $uri → 200 (obtido {$r->getStatusCode()})");
    if ($r->getStatusCode() >= 500) { echo substr(preg_replace('/\s+/', ' ', strip_tags($r->getContent())), 0, 900), PHP_EOL; }
}
$html = req('GET', '/fornecedores/contratacoes/'.$c->id)->getContent();
ok(str_contains($html, 'R$ 152.400,50') && str_contains($html, 'LIMPA BEM LTDA'), 'valores em R$ 1.524,00 e fornecedores na ficha da contratação');
$html = req('GET', '/fornecedores/empresas/'.$limpa->id)->getContent();
ok(str_contains($html, '11.222.333/0001-81') && str_contains($html, now()->subDays(3)->format('d/m/Y')), 'ficha da empresa: CNPJ formatado e data dd/mm/aaaa');

echo "== Rate limiter forn-n8n\n";
$status = [];
for ($i = 0; $i < 35; $i++) { $status[] = api('concluida', ['busca_id' => $busca->id], 'segredo-errado')->getStatusCode(); }
ok(in_array(429, $status, true) && count(array_filter($status, fn ($s) => $s === 401)) <= 30, 'segredo errado: balde por IP (30/min) → 429');
$bom = [];
for ($i = 0; $i < 40; $i++) { $bom[] = api('lote', ['busca_id' => $busca->id, 'modalidade' => 6, 'pagina' => 2, 'total_paginas' => 2, 'contratacoes' => []])->getStatusCode(); }
ok(! in_array(429, $bom, true) && count(array_unique($bom)) === 1 && $bom[0] === 200, 'segredo certo: outro balde (600/min), 40 lotes seguidos sem 429 mesmo com o IP bloqueado');
$rota = app('router')->getRoutes()->getByName('api.forn.lote')->gatherMiddleware();
ok(in_array('throttle:forn-n8n', $rota, true) && ! in_array('Illuminate\Routing\Middleware\ThrottleRequests:api', app('router')->gatherRouteMiddleware(app('router')->getRoutes()->getByName('api.forn.lote')), true), 'rota usa throttle:forn-n8n e não throttle:api');
$social = app('router')->gatherRouteMiddleware(app('router')->getRoutes()->getByName('api.social.due'));
ok(in_array('Illuminate\Routing\Middleware\ThrottleRequests:api', $social, true), 'demais rotas api continuam com throttle:api');

echo "== Logout não derruba o guard web\n";
$r = req('POST', '/fornecedores/logout');
ok($r->getStatusCode() === 302 && ! Auth::guard('fornecedores')->check(), 'logout do guard fornecedores');

forn_teste_fim();
