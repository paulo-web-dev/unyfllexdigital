<?php

/*
| Bateria da Fase 3B: filtro de títulos configurável, .zip, sistemas a pular, freios de custo,
| modo automático, lead para perdedor recente, "Retorno das atas" e buscas recorrentes.
| NÃO rode direto: php tests/fornecedores/rodar.php --suite=fase3b
| Sem rede: PNCP, n8n e Claude simulados com Http::fake; arquivos em Storage::fake.
*/

require __DIR__.'/_bootstrap.php';

use App\Models\Fornecedores\Alvo;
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
use App\Services\Fornecedores\RecorrenteService;
use App\Services\Fornecedores\Tempo;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

forn_teste_schema(4);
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
function respostaClaude(array $participantes): array {
    $dados = ['documento_relevante' => true, 'tipo_documento' => 'ata_sessao', 'resumo' => 'Ata.', 'observacoes' => null, 'participantes' => $participantes];
    return ['id' => 'msg', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5', 'stop_reason' => 'end_turn',
        'content' => [['type' => 'text', 'text' => json_encode($dados)]],
        'usage' => ['input_tokens' => 12000, 'output_tokens' => 800]]; // US$ 0,032 por leitura
}
function linha(string $cnpj, string $razao, string $situacao, ?int $item = null): array {
    return ['cnpj' => $cnpj, 'razao_social' => $razao, 'situacao' => $situacao, 'motivo' => $situacao === 'vencedor' ? null : 'Motivo lido na ata',
        'numero_item' => $item, 'ordem_classificacao' => null, 'valor_proposta' => null, 'confianca' => 0.95, 'trecho' => 't'];
}

$GLOBALS['downloads'] = [];
$GLOBALS['claude'] = null;
Http::fake(function (HttpRequest $rq) {
    $url = $rq->url();
    if (str_contains($url, 'n8n.exemplo.test')) return Http::response(['ok' => true], 200);
    if (str_contains($url, 'api.anthropic.com')) return Http::response($GLOBALS['claude'] ?? respostaClaude([]), 200);
    if (str_contains($url, 'pncp.gov.br')) return array_key_exists($url, $GLOBALS['downloads']) ? Http::response($GLOBALS['downloads'][$url], 200) : Http::response('', 404);
    return Http::response('host inesperado', 599);
});
config(['fornecedores.anthropic.api_key' => 'chave-teste', 'fornecedores.atas.webhook' => '']);
$cfg = app(ConfigService::class);
$cfg->salvar(['atas_amostra_percentual' => 0]);
$svc = app(AtaService::class);

secao('Fase 3B · instalação');
Instalacao::limpar();
ok(Instalacao::fase3b(), 'Instalacao::fase3b() com forn_alvos e as colunas novas');
if ($GLOBALS['FORN_MODO'] === 'isolado') {
    try { DB::unprepared(file_get_contents($GLOBALS['root'].'/database/fornecedores/006_fase3b.sql')); $denovo = true; } catch (Throwable $e) { $denovo = false; echo '      '.$e->getMessage().PHP_EOL; }
    Instalacao::limpar();
    ok($denovo && Instalacao::fase3b() && Alvo::count() === 2, '006_fase3b.sql rodado de novo sem erro e sem duplicar os alvos (idempotente)');
    DB::table('forn_config')->delete();
    $cfg->limpar(); $cfg->salvar(['atas_amostra_percentual' => 0]);
}
$alvosSeed = Alvo::orderBy('id')->get();
ok($alvosSeed->count() === 2 && $alvosSeed->every(fn ($a) => ! $a->ativo && $a->modalidades == [6, 4] && $a->codigo_ibge === null) && $alvosSeed->pluck('uf')->all() === ['PR', 'SC'], 'alvos iniciais: PR e SC inteiros, modalidades 6 e 4, DESATIVADOS');
ok($cfg->get('cotacao_dolar') === null && $cfg->get('atas_limite_documentos_dia') === 30 && (float) $cfg->get('atas_limite_custo_dia_brl') === 15.0 && $cfg->get('atas_automatico') === false, 'padrões: cotação vazia, 30 documentos/dia, R$ 15,00/dia, automático desligado');
ok($cfg->pesos()['perdeu_recente_ata'] === 25, 'peso perdeu_recente_ata = 25');

