<?php

/*
| Bateria da Fase 3 (atas com IA) do módulo Fornecedores.
| NÃO rode direto: php tests/fornecedores/rodar.php --suite=fase3
| Sem rede: PNCP, n8n e Claude Platform são simulados com Http::fake. Arquivos em Storage::fake.
*/

require __DIR__.'/_bootstrap.php';

use App\Models\Fornecedores\Busca;
use App\Models\Fornecedores\Contratacao;
use App\Models\Fornecedores\ContratacaoItem;
use App\Models\Fornecedores\Documento;
use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\Participacao;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\AtaService;
use App\Services\Fornecedores\ConfigService;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\LeadService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

forn_teste_schema(3);
Storage::fake('local');

$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
function req($method, $uri, $data = []) {
    global $http;
    $r = Illuminate\Http\Request::create($uri, $method, $data, [], [], ['HTTP_ACCEPT' => 'text/html']);
    $resp = $http->handle($r); $http->terminate($r, $resp);
    return $resp;
}
function api($method, $uri, $payload = [], $segredo = 'segredo-teste') {
    global $http;
    $h = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_WEBHOOK_SECRET' => $segredo];
    $r = Illuminate\Http\Request::create($uri, $method, $method === 'GET' ? $payload : [], [], [], $h, $method === 'GET' ? null : json_encode($payload));
    $resp = $http->handle($r); $http->terminate($r, $resp);
    return $resp;
}
function j($resp) { return json_decode($resp->getContent(), true) ?: []; }
function como(?Usuario $u) { Auth::guard('fornecedores')->logout(); if ($u) Auth::guard('fornecedores')->login($u); }
function erro500($r) { if ($r->getStatusCode() >= 500) echo '      '.substr(preg_replace('/\s+/', ' ', strip_tags($r->getContent())), 0, 900).PHP_EOL; }
function cnpjValido(int $base): string {
    $n = str_pad((string) $base, 8, '0', STR_PAD_LEFT).'0001';
    foreach ([[5,4,3,2,9,8,7,6,5,4,3,2], [6,5,4,3,2,9,8,7,6,5,4,3,2]] as $pesos) {
        $s = 0; foreach ($pesos as $i => $p) $s += (int) $n[$i] * $p; $r = $s % 11; $n .= $r < 2 ? '0' : (string) (11 - $r);
    }
    return $n;
}

// ---------------------------------------------------------------- simuladores (sem rede)
$GLOBALS['pdf'] = "%PDF-1.4\n1 0 obj << /Type /Font >> endobj\n(ATA DA SESSAO PUBLICA) Tj\n%%EOF";
$GLOBALS['claude'] = null;     // resposta da IA (array do corpo JSON) para a próxima chamada
$GLOBALS['downloads'] = [];    // url => bytes
function respostaClaude(array $dados, string $stop = 'end_turn'): array {
    return ['id' => 'msg_teste', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5', 'stop_reason' => $stop,
        'content' => $stop === 'refusal' ? [] : [['type' => 'text', 'text' => json_encode($dados)]],
        'usage' => ['input_tokens' => 12000, 'output_tokens' => 800, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0]];
}
Http::fake(function (HttpRequest $rq) {
    $url = $rq->url();
    if (str_contains($url, 'n8n.exemplo.test')) {
        return Http::response(['ok' => true], 200);
    }
    if (str_contains($url, 'api.anthropic.com')) {
        return Http::response($GLOBALS['claude'] ?? respostaClaude(['documento_relevante' => false, 'tipo_documento' => 'outro', 'resumo' => 'x', 'participantes' => [], 'observacoes' => null]), 200, ['request-id' => 'req_teste']);
    }
    if (str_contains($url, 'pncp.gov.br')) {
        return array_key_exists($url, $GLOBALS['downloads']) ? Http::response($GLOBALS['downloads'][$url], 200, ['Content-Type' => 'application/octet-stream']) : Http::response('', 404);
    }
    return Http::response('host inesperado no teste', 599);
});

config([
    'fornecedores.anthropic.api_key' => 'chave-teste',
    'fornecedores.atas.webhook' => 'https://n8n.exemplo.test/webhook/atas',
]);
$cfg = app(ConfigService::class);
$cfg->salvar(['atas_amostra_percentual' => 0, 'atas_confianca_minima' => 70]);

// ---------------------------------------------------------------- dados-base
secao('Fase 3 · instalação e dados');
Instalacao::limpar();
ok(Instalacao::fase3(), 'Instalacao::fase3() com forn_documentos e as colunas novas');
ok(Instalacao::diagnosticoFase3()['colunas_faltando'] === [], 'diagnóstico sem colunas faltando');
if ($GLOBALS['FORN_MODO'] === 'isolado') {
    try {
        DB::unprepared(file_get_contents($GLOBALS['root'].'/database/fornecedores/005_fase3.sql'));
        $rodouDeNovo = true;
    } catch (Throwable $e) {
        $rodouDeNovo = false;
        echo '      '.$e->getMessage().PHP_EOL;
    }
    Instalacao::limpar();
    ok($rodouDeNovo && Instalacao::fase3(), '005_fase3.sql rodado de novo sem erro (idempotente)');
    DB::table('forn_config')->delete();
}

