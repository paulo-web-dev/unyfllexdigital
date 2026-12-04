<?php

// Bateria da Fase 1.1 do Dados Gerenciais (coleta em lote com fila e concorrência, reenvio
// automático, 429, coleta de mercado por UF, cobertura parcial). Rodar SÓ por:
//   php tests/dados-gerenciais/rodar.php

require __DIR__.'/_bootstrap.php';

use App\Models\DadosGerenciais\Coleta;
use App\Models\DadosGerenciais\ColetaLote;
use App\Models\DadosGerenciais\Contratacao;
use App\Models\DadosGerenciais\Execucao;
use App\Models\DadosGerenciais\Municipio;
use App\Models\DadosGerenciais\ResumoMunicipioAno;
use App\Models\DadosGerenciais\Usuario;
use App\Services\DadosGerenciais\ClassificacaoService;
use App\Services\DadosGerenciais\DiscoService;
use App\Services\DadosGerenciais\FilaService;
use App\Services\DadosGerenciais\Instalacao;
use App\Services\DadosGerenciais\LoteService;
use App\Services\DadosGerenciais\Tempo;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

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

function api(string $metodo, string $uri, array $payload = [])
{
    $http = app(Illuminate\Contracts\Http\Kernel::class);
    $h = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '10.0.0.'.random_int(1, 250), 'HTTP_X_WEBHOOK_SECRET' => 'segredo-teste'];
    $r = Illuminate\Http\Request::create($uri, $metodo, [], [], [], $h, json_encode($payload));
    $resp = $http->handle($r);
    $http->terminate($r, $resp);

    return $resp;
}

function corpo($resp): array
{
    return json_decode($resp->getContent(), true) ?: [];
}

/** Payloads enviados ao n8n (na ordem), opcionalmente só os de uma coleta. */
function disparos(?int $coletaId = null): array
{
    $r = [];
    foreach (Http::recorded() as [$req]) {
        if (str_contains($req->url(), 'n8n.exemplo.test') && (! $coletaId || ($req->data()['coleta_id'] ?? null) === $coletaId)) {
            $r[] = ['url' => $req->url(), 'data' => $req->data()];
        }
    }

    return $r;
}

function rodando(): int
{
    return Coleta::whereIn('status', [Coleta::PENDENTE, Coleta::EM_ANDAMENTO])->count();
}

/** Disco controlado pela bateria (o real da máquina não interfere). valor = bytes livre/total; null = não mede. */
class DiscoFalso extends DiscoService
{
    public ?array $valor = ['livre' => 500 * 1024 ** 3, 'total' => 1000 * 1024 ** 3];

    protected function espaco(string $caminho): ?array
    {
        return $this->valor;
    }
}

/** Instante (H:i, Brasília) num dia fixo 2 dias à frente (depois de todas as viagens anteriores) → setTestNow. */
function brasilia(string $hhmm): void
{
    $GLOBALS['dia_base'] ??= Tempo::agora()->addDays(2)->startOfDay();
    [$h, $i] = array_map('intval', explode(':', $hhmm));
    Carbon::setTestNow($GLOBALS['dia_base']->copy()->setTime($h, $i)->utc());
}

/** O n8n mandou lote agora para todas as coletas rodando (não ficam "travadas" nos saltos de horário). */
function sinalizar(): void
{
    Coleta::whereIn('status', [Coleta::PENDENTE, Coleta::EM_ANDAMENTO])->update(['lote_recebido_em' => now()]);
}

function flash(string $chave): string
{
    return (string) app('session')->driver()->get($chave);
}

function viajar(int $minutos): void
{
    Carbon::setTestNow(now()->addMinutes($minutos));
}

$ANO = Tempo::anoAtual();
$ANT = $ANO - 1;
$fila = app(FilaService::class);

config([
    'dados_gerenciais.n8n.webhook_coleta_uf' => 'https://n8n.exemplo.test/webhook/dados/coleta-uf',
    'dados_gerenciais.fila.concorrencia' => 2,
    'dados_gerenciais.fila.concorrencia_maxima' => 3,
    'dados_gerenciais.fila.limite_429' => 3,
    'dados_gerenciais.fila.janela_429_minutos' => 10,
    'dados_gerenciais.fila.volta_429_minutos' => 120,
    'dados_gerenciais.fila.reenvio_minutos' => [15, 60, 180],
    // Sem janela de pausa (senão a bateria falharia rodando entre 05:30 e 08:00); testada na sua seção.
    'dados_gerenciais.fila.pausa' => '',
    'dados_gerenciais.disco.verificar' => true,
    'dados_gerenciais.disco.minimo_percentual' => 15,
    'dados_gerenciais.disco.minimo_gb' => 5,
]);
$disco = new DiscoFalso;
app()->instance(DiscoService::class, $disco);
$GLOBALS['n8n_status'] = 200;
$GLOBALS['ibge'] = [];
Http::fake(function ($req) {
    if (str_contains($req->url(), 'n8n.exemplo.test')) {
        return Http::response($GLOBALS['n8n_status'] === 200 ? ['ok' => true] : 'falhou', $GLOBALS['n8n_status']);
    }
    if (str_contains($req->url(), 'servicodados.ibge.gov.br')) {
        return Http::response($GLOBALS['ibge'], 200);
    }

    return Http::response('', 404);
});