$admin = Usuario::create(['nome' => 'Ana Admin', 'email' => 'ana@t.local', 'password' => 'senha-forte-1', 'papel' => 'admin', 'ativo' => true]);
$gestor = Usuario::create(['nome' => 'Gil Gestor', 'email' => 'gil@t.local', 'password' => 'senha-forte-1', 'papel' => 'gestor', 'ativo' => true]);
$vend = Usuario::create(['nome' => 'Vera Vendedora', 'email' => 'vera@t.local', 'password' => 'senha-forte-1', 'papel' => 'vendedor', 'ativo' => true]);
$busca = Busca::create(['usuario_id' => $admin->id, 'uf' => 'PR', 'data_inicial' => now()->subDays(30), 'data_final' => now(), 'modalidades' => [6], 'progresso' => [], 'status' => 'concluida']);
$orgao = cnpjValido(76417005);
$n = 0;
$nova = function (array $extra = []) use ($busca, $orgao, &$n) {
    $n++;
    $c = Contratacao::create($extra + ['numero_controle_pncp' => "{$orgao}-1-0000{$n}/2026", 'busca_id' => $busca->id, 'orgao_cnpj' => $orgao, 'orgao_nome' => 'MUNICIPIO',
        'ano_compra' => 2026, 'sequencial_compra' => $n, 'uf' => 'PR', 'municipio' => 'Curitiba', 'objeto' => "Objeto {$n}", 'modalidade' => 6, 'data_publicacao' => now()->subDays(10),
        'payload' => ['usuarioNome' => 'IPM Sistemas', 'dataEncerramentoProposta' => Tempo::agora()->subDays(5)->format('Y-m-d\TH:i:s')]]);
    ContratacaoItem::create(['contratacao_id' => $c->id, 'numero_item' => 1, 'descricao' => 'Item', 'tem_resultado' => true]);
    return $c;
};
$base = fn (Contratacao $c) => "https://pncp.gov.br/pncp-api/v1/orgaos/{$orgao}/compras/2026/{$c->sequencial_compra}/arquivos";
$rodada = function (Contratacao $c) use ($svc) {
    $svc->solicitar([$c->id]);
    return j(api('GET', '/api/n8n/fornecedores/atas/pendentes', ['limite' => 1]));
};

// ---------------------------------------------------------------- filtro de títulos
secao('Filtro de títulos (investigação 3B)');
ok($svc->prioridadeTitulo('Ata_Total.pdf') === 2 && $svc->prioridadeTitulo('Ata Final 190227.zip') === 2 && $svc->prioridadeTitulo('19 Ata do processo') === 2, 'ata total / ata final (.zip) / ata do processo: fortes');
ok($svc->prioridadeTitulo('Proc_administrativo_2762026__PE_1362026__Fase_externa__') === 2 && $svc->prioridadeTitulo('Ata_de_Propostas.pdf') === 2, 'processo administrativo da fase externa e ata de propostas: fortes');
ok($svc->prioridadeTitulo('ANALISE_DE_RECURSO___EMPRESA') === 1 && $svc->prioridadeTitulo('Decisão da autoridade superior') === 1, 'análise de recurso e decisão: candidatos');
ok($svc->prioridadeTitulo('Termo de homologação - Secretário') === null && $svc->prioridadeTitulo('TERMO DE HOMOLOGACAO E ADJUDICACAO CE 48') === null, 'homologação/adjudicação: fora por padrão');
$cfg->salvar(['atas_incluir_homologacao' => true]);
ok($svc->prioridadeTitulo('Termo de homologação - Secretário') === 1, 'com a chave ligada em Configurações: homologação volta a ser candidata');
$cfg->salvar(['atas_incluir_homologacao' => false]);
ok($svc->prioridadeTitulo('Atas.rar') === null && $svc->prioridadeTitulo('Ata.docx') === null, '.rar e .docx continuam fora');

// ---------------------------------------------------------------- sistemas a pular
secao('Sistemas a pular');
$cAz = $nova(['payload' => ['usuarioNome' => 'AZ INFORMATICA LTDA']]);
$f = $rodada($cAz);
$r = j(api('POST', '/api/n8n/fornecedores/atas/arquivos', ['execucao_id' => $f['execucao_id'], 'contratacao_id' => $cAz->id, 'ok' => true,
    'arquivos' => [['sequencialDocumento' => 4, 'titulo' => 'Ata-Sessao-35_2026.pdf', 'url' => $base($cAz).'/4']]]));