$admin = Usuario::create(['nome' => 'Ana Admin', 'email' => 'ana@t.local', 'password' => 'senha-forte-1', 'papel' => 'admin', 'ativo' => true]);
$gestor = Usuario::create(['nome' => 'Gil Gestor', 'email' => 'gil@t.local', 'password' => 'senha-forte-1', 'papel' => 'gestor', 'ativo' => true]);
$vend = Usuario::create(['nome' => 'Vera Vendedora', 'email' => 'vera@t.local', 'password' => 'senha-forte-1', 'papel' => 'vendedor', 'ativo' => true]);
$busca = Busca::create(['usuario_id' => $admin->id, 'uf' => 'PR', 'data_inicial' => now()->subDays(30), 'data_final' => now(), 'modalidades' => [6], 'progresso' => [], 'status' => 'concluida']);

$orgao = cnpjValido(76417005);
$nova = function (int $n, array $extra = []) use ($busca, $orgao) {
    $c = Contratacao::create($extra + ['numero_controle_pncp' => "{$orgao}-1-00000{$n}/2026", 'busca_id' => $busca->id, 'orgao_cnpj' => $orgao, 'orgao_nome' => 'MUNICIPIO TESTE',
        'ano_compra' => 2026, 'sequencial_compra' => $n, 'uf' => 'PR', 'municipio' => 'Curitiba', 'objeto' => "Objeto C-{$n}", 'modalidade' => 6, 'data_publicacao' => now()->subDays($n)]);
    DB::table('forn_busca_contratacoes')->insert(['busca_id' => $busca->id, 'contratacao_id' => $c->id]);
    return $c;
};
$c1 = $nova(1); $c2 = $nova(2); $c3 = $nova(3, ['orgao_cnpj' => null]); $c4 = $nova(4); $c5 = $nova(5); $c6 = $nova(6);
foreach ([$c1, $c4, $c5, $c6] as $c) {
    ContratacaoItem::create(['contratacao_id' => $c->id, 'numero_item' => 1, 'descricao' => 'Papel A4', 'tem_resultado' => true]);
    ContratacaoItem::create(['contratacao_id' => $c->id, 'numero_item' => 2, 'descricao' => 'Caneta', 'tem_resultado' => false]);
}
$eA = Empresa::create(['cnpj' => cnpjValido(10000101), 'razao_social' => 'ALFA PAPELARIA LTDA', 'porte' => 'ME']);
$eB = Empresa::create(['cnpj' => cnpjValido(10000202), 'razao_social' => 'BETA COMERCIO EIRELI', 'porte' => 'ME']);
$cnpjE = cnpjValido(10000303); // aparece só na ata
$pA = Participacao::create(['empresa_id' => $eA->id, 'contratacao_id' => $c1->id, 'numero_item' => 1, 'situacao' => 'vencedor', 'origem' => 'api_pncp', 'valor_homologado' => 1000]);
$pB = Participacao::create(['empresa_id' => $eB->id, 'contratacao_id' => $c1->id, 'numero_item' => 1, 'situacao' => 'participante', 'origem' => 'api_pncp', 'ordem_classificacao' => 2]);
$leadB = app(LeadService::class)->criarParaEmpresa($eB);
$scoreAntes = $leadB->fresh()->score;

// ---------------------------------------------------------------- seleção por título e URL
secao('Seleção de anexos');
$svc = app(AtaService::class);
ok($svc->prioridadeTitulo('Termo de Homologação Pregão Lei 14.133') === null, 'termo de homologação: fora por padrão (Fase 3B: só trazia o vencedor)');
ok($svc->prioridadeTitulo('ATA DA SESSÃO PÚBLICA - PE 53-2026.pdf') === 2, 'ata da sessão: candidato forte (prioridade 2)');
ok($svc->prioridadeTitulo('Edital Pregão 053/2026') === null, 'edital: fora');
ok($svc->prioridadeTitulo('Anexo III - ARP158009_000382_2026.pdf') === null, 'ata de registro de preços (ARP): fora');
ok($svc->prioridadeTitulo('Ata de julgamento.docx') === null, '.docx: fora (a IA lê PDF)');
ok($svc->prioridadeTitulo('Formulario de Proposta objeto 12') === null, 'formulário de proposta: fora (excluir vence incluir)');
ok($svc->prioridadeTitulo('Lista atacadista.pdf') === null, '"atacadista" não casa com "ata" (palavra inteira)');
ok($svc->urlPermitida('https://pncp.gov.br/pncp-api/v1/orgaos/1/compras/2026/1/arquivos/1'), 'URL do PNCP permitida');
ok(! $svc->urlPermitida('http://pncp.gov.br/x') && ! $svc->urlPermitida('https://pncp.gov.br.evil.test/x') && ! $svc->urlPermitida('https://pncp.gov.br:8443/x') && ! $svc->urlPermitida('https://169.254.169.254/'), 'http, host parecido, porta e IP: recusados');