secao('Schema: 001 + 002, dados antigos, depois 003 (backfill e idempotência)');
dg_schema(['001_fase0.sql', '002_fase1.sql']);
ok(! Instalacao::fase11(), 'sem o 003: fase11() = false (telas e fila no modo antigo)');
$admin = Usuario::create(['nome' => 'Admin Teste', 'email' => 'admin@teste.local', 'password' => 'senha-forte-1', 'papel' => 'admin', 'ativo' => true]);
$gestor = Usuario::create(['nome' => 'Gestor Teste', 'email' => 'gestor@teste.local', 'password' => 'senha-forte-1', 'papel' => 'gestor', 'ativo' => true]);
$consulta = Usuario::create(['nome' => 'Consulta Teste', 'email' => 'consulta@teste.local', 'password' => 'senha-forte-1', 'papel' => 'consulta', 'ativo' => true]);
foreach ([
    ['4115804', 'Medianeira', 'PR', true], ['4119905', 'Pérola d\'Oeste', 'PR', true], ['4127700', 'Toledo', 'PR', true],
    ['4106902', 'Curitiba', 'PR', false], ['4104808', 'Cascavel', 'PR', false], ['4205407', 'Florianópolis', 'SC', true],
] as [$i, $n, $u, $c]) {
    Municipio::create(['codigo_ibge' => $i, 'nome' => $n, 'uf' => $u, 'cliente' => $c]);
}
[$M1, $M2, $M3, $M4, $M5, $SC1] = ['4115804', '4119905', '4127700', '4106902', '4104808', '4205407'];
// M1 já coletado (completa, concluída) em $ANO, com resumo: o backfill do 003 marca cobertura "completa".
$antiga = Coleta::create(['usuario_id' => $admin->id, 'codigo_ibge' => $M1, 'ano' => $ANO, 'modo' => 'completa', 'status' => Coleta::CONCLUIDA, 'etapa' => 'contratos', 'concluida_em' => now()]);
ResumoMunicipioAno::create(['codigo_ibge' => $M1, 'ano' => $ANO]);
// M4 com coleta ativa (fila antiga por grupo): nunca é duplicada.
Coleta::create(['usuario_id' => $admin->id, 'codigo_ibge' => $M4, 'ano' => $ANO, 'modo' => 'rapida', 'status' => Coleta::NA_FILA, 'etapa' => 'contratacoes', 'grupo' => 'antigo', 'posicao_fila' => 1]);

dg_schema(['003_fase1_1.sql']);
ok(Instalacao::fase11(), '003 instalado: fase11() = true');
ok(ResumoMunicipioAno::where('codigo_ibge', $M1)->where('ano', $ANO)->value('cobertura') === 'completa', 'backfill: resumo de município com coleta completa concluída → cobertura "completa"');
ok((int) DB::table('dg_fila_estado')->where('id', 1)->value('limite_reduzido') === 0, 'dg_fila_estado com a linha única (não reduzida)');
dg_schema(['003_fase1_1.sql']);
ok(DB::table('dg_fila_estado')->count() === 1 && Instalacao::fase11(), '003 idempotente (rodar 2x)');
$tipoStatus = DB::selectOne("SELECT COLUMN_TYPE t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dg_coletas' AND COLUMN_NAME = 'status'")->t;
ok(str_contains($tipoStatus, "'cancelada'") && str_contains($tipoStatus, "'falhou'"), 'dg_coletas.status com cancelada e falhou');
ok(DB::selectOne("SELECT IS_NULLABLE n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dg_coletas' AND COLUMN_NAME = 'codigo_ibge'")->n === 'YES', 'dg_coletas.codigo_ibge aceita NULL (coleta de mercado)');

secao('Regiões do IBGE (dados:importar-municipios)');
$ibgeMun = fn ($id, $nome, $micro, $microNome, $meso, $mesoNome) => ['id' => (int) $id, 'nome' => $nome, 'microrregiao' => ['id' => $micro, 'nome' => $microNome, 'mesorregiao' => ['id' => $meso, 'nome' => $mesoNome, 'UF' => ['sigla' => 'PR']]]];
$GLOBALS['ibge'] = [
    $ibgeMun($M1, 'Medianeira', 41023, 'Foz do Iguaçu', 4106, 'Oeste Paranaense'),
    $ibgeMun($M2, 'Pérola d\'Oeste', 41020, 'Capanema', 4107, 'Sudoeste Paranaense'),
    $ibgeMun($M3, 'Toledo', 41021, 'Toledo', 4106, 'Oeste Paranaense'),
    $ibgeMun($M4, 'Curitiba', 41037, 'Curitiba', 4110, 'Metropolitana de Curitiba'),
    $ibgeMun($M5, 'Cascavel', 41022, 'Cascavel', 4106, 'Oeste Paranaense'),
];
$rc = Artisan::call('dados:importar-municipios', ['ufs' => ['PR']]);
$saida = trim(Artisan::output());
ok($rc === 0 && Municipio::where('codigo_ibge', $M1)->first()->mesorregiao_id === 4106 && Municipio::where('codigo_ibge', $M1)->first()->microrregiao === 'Foz do Iguaçu', 'meso e microrregião gravadas');
ok(Municipio::where('codigo_ibge', $M1)->first()->cliente === true, 'importação não mexe em "cliente"');
Artisan::call('dados:importar-municipios', ['ufs' => ['PR']]);
$saida2 = preg_replace('/\s+/', ' ', trim(Artisan::output()));
ok(preg_match('/\| PR \| 5 \| 0 \| 0 \| 5 \|/', $saida2) === 1, 'segunda importação: nada muda · '.$saida2);
$regioes = app(LoteService::class)->regioes('meso');
ok(($regioes['PR'][4106] ?? '') === 'Oeste Paranaense (3)', 'regiões para o filtro: "Oeste Paranaense (3)"');

secao('Seleção e prévia (pular/forçar)');
$L = app(LoteService::class);
$ids = fn ($c) => collect($c)->map(fn ($m) => is_array($m) ? $m['municipio']->codigo_ibge : $m->codigo_ibge)->sort()->values()->all();
$ord = fn (array $a) => collect($a)->sort()->values()->all();
ok(count($L->selecionar(['uf' => 'PR'], $ANO)) === 5, 'UF PR: 5 municípios');
ok($ids($L->selecionar(['mesorregiao_id' => 4106], $ANO)) === $ord([$M1, $M3, $M5]), 'mesorregião Oeste: 3');
ok($ids($L->selecionar(['microrregiao_id' => 41021], $ANO)) === [$M3], 'microrregião Toledo: 1');
ok($ids($L->selecionar(['filtro' => 'clientes'], $ANO)) === $ord([$M1, $M2, $M3, $SC1]), 'só clientes (PR e SC): 4');
ok(! in_array($M1, $ids($L->selecionar(['filtro' => 'nao_coletados'], $ANO)), true), 'só não coletados no ano: exclui o já concluído');
$p = $L->previa(['uf' => 'PR'], $ANO, 'completa', false);
ok($ids($p['entram']) === $ord([$M2, $M3, $M5]) && $ids($p['pulados']) === $ord([$M1, $M4]), 'completa: pula o concluído (M1) e o ativo (M4)');
$p = $L->previa(['uf' => 'PR'], $ANO, 'rapida', false);
ok(count($p['entram']) === 3 && str_contains($p['pulados']->firstWhere('coleta_id', $antiga->id)['motivo'] ?? '', 'Completa'), 'rápida: a completa concluída também cobre a rápida');
$p = $L->previa(['uf' => 'PR'], $ANO, 'completa', true);
ok(in_array($M1, $ids($p['entram']), true) && in_array($M4, $ids($p['pulados']), true), 'forçar: refaz a concluída, mas nunca duplica a ativa');
$r = web('GET', '/dados/coletas/lotes/novo?tipo=municipio&uf=PR&filtro=todos&ano='.$ANO.'&modo=completa', [], $admin);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Criar lote com 3 municípios'), 'tela da prévia (200) com o botão "Criar lote com 3 municípios"');
ok(web('GET', '/dados/coletas/lotes/novo?tipo=municipio&ano='.$ANO, [], $consulta)->getStatusCode() === 403, 'consulta não acessa a prévia (403)');