$cAz->refresh();
ok($r['documentos'] === [] && $cAz->atas_status === 'pulada' && str_contains($cAz->atas_erro, 'AZ INFORMATICA') && Documento::where('contratacao_id', $cAz->id)->count() === 0, 'AZ (padrão da lista): contratação "pulada", nenhum documento lido');
api('POST', '/api/n8n/fornecedores/atas/final', ['execucao_id' => $f['execucao_id']]);
$cfg->salvar(['atas_sistemas_pular' => []]);
ok($svc->sistemaPulado($cAz->fresh()) === null, 'lista vazia em Configurações: AZ deixa de ser pulado (nada fixo no código)');
$cfg->salvar(['atas_sistemas_pular' => ['az informática']]);
ok($svc->sistemaPulado($cAz->fresh()) === 'AZ INFORMATICA LTDA', 'casamento sem acento e sem caixa');

// ---------------------------------------------------------------- .zip + custo real
secao('.zip, custo real e perdedores');
$cfg->salvar(['leads_perdedor_ata' => true, 'perdedor_recente_dias' => 60]);
$cZip = $nova();
$zipPath = tempnam(sys_get_temp_dir(), 'forn_t_');
$z = new ZipArchive; $z->open($zipPath, ZipArchive::OVERWRITE);
$z->addFromString('Ata_Final.pdf', "%PDF-1.4\n/Font (ata final)\n"); $z->addFromString('Ata_Parcial.pdf', "%PDF-1.4\n/Font (ata parcial)\n"); $z->addFromString('leia.txt', 'x');
$z->close(); $zipBytes = file_get_contents($zipPath); @unlink($zipPath);
$GLOBALS['downloads'][$base($cZip).'/2'] = $zipBytes;
$f = $rodada($cZip);
$d = j(api('POST', '/api/n8n/fornecedores/atas/arquivos', ['execucao_id' => $f['execucao_id'], 'contratacao_id' => $cZip->id, 'ok' => true,
    'arquivos' => [['sequencialDocumento' => 2, 'titulo' => 'Ata_Final_190227_300926.zip', 'url' => $base($cZip).'/2'], ['sequencialDocumento' => 3, 'titulo' => 'Termo de homologação', 'url' => $base($cZip).'/3']]]));
ok(count($d['documentos']) === 1, '.zip escolhido; homologação fora');
$eGanha = cnpjValido(20000101); $ePerde = cnpjValido(20000202); $eClass = cnpjValido(20000303);
Empresa::create(['cnpj' => $eGanha, 'razao_social' => 'GANHA LTDA']);
Participacao::create(['empresa_id' => Empresa::where('cnpj', $eGanha)->value('id'), 'contratacao_id' => $cZip->id, 'numero_item' => 1, 'situacao' => 'vencedor', 'origem' => 'api_pncp']);
$GLOBALS['claude'] = respostaClaude([linha($eGanha, 'GANHA LTDA', 'vencedor', 1), linha($ePerde, 'PERDE LTDA', 'inabilitado', 1), linha($eClass, 'CLASSIFICA LTDA', 'classificado', 1)]);
$r = api('POST', '/api/n8n/fornecedores/atas/documento', ['execucao_id' => $f['execucao_id'], 'documento_id' => $d['documentos'][0]['documento_id']]); erro500($r);
$jr = j($r);
$dz = Documento::find($d['documentos'][0]['documento_id']);
$ultimo = null; Http::assertSent(function ($rq) use (&$ultimo) { if (str_contains($rq->url(), 'api.anthropic.com')) $ultimo = $rq; return true; });
$docs = array_values(array_filter($ultimo->data()['messages'][0]['content'], fn ($b) => $b['type'] === 'document'));
ok($jr['status'] === 'extraido' && count($docs) === 2 && base64_decode($docs[1]['source']['data']) === "%PDF-1.4\n/Font (ata parcial)\n", '.zip: os 2 PDFs de dentro vão à IA (o .txt fica de fora)');
ok(str_ends_with($dz->caminho, '.zip') && Storage::disk('local')->exists($dz->caminho), '.zip guardado como veio (fora de public/)');
ok(abs((float) $dz->custo_usd - 0.032) < 0.000001 && $dz->tokens_entrada === 12000 && $dz->tokens_saida === 800, 'custo real da leitura gravado no documento (US$ 0,032; 12.000 + 800 tokens)');
ok($dz->perdedores === 2 && $jr['perdedores'] === 2, 'perdedores contados: inabilitado + classificado (vencedor não conta)');
$emp = Empresa::where('cnpj', $ePerde)->first();
$lead = Lead::where('empresa_id', $emp->id)->first();
ok($emp->ultima_perda_ata_em?->toDateString() === Tempo::agora()->subDays(5)->toDateString(), 'ultima_perda_ata_em = data da sessão (encerramento das propostas)');
ok($lead && $lead->origem_documento_id === $dz->id && $jr['leads_gerados'] === 1, 'lead automático para o inabilitado recente, com origem no documento');
ok(! Lead::where('empresa_id', Empresa::where('cnpj', $eClass)->value('id'))->exists(), 'classificado (não inabilitado/desclassificado) não ganha lead automático');
ok($lead->fresh()->score >= 25 && str_contains($lead->fresh()->motivo_score, 'Inabilitada/desclassificada recentemente (ata) (+25)'), 'score: +25 "perdeu recentemente" ('.$lead->fresh()->score.')');
como($gestor);
$r = req('GET', "/fornecedores/leads/{$lead->id}"); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Perdeu recentemente'), 'selo "Perdeu recentemente" na ficha do lead');
$r = req('GET', '/fornecedores/leads/kanban'); erro500($r);
ok(str_contains($r->getContent(), 'Perdeu recentemente'), 'selo no kanban');
api('POST', '/api/n8n/fornecedores/atas/final', ['execucao_id' => $f['execucao_id']]);