// ---------------------------------------------------------------- permissões e pedido manual
secao('Permissões e pedido manual');
como($vend);
ok(req('GET', '/fornecedores/atas')->getStatusCode() === 403, 'vendedor: /atas 403');
ok(req('POST', "/fornecedores/contratacoes/{$c1->id}/atas")->getStatusCode() === 403, 'vendedor: não pede processamento');
ok(req('GET', '/fornecedores/integracoes')->getStatusCode() === 403, 'vendedor: integrações 403');
como($gestor);
ok(req('GET', '/fornecedores/integracoes')->getStatusCode() === 403, 'gestor: integrações 403 (só admin)');
$r = req('GET', '/fornecedores/atas'); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Atas e documentos'), 'gestor: /atas 200');
$r = req('GET', "/fornecedores/contratacoes/{$c1->id}"); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Processar atas') && str_contains($r->getContent(), 'Não processadas'), 'contratação: botão "Processar atas" e status "Não processadas"');

$r = req('POST', "/fornecedores/contratacoes/{$c1->id}/atas"); erro500($r);
$c1->refresh();
ok($r->getStatusCode() === 302 && $c1->atas_status === 'pendente' && $c1->atas_solicitado_em, 'pedido manual: contratação na fila com prioridade');
Http::assertSent(fn ($rq) => str_contains($rq->url(), 'webhook/atas') && $rq->hasHeader('X-Webhook-Secret', 'segredo-teste') && $rq['origem'] === 'manual');
ok(true, 'webhook de atas chamado com o segredo');

$r = req('POST', '/fornecedores/contratacoes/atas', ['q' => 'Objeto C-2']); erro500($r);
ok($c2->fresh()->atas_solicitado_em !== null && $c4->fresh()->atas_solicitado_em === null, '"processar as filtradas": só a do filtro');
req('POST', "/fornecedores/contratacoes/{$c3->id}/atas");
ok($c3->fresh()->atas_solicitado_em === null, 'sem CNPJ do órgão (não dá para montar a URL): fica fora');
$r = req('GET', '/fornecedores/contratacoes?atas=pendente'); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Na fila') && str_contains($r->getContent(), 'Processar atas das filtradas'), 'lista: filtro e coluna de atas');

// ---------------------------------------------------------------- callbacks: segredo
secao('Callbacks: segredo e fila');
ok(api('GET', '/api/n8n/fornecedores/atas/pendentes', [], 'errado')->getStatusCode() === 401, 'segredo errado: 401');
config(['fornecedores.n8n.secret' => '']);
ok(api('GET', '/api/n8n/fornecedores/atas/pendentes', [], '')->getStatusCode() === 503, 'segredo vazio na config: 503 (falha fechado)');
config(['fornecedores.n8n.secret' => 'segredo-teste']);

$r = api('GET', '/api/n8n/fornecedores/atas/pendentes', ['limite' => 5]); erro500($r);
$fila = j($r);
$ids = array_column($fila['contratacoes'] ?? [], 'contratacao_id');
ok($r->getStatusCode() === 200 && $ids === [$c1->id, $c2->id], 'pendentes: só as pedidas, na ordem do pedido (automático desligado)');
ok($fila['contratacoes'][0]['url_arquivos'] === "https://pncp.gov.br/api/pncp/v1/orgaos/{$orgao}/compras/2026/1/arquivos", 'URL de anexos do PNCP montada');
ok($fila['callbacks']['documento'] === 'https://tunel.exemplo.test/api/n8n/fornecedores/atas/documento', 'callbacks usam FORNECEDORES_CALLBACK_URL');
$ex = Execucao::find($fila['execucao_id']);
ok($ex && $ex->tipo === 'atas' && $ex->workflow === 'atas-pncp' && $ex->status === 'rodando', 'execução tipo atas aberta');
ok($c1->fresh()->atas_status === 'processando', 'reservadas ficam "processando"');
ok(j(api('GET', '/api/n8n/fornecedores/atas/pendentes'))['total'] === 0, 'segunda rodada não pega as reservadas e não abre execução');