secao('Lote de municípios: concorrência 2 e avanço da fila');
$r = web('POST', '/dados/coletas/lotes', ['tipo' => 'municipio', 'filtro' => 'todos', 'ano' => $ANO, 'modo' => 'completa'], $gestor);
$lote = ColetaLote::latest('id')->first();
$cs = $lote ? Coleta::where('lote_id', $lote->id)->orderBy('posicao_fila')->get() : collect();
ok($r->getStatusCode() === 302 && $lote && $lote->total === 4 && $lote->pulados === 2 && $cs->count() === 4, 'lote criado (gestor): 4 coletas (M2, M3, M5, SC1), 2 puladas');
ok($cs[0]->status === Coleta::PENDENTE && $cs[1]->status === Coleta::PENDENTE && $cs[2]->status === Coleta::NA_FILA && $cs[3]->status === Coleta::NA_FILA, 'concorrência 2: as 2 primeiras disparam, 2 esperam');
ok(count(disparos($cs[0]->id)) === 1 && disparos($cs[0]->id)[0]['data']['codigo_ibge'] === $cs[0]->codigo_ibge, 'disparo no workflow coleta-municipio com o município');
ok($cs->every(fn ($c) => $c->uf !== null), 'coletas do lote gravam a UF');
$c0 = $cs[0]->fresh();
api('POST', '/api/n8n/dados/concluida', ['coleta_id' => $c0->id, 'execucao_id' => $c0->execucao_id]);
ok($c0->fresh()->status === Coleta::CONCLUIDA && $cs[2]->fresh()->status === Coleta::PENDENTE && rodando() === 2, 'concluída → a 3ª da fila dispara (continua 2 rodando)');
$c1 = $cs[1]->fresh();
api('POST', '/api/n8n/dados/lote', ['coleta_id' => $c1->id, 'execucao_id' => $c1->execucao_id, 'tipo' => 'contratacoes', 'contratacoes' => [],
    'cursor' => ['etapa' => 'contratacoes', 'mes_idx' => 3, 'modalidade_idx' => 2, 'pagina' => 1, 'total_paginas' => 1]]);
$t0 = now();
api('POST', '/api/n8n/dados/erro', ['coleta_id' => $c1->id, 'execucao_id' => $c1->execucao_id, 'mensagem' => 'PNCP HTTP 500 em /contratacoes']);
$c1->refresh();
ok($c1->status === Coleta::ERRO && $c1->proxima_tentativa_em && abs($c1->proxima_tentativa_em->diffInMinutes($t0->copy()->addMinutes(15))) <= 1, 'erro → reenvio automático agendado para +15 min');
ok($cs[3]->fresh()->status === Coleta::PENDENTE && rodando() === 2, 'erro libera a vaga: a 4ª dispara');
$painel = $fila->painel($lote->fresh());
ok($painel['concluidas'] === 1 && $painel['erro'] === 1 && $painel['rodando'] === 2 && $painel['na_fila'] === 0 && $painel['previsao'] !== null, 'painel: 1 concluída, 1 com erro, 2 rodando, previsão calculada');
$html = web('GET', '/dados/coletas/lotes/'.$lote->id, [], $admin)->getContent();
ok(preg_match('/previsão de término: <strong>\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}<\/strong>/u', $html) === 1, 'tela do lote: previsão de término em dd/mm/aaaa hh:mm');
ok(str_contains($html, 'Falharam') && str_contains($html, 'Com erro') && str_contains($html, 'Reenviar as com erro (1)'), 'tela do lote: cards (com erro, falharam) e botão "Reenviar as com erro"');
foreach ([$cs[2], $cs[3]] as $c) {
    $c = $c->fresh();
    api('POST', '/api/n8n/dados/concluida', ['coleta_id' => $c->id, 'execucao_id' => $c->execucao_id]);
}
ok($lote->fresh()->status === ColetaLote::ATIVO, 'lote continua ativo enquanto houver erro aguardando reenvio');