// Perda antiga: sem lead, sem selo
$cVelha = $nova(['payload' => ['usuarioNome' => 'Betha', 'dataEncerramentoProposta' => Tempo::agora()->subDays(200)->format('Y-m-d\TH:i:s')]]);
$GLOBALS['downloads'][$base($cVelha).'/1'] = "%PDF-1.4\n/Font velha\n";
$f = $rodada($cVelha);
$d = j(api('POST', '/api/n8n/fornecedores/atas/arquivos', ['execucao_id' => $f['execucao_id'], 'contratacao_id' => $cVelha->id, 'ok' => true, 'arquivos' => [['sequencialDocumento' => 1, 'titulo' => 'Ata da sessão', 'url' => $base($cVelha).'/1']]]));
$eVelha = cnpjValido(20000404);
$GLOBALS['claude'] = respostaClaude([linha($eVelha, 'VELHA LTDA', 'desclassificado')]);
$jr = j(api('POST', '/api/n8n/fornecedores/atas/documento', ['execucao_id' => $f['execucao_id'], 'documento_id' => $d['documentos'][0]['documento_id']]));
$ev = Empresa::where('cnpj', $eVelha)->first();
ok($jr['leads_gerados'] === 0 && ! Lead::where('empresa_id', $ev->id)->exists() && ! $ev->perdeuRecentemente() && $ev->ultima_perda_ata_em, 'perda de 200 dias atrás: registrada, mas sem lead e sem selo (janela de 60 dias)');
api('POST', '/api/n8n/fornecedores/atas/final', ['execucao_id' => $f['execucao_id']]);

// Rejeitar desfaz lead intocado e a data de perda
como($admin);
req('POST', "/fornecedores/atas/{$dz->id}/rejeitar", ['observacao' => 'teste']);
ok(! Lead::whereKey($lead->id)->exists() && $emp->fresh()->ultima_perda_ata_em === null, 'rejeitar: lead intocado criado pela ata sai e a data de perda é recalculada');

// ---------------------------------------------------------------- limites diários
secao('Limites diários');
$usados = $svc->limiteDiario()['documentos'];
ok($usados === 2 && abs($svc->limiteDiario()['custo_usd'] - 0.064) < 0.000001 && $svc->limiteDiario()['custo_brl'] === null, "uso de hoje: {$usados} leituras, US$ 0,064; sem cotação, sem valor em R$");
$cfg->salvar(['atas_limite_documentos_dia' => $usados + 1]);
$cL = $nova();
foreach ([1, 2] as $s) $GLOBALS['downloads'][$base($cL)."/{$s}"] = "%PDF-1.4\n/Font {$s}\n";
$f = $rodada($cL);
$d = j(api('POST', '/api/n8n/fornecedores/atas/arquivos', ['execucao_id' => $f['execucao_id'], 'contratacao_id' => $cL->id, 'ok' => true,
    'arquivos' => [['sequencialDocumento' => 1, 'titulo' => 'Ata da sessão', 'url' => $base($cL).'/1'], ['sequencialDocumento' => 2, 'titulo' => 'Ata de propostas', 'url' => $base($cL).'/2']]]));