// ---------------------------------------------------------------- anexos
secao('Anexos e documentos');
$base = "https://pncp.gov.br/pncp-api/v1/orgaos/{$orgao}/compras/2026/1/arquivos";
$arquivos = [
    ['sequencialDocumento' => 1, 'titulo' => 'Edital PE 01-2026.pdf', 'tipoDocumentoId' => 2, 'tipoDocumentoNome' => 'Edital', 'url' => "{$base}/1", 'statusAtivo' => true],
    ['sequencialDocumento' => 3, 'titulo' => 'Resultado final', 'tipoDocumentoId' => 16, 'tipoDocumentoNome' => 'Outros Documentos', 'url' => "{$base}/3", 'statusAtivo' => true],
    ['sequencialDocumento' => 4, 'titulo' => 'Ata da Sessão Pública.pdf', 'tipoDocumentoId' => 16, 'tipoDocumentoNome' => 'Outros Documentos', 'url' => "{$base}/4", 'statusAtivo' => true],
    ['sequencialDocumento' => 5, 'titulo' => 'Ata da sessão (cópia).docx', 'url' => "{$base}/5"],
    ['sequencialDocumento' => 6, 'titulo' => 'Ata de julgamento', 'url' => 'https://evil.test/ata.pdf'],
    ['sequencialDocumento' => 7, 'titulo' => 'Ata antiga', 'url' => "{$base}/7", 'statusAtivo' => false],
];
$r = api('POST', '/api/n8n/fornecedores/atas/arquivos', ['execucao_id' => $ex->id, 'contratacao_id' => $c1->id, 'ok' => true, 'status_http' => 200, 'arquivos' => $arquivos]); erro500($r);
$docsResp = array_column(j($r)['documentos'] ?? [], 'documento_id');
$d4 = Documento::where('contratacao_id', $c1->id)->where('sequencial_documento', 4)->first();
$d3 = Documento::where('contratacao_id', $c1->id)->where('sequencial_documento', 3)->first();
ok($r->getStatusCode() === 200 && count($docsResp) === 2 && $d4 && $d3 && $docsResp === [$d4->id, $d3->id], 'escolhe ata (forte) e resultado; edital, .docx, host estranho e inativo ficam fora');
ok($d4->status_extracao === 'aguardando' && $d4->tipo === 'Outros Documentos' && $d4->url_origem === "{$base}/4", 'documento criado "aguardando"');
$r = api('POST', '/api/n8n/fornecedores/atas/arquivos', ['execucao_id' => $ex->id, 'contratacao_id' => $c1->id, 'ok' => true, 'arquivos' => $arquivos]);
ok(Documento::where('contratacao_id', $c1->id)->count() === 2, 'reenviar a lista não duplica documentos');

// Documento 4: a ata de verdade
$GLOBALS['downloads']["{$base}/4"] = $GLOBALS['pdf'];
$GLOBALS['claude'] = respostaClaude([
    'documento_relevante' => true, 'tipo_documento' => 'ata_sessao', 'resumo' => 'Ata do pregão: Alfa venceu; Beta desclassificada; Ômega inabilitada.', 'observacoes' => null,
    'participantes' => [
        ['cnpj' => $eA->cnpj, 'razao_social' => 'ALFA PAPELARIA LTDA', 'situacao' => 'vencedor', 'motivo' => null, 'numero_item' => 1, 'ordem_classificacao' => 1, 'valor_proposta' => 1000.0, 'confianca' => 0.95, 'trecho' => 'adjudicado à ALFA'],
        ['cnpj' => substr($eB->cnpj, 0, 2).'.'.substr($eB->cnpj, 2, 3).'.'.substr($eB->cnpj, 5, 3).'/'.substr($eB->cnpj, 8, 4).'-'.substr($eB->cnpj, 12), 'razao_social' => 'BETA COMERCIO EIRELI', 'situacao' => 'desclassificado', 'motivo' => 'Preço inexequível (item 8.3 do edital)', 'numero_item' => 1, 'ordem_classificacao' => 2, 'valor_proposta' => 650.5, 'confianca' => 0.9, 'trecho' => 'desclassificada por preço inexequível'],
        ['cnpj' => $cnpjE, 'razao_social' => 'OMEGA SUPRIMENTOS LTDA', 'situacao' => 'inabilitado', 'motivo' => 'Certidão de regularidade fiscal vencida', 'numero_item' => null, 'ordem_classificacao' => null, 'valor_proposta' => null, 'confianca' => 0.92, 'trecho' => 'inabilitada por certidão vencida'],
        ['cnpj' => '123.456.789-09', 'razao_social' => 'JOAO DA SILVA', 'situacao' => 'participante', 'motivo' => null, 'numero_item' => null, 'ordem_classificacao' => null, 'valor_proposta' => null, 'confianca' => 0.8, 'trecho' => null],
        ['cnpj' => '11.111.111/1111-11', 'razao_social' => 'CNPJ ESQUISITO SA', 'situacao' => 'inabilitado', 'motivo' => 'x', 'numero_item' => 1, 'ordem_classificacao' => null, 'valor_proposta' => null, 'confianca' => 0.5, 'trecho' => null],
        ['cnpj' => null, 'razao_social' => 'Alfa Papelaria Ltda.', 'situacao' => 'participante', 'motivo' => null, 'numero_item' => null, 'ordem_classificacao' => null, 'valor_proposta' => null, 'confianca' => 0.7, 'trecho' => null],
    ],
]);
$r = api('POST', '/api/n8n/fornecedores/atas/documento', ['execucao_id' => $ex->id, 'documento_id' => $d4->id]); erro500($r);
$jr = j($r);
$d4->refresh();
ok($r->getStatusCode() === 200 && $jr['status'] === 'extraido' && $d4->status_extracao === 'extraido', 'documento extraído ('.$r->getContent().')');
ok($jr['criadas'] === 1 && $jr['atualizadas'] === 2 && $jr['ja_conhecidos'] === 1 && $jr['pf_descartados'] === 1 && $jr['cnpj_invalidos'] === 1 && $jr['empresas_novas'] === 1, 'contadores: 1 criada, 2 atualizadas, 1 já conhecida (sem CNPJ, achada pelo nome), 1 PF, 1 CNPJ inválido, 1 empresa nova');