secao('Reenvio automático (15 min, 1 h, 3 h) → falhou');
viajar(10);
$fila->tick();
ok($c1->fresh()->status === Coleta::ERRO, 'antes dos 15 min: nada');
viajar(6);
$r = $fila->tick();
$c1->refresh();
$ult = disparos($c1->id);
ok($r['reenviadas'] === 1 && $c1->status === Coleta::PENDENTE && $c1->tentativas === 1, '+16 min: dados:fila reenvia (tentativa 1)');
ok((end($ult)['data']['cursor']['mes_idx'] ?? null) === 3, 'reenvio continua do cursor (mês 4)');
foreach ([[60, 2], [180, 3]] as [$min, $tent]) {
    api('POST', '/api/n8n/dados/erro', ['coleta_id' => $c1->id, 'execucao_id' => $c1->execucao_id, 'mensagem' => 'PNCP HTTP 500 de novo']);
    $c1->refresh();
    ok($c1->status === Coleta::ERRO && abs($c1->proxima_tentativa_em->diffInMinutes(now()->addMinutes($min))) <= 1, 'erro na tentativa '.($tent - 1)." → próximo reenvio em {$min} min");
    viajar($min + 1);
    $fila->tick();
    $c1->refresh();
    ok($c1->status === Coleta::PENDENTE && $c1->tentativas === $tent, "reenvio {$tent} disparado");
}
api('POST', '/api/n8n/dados/erro', ['coleta_id' => $c1->id, 'execucao_id' => $c1->execucao_id, 'mensagem' => 'PNCP HTTP 500 pela 4ª vez']);
$c1->refresh();
$exFalhou = Execucao::where('tipo', 'fila')->where('workflow', 'coleta-falhou')->latest('id')->first();
ok($c1->status === Coleta::FALHOU && $c1->proxima_tentativa_em === null, 'depois do 3º reenvio: status "falhou"');
ok($exFalhou && $exFalhou->referencia_tipo === 'lote' && $exFalhou->referencia_id === $lote->id && $exFalhou->status === Execucao::ERRO, 'registrado em Execuções (tipo fila, ligado ao lote)');
ok($lote->fresh()->status === ColetaLote::CONCLUIDO && $lote->fresh()->concluido_em !== null, 'sem pendências: lote concluído (a fila segue)');
ok($exFalhou && web('GET', '/dados/execucoes/'.$exFalhou->id, [], $admin)->getStatusCode() === 200, 'execução da falha abre (200)');
ok(str_contains(web('GET', '/dados/coletas/lotes/'.$lote->id, [], $admin)->getContent(), 'Reenviar as com erro (1)'), 'botão "Reenviar as com erro" inclui as que falharam');
$r = web('POST', '/dados/coletas/lotes/'.$lote->id.'/reenviar', [], $admin);
$c1->refresh();
ok($r->getStatusCode() === 302 && $c1->status === Coleta::PENDENTE && $c1->tentativas === 0 && $lote->fresh()->status === ColetaLote::ATIVO, 'reenviar: a que falhou volta (tentativas zeradas) e o lote reabre');
web('POST', '/dados/coletas/lotes/'.$lote->id.'/cancelar', [], $admin);
ok($c1->fresh()->status === Coleta::CANCELADA && $lote->fresh()->status === ColetaLote::CANCELADO, 'cancelar lote: a que rodava vira "cancelada"');
ok(api('POST', '/api/n8n/dados/lote', ['coleta_id' => $c1->id, 'tipo' => 'contratacoes', 'contratacoes' => []])->getStatusCode() === 409, 'lote do n8n depois de cancelar → 409 (workflow para)');
ok(rodando() === 0, 'nada rodando');

secao('"Todos os clientes" = lote "só clientes"; pausar, retomar e travadas');
$r = web('POST', '/dados/coletas/clientes', ['ano' => $ANT, 'modo' => 'rapida'], $admin);
$lc = ColetaLote::latest('id')->first();
ok($r->getStatusCode() === 302 && str_contains((string) $r->headers->get('Location'), '/dados/coletas/lotes/'.$lc->id), 'POST /coletas/clientes redireciona para o lote');
ok(($lc->filtro['filtro'] ?? null) === 'clientes' && $lc->total === 4 && Coleta::where('lote_id', $lc->id)->whereNotNull('grupo')->doesntExist(), 'lote com filtro "só clientes" (4), sem a fila antiga por grupo');
ok(rodando() === 2, '2 rodando');
web('POST', '/dados/coletas/lotes/'.$lc->id.'/pausar', [], $admin);
$rod = Coleta::where('lote_id', $lc->id)->where('status', Coleta::PENDENTE)->orderBy('id')->get();
api('POST', '/api/n8n/dados/concluida', ['coleta_id' => $rod[0]->id, 'execucao_id' => $rod[0]->execucao_id]);
ok($lc->fresh()->status === ColetaLote::PAUSADO && rodando() === 1 && Coleta::where('lote_id', $lc->id)->where('status', Coleta::NA_FILA)->count() === 2, 'pausado: a que terminou não é substituída');
web('POST', '/dados/coletas/lotes/'.$lc->id.'/retomar', [], $admin);
ok($lc->fresh()->status === ColetaLote::ATIVO && rodando() === 2, 'retomado: volta a 2 rodando');
viajar(31);
$r = $fila->tick();
ok($r['travadas'] === 2, 'dados:fila: 2 travadas (sem sinal há 30 min) → erro');
ok(Coleta::where('lote_id', $lc->id)->where('status', Coleta::ERRO)->whereNotNull('proxima_tentativa_em')->count() === 2 && rodando() === 1, 'travadas entram no reenvio automático e liberam as vagas (a última da fila dispara)');
web('POST', '/dados/coletas/lotes/'.$lc->id.'/cancelar', [], $admin);
ok(rodando() === 0 && Coleta::where('lote_id', $lc->id)->where('status', Coleta::ERRO)->doesntExist(), 'cancelar: as com erro também viram canceladas');

secao('Coleta de mercado por UF');
$p = $L->previaMercado('PR', $ANT, false);
ok($p['entram'] === range(1, 12) && $p['pulados'] === [], 'prévia: 12 meses de '.$ANT);
$r = web('GET', '/dados/coletas/lotes/novo?tipo=mercado&uf=PR&ano='.$ANT, [], $admin);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Criar lote com 12 meses'), 'tela da prévia de mercado (200)');
ok(web('GET', '/dados/coletas/lotes/novo?tipo=mercado&ano='.$ANT, [], $admin)->getStatusCode() === 302, 'mercado sem UF → volta com erro de validação');
web('POST', '/dados/coletas/lotes', ['tipo' => 'mercado', 'uf' => 'PR', 'ano' => $ANT], $admin);
$lm = ColetaLote::latest('id')->first();
$ms = Coleta::where('lote_id', $lm->id)->orderBy('posicao_fila')->get();
ok($lm->tipo === 'mercado' && $lm->total === 12 && $ms->pluck('mes')->all() === range(1, 12) && $ms->every(fn ($c) => $c->codigo_ibge === null && $c->modo === 'mercado'), 'lote de mercado: 12 partes (uma por mês), sem município');
ok($ms[0]->fresh()->status === Coleta::PENDENTE && $ms[1]->fresh()->status === Coleta::PENDENTE && $ms[2]->fresh()->status === Coleta::NA_FILA, 'mesma fila: 2 rodando');
$d = disparos($ms[0]->id)[0] ?? null;
ok($d && str_contains($d['url'], '/dados/coleta-uf') && $d['data']['uf'] === 'PR' && $d['data']['modalidades'] === [8, 9] && $d['data']['mes'] === 1, 'disparo no workflow coleta-uf: PR, mês 1, modalidades 8 e 9');
ok($d && count($d['data']['meses']) === 1 && $d['data']['meses'][0]['inicio'] === $ANT.'0101' && $d['data']['meses'][0]['fim'] === $ANT.'0131' && str_ends_with($d['data']['callbacks']['recalcular'], '/api/n8n/dados/coletas/'.$ms[0]->id.'/recalcular'), 'payload: janela de janeiro e callback de recálculo');
ok(Execucao::find($ms[0]->fresh()->execucao_id)->workflow === 'coleta-uf', 'execução registrada como coleta-uf');
ok(($L->previaMercado('PR', $ANT, true)['pulados'][0]['motivo'] ?? '') === 'coleta em andamento ou na fila', 'forçar não duplica mês ativo');