$adiado = Documento::where('contratacao_id', $cL->id)->where('erro', AtaService::ADIADO)->first();
ok(count($d['documentos']) === 1 && $adiado && $adiado->status_extracao === 'aguardando', 'arquivos: só oferece o que cabe no limite; o resto fica "adiado"');
$GLOBALS['claude'] = respostaClaude([]);
api('POST', '/api/n8n/fornecedores/atas/documento', ['execucao_id' => $f['execucao_id'], 'documento_id' => $d['documentos'][0]['documento_id']]);
$cL->refresh();
ok($cL->atas_status === 'pendente' && $cL->atas_tentativas === 0 && str_contains((string) $cL->atas_erro, 'limite diário'), 'contratação com documento adiado volta para a fila, sem gastar tentativa');
$jr = j(api('POST', '/api/n8n/fornecedores/atas/documento', ['execucao_id' => $f['execucao_id'], 'documento_id' => $adiado->id]));
ok($jr['status'] === 'adiado' && $adiado->fresh()->tentativas === 0, 'pedir o documento adiado com o limite atingido: "adiado", sem chamada à IA');
$pend = j(api('GET', '/api/n8n/fornecedores/atas/pendentes'));
ok($pend['total'] === 0 && str_contains((string) $pend['motivo'], 'documento(s) por dia'), 'pendentes: vazio, com o motivo (limite de documentos)');
api('POST', '/api/n8n/fornecedores/atas/final', ['execucao_id' => $f['execucao_id']]);
ok($adiado->fresh()->status_extracao === 'aguardando' && $adiado->fresh()->tentativas === 0, 'final da rodada não queima tentativa do documento adiado');

$cfg->salvar(['atas_limite_documentos_dia' => 30]);
$f = j(api('GET', '/api/n8n/fornecedores/atas/pendentes', ['limite' => 5]));
ok(in_array($cL->id, array_column($f['contratacoes'], 'contratacao_id'), true), 'limite liberado: a contratação adiada volta na rodada');
$d = j(api('POST', '/api/n8n/fornecedores/atas/arquivos', ['execucao_id' => $f['execucao_id'], 'contratacao_id' => $cL->id, 'ok' => true,
    'arquivos' => [['sequencialDocumento' => 1, 'titulo' => 'Ata da sessão', 'url' => $base($cL).'/1'], ['sequencialDocumento' => 2, 'titulo' => 'Ata de propostas', 'url' => $base($cL).'/2']]]));
ok(array_column($d['documentos'], 'documento_id') === [$adiado->id] && $adiado->fresh()->erro === null, 'o documento adiado é oferecido de novo (o já lido não)');
api('POST', '/api/n8n/fornecedores/atas/documento', ['execucao_id' => $f['execucao_id'], 'documento_id' => $adiado->id]);
ok($cL->fresh()->atas_status === 'ok', 'lido o adiado: contratação "Processadas"');
api('POST', '/api/n8n/fornecedores/atas/final', ['execucao_id' => $f['execucao_id']]);

// Teto em R$ (precisa da cotação)
$cfg->salvar(['cotacao_dolar' => 5.0, 'atas_limite_custo_dia_brl' => 0.80]);
$u = $svc->limiteDiario();
ok($u['documentos'] === 4 && $u['custo_brl'] === 0.64 && $u['atingido'] === null, 'com cotação 5,00: 4 leituras = R$ 0,64, abaixo do teto de R$ 0,80');
$cR = $nova();
$GLOBALS['downloads'][$base($cR).'/1'] = "%PDF-1.4\n/Font r\n";
$f = $rodada($cR);
$d = j(api('POST', '/api/n8n/fornecedores/atas/arquivos', ['execucao_id' => $f['execucao_id'], 'contratacao_id' => $cR->id, 'ok' => true, 'arquivos' => [['sequencialDocumento' => 1, 'titulo' => 'Ata da sessão', 'url' => $base($cR).'/1']]]));
api('POST', '/api/n8n/fornecedores/atas/documento', ['execucao_id' => $f['execucao_id'], 'documento_id' => $d['documentos'][0]['documento_id']]);
api('POST', '/api/n8n/fornecedores/atas/final', ['execucao_id' => $f['execucao_id']]);
$u = $svc->limiteDiario();
ok($u['custo_brl'] === 0.8 && str_contains((string) $u['atingido'], 'R$ 0,80'), 'R$ 0,80 atingido: para');
$cR2 = $nova();
$svc->solicitar([$cR2->id]);
ok(j(api('GET', '/api/n8n/fornecedores/atas/pendentes'))['total'] === 0, 'teto em R$ atingido: nenhuma contratação reservada');
$cfg->salvar(['atas_limite_custo_dia_brl' => 15]);