$enviado = null;
Http::assertSent(function ($rq) use (&$enviado) { if (str_contains($rq->url(), 'api.anthropic.com')) { $enviado = $rq; } return true; });
$corpo = $enviado ? $enviado->data() : [];
ok($enviado && $enviado->hasHeader('x-api-key', 'chave-teste') && $enviado->hasHeader('anthropic-version', '2026-10-21'), 'IA: x-api-key e anthropic-version 2026-10-21');
ok(($corpo['model'] ?? null) === 'claude-sonnet-5-5' && ($corpo['output_config']['format']['type'] ?? null) === 'json_schema' && ($corpo['output_config']['effort'] ?? null) === 'medium', 'IA: modelo, saída estruturada (json_schema) e effort');
ok(! array_key_exists('temperature', $corpo) && ! array_key_exists('thinking', $corpo), 'IA: sem temperature (recusado na 2026-10-21) e thinking omitido');
ok(! array_key_exists('fallbacks', $corpo) && ! $enviado->hasHeader('anthropic-beta'), 'IA: fallback em recusa desligado por padrão (sem parâmetro e sem header beta)');
$blocos = $corpo['messages'][0]['content'] ?? [];
ok(($blocos[0]['type'] ?? '') === 'document' && base64_decode($blocos[0]['source']['data'] ?? '') === $GLOBALS['pdf'] && str_contains($blocos[1]['text'] ?? '', 'Papel A4') && str_contains($blocos[1]['text'] ?? '', $eA->cnpj), 'IA: PDF em base64 primeiro, depois o contexto (itens e fornecedores da API)');

$pB->refresh();
ok($pB->situacao === 'desclassificado' && $pB->origem === 'ata_ia' && $pB->documento_id === $d4->id && str_contains($pB->motivo, 'inexequível') && (float) $pB->valor_proposta === 650.5, 'API participante → ata desclassificado (motivo, valor, origem ata_ia)');
ok($pA->fresh()->situacao === 'vencedor' && $pA->fresh()->origem === 'api_pncp' && $pA->fresh()->documento_id === null && (float) $pA->fresh()->valor_proposta === 1000.0, 'vencedor da API confirmado: situação e origem intactas, só o valor da proposta completado');
$eE = Empresa::where('cnpj', $cnpjE)->first();
$pE = $eE ? Participacao::where('empresa_id', $eE->id)->where('contratacao_id', $c1->id)->first() : null;
ok($eE && $eE->razao_social === 'OMEGA SUPRIMENTOS LTDA' && $pE && $pE->situacao === 'inabilitado' && $pE->numero_item === 0 && $pE->origem === 'ata_ia', 'empresa só da ata: criada, participação "geral" inabilitada');
ok(! Empresa::where('razao_social', 'JOAO DA SILVA')->exists() && ! Empresa::where('cnpj', '11111111111111')->exists(), 'PF e CNPJ inválido: nada gravado em empresas');
$jsonGuardado = json_encode($d4->json_extraido);
ok(! str_contains($jsonGuardado, '12345678909') && ! str_contains($jsonGuardado, 'JOAO DA SILVA'), 'json_extraido não guarda a pessoa física (LGPD)');
ok($d4->revisao_status === 'pendente' && str_contains($d4->revisao_motivo, 'CNPJ'), 'CNPJ inválido lido na ata → revisão pendente (amostra 0%)');
ok($d4->tem_texto === true && $d4->ocr_usado === false && strlen($d4->hash_sha256) === 64 && Storage::disk('local')->exists($d4->caminho), 'PDF com texto, hash SHA-256 e arquivo guardado fora de public/');
$exIa = Execucao::find($d4->execucao_ia_id);
ok($exIa && $exIa->tipo === 'ia' && $exIa->status === 'sucesso' && $exIa->tokens_entrada === 12000 && $exIa->tokens_saida === 800 && abs((float) $exIa->custo_estimado - 0.032) < 0.000001 && $exIa->referencia_tipo === 'documento', 'chamada IA registrada: tokens e custo (12k×$2 + 800×$10 por milhão = US$ 0,032)');
ok($leadB->fresh()->score > $scoreAntes, "score do lead recalculado após a ata ({$scoreAntes} → {$leadB->fresh()->score})");
ok($c1->fresh()->atas_status === 'processando', 'contratação continua "processando" enquanto há documento aguardando');

// Documento 3: mesmo arquivo → duplicado; contratação fecha
$GLOBALS['downloads']["{$base}/3"] = $GLOBALS['pdf'];
$chamadasIa = Execucao::where('tipo', 'ia')->count();
$r = api('POST', '/api/n8n/fornecedores/atas/documento', ['execucao_id' => $ex->id, 'documento_id' => $d3->id]);
ok(j($r)['status'] === 'duplicado' && $d3->fresh()->duplicado_de === $d4->id && Execucao::where('tipo', 'ia')->count() === $chamadasIa, 'mesmo PDF (SHA-256): duplicado, sem nova chamada à IA');
$c1->refresh();
ok($c1->atas_status === 'ok' && $c1->atas_processadas && $c1->atas_processadas_em, 'todos os documentos finalizados: contratação "Processadas"');
ok(j(api('POST', '/api/n8n/fornecedores/atas/documento', ['execucao_id' => $ex->id, 'documento_id' => $d4->id]))['ja_processado'] === true, 'reprocessar documento finalizado: nada acontece');