$m1 = $ms[0]->fresh();
$org = fn ($cnpj, $esfera = 'M') => ['cnpj' => $cnpj, 'razaoSocial' => 'ORGAO '.$cnpj, 'esferaId' => $esfera, 'poderId' => 'E'];
$cm = fn ($seq, $cnpj, $ibge, $uf, $objeto, $mod, $hom, $esfera = 'M') => [
    'numeroControlePNCP' => sprintf('%s-1-%06d/%d', $cnpj, $seq, $ANT), 'orgaoEntidade' => $org($cnpj, $esfera),
    'unidadeOrgao' => ['codigoIbge' => $ibge, 'municipioNome' => 'X', 'ufSigla' => $uf], 'anoCompra' => $ANT, 'sequencialCompra' => $seq,
    'modalidadeId' => $mod, 'objetoCompra' => $objeto, 'amparoLegal' => ['codigo' => 1, 'nome' => 'Amparo'], 'valorTotalEstimado' => $hom,
    'valorTotalHomologado' => $hom, 'dataPublicacaoPncp' => $ANT.'-01-15T10:00:00', 'situacaoCompraNome' => 'Divulgada no PNCP', 'itens' => [],
];
$listaPncp = [
    $cm(1, '76206481000158', $M2, 'PR', 'Inscrição de servidores em curso de capacitação', 8, 1524),
    $cm(2, '76208867000107', $M3, 'PR', 'Aquisição de pneus', 9, 2000),
    $cm(3, '76416940000128', '4106902', 'PR', 'Curso para servidores estaduais', 8, 9000, 'E'),
    $cm(4, '82892282000143', $SC1, 'SC', 'Curso em SC', 8, 3000),
    $cm(5, '76205806000188', '4199999', 'PR', 'Município fora do cadastro', 8, 500),
];
$r = api('POST', '/api/n8n/dados/lote', ['coleta_id' => $m1->id, 'execucao_id' => $m1->execucao_id, 'tipo' => 'contratacoes', 'pncp_429' => 2,
    'cursor' => ['etapa' => 'contratacoes', 'mes_idx' => 0, 'modalidade_idx' => 0, 'pagina' => 1, 'total_paginas' => 1], 'contratacoes' => $listaPncp]);
$m1->refresh();
ok($r->getStatusCode() === 200 && (corpo($r)['gravadas'] ?? null) === 2, 'lote de mercado: 2 gravadas · '.$r->getContent());
ok(Contratacao::where('coleta_id', $m1->id)->orderBy('id')->pluck('codigo_ibge')->all() === [$M2, $M3], 'distribuídas pelo unidadeOrgao.codigoIbge');
ok($m1->contador('fora_da_esfera') === 1 && $m1->contador('outra_uf') === 1 && $m1->contador('municipio_desconhecido') === 1, 'descartes: 1 estadual, 1 de outra UF, 1 fora do cadastro');
ok($m1->pncp_429 === 2 && ! $fila->reduzido(), '429: 2 informadas (abaixo do limite de 3 em 10 min), concorrência mantida');

config(['dados_gerenciais.mercado.recalculo_segundos_por_chamada' => 0]);
$r1 = corpo(api('POST', '/api/n8n/dados/coletas/'.$m1->id.'/recalcular', ['execucao_id' => $m1->execucao_id, 'pncp_429' => 1]));
ok(($r1['total'] ?? null) === 2 && ($r1['processados'] ?? null) === 1 && ($r1['restantes'] ?? null) === 1, 'recálculo em blocos: 1 de 2, restam 1 · '.json_encode($r1));
ok($m1->fresh()->etapa === 'recalculo', 'etapa recálculo · '.$m1->fresh()->descricaoCursor());
ok($fila->reduzido() && $fila->limite() === 1, '3ª resposta 429 em 10 min → concorrência reduzida para 1');
$exRed = Execucao::where('tipo', 'fila')->where('workflow', 'concorrencia')->latest('id')->first();
ok($exRed && ($exRed->resumoArray()['acao'] ?? null) === 'reduzida' && ($exRed->resumoArray()['de'] ?? null) === 2, 'queda registrada em Execuções (de 2 para 1)');
$r2 = corpo(api('POST', '/api/n8n/dados/coletas/'.$m1->id.'/recalcular', ['execucao_id' => $m1->execucao_id]));
ok(($r2['restantes'] ?? null) === 0, 'segunda chamada: restantes = 0');
api('POST', '/api/n8n/dados/concluida', ['coleta_id' => $m1->id, 'execucao_id' => $m1->execucao_id]);
ok($m1->fresh()->status === Coleta::CONCLUIDA && $m1->fresh()->total_contratacoes === 2, 'mercado jan concluída');
ok(rodando() === 1, 'com a concorrência em 1: a concluída não é substituída (fev ainda rodando)');
$fev = $ms[1]->fresh();
ok(api('POST', '/api/n8n/dados/coletas/'.$c0->id.'/recalcular', [])->getStatusCode() !== 200, 'recálculo numa coleta de município → recusado');