// ---------------------------------------------------------------- modo automático
secao('Modo automático');
Contratacao::query()->update(['atas_solicitado_em' => null]);
$cAuto = $nova(['valor_homologado' => 1000]);
$cDisp = $nova(['modalidade' => 8, 'valor_homologado' => 1000]);
$cSemRes = $nova(); ContratacaoItem::where('contratacao_id', $cSemRes->id)->update(['tem_resultado' => false]);
$cfg->salvar(['atas_automatico' => true, 'cotacao_dolar' => null]);
ok(! $svc->automaticoAtivo() && ! in_array($cAuto->id, $svc->fila()->pluck('id')->all(), true), 'ligado sem cotação: BLOQUEADO');
$cfg->salvar(['cotacao_dolar' => 5.0]);
$fila = $svc->fila()->pluck('id')->all();
ok($svc->automaticoAtivo() && in_array($cAuto->id, $fila, true), 'com cotação: entra a homologada de pregão eletrônico');
ok(! in_array($cDisp->id, $fila, true), 'dispensa (fora das modalidades do automático): fora');
ok(! in_array($cSemRes->id, $fila, true), 'sem resultado/homologação: fora');
$cfg->salvar(['atas_automatico' => false]);

// ---------------------------------------------------------------- retorno das atas + telas
secao('Retorno das atas, dashboard e telas');
$ret = $svc->retornoMes();
ok($ret['leituras_ia'] === 5 && abs($ret['custo_usd'] - 0.16) < 0.000001 && $ret['custo_brl'] === 0.8, 'mês: 5 leituras, US$ 0,16 = R$ 0,80');
ok($ret['documentos_lidos'] === 5 && $ret['com_perdedor'] === 2 && $ret['pct_com_perdedor'] === 40.0, 'documentos lidos 5, com perdedor 2 (40%)');
ok($ret['leads_gerados'] === 0 && $ret['custo_por_lead_usd'] === null, 'leads por ata: 0 (o único foi desfeito na rejeição) → custo por lead "—"');
ok(abs($ret['custo_medio_usd'] - 0.032) < 0.000001 && abs($ret['custo_medio_geral_usd'] - 0.032) < 0.000001, 'custo médio por documento: US$ 0,032');
como($gestor);
$r = req('GET', '/fornecedores'); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Retorno das atas') && str_contains($r->getContent(), '40,0%') && str_contains($r->getContent(), 'R$ 0,80') && str_contains($r->getContent(), 'Rodadas diárias'), 'dashboard (gestor): card "Retorno das atas" e rodadas diárias');
como($vend);
$r = req('GET', '/fornecedores');
ok($r->getStatusCode() === 200 && ! str_contains($r->getContent(), 'Retorno das atas'), 'vendedor não vê o card');
ok(req('GET', '/fornecedores/buscas/recorrentes')->getStatusCode() === 403, 'vendedor: buscas recorrentes 403');
como($gestor);
$r = req('GET', '/fornecedores/atas'); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Custo médio por leitura') && str_contains($r->getContent(), 'Hoje:'), 'Atas: uso do dia e custo médio');
$r = req('GET', '/fornecedores/contratacoes?atas=pulada'); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Pulada (sistema)'), 'Contratações: filtro e selo "Pulada (sistema)"');