// C2: listagem falha, depois sem anexos
$r = api('POST', '/api/n8n/fornecedores/atas/arquivos', ['execucao_id' => $ex->id, 'contratacao_id' => $c2->id, 'ok' => false, 'status_http' => 503, 'erro' => 'instável', 'arquivos' => []]);
$c2->refresh();
ok($c2->atas_status === 'erro' && $c2->atas_tentativas === 1 && str_contains($c2->atas_erro, '503'), 'PNCP 503 ao listar: erro com nova tentativa');
ok(in_array($c2->id, $svc->fila()->pluck('id')->all(), true), 'erro com tentativas sobrando volta para a fila');
api('POST', '/api/n8n/fornecedores/atas/arquivos', ['execucao_id' => $ex->id, 'contratacao_id' => $c2->id, 'ok' => false, 'status_http' => 404, 'arquivos' => []]);
ok($c2->fresh()->atas_status === 'sem_ata' && $c2->fresh()->atas_processadas, 'PNCP 404 (sem anexos): "Sem ata no PNCP"');

$r = api('POST', '/api/n8n/fornecedores/atas/final', ['execucao_id' => $ex->id]);
$ex->refresh();
$tot = $ex->resumoArray()['totais'] ?? [];
ok($ex->status === 'sucesso' && ($tot['documentos'] ?? 0) === 2 && ($tot['docs_extraido'] ?? 0) === 1 && ($tot['docs_duplicado'] ?? 0) === 1 && ($tot['criadas'] ?? 0) === 1, 'final: execução fechada com totais da rodada');

// ---------------------------------------------------------------- telas e revisão
secao('Telas e revisão');
como($gestor);
foreach (['/fornecedores/atas', '/fornecedores/atas?revisao=&status=extraido', "/fornecedores/atas/{$d4->id}", "/fornecedores/atas/{$d3->id}", "/fornecedores/contratacoes/{$c1->id}", '/fornecedores/execucoes?tipo=atas', "/fornecedores/execucoes/{$exIa->id}", "/fornecedores/empresas/{$eE->id}"] as $uri) {
    $r = req('GET', $uri); erro500($r);
    ok($r->getStatusCode() === 200, "GET {$uri} → 200");
}
$r = req('GET', "/fornecedores/atas/{$d4->id}");
ok(str_contains($r->getContent(), 'Revisão pendente') && str_contains($r->getContent(), 'OMEGA SUPRIMENTOS') && ! str_contains($r->getContent(), 'JOAO DA SILVA'), 'ficha do documento: revisão, linhas lidas, sem PF');
$r = req('GET', "/fornecedores/contratacoes/{$c1->id}");
ok(str_contains($r->getContent(), 'Atas e documentos') && str_contains($r->getContent(), 'Procurar atas novas') && str_contains($r->getContent(), '>ata<'), 'contratação: documentos, selo "ata" e "Procurar atas novas"');
$r = req('GET', "/fornecedores/atas/{$d4->id}/arquivo");
ok($r->getStatusCode() === 200 && str_contains((string) $r->headers->get('Content-Type'), 'pdf'), 'PDF guardado servido pelo painel');

$r = req('POST', "/fornecedores/atas/{$d4->id}/rejeitar", ['observacao' => 'teste de rejeição']); erro500($r);
$pB->refresh();
ok($pA->fresh()->valor_proposta === null && $pB->situacao === 'participante' && $pB->origem === 'api_pncp' && $pB->documento_id === null && $pB->valor_proposta === null && $pB->ordem_classificacao === 2, 'rejeitar: linha da API volta ao que era');
ok(! Participacao::where('empresa_id', $eE->id)->where('contratacao_id', $c1->id)->exists(), 'rejeitar: linha criada pela ata é removida');
ok($d4->fresh()->revisao_status === 'rejeitado' && $d4->fresh()->revisado_por === $gestor->id, 'documento rejeitado, com revisor');
ok($leadB->fresh()->score === $scoreAntes, 'score do lead volta ao anterior');
req('POST', "/fornecedores/atas/{$d4->id}/aprovar");
ok($d4->fresh()->revisao_status === 'rejeitado', 'documento rejeitado não pode ser aprovado depois');

// ---------------------------------------------------------------- aprovação, amostra e precedência
secao('Amostra, aprovação e precedência');
$cfg->salvar(['atas_amostra_percentual' => 100]);
$svc->solicitar([$c5->id]);
$f2 = j(api('GET', '/api/n8n/fornecedores/atas/pendentes'));
ok(array_column($f2['contratacoes'], 'contratacao_id') === [$c5->id], 'nova rodada com a C5');
$base5 = "https://pncp.gov.br/pncp-api/v1/orgaos/{$orgao}/compras/2026/5/arquivos";
$d = j(api('POST', '/api/n8n/fornecedores/atas/arquivos', ['execucao_id' => $f2['execucao_id'], 'contratacao_id' => $c5->id, 'ok' => true, 'arquivos' => [['sequencialDocumento' => 2, 'titulo' => 'Resultado de julgamento', 'url' => "{$base5}/2"]]]));
$d5 = Documento::find($d['documentos'][0]['documento_id']);
$GLOBALS['downloads']["{$base5}/2"] = "%PDF-1.7\n(escaneado, só imagem)\n%%EOF";
$GLOBALS['claude'] = respostaClaude(['documento_relevante' => true, 'tipo_documento' => 'resultado_julgamento', 'resumo' => 'r', 'observacoes' => 'página 2 ilegível',
    'participantes' => [['cnpj' => $cnpjE, 'razao_social' => 'OMEGA', 'situacao' => 'desclassificado', 'motivo' => 'Amostra reprovada', 'numero_item' => 1, 'ordem_classificacao' => 3, 'valor_proposta' => 10, 'confianca' => 0.99, 'trecho' => 't']]]);