$res2 = ResumoMunicipioAno::where('codigo_ibge', $M2)->where('ano', $ANT)->first();
$res3 = ResumoMunicipioAno::where('codigo_ibge', $M3)->where('ano', $ANT)->first();
ok($res2 && $res2->cobertura === 'mercado' && (float) $res2->total_contratado === 1524.0 && (float) $res2->total_capacitacao === 1524.0, 'M2: resumo parcial (mercado) com R$ 1.524,00 em capacitação');
ok($res3 && $res3->cobertura === 'mercado' && (float) $res3->total_capacitacao === 0.0 && $res3->parcial(), 'M3: classificado (pneus = outros), resumo parcial');
// Coleta completa do município concluída depois: a cobertura sobe e o mercado não a rebaixa.
Coleta::create(['usuario_id' => $admin->id, 'codigo_ibge' => $M2, 'ano' => $ANT, 'modo' => 'completa', 'status' => Coleta::CONCLUIDA, 'etapa' => 'contratos', 'concluida_em' => now()]);
app(ClassificacaoService::class)->processarMunicipioAno($M2, $ANT);
ok(ResumoMunicipioAno::where('codigo_ibge', $M2)->where('ano', $ANT)->value('cobertura') === 'completa', 'com coleta completa concluída: cobertura "completa" (mercado não rebaixa)');

secao('Volta automática da concorrência (2 h sem 429) e botão "Voltar para N"');
// fev continua mandando sinal (senão vira travada e sai da conta)
$sinal = function () use ($fev) {
    DB::table('dg_coletas')->where('id', $fev->id)->update(['lote_recebido_em' => now()]);
};
viajar(60);
$sinal();
$fila->tick();
ok($fila->reduzido() && rodando() === 1, '+1 h sem 429: continua reduzida (1 rodando)');
viajar(61);
$sinal();
$r = $fila->tick();
ok($r['concorrencia_restaurada'] === true && ! $fila->reduzido() && $fila->limite() === 2, '+2 h sem 429: volta sozinha para 2');
$exVolta = Execucao::where('tipo', 'fila')->where('workflow', 'concorrencia')->latest('id')->first();
ok(($exVolta->resumoArray()['acao'] ?? null) === 'restaurada' && str_contains($exVolta->resumoArray()['por'] ?? '', 'automático'), 'volta registrada em Execuções (automático)');
ok(rodando() === 2, 'vagas preenchidas de novo (2 rodando)');
$fila->reduzir('teste manual');
$html = web('GET', '/dados/coletas', [], $admin)->getContent();
ok(str_contains($html, 'Voltar para 2') && preg_match('/Volta sozinha para 2 em \d{2}\/\d{2}\/\d{4} \d{2}:\d{2}/u', $html) === 1, 'tela Coletas: aviso com a volta prevista (dd/mm/aaaa hh:mm) e botão "Voltar para 2"');
$r = web('POST', '/dados/coletas/fila/restaurar', ['lote' => $lm->id], $admin);
$exBotao = Execucao::where('tipo', 'fila')->where('workflow', 'concorrencia')->latest('id')->first();
ok($r->getStatusCode() === 302 && ! $fila->reduzido() && str_contains($exBotao->resumoArray()['por'] ?? '', 'Admin Teste') && $exBotao->referencia_id === $lm->id, 'botão "Voltar para 2" restaura e registra quem clicou');
ok(web('POST', '/dados/coletas/fila/restaurar', [], $consulta)->getStatusCode() === 403, 'consulta não usa o botão (403)');

secao('n8n fora do ar: a fila não queima tudo de uma vez');
web('POST', '/dados/coletas/lotes/'.$lm->id.'/cancelar', [], $admin);
ok(rodando() === 0, 'lote de mercado cancelado: nada rodando');
$GLOBALS['n8n_status'] = 500;
web('POST', '/dados/coletas/lotes', ['tipo' => 'municipio', 'filtro' => 'todos', 'uf' => 'PR', 'ano' => $ANT, 'modo' => 'rapida', 'forcar' => 1], $admin);
$lf = ColetaLote::latest('id')->first();
ok(Coleta::where('lote_id', $lf->id)->where('status', Coleta::ERRO)->count() === 1 && Coleta::where('lote_id', $lf->id)->where('status', Coleta::NA_FILA)->count() === 4, 'falha de disparo: 1 coleta em erro (com reenvio), as outras 4 esperam');
$GLOBALS['n8n_status'] = 200;
$fila->tick();
ok(rodando() === 2, 'n8n de volta: a próxima volta do dados:fila preenche as vagas');
web('POST', '/dados/coletas/lotes/'.$lf->id.'/cancelar', [], $admin);

secao('Comando e agendador');
$rc = Artisan::call('dados:fila');
$saida = trim(Artisan::output());
ok($rc === 0 && str_contains($saida, 'rodando: 0 de 2'), 'php artisan dados:fila · '.$saida);
$ev = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'dados:fila'));
ok($ev && $ev->expression === '* * * * *' && $ev->withoutOverlapping === true, 'agendado a cada minuto com withoutOverlapping');

secao('Disco: mínimo de 15% e 5 GB livres para criar e retomar lote');
$GB = 1024 ** 3;
$s = $disco->situacao();
ok($s['suficiente'] && $s['medido'] && abs($s['pct_livre'] - 50) < 0.01, 'disco com 50% livres: suficiente');
$disco->valor = ['livre' => 100 * $GB, 'total' => 1000 * $GB];
ok(! $disco->situacao()['suficiente'] && str_contains($disco->situacao()['motivo'], '10,0%'), '100 GB livres de 1 TB (10%): abaixo dos 15%, mesmo com muitos GB');
$disco->valor = ['livre' => 4 * $GB, 'total' => 20 * $GB];
ok(! $disco->situacao()['suficiente'], '4 GB de 20 GB (20%): abaixo dos 5 GB, mesmo com % alto');
$disco->valor = ['livre' => 5 * $GB, 'total' => 20 * $GB];
ok($disco->situacao()['suficiente'], '5 GB de 20 GB (25%): no limite, aceita');
$disco->valor = null;
ok(! $disco->situacao()['suficiente'] && str_contains($disco->situacao()['motivo'], 'não foi possível medir'), 'sem medição: recusa (falha fechada)');
config(['dados_gerenciais.disco.verificar' => false]);
ok($disco->situacao()['suficiente'], 'DADOS_DISCO_VERIFICAR=false: não bloqueia');
config(['dados_gerenciais.disco.verificar' => true]);