// ---------------------------------------------------------------- configurações
como($admin);
$r = req('GET', '/fornecedores/configuracoes'); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Sistemas a pular') && str_contains($r->getContent(), 'Cotação do dólar') && str_contains($r->getContent(), 'Inabilitada/desclassificada recentemente'), 'Configurações: campos novos e o peso no score');
$r = req('PUT', '/fornecedores/configuracoes', [
    'pesos' => $cfg->pesos(), 'motivos_perda' => 'Outro', 'dias_sem_contato' => 15, 'limite_por_vendedor' => 200, 'meta_ligacoes_padrao' => 40, 'sede_uf' => 'PR', 'sede_codigo_ibge' => '4106902',
    'atas_amostra_percentual' => 10, 'atas_confianca_minima' => 70, 'atas_sistemas_pular' => "AZ INFORMATICA\nOutro Sistema\n\nAZ INFORMATICA",
    'atas_modalidades_auto' => ['6'], 'atas_limite_documentos_dia' => 12, 'atas_limite_custo_dia_brl' => '9.5', 'cotacao_dolar' => '', 'perdedor_recente_dias' => 45, 'leads_perdedor_ata' => '1',
]); erro500($r);
$cfg->limpar();
ok($cfg->get('atas_sistemas_pular') === ['AZ INFORMATICA', 'Outro Sistema'] && $cfg->get('atas_modalidades_auto') === [6] && $cfg->get('atas_limite_documentos_dia') === 12
    && (float) $cfg->get('atas_limite_custo_dia_brl') === 9.5 && $cfg->get('cotacao_dolar') === null && $cfg->get('perdedor_recente_dias') === 45 && $cfg->get('leads_perdedor_ata') === true
    && $cfg->get('atas_incluir_homologacao') === false, 'salvos: sistemas (sem repetição), modalidades, limites, cotação vazia = null, janela e switches');
$r = req('PUT', '/fornecedores/configuracoes', ['pesos' => $cfg->pesos(), 'motivos_perda' => 'Outro', 'dias_sem_contato' => 15, 'limite_por_vendedor' => 200, 'meta_ligacoes_padrao' => 40, 'sede_uf' => 'PR', 'sede_codigo_ibge' => '4106902', 'cotacao_dolar' => '0']);
ok($r->getStatusCode() === 302 && $cfg->get('cotacao_dolar') === null, 'cotação 0 recusada');

// ---------------------------------------------------------------- buscas recorrentes
secao('Buscas recorrentes');
$r = req('GET', '/fornecedores/buscas/recorrentes'); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'PR inteiro') && str_contains($r->getContent(), 'Desativado'), 'tela: alvos iniciais desativados');
$r = api('POST', '/api/n8n/fornecedores/recorrentes/rodar', ['origem' => 'agendado']);
ok($r->getStatusCode() === 200 && j($r)['alvos'] === 0 && j($r)['criadas'] === [], 'rodada sem alvo ativo: nada criado');
ok(api('POST', '/api/n8n/fornecedores/recorrentes/rodar', [], 'errado')->getStatusCode() === 401, 'rodada com segredo errado: 401');

req('POST', "/fornecedores/buscas/recorrentes/{$alvosSeed[0]->id}/ativo");
ok(Alvo::find($alvosSeed[0]->id)->ativo === true, 'ativar alvo PR');
$r = req('POST', '/fornecedores/buscas/recorrentes', ['nome' => 'Curitiba pregão', 'uf' => 'PR', 'codigo_ibge' => '4106902', 'municipio_nome' => 'Curitiba', 'modalidades' => ['6'], 'dias' => 3, 'ativo' => '1']); erro500($r);
$alvoCwb = Alvo::where('nome', 'Curitiba pregão')->first();
ok($alvoCwb && $alvoCwb->ativo && $alvoCwb->modalidades === [6] && $alvoCwb->dias === 3, 'novo alvo por município');
$r = req('POST', '/fornecedores/buscas/recorrentes', ['nome' => 'Errado', 'uf' => 'SC', 'codigo_ibge' => '4106902', 'municipio_nome' => 'Curitiba', 'modalidades' => ['6'], 'dias' => 2]);
ok(! Alvo::where('nome', 'Errado')->exists(), 'IBGE de outra UF recusado');