$r = api('POST', '/api/n8n/fornecedores/atas/documento', ['execucao_id' => $f2['execucao_id'], 'documento_id' => $d5->id]); erro500($r);
$d5->refresh();
ok($d5->status_extracao === 'extraido' && $d5->tem_texto === false && $d5->ocr_usado === true, 'PDF escaneado: lido como imagem (ocr_usado)');
ok($d5->revisao_status === 'pendente' && str_contains($d5->revisao_motivo, 'Amostra'), 'amostra 100%: vai para revisão');
$p5 = Participacao::where('documento_id', $d5->id)->first();
ok($p5 && $p5->numero_item === 1 && $p5->situacao === 'desclassificado', 'linha por item gravada');
como($admin);
$r = req('POST', "/fornecedores/atas/{$d5->id}/aprovar"); erro500($r);
ok($d5->fresh()->revisao_status === 'aprovado' && $p5->fresh()->revisado_por === $admin->id, 'aprovar: linhas revisadas');
// Outra ata depois não mexe em linha revisada
$res = $svc->aplicar(Documento::create(['contratacao_id' => $c5->id, 'sequencial_documento' => 99, 'url_origem' => "{$base5}/99", 'status_extracao' => 'aguardando']), [
    'documento_relevante' => true, 'tipo_documento' => 'outro', 'resumo' => 'r', 'observacoes' => null,
    'participantes' => [['cnpj' => $cnpjE, 'razao_social' => 'OMEGA', 'situacao' => 'vencedor', 'motivo' => null, 'numero_item' => 1, 'ordem_classificacao' => 1, 'valor_proposta' => 9, 'confianca' => 0.9, 'trecho' => null]]]);
ok($res['protegidas'] === 1 && $p5->fresh()->situacao === 'desclassificado', 'linha revisada por humano é protegida de outra ata');
api('POST', '/api/n8n/fornecedores/atas/final', ['execucao_id' => $f2['execucao_id']]);

// ---------------------------------------------------------------- falhas
secao('Falhas');
$cfg->salvar(['atas_amostra_percentual' => 0]);
$svc->solicitar([$c6->id]);
$f3 = j(api('GET', '/api/n8n/fornecedores/atas/pendentes'));
$base6 = "https://pncp.gov.br/pncp-api/v1/orgaos/{$orgao}/compras/2026/6/arquivos";
$d = j(api('POST', '/api/n8n/fornecedores/atas/arquivos', ['execucao_id' => $f3['execucao_id'], 'contratacao_id' => $c6->id, 'ok' => true, 'arquivos' => [
    ['sequencialDocumento' => 1, 'titulo' => 'Ata da sessão', 'url' => "{$base6}/1"],
    ['sequencialDocumento' => 2, 'titulo' => 'Relatório final', 'url' => "{$base6}/2"],
]]));
[$dRec, $dDoc] = [Documento::where('contratacao_id', $c6->id)->where('sequencial_documento', 1)->first(), Documento::where('contratacao_id', $c6->id)->where('sequencial_documento', 2)->first()];
$GLOBALS['downloads']["{$base6}/1"] = "%PDF-1.4\n(conteúdo X)\n";
$GLOBALS['downloads']["{$base6}/2"] = "<html>página de erro, não é PDF</html>";
$GLOBALS['claude'] = respostaClaude([], 'refusal');
$r = api('POST', '/api/n8n/fornecedores/atas/documento', ['execucao_id' => $f3['execucao_id'], 'documento_id' => $dRec->id]); erro500($r);
$dRec->refresh();
ok($dRec->status_extracao === 'erro' && $dRec->tentativas === 1 && str_contains($dRec->erro, 'recusou'), 'recusa da IA: documento com erro e nova tentativa');
ok(Execucao::find($dRec->execucao_ia_id)?->status === 'erro', 'chamada recusada registrada como erro em Execuções');
api('POST', '/api/n8n/fornecedores/atas/documento', ['execucao_id' => $f3['execucao_id'], 'documento_id' => $dDoc->id]);
ok($dDoc->fresh()->status_extracao === 'ignorado' && str_contains($dDoc->fresh()->erro, 'não é PDF'), 'arquivo que não é PDF (pelos bytes): ignorado');
$c6->refresh();
ok($c6->atas_status === 'erro' && $c6->atas_tentativas === 1, 'contratação com documento em erro volta para a fila');