$disco->valor = ['livre' => 60 * $GB, 'total' => 1000 * $GB];
$antes = ColetaLote::count();
$r = web('POST', '/dados/coletas/lotes', ['tipo' => 'mercado', 'uf' => 'SC', 'ano' => $ANT], $admin);
ok($r->getStatusCode() === 302 && ColetaLote::count() === $antes && str_contains(flash('error'), 'Não é possível criar o lote') && str_contains(flash('error'), 'abaixo do mínimo'), 'criar lote de mercado com 6% livres: recusado com o motivo');
$r = web('POST', '/dados/coletas/lotes', ['tipo' => 'municipio', 'filtro' => 'todos', 'uf' => 'PR', 'ano' => $ANT, 'modo' => 'rapida', 'forcar' => 1], $admin);
ok(ColetaLote::count() === $antes, 'criar lote de municípios: recusado');
web('POST', '/dados/coletas/clientes', ['ano' => $ANT, 'modo' => 'rapida', 'forcar' => 1], $admin);
ok(ColetaLote::count() === $antes && str_contains(flash('warning'), 'abaixo do mínimo'), '"Todos os clientes": recusado');
$prev = web('GET', '/dados/coletas/lotes/novo?tipo=mercado&uf=SC&ano='.$ANT, [], $admin)->getContent();
ok(str_contains($prev, 'data-dg-previa-disco') && str_contains($prev, 'A criação será recusada'), 'prévia avisa que a criação será recusada');
$tela = web('GET', '/dados/coletas', [], $admin)->getContent();
ok(str_contains($tela, 'data-dg-disco-status="baixo"') && str_contains($tela, 'data-dg-fila-bloqueio'), 'tela Coletas: disco "abaixo do mínimo" e fila sem despachar');

$disco->valor = ['livre' => 500 * $GB, 'total' => 1000 * $GB];
web('POST', '/dados/coletas/lotes', ['tipo' => 'municipio', 'filtro' => 'todos', 'uf' => 'PR', 'ano' => $ANT, 'modo' => 'rapida', 'forcar' => 1], $admin);
$ld = ColetaLote::latest('id')->first();
ok(ColetaLote::count() === $antes + 1 && rodando() === 2, 'com espaço: lote criado, 2 rodando');
web('POST', '/dados/coletas/lotes/'.$ld->id.'/pausar', [], $admin);
$disco->valor = ['livre' => 60 * $GB, 'total' => 1000 * $GB];
web('POST', '/dados/coletas/lotes/'.$ld->id.'/retomar', [], $admin);
ok($ld->fresh()->status === ColetaLote::PAUSADO && str_contains(flash('error'), 'Não é possível retomar o lote'), 'retomar com disco baixo: recusado, lote segue pausado');
$errou = Coleta::where('lote_id', $ld->id)->where('status', Coleta::NA_FILA)->first();
$errou->forceFill(['status' => Coleta::ERRO, 'erro_mensagem' => 'teste'])->save();
web('POST', '/dados/coletas/lotes/'.$ld->id.'/reenviar', [], $admin);
ok($errou->fresh()->status === Coleta::ERRO && str_contains(flash('error'), 'Não é possível reenviar'), '"Reenviar as com erro" com disco baixo: recusado');
$disco->valor = ['livre' => 500 * $GB, 'total' => 1000 * $GB];
web('POST', '/dados/coletas/lotes/'.$ld->id.'/retomar', [], $admin);
ok($ld->fresh()->status === ColetaLote::ATIVO, 'com espaço: retomado');

$disco->valor = ['livre' => 60 * $GB, 'total' => 1000 * $GB];
$rod = Coleta::where('lote_id', $ld->id)->where('status', Coleta::PENDENTE)->orderBy('id')->first();
api('POST', '/api/n8n/dados/concluida', ['coleta_id' => $rod->id, 'execucao_id' => $rod->execucao_id]);
$r = $fila->tick();
ok(rodando() === 1 && $r['iniciadas'] === 0 && str_contains((string) $r['bloqueio'], 'abaixo do mínimo'), 'disco baixo no meio do lote: a vaga não é preenchida, a que roda continua');
$disco->valor = ['livre' => 500 * $GB, 'total' => 1000 * $GB];
$fila->tick();
ok(rodando() === 2, 'espaço de volta: o dados:fila preenche a vaga');

$tela = web('GET', '/dados/coletas', [], $admin)->getContent();
ok(str_contains($tela, 'data-dg-disco-status="ok"') && str_contains($tela, 'data-dg-tabelas-dg') && str_contains($tela, 'dg_contratacoes') && str_contains($tela, 'Total das dg_'), 'tela Coletas: espaço livre e tamanho das tabelas dg_');
$tab = $disco->tabelas();
ok(count($tab['tabelas']) >= 15 && $tab['total'] > 0 && collect($tab['tabelas'])->every(fn ($t) => str_starts_with($t->tabela, 'dg_')), 'tabelas(): só as dg_ ('.count($tab['tabelas']).'), total '.DiscoService::bytes($tab['total']));

secao('Janela de pausa (05:30–08:00, Brasília)');
config(['dados_gerenciais.fila.pausa' => '05:30-08:00']);
$casos = ['05:29' => false, '05:30' => true, '06:00' => true, '07:59' => true, '08:00' => false, '12:00' => false];
$certos = 0;
foreach ($casos as $h => $esperado) {
    brasilia($h);
    $certos += $fila->emPausa() === $esperado ? 1 : 0;
}
ok($certos === count($casos), 'limites: 05:29 fora, 05:30 e 07:59 dentro, 08:00 fora');
brasilia('06:00');
Carbon::setTestNow(now()->setTimezone(Tempo::TZ)->shiftTimezone('UTC'));
ok(! $fila->emPausa(), '06:00 em UTC (03:00 em Brasília): fora — a janela é no horário de Brasília');
config(['dados_gerenciais.fila.pausa' => '22:00-02:00']);
brasilia('23:00');
$fim = $fila->fimDaPausa();
$amanha = $fim && $fim->toDateString() === now()->setTimezone(Tempo::TZ)->addDay()->toDateString();
$dentro = $fila->emPausa();
brasilia('01:59');
$dentro2 = $fila->emPausa();
brasilia('02:00');
ok($dentro && $dentro2 && ! $fila->emPausa() && $fim && $fim->format('H:i') === '02:00' && $amanha, 'janela que passa da meia-noite (22:00–02:00)');
config(['dados_gerenciais.fila.pausa' => '']);
ok($fila->janelaPausa() === null && ! $fila->emPausa(), 'vazio desliga a janela');