Carbon::setTestNow(Carbon::parse('2026-11-29 23:30:00', 'America/Sao_Paulo')); // UTC já é 30/11
Http::fake(function (HttpRequest $rq) { return Http::response(['ok' => true], 200); });
$r = api('POST', '/api/n8n/fornecedores/recorrentes/rodar'); erro500($r);
$jr = j($r);
$bPr = Busca::where('alvo_id', $alvosSeed[0]->id)->first();
$bCwb = Busca::where('alvo_id', $alvoCwb->id)->first();
ok($r->getStatusCode() === 200 && $jr['alvos'] === 2 && count($jr['criadas']) === 2, 'rodada: uma busca por alvo ativo (o SC desativado fica de fora)');
ok($bPr->endpoint === 'atualizacao' && $bPr->data_inicial->toDateString() === '2026-11-28' && $bPr->data_final->toDateString() === '2026-11-29' && $bPr->usuario_id === null && $bPr->listaModalidades() === [6, 4] && $bPr->codigo_ibge === null, 'PR: /atualizacao, últimos 2 dias pelo horário de Brasília (28 e 29/11), UF inteira, modalidades 6 e 4');
ok($bCwb->data_inicial->toDateString() === '2026-11-27' && $bCwb->codigo_ibge === '4106902', 'Curitiba: janela de 3 dias');
$enviados = [];
Http::assertSent(function ($rq) use (&$enviados) { if (str_contains($rq->url(), 'webhook/forn')) $enviados[] = $rq->data(); return true; });
ok(count($enviados) === 2 && $enviados[0]['endpoint'] === 'atualizacao' && $enviados[0]['filtros']['data_inicial'] === '20261128' && $enviados[0]['filtros']['codigo_ibge'] === null, 'n8n busca-pncp chamado com endpoint "atualizacao" e período AAAAMMDD');
$jr2 = j(api('POST', '/api/n8n/fornecedores/recorrentes/rodar'));
ok($jr2['criadas'] === [] && $jr2['existentes'] === 2 && Busca::whereNotNull('alvo_id')->count() === 2, 'rodar de novo no mesmo dia: não duplica');
Carbon::setTestNow(Carbon::parse('2026-11-30 06:00:00', 'America/Sao_Paulo'));
$jr3 = j(api('POST', '/api/n8n/fornecedores/recorrentes/rodar'));
ok(count($jr3['criadas']) === 2 && Busca::where('alvo_id', $alvosSeed[0]->id)->whereDate('data_inicial', '2026-11-29')->exists(), 'dia seguinte: nova rodada (29 e 30/11)');
Carbon::setTestNow();

// Manual continua em /publicacao
req('POST', '/fornecedores/buscas', ['uf' => 'PR', 'municipio_nome' => 'Curitiba', 'codigo_ibge' => '4106902', 'data_inicial' => Tempo::hoje(), 'data_final' => Tempo::hoje(), 'modalidade' => 6]);
$manual = Busca::whereNull('alvo_id')->latest('id')->first();
$ultimoPayload = null;
Http::assertSent(function ($rq) use (&$ultimoPayload) { if (str_contains($rq->url(), 'webhook/forn')) $ultimoPayload = $rq->data(); return true; });
ok($manual->endpoint === 'publicacao' && $ultimoPayload['endpoint'] === 'publicacao', 'busca manual continua no /publicacao');

// Volume da rodada (lote do n8n)
$r = api('POST', '/api/n8n/fornecedores/lote', ['busca_id' => $bPr->id, 'execucao_id' => null, 'modalidade' => 6, 'pagina' => 1, 'total_paginas' => 1, 'contratacoes' => [
    ['numeroControlePNCP' => "{$orgao}-1-009991/2025", 'orgaoEntidade' => ['cnpj' => $orgao, 'razaoSocial' => 'MUN'], 'anoCompra' => 2025, 'sequencialCompra' => 9991, 'modalidadeId' => 6, 'dataPublicacaoPncp' => '2025-08-21T14:31:23', 'itens' => []],
    ['numeroControlePNCP' => "{$orgao}-1-009992/2026", 'orgaoEntidade' => ['cnpj' => $orgao, 'razaoSocial' => 'MUN'], 'anoCompra' => 2026, 'sequencialCompra' => 9992, 'modalidadeId' => 6, 'dataPublicacaoPncp' => '2026-11-28T10:00:00', 'itens' => []],
]]); erro500($r);
ok($bPr->fresh()->total_contratacoes === 2, 'lote da rodada: inclusive contratação antiga (2025) atualizada no período');
$r = req('GET', '/fornecedores/buscas/recorrentes'); erro500($r);
ok(str_contains($r->getContent(), 'Volume das rodadas diárias') && str_contains($r->getContent(), "#{$bPr->id}"), 'tela de recorrentes mostra o volume de cada rodada');
$r = req('GET', "/fornecedores/buscas/{$bPr->id}"); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Rodada diária') && str_contains($r->getContent(), '/contratacoes/atualizacao'), 'busca da rodada: origem e endpoint na tela');
$r = req('GET', '/fornecedores'); erro500($r);
ok(str_contains($r->getContent(), "#{$bPr->id}"), 'dashboard: rodada listada com o volume');
$r = req('GET', '/fornecedores/buscas'); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Rodada diária') && str_contains($r->getContent(), 'Recorrentes'), 'lista de buscas: marca "Rodada diária" e botão Recorrentes');

forn_teste_fim();