config(['fornecedores.anthropic.api_key' => '']);
$svc->solicitar([$c6->id]);
ok($dRec->fresh()->tentativas === 0, 'novo pedido manual zera as tentativas dos documentos com erro');
$f4 = j(api('GET', '/api/n8n/fornecedores/atas/pendentes'));
api('POST', '/api/n8n/fornecedores/atas/arquivos', ['execucao_id' => $f4['execucao_id'], 'contratacao_id' => $c6->id, 'ok' => true, 'arquivos' => [['sequencialDocumento' => 1, 'titulo' => 'Ata da sessão', 'url' => "{$base6}/1"]]]);
api('POST', '/api/n8n/fornecedores/atas/documento', ['execucao_id' => $f4['execucao_id'], 'documento_id' => $dRec->id]);
ok(str_contains((string) $dRec->fresh()->erro, 'IA não configurada'), 'sem chave da IA: erro claro, sem chamada');
config(['fornecedores.anthropic.api_key' => 'chave-teste']);

// Rodada que termina no meio
$svc->solicitar([$c4->id]);
$f5 = j(api('GET', '/api/n8n/fornecedores/atas/pendentes'));
api('POST', '/api/n8n/fornecedores/atas/final', ['execucao_id' => $f5['execucao_id'], 'erro_rodada' => 'n8n caiu']);
ok($c4->fresh()->atas_status === 'erro' && str_contains($c4->fresh()->atas_erro, 'n8n caiu') && Execucao::find($f5['execucao_id'])->status === 'erro', 'final com erro: contratação da rodada volta com erro; execução erro');

// Reserva esquecida
$c4->forceFill(['atas_status' => 'processando', 'atas_reservado_em' => now()->subMinutes(120)])->save();
$f6 = j(api('GET', '/api/n8n/fornecedores/atas/pendentes'));
ok(in_array($c4->id, array_column($f6['contratacoes'], 'contratacao_id'), true), 'reserva esquecida há 2 h volta para a fila');
api('POST', '/api/n8n/fornecedores/atas/final', ['execucao_id' => $f6['execucao_id']]);

// Automático
Contratacao::query()->update(['atas_solicitado_em' => null]);
Contratacao::whereKey($c4->id)->update(['atas_status' => 'pendente', 'atas_tentativas' => 0]);
ok(! in_array($c4->id, $svc->fila()->pluck('id')->all(), true), 'automático desligado: sem pedido, fora da fila');
$cfg->salvar(['atas_automatico' => true]);
ok(! in_array($c4->id, $svc->fila()->pluck('id')->all(), true), 'automático ligado SEM cotação do dólar: bloqueado (fora da fila)');
$cfg->salvar(['cotacao_dolar' => 5.5]);
ok(in_array($c4->id, $svc->fila()->pluck('id')->all(), true) && ! in_array($c2->id, $svc->fila()->pluck('id')->all(), true), 'automático ligado: entra quem tem item com resultado (e não reentra quem já terminou)');

// ---------------------------------------------------------------- integrações e configurações
secao('Integrações e configurações');
como($admin);
$r = req('GET', '/fornecedores/integracoes'); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'claude-sonnet-5-5') && ! str_contains($r->getContent(), 'chave-teste') && ! str_contains($r->getContent(), 'segredo-teste'), 'integrações: modelo exibido, nenhum segredo');
$antes = Execucao::where('tipo', 'ia')->count();
$GLOBALS['claude'] = respostaClaude(['ok' => true]);
config(['fornecedores.anthropic.fallbacks' => true]);
$r = req('POST', '/fornecedores/integracoes/testar/claude');
ok($r->getStatusCode() === 302 && str_contains((string) session('success'), 'Conexão OK') && Execucao::where('tipo', 'ia')->count() === $antes + 1, 'testar conexão: chamada mínima registrada');
$ultimo = null;
Http::assertSent(function ($rq) use (&$ultimo) { if (str_contains($rq->url(), 'api.anthropic.com')) { $ultimo = $rq; } return true; });
ok($ultimo && ($ultimo->data()['fallbacks'] ?? null) === 'default' && $ultimo->hasHeader('anthropic-beta', 'server-side-fallback-2026-07-01'), 'FORNECEDORES_ANTHROPIC_FALLBACKS=true: envia fallbacks "default" + header beta');
config(['fornecedores.anthropic.fallbacks' => false]);
$r = req('GET', '/fornecedores/configuracoes'); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Atas com IA'), 'configurações: card de atas');
$r = req('PUT', '/fornecedores/configuracoes', [
    'pesos' => app(ConfigService::class)->pesos(), 'motivos_perda' => "Sem interesse\nOutro", 'dias_sem_contato' => 15, 'limite_por_vendedor' => 200,
    'meta_ligacoes_padrao' => 40, 'sede_uf' => 'PR', 'sede_codigo_ibge' => '4106902', 'atas_amostra_percentual' => 25, 'atas_confianca_minima' => 80,
]); erro500($r);
$cfg->limpar();
ok($cfg->get('atas_amostra_percentual') === 25 && $cfg->get('atas_confianca_minima') === 80 && $cfg->get('atas_automatico') === false, 'configurações de atas salvas (switch desmarcado = desligado)');

forn_teste_fim();