config(['dados_gerenciais.fila.pausa' => '05:30-08:00']);
brasilia('06:10');
sinalizar();
$rod = Coleta::where('lote_id', $ld->id)->where('status', Coleta::PENDENTE)->orderBy('id')->first();
api('POST', '/api/n8n/dados/concluida', ['coleta_id' => $rod->id, 'execucao_id' => $rod->execucao_id]);
$r = $fila->tick();
ok(rodando() === 1 && $r['iniciadas'] === 0 && str_contains((string) $r['bloqueio'], 'janela de pausa 05:30–08:00') && str_contains((string) $r['bloqueio'], 'até 08:00'), '06:10: nenhuma parte nova despachada; a que roda continua');
Artisan::call('dados:fila');
ok(str_contains(Artisan::output(), 'sem despachar: janela de pausa'), 'dados:fila mostra o motivo');
$telaLote = web('GET', '/dados/coletas/lotes/'.$ld->id, [], $admin)->getContent();
ok(str_contains($telaLote, 'data-dg-fila-bloqueio') && str_contains($telaLote, 'janela de pausa'), 'tela do lote: aviso da janela de pausa');
brasilia('08:00');
sinalizar();
$fila->tick();
ok(rodando() === 2, '08:00: a fila volta a despachar');
brasilia('12:00');
ok(! str_contains(web('GET', '/dados/coletas/lotes/'.$ld->id, [], $admin)->getContent(), 'data-dg-fila-bloqueio') && str_contains(web('GET', '/dados/coletas', [], $admin)->getContent(), 'Pausa diária 05:30–08:00'), 'fora da janela: sem aviso de bloqueio; a janela aparece na tela Coletas');

secao('Aviso na tela do lote: dados:fila parado');
sinalizar();
$fila->tick();
$telaLote = web('GET', '/dados/coletas/lotes/'.$ld->id, [], $admin)->getContent();
ok(! str_contains($telaLote, 'data-dg-fila-parada'), 'dados:fila acabou de rodar: sem aviso');
viajar(4);
ok(! str_contains(web('GET', '/dados/coletas/lotes/'.$ld->id, [], $admin)->getContent(), 'data-dg-fila-parada'), '4 min sem volta: sem aviso');
viajar(2);
$telaLote = web('GET', '/dados/coletas/lotes/'.$ld->id, [], $admin)->getContent();
ok(str_contains($telaLote, 'data-dg-fila-parada') && str_contains($telaLote, 'não roda há mais de 5 min'), '6 min sem volta: aviso visível');
Artisan::call('dados:fila');
ok(! str_contains(web('GET', '/dados/coletas/lotes/'.$ld->id, [], $admin)->getContent(), 'data-dg-fila-parada'), 'php artisan dados:fila roda: o aviso some');
DB::table('dg_fila_estado')->where('id', 1)->update(['ultima_volta_em' => null]);
$telaLote = web('GET', '/dados/coletas/lotes/'.$ld->id, [], $admin)->getContent();
ok(str_contains($telaLote, 'data-dg-fila-parada') && str_contains($telaLote, 'última volta: nunca'), 'nunca rodou: aviso com "nunca"');
web('POST', '/dados/coletas/lotes/'.$ld->id.'/cancelar', [], $admin);
ok(! str_contains(web('GET', '/dados/coletas/lotes/'.$ld->id, [], $admin)->getContent(), 'data-dg-fila-parada'), 'lote cancelado: sem aviso');
$fila->tick();

secao('Telas e formatos');
$paginas = ['/dados/coletas', '/dados/coletas?lote='.$lote->id, '/dados/coletas/lotes/'.$lote->id, '/dados/coletas/lotes/'.$lm->id, '/dados/coletas/lotes/'.$lm->id.'?status=concluida',
    '/dados/coletas/'.$m1->id, '/dados/coletas/'.$c1->id, '/dados', '/dados?ano='.$ANT.'&escopo=todos', '/dados/municipios?ano='.$ANT, "/dados/municipios/{$M3}?ano={$ANT}", '/dados/execucoes'];
foreach ($paginas as $pg) {
    $st = web('GET', $pg, [], $admin)->getStatusCode();
    ok($st === 200, "GET {$pg} → {$st}");
}
$ficha = web('GET', "/dados/municipios/{$M3}?ano={$ANT}", [], $admin)->getContent();
ok(str_contains($ficha, 'Dados parciais em '.$ANT) && str_contains($ficha, 'total contratado é parcial'), 'ficha: aviso de total contratado parcial');
ok(str_contains($ficha, 'R$ 2.000,00'), 'ficha: valor em R$ 2.000,00');
ok(! str_contains(web('GET', "/dados/municipios/{$M2}?ano={$ANT}", [], $admin)->getContent(), 'Dados parciais'), 'ficha de município com coleta completa: sem aviso');
ok(substr_count(web('GET', '/dados/municipios?ano='.$ANT, [], $admin)->getContent(), 'data-dg-parcial') === 1, 'lista de municípios: selo "parcial" só no M3');
ok(str_contains(web('GET', '/dados?ano='.$ANT.'&escopo=todos', [], $admin)->getContent(), '1 município(s) só com dados de mercado'), 'dashboard: contagem de municípios só com mercado');
$show = web('GET', '/dados/coletas/'.$m1->id, [], $admin)->getContent();
ok(str_contains($show, 'Mercado PR') && str_contains($show, 'jan/'.$ANT) && str_contains($show, 'Unidade de outra UF'), 'coleta de mercado: título, mês e descartes legíveis');
$telaColetas = web('GET', '/dados/coletas', [], $admin)->getContent();
ok(str_contains($telaColetas, 'Coletar em lote') && str_contains($telaColetas, 'Coleta de mercado') && str_contains($telaColetas, 'só clientes'), 'tela Coletas: cards de lote e mercado, atalho só clientes');
ok(preg_match('/\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}/', $telaColetas) === 1, 'datas em dd/mm/aaaa hh:mm');

Carbon::setTestNow();
dg_fim();
