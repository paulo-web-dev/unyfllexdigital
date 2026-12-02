<?php

/*
| Bateria do Gerador de Propostas (008) e dos ajustes da LP com os fatos oficiais.
| NÃO rode direto: php tests/fornecedores/rodar.php --suite=propostas
| Sem rede: o Gotenberg é simulado com Http::fake; os arquivos de PDF ficam em Storage::fake.
*/

require __DIR__.'/_bootstrap.php';

use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\Proposta;
use App\Models\Fornecedores\PropostaVisualizacao;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\ConfigService;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\PropostaPdfService;
use App\Services\Fornecedores\PropostaPrecoService as Preco;
use App\Services\Fornecedores\PropostaService;
use App\Services\Fornecedores\Tempo;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

forn_teste_schema(6);

$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
function req($method, $uri, $data = [], array $server = [])
{
    global $http;
    $r = Illuminate\Http\Request::create($uri, $method, $data, [], [], $server + ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (BateriaPropostas)']);
    $resp = $http->handle($r);
    $http->terminate($r, $resp);

    return $resp;
}
function como(?Usuario $u) { Auth::guard('fornecedores')->logout(); if ($u) Auth::guard('fornecedores')->login($u); }
function erro500($r) { if ($r->getStatusCode() >= 500) echo '      '.substr(preg_replace('/\s+/', ' ', strip_tags($r->getContent())), 0, 900).PHP_EOL; }
function lanca(callable $f, string $trecho = ''): bool
{
    try { $f(); return false; } catch (InvalidArgumentException $e) { return $trecho === '' || str_contains($e->getMessage(), $trecho); }
}
function svc(): PropostaService { return app(PropostaService::class); }
function preco(): Preco { return app(Preco::class); }
/** Dados de formulário com padrões. */
function dados(Lead $lead, array $extra = []): array
{
    return $extra + ['lead_id' => $lead->id, 'participantes' => 3, 'desconto_tipo' => 'percentual', 'desconto' => 0,
        'validade' => preco()->validadePadrao(), 'contato_ac' => 'Mariana Souza', 'observacao' => '', 'participantes_nomes' => ''];
}

$admin = Usuario::create(['nome' => 'Paulo Admin', 'email' => 'paulo@t.local', 'password' => 'senha-forte-1', 'papel' => 'admin', 'ativo' => true]);
$gestor = Usuario::create(['nome' => 'Gil Gestor', 'email' => 'gil@t.local', 'password' => 'senha-forte-1', 'papel' => 'gestor', 'ativo' => true]);
$fred = Usuario::create(['nome' => 'Frederico Alberto Vieiria Weirich', 'email' => 'frederico@t.local', 'password' => 'senha-forte-1', 'papel' => 'vendedor', 'ativo' => true, 'telefone' => '41999990000']);
$vera = Usuario::create(['nome' => 'Vera Vendedora', 'email' => 'vera@t.local', 'password' => 'senha-forte-1', 'papel' => 'vendedor', 'ativo' => true]);

$seq = 0;
function novoLead(Usuario $resp, array $extra = []): Lead
{
    global $seq; $seq++;
    $e = Empresa::create(['cnpj' => str_pad((string) (11222333000100 + $seq), 14, '0', STR_PAD_LEFT), 'razao_social' => "Construtora Exemplo {$seq} Ltda",
        'municipio' => 'Curitiba', 'uf' => 'PR', 'telefone' => '4133330'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT), 'enriquecimento_status' => 'ok']);

    return Lead::create($extra + ['empresa_id' => $e->id, 'etapa' => 'contatado', 'responsavel_id' => $resp->id, 'etapa_alterada_em' => now(),
        'contato_nome' => 'Mariana Souza', 'contato_whatsapp' => '4199876'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT), 'origem' => 'pncp']);
}

// ======================================================================== T1 schema
secao('T1 · 008 e diagnóstico');
ok(Instalacao::propostas() && Instalacao::diagnosticoPropostas()['ok'] === true, 'diagnosticoPropostas() ok depois do 008');
if ($FORN_MODO === 'isolado') {
    try {
        DB::unprepared(file_get_contents($root.'/database/fornecedores/008_propostas.sql'));
        $tipo = DB::selectOne("SELECT COLUMN_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forn_lead_atividades' AND COLUMN_NAME = 'tipo'");
        ok(str_contains((string) ($tipo->t ?? ''), "'proposta'"), '008 rodado duas vezes sem erro (idempotente); atividade aceita o tipo "proposta"');
    } catch (Throwable $e) {
        ok(false, '008 idempotente: '.$e->getMessage());
    }
    Instalacao::limpar();
}

// ======================================================================== T2 tabela de preços
secao('T2 · tabela de preços (1 a 30)');
$r = preco()->regras();
$esperado = [1 => 149000, 2 => 219000, 3 => 279000, 4 => 339000, 5 => 399000, 6 => 478800, 7 => 558600, 10 => 798000, 30 => 399000 + 79800 * 25];
$okTab = true;
foreach ($esperado as $n => $cent) {
    if (Preco::tabelaCentavos($n, $r) !== $cent) { $okTab = false; echo "      {$n}: ".Preco::tabelaCentavos($n, $r)." ≠ {$cent}\n"; }
}
ok($okTab, 'tabela: 1→1.490 · 2→2.190 · 3→2.790 · 4→3.390 · 5→3.990 · 6→4.788 · 30→23.940');
$anterior = PHP_INT_MAX; $mono = true; $sobe = true;
for ($n = 1; $n <= 30; $n++) {
    $t = Preco::tabelaCentavos($n, $r);
    $porPessoa = $t / $n;
    if ($porPessoa > $anterior + 0.0001) { $mono = false; echo "      preço por pessoa sobe em {$n}: {$porPessoa} > {$anterior}\n"; }
    if ($n > 1 && $t <= Preco::tabelaCentavos($n - 1, $r)) { $sobe = false; }
    $anterior = $porPessoa;
}
ok($mono, 'preço por pessoa nunca aumenta de 1 a 30 participantes');
ok($sobe, 'preço do pacote sempre cresce com mais participantes');
ok(lanca(fn () => Preco::tabelaCentavos(0, $r)), '0 participante é recusado');

// ======================================================================== T3 desconto, Pix e parcelas
secao('T3 · desconto, Pix e parcelas');
$c = preco()->calcular(3, 'percentual', 10, 'vendedor');
ok($c['tabela'] === 279000 && $c['desconto'] === 27900 && $c['final'] === 251100 && $c['pix'] === 225990 && $c['parcela'] === 25110 && $c['por_pessoa'] === 83700,
    'exemplo do protótipo: 3 pessoas, 10% → R$ 2.511,00 · Pix R$ 2.259,90 · 10x R$ 251,10 · R$ 837,00 por pessoa');
$cv = preco()->calcular(3, 'valor', '279,00', 'vendedor');
ok($cv['desconto'] === 27900 && (float) $cv['desconto_percentual'] === 10.0, 'desconto em R$ (279,00) vira 10% — os dois formatos ficam gravados');
ok(! preco()->calcular(5, 'percentual', 20, 'vendedor')['excede_limite'] && ! preco()->calcular(5, 'valor', '798,00', 'vendedor')['excede_limite'], 'vendedor: 20% (ou R$ 798 em 3.990) está no limite');
ok(preco()->calcular(5, 'percentual', 20.01, 'vendedor')['excede_limite'] && preco()->calcular(5, 'valor', '798,01', 'vendedor')['excede_limite'], 'vendedor: 20,01% (ou R$ 798,01) passa do limite');
ok(preco()->calcular(2, 'percentual', 21, 'gestor')['excede_limite'] && ! preco()->calcular(2, 'percentual', 20, 'gestor')['excede_limite'], 'gestor: mesmo limite de 20%');
ok(! preco()->calcular(2, 'percentual', 60, 'admin')['excede_limite'] && preco()->calcular(2, 'percentual', 60, 'admin')['limite_percentual'] === null, 'admin: sem limite');
ok(lanca(fn () => preco()->calcular(1, 'percentual', 100, 'admin')) && lanca(fn () => preco()->calcular(1, 'valor', '1490', 'admin')) && lanca(fn () => preco()->calcular(1, 'percentual', -1, 'admin')),
    'desconto de 100%, igual à tabela ou negativo é recusado');
$semDesc = preco()->calcular(1, 'percentual', 0, 'vendedor');
ok($semDesc['final'] === 149000 && $semDesc['pix'] === 134100 && $semDesc['parcela'] === 14900, 'individual sem desconto: Pix R$ 1.341,00 · 10x R$ 149,00');
// Pix acumula com desconto do vendedor (chave de Configurações)
app(ConfigService::class)->salvar(['propostas' => ['pix_acumula_desconto' => false]]);
$na = preco()->calcular(3, 'percentual', 10, 'vendedor');
$sd = preco()->calcular(3, 'percentual', 0, 'vendedor');
ok(! $na['pix_aplicavel'] && $na['pix'] === $na['final'] && $sd['pix_aplicavel'] && $sd['pix'] === 251100, '"Pix acumula" desligado: com desconto do vendedor não há Pix; sem desconto, Pix de 10%');
app(ConfigService::class)->salvar(['propostas' => []]);
ok(preco()->calcular(3, 'percentual', 10, 'vendedor')['pix_aplicavel'], '"Pix acumula" ligado (padrão): Pix de 10% sobre o valor já com desconto');

// ======================================================================== T4 validade
secao('T4 · validade');
Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'America/Sao_Paulo'));
ok(preco()->validadePadrao() === '2026-12-08', 'validade padrão: hoje + 7 dias (08/12/2026)');
ok(lanca(fn () => preco()->conferirValidade('2027-01-20'), '19/01/2027') && preco()->conferirValidade('2027-01-19') === '2027-01-19', 'validade além de 19/01/2027 é recusada; 19/01/2027 é aceita');
ok(lanca(fn () => preco()->conferirValidade('2026-11-30'), 'passada'), 'validade no passado é recusada');
Carbon::setTestNow(Carbon::parse('2027-01-15 10:00:00', 'America/Sao_Paulo'));
ok(preco()->validadePadrao() === '2027-01-19', 'perto do evento, a validade padrão para na última data de venda');
Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'America/Sao_Paulo'));

// ======================================================================== T5 emissão
secao('T5 · emissão (serviço)');
$l1 = novoLead($fred);
$p1 = svc()->salvar(dados($l1, ['desconto' => 10, 'participantes_nomes' => "Mariana Souza\nCarlos Lima\n"]), $fred, true);
$p1->refresh(); $l1->refresh();
ok(preg_match('/^PROP-FORN-2026-\d{4}$/', $p1->numero) === 1 && strlen($p1->token) === 48 && $p1->status === 'pronta', "emitida {$p1->numero}, token de 48 caracteres, status pronta");
ok((float) $p1->valor_final === 2511.00 && (float) $p1->valor_pix === 2259.90 && (float) $p1->valor_parcela === 251.10 && (float) $p1->desconto_valor === 279.00 && (float) $p1->desconto_percentual === 10.0, 'valores gravados: tabela, desconto (% e R$), final, Pix e parcela');
ok($p1->nomes() === ['Mariana Souza', 'Carlos Lima'] && $p1->consultor_id === $fred->id && $p1->contato_ac === 'Mariana Souza', 'nomes dos participantes, A/C e consultor (o próprio vendedor)');
ok($l1->etapa === 'proposta' && (float) $l1->valor_potencial === 2511.00, 'lead: contatado → proposta; valor potencial = valor final');
$atv = LeadAtividade::where('lead_id', $l1->id)->where('tipo', 'proposta')->latest('id')->first();
ok($atv && str_contains($atv->descricao, $p1->numero) && str_contains($atv->descricao, '3 participante(s)') && str_contains($atv->descricao, 'R$ 2.511,00'), 'atividade "proposta" na timeline (número, participantes e valor)');
$s1 = $p1->snapshot;
ok(($s1['consultor']['nome_curto'] ?? null) === 'Frederico Weirich' && ($s1['consultor']['iniciais'] ?? null) === 'FW' && ($s1['imersao']['evento']['endereco'] ?? null) === config('imersao_sejafornecedor.evento.endereco')
    && ($s1['valores']['final'] ?? null) === 251100 && ! isset($s1['imersao']['comercial']), 'snapshot completo: consultor, evento, valores (sem as regras internas de comissão)');
ok(lanca(fn () => svc()->salvar(dados($l1), $vera, true), 'seus leads'), 'vendedor não gera proposta para lead de outro vendedor');
$lOpt = novoLead($fred, ['etapa' => 'opt_out']);
$lPerd = novoLead($fred, ['etapa' => 'perdido', 'motivo_perda' => 'Sem interesse']);
ok(lanca(fn () => svc()->salvar(dados($lOpt), $fred, true), 'opt-out') && lanca(fn () => svc()->salvar(dados($lPerd), $fred, true), 'reabra'), 'opt-out e perdido não recebem proposta');
$l2 = novoLead($fred, ['etapa' => 'novo']);
$p2 = svc()->salvar(dados($l2, ['desconto' => 25]), $fred, true);
ok($p2->status === 'aguardando_aprovacao' && $p2->aprovacao_status === 'pendente' && $p2->numero, 'desconto de 25% (vendedor) → aguardando_aprovacao, já numerada');
$pr = svc()->salvar(dados($l2, ['participantes' => 2]), $fred, false);
ok($pr->status === 'rascunho' && $pr->numero === null && $pr->token === null, 'rascunho: sem número e sem token');
$gerada = svc()->salvar(dados($l2, ['participantes' => 2, 'consultor_id' => $vera->id]), $gestor, true, $pr);
ok($gerada->id === $pr->id && $gerada->numero && $gerada->consultor_id === $vera->id, 'gestor gera a partir do rascunho e escolhe o consultor');
$pv = svc()->salvar(dados($l1, ['consultor_id' => $vera->id]), $fred, false);
ok($pv->consultor_id === $fred->id, 'vendedor não troca o consultor (assina as próprias propostas)');
ok(lanca(fn () => svc()->salvar(dados($l1, ['participantes' => 2, 'participantes_nomes' => "A\nB\nC"]), $fred, true), 'mais nomes'), 'mais nomes do que participantes é recusado');

// ======================================================================== T6 numeração
secao('T6 · numeração');
$nums = [];
for ($i = 0; $i < 20; $i++) { $nums[] = DB::transaction(fn () => svc()->proximoNumero()); }
$ints = array_map(fn ($n) => (int) substr($n, -4), $nums);
ok(count(array_unique($nums)) === 20 && $ints === range($ints[0], $ints[0] + 19), '20 emissões seguidas: números consecutivos e sem repetição');
if ($FORN_MODO === 'isolado') {
    $procs = []; $saidas = [];
    $env = getenv();
    foreach (range(1, 4) as $k) {
        $procs[$k] = proc_open([PHP_BINARY, __DIR__.'/propostas/_numerar.php', '15'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$k], $root, $env);
    }
    foreach ($procs as $k => $pr0) {
        $saidas[$k] = stream_get_contents($pipes[$k][1]); $err = stream_get_contents($pipes[$k][2]);
        fclose($pipes[$k][1]); fclose($pipes[$k][2]);
        $rc = proc_close($pr0);
        if ($rc !== 0) { echo "      processo {$k} saiu com {$rc}: ".substr(trim($err.$saidas[$k]), 0, 400)."\n"; }
    }
    $todos = array_values(array_filter(array_map('trim', explode("\n", implode("\n", $saidas)))));
    $ok = count($todos) === 60 && count(array_unique($todos)) === 60;
    $seqs = array_map(fn ($n) => (int) substr($n, -4), $todos); sort($seqs);
    ok($ok && $seqs === range($seqs[0], $seqs[0] + 59), '4 processos × 15 emissões simultâneas: 60 números distintos e sem buraco ('.count($todos).' recebidos)');
} else {
    echo "  (concorrência entre processos: só no servidor isolado)\n";
}

// ======================================================================== T7 snapshot imutável
secao('T7 · snapshot congelado');
$htmlAntes = app(PropostaPdfService::class)->html($p1, 'pdf');
$endAntigo = config('imersao_sejafornecedor.evento.endereco');
config(['imersao_sejafornecedor.evento.endereco' => 'Rua Nova, 1 · Curitiba/PR', 'imersao_sejafornecedor.professores.rafael.nome' => 'Professor Trocado']);
app(ConfigService::class)->salvar(['propostas' => ['tabela' => [1 => 999, 2 => 1999, 5 => 2999], 'pessoa_extra' => 500]]);
$p1->refresh();
$htmlDepois = app(PropostaPdfService::class)->html($p1, 'pdf');
ok($htmlAntes === $htmlDepois && str_contains($htmlDepois, e($endAntigo)) && str_contains($htmlDepois, 'R$ 2.511,00') && ! str_contains($htmlDepois, 'Professor Trocado'),
    'mudar endereço, professor e tabela depois da emissão não altera a proposta antiga (HTML idêntico)');
$l3 = novoLead($fred);
$p3 = svc()->salvar(dados($l3, ['participantes' => 1]), $fred, true);
$h3 = app(PropostaPdfService::class)->html($p3, 'pdf');
ok(str_contains($h3, 'Rua Nova, 1') && str_contains($h3, 'R$ 999,00') && str_contains($h3, 'Professor Trocado'), 'uma proposta nova usa o config novo');
config(['imersao_sejafornecedor.evento.endereco' => $endAntigo, 'imersao_sejafornecedor.professores.rafael.nome' => 'Rafael Costa']);
app(ConfigService::class)->salvar(['propostas' => []]);

// ======================================================================== T8 documento
secao('T8 · documento (7 páginas, dados do snapshot)');
$h = app(PropostaPdfService::class)->html($p1, 'pdf');
ok(substr_count($h, '<section class="page') === 7, '7 páginas A4');
foreach ([$p1->numero, 'Construtora Exemplo 1 Ltda', 'A/C Mariana Souza · Curitiba/PR', '3 pessoas', '08/12/2026', 'Consultor: Frederico Weirich', 'Olá, Mariana.',
    'Uma proposta para a Construtora Exemplo 1', 'A proposta da <em>Construtora Exemplo 1.</em>', 'Condição especial (10%)', '− R$ 279,00', 'R$ 837,00', 'R$ 2.259,90',
    '10x de R$ 251,10', '+600', 'municípios atendidos pela Unyflex', 'Materiais práticos e checklists', 'Gravação das aulas', '(41) 99999-0000', 'frederico@t.local',
    'Mariana Souza · Carlos Lima', 'Proposta válida até 08/12/2026.', 'Reembolso integral até 7 dias antes do evento'] as $t) {
    if (! str_contains($h, $t)) { ok(false, "documento contém \"{$t}\""); }
}
ok(true, 'documento traz número, empresa, A/C, participantes, validade, consultor, valores, Pix, parcelas, prova e regras');
ok(! str_contains($h, 'fonts.googleapis') && str_contains($h, "url('sora.woff2')") && str_contains($h, 'src="capa.jpg"') === false && str_contains($h, "url('capa.jpg')") && ! str_contains($h, '.webp'),
    'modo pdf: fontes e imagens locais (JPEG), sem Google Fonts e sem WebP');
$esp = substr_count($h, '<div class="mentor">');
ok($esp === 6 && str_contains($h, '<small>Professora</small><b>Gabriela Lira</b>') && substr_count($h, 'Gabriela Lira') === 2, 'especialistas: 3 professores + 3 mentores (Gabriela como professora nas duas páginas)');
ok(! str_contains(app(PropostaPdfService::class)->html($p3, 'pdf'), 'Condição especial ('), 'sem desconto: sem a linha de condição especial');
$soma = 0; $faltam = [];
foreach (PropostaPdfService::assets() as $nome => $arq) { $soma += filesize($arq); }
preg_match_all("/(?:src=\"|url\(')([a-z0-9\-]+\.(?:jpg|woff2))/", $h, $m);
foreach (array_unique($m[1]) as $a) { if (! isset(PropostaPdfService::assets()[$a])) { $faltam[] = $a; } }
ok(! $faltam && $soma < 1.2 * 1024 * 1024, 'todos os assets do documento existem; JPEG + fontes somam '.round($soma / 1024).' KB (orçamento do PDF < 3 MB)'.($faltam ? ' — faltam '.implode(', ', $faltam) : ''));

// ======================================================================== T9 aprovação
secao('T9 · aprovação de desconto');
ok(lanca(fn () => svc()->aprovar($p2, $gestor), 'administrador'), 'gestor não aprova desconto');
ok(lanca(fn () => svc()->recusarAprovacao($p2, $admin, '  '), 'Explique'), 'recusa sem observação é recusada');
svc()->recusarAprovacao($p2, $admin, 'Máximo 20% para 1 pessoa');
$p2->refresh();
ok($p2->status === 'rascunho' && $p2->aprovacao_status === 'recusada' && $p2->aprovacao_obs === 'Máximo 20% para 1 pessoa' && $p2->numero, 'admin recusa: volta para rascunho com a observação (número mantido)');
$num2 = $p2->numero;
$p2 = svc()->salvar(dados($l2, ['desconto' => 30]), $fred, true, $p2);
ok($p2->status === 'aguardando_aprovacao' && $p2->numero === $num2, 'vendedor reenvia: aguardando de novo, mesmo número');
svc()->aprovar($p2, $admin, 'Fechamento hoje');
$p2->refresh();
ok($p2->status === 'pronta' && $p2->aprovacao_status === 'aprovada' && $p2->aprovado_por === $admin->id && $p2->aprovado_em, 'admin aprova: pronta, com quem e quando');
ok(LeadAtividade::where('lead_id', $l2->id)->where('tipo', 'proposta')->where('descricao', 'like', '%aprovado por Paulo Admin%')->exists(), 'aprovação registrada na timeline');

// ======================================================================== T10 envio, visualização e desfecho
secao('T10 · status e efeitos no lead');
svc()->marcarEnviada($p1, $fred, 'link copiado');
$p1->refresh();
ok($p1->status === 'enviada' && $p1->enviada_em, 'Copiar link: pronta → enviada');
ok(lanca(fn () => svc()->salvar(dados($l1), $fred, true, $p1), 'já foi enviada'), 'depois de enviada, a proposta não pode ser editada');
svc()->registrarVisualizacao($p1, '10.0.0.1', 'Mozilla/5.0 Chrome', true);
ok($p1->fresh()->visualizacoes === 0 && PropostaVisualizacao::where('proposta_id', $p1->id)->count() === 0, 'usuário logado no painel: nada é registrado');
svc()->registrarVisualizacao($p1, '31.13.0.1', 'WhatsApp/2.23.20.0 A', false);
svc()->registrarVisualizacao($p1, '31.13.0.2', 'facebookexternalhit/1.1', false);
$p1->refresh();
ok($p1->status === 'enviada' && $p1->visualizacoes === 0 && PropostaVisualizacao::where('proposta_id', $p1->id)->where('robo', true)->count() === 2, 'prévia do WhatsApp/Facebook: registrada como robô, não conta e não muda o status');
svc()->registrarVisualizacao($p1, '177.1.2.3', 'Mozilla/5.0 (iPhone) Safari', false);
svc()->registrarVisualizacao($p1, '177.1.2.3', 'Mozilla/5.0 (iPhone) Safari', false);
$p1->refresh();
ok($p1->status === 'visualizada' && $p1->visualizacoes === 2 && $p1->primeira_visualizacao_em && $p1->ultima_visualizacao_em, 'pessoa abriu 2x: visualizada, 2 visualizações, primeira e última');
svc()->aceitar($p1, $fred);
ok($p1->fresh()->status === 'aceita', 'aceita');
svc()->pagar($p1, $fred, 'pix');
$p1->refresh(); $l1->refresh();
ok($p1->status === 'paga' && (float) $p1->valor_pago === 2259.90 && $p1->forma_pagamento === 'pix', 'paga no Pix: valor pago = valor do Pix');
ok($l1->etapa === 'matriculado' && $l1->inscricoes_vendidas === 3 && (float) $l1->valor_vendido === 2259.90, 'lead matriculado; inscrições vendidas 3 e valor vendido R$ 2.259,90');
$p1b = svc()->salvar(dados($l1, ['participantes' => 1]), $fred, true);
ok($l1->fresh()->etapa === 'matriculado', 'nova proposta para lead matriculado não rebaixa a etapa');
svc()->pagar($p1b, $fred, 'cartao', '1.400,00');
$l1->refresh();
ok($l1->inscricoes_vendidas === 4 && (float) $l1->valor_vendido === 3659.90, 'segunda proposta paga soma (4 inscrições, R$ 3.659,90; valor informado na hora)');
ok(lanca(fn () => svc()->pagar($p1b, $fred), 'não pode') && lanca(fn () => svc()->cancelar($p1b, $fred), 'não pode'), 'paga não volta a ser paga nem é cancelada');
// recusa com e sem perder o lead
$l4 = novoLead($fred); $p4 = svc()->salvar(dados($l4), $fred, true);
ok(lanca(fn () => svc()->recusar($p4, $fred, ' '), 'motivo'), 'recusa exige motivo');
svc()->recusar($p4, $fred, 'Sem orçamento este ano');
ok($p4->fresh()->status === 'recusada' && $p4->fresh()->motivo_recusa === 'Sem orçamento este ano' && $l4->fresh()->etapa === 'proposta', 'recusada sem perder o lead: lead continua em proposta');
$l5 = novoLead($fred); $p5 = svc()->salvar(dados($l5), $fred, true);
svc()->recusar($p5, $fred, 'Escolheu concorrente', true);
ok($l5->fresh()->etapa === 'perdido' && str_contains((string) $l5->fresh()->motivo_perda, 'Escolheu concorrente'), 'recusada com "marcar lead como perdido": lead perdido com o motivo');
// cancelamento
$l6 = novoLead($fred); $p6 = svc()->salvar(dados($l6), $fred, true);
svc()->cancelar($p6, $fred, 'Gerada por engano');
ok($p6->fresh()->status === 'cancelada' && lanca(fn () => svc()->marcarEnviada($p6->fresh(), $fred, 'link'), 'cancelada'), 'cancelada não pode ser enviada');
// expiração
$l7 = novoLead($fred); $p7 = svc()->salvar(dados($l7, ['validade' => '2026-12-03']), $fred, true);
svc()->marcarEnviada($p7, $fred, 'link');
$l8 = novoLead($fred); $p8 = svc()->salvar(dados($l8, ['validade' => '2026-12-03']), $fred, true);
Carbon::setTestNow(Carbon::parse('2026-12-04 08:00:00', 'America/Sao_Paulo'));
ok(svc()->atualizarExpiracao($p7) && $p7->fresh()->status === 'expirada', 'passou a validade sem aceite → expirada (no acesso)');
ok(svc()->expirarVencidas() >= 1 && $p8->fresh()->status === 'expirada', 'expiração em lote (lista/dashboard)');
ok(lanca(fn () => svc()->aceitar($p7->fresh(), $fred), 'expirou'), 'expirada não pode ser aceita');
svc()->pagar($p7->fresh(), $gestor);
ok($p7->fresh()->status === 'paga' && $l7->fresh()->etapa === 'matriculado', 'expirada ainda pode ser marcada como paga (pagamento confirmado depois)');
Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'America/Sao_Paulo'));

// ======================================================================== T11 telas e permissões
secao('T11 · telas e permissões dos 3 papéis');
Http::preventStrayRequests();
$lv = novoLead($vera);
$pv1 = svc()->salvar(dados($lv, ['participantes' => 2]), $vera, true);
como($fred);
$r = req('GET', '/fornecedores/propostas'); erro500($r); $h = $r->getContent();
ok($r->getStatusCode() === 200 && str_contains($h, $p1->numero) && ! str_contains($h, $pv1->numero), 'vendedor: lista só as propostas dos leads dele');
ok(! str_contains($h, 'Comissão estimada') && ! str_contains($h, 'data-comissao'), 'vendedor: comissão não aparece (nem no HTML)');
ok(str_contains(req('GET', '/fornecedores')->getContent(), route('forn.propostas.index')), 'menu "Propostas" no painel');
ok(req('GET', "/fornecedores/propostas/{$pv1->id}")->getStatusCode() === 404 && req('GET', "/fornecedores/propostas/{$pv1->id}/pdf")->getStatusCode() === 404
    && req('POST', "/fornecedores/propostas/{$pv1->id}/aceita")->getStatusCode() === 404, 'vendedor: proposta de outro vendedor → 404 (detalhe, PDF e ações)');
$r = req('GET', "/fornecedores/propostas/{$p1->id}"); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'aberta 2x'), 'vendedor: detalhe da própria proposta, com "aberta 2x"');
$r = req('GET', "/fornecedores/propostas/nova?lead={$l3->id}"); erro500($r);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), e($l3->nome_exibido)) && str_contains($r->getContent(), 'value="Mariana Souza"'), 'Gerar proposta pela ficha: formulário já preenchido com o lead e o A/C');
ok(req('GET', "/fornecedores/propostas/nova?lead={$lv->id}")->getStatusCode() === 404, 'vendedor: formulário com lead de outro vendedor → 404');
$j = json_decode(req('GET', '/fornecedores/propostas/leads?q=Construtora', [], ['HTTP_ACCEPT' => 'application/json'])->getContent(), true);
$idsBusca = array_column($j['itens'] ?? [], 'id');
ok(in_array($l3->id, $idsBusca, true) && ! in_array($lv->id, $idsBusca, true) && ! in_array($lOpt->id, $idsBusca, true), 'busca de lead: vendedor só acha os dele; opt-out fica de fora');
$j = json_decode(req('GET', '/fornecedores/propostas/leads?q='.$lv->empresa->cnpj, [], ['HTTP_ACCEPT' => 'application/json'])->getContent(), true);
ok(($j['itens'] ?? null) === [], 'busca por CNPJ de lead de outro vendedor: nada');
$h = req('GET', "/fornecedores/leads/{$l1->id}")->getContent();
ok(str_contains($h, 'id="propostas"') && str_contains($h, $p1b->numero) && str_contains($h, $p1->numero) && str_contains($h, '4 inscrição(ões) vendida(s)'), 'ficha do lead: bloco Propostas com a mais recente em destaque e o histórico');
ok(str_contains(req('GET', "/fornecedores/leads/{$l3->id}")->getContent(), route('forn.propostas.create', ['lead' => $l3->id])), 'ficha do lead: botão "Gerar proposta"');
// criação pelo formulário
$r = req('POST', '/fornecedores/propostas', ['lead_id' => $l3->id, 'participantes' => 2, 'desconto_tipo' => 'valor', 'desconto' => '219,00', 'validade' => '2026-12-10',
    'contato_ac' => 'João', 'participantes_nomes' => "João\nMaria", 'observacao' => 'Condição para fechamento esta semana', 'acao' => 'gerar']);
$pf = Proposta::where('lead_id', $l3->id)->latest('id')->first();
ok($r->getStatusCode() === 302 && $pf && $r->headers->get('Location') === route('forn.propostas.show', $pf) && $pf->status === 'pronta' && (float) $pf->desconto_percentual === 10.0,
    'POST do formulário: proposta pronta (desconto R$ 219,00 = 10%)');
$r = req('POST', '/fornecedores/propostas', ['lead_id' => $l3->id, 'participantes' => 1, 'desconto_tipo' => 'percentual', 'desconto' => '30', 'validade' => '2026-12-10', 'acao' => 'gerar']);
$pa = Proposta::where('lead_id', $l3->id)->latest('id')->first();
ok($pa->status === 'aguardando_aprovacao' && str_contains((string) session('warning'), 'aguardando a aprovação'), 'POST com 30%: aguardando aprovação, com aviso');
ok(req('GET', "/fornecedores/propostas/{$pa->id}/pdf")->getStatusCode() === 302 && str_contains((string) session('error'), 'depois da aprovação'), 'aguardando aprovação: PDF bloqueado');
ok(req('GET', '/proposta/'.$pa->token)->getStatusCode() === 404, 'aguardando aprovação: link público ainda não abre');
ok(req('POST', "/fornecedores/propostas/{$pa->id}/aprovar")->getStatusCode() === 403 && $pa->fresh()->status === 'aguardando_aprovacao', 'vendedor não aprova (403)');
$r = req('POST', '/fornecedores/propostas', ['lead_id' => $l3->id, 'participantes' => 1, 'desconto_tipo' => 'percentual', 'validade' => '2027-01-20', 'acao' => 'gerar']);
ok(str_contains((string) session('error'), '19/01/2027'), 'POST com validade depois de 19/01/2027: recusado com a mensagem');
ok(req('PUT', '/fornecedores/configuracoes/propostas', ['tabela_1' => '1.000,00'])->getStatusCode() === 403, 'vendedor não altera as regras de preço (403)');

como($gestor);
$h = req('GET', '/fornecedores/propostas')->getContent();
ok(str_contains($h, $p1->numero) && str_contains($h, $pv1->numero) && ! str_contains($h, 'data-comissao') && ! str_contains($h, 'Aguardando aprovação de desconto'),
    'gestor: vê todas, sem comissão e sem a fila de aprovação');
ok(req('GET', "/fornecedores/propostas/nova?lead={$lv->id}")->getStatusCode() === 200 && str_contains(req('GET', "/fornecedores/propostas/nova?lead={$lv->id}")->getContent(), 'name="consultor_id"'), 'gestor: cria para qualquer lead e escolhe o consultor');
ok(req('POST', "/fornecedores/propostas/{$pa->id}/aprovar")->getStatusCode() === 403, 'gestor não aprova desconto (403)');

como($admin);
$r = req('GET', '/fornecedores/propostas'); erro500($r); $h = $r->getContent();
ok(str_contains($h, 'Comissão estimada') && str_contains($h, 'id="aguardando-aprovacao"') && str_contains($h, $pa->numero), 'admin: comissão e fila "aguardando aprovação" com atalho');
$hd = req('GET', '/fornecedores')->getContent();
ok(str_contains($hd, 'id="aguardando-aprovacao"') && str_contains($hd, $pa->numero) && str_contains($hd, 'data-comissao'), 'dashboard do admin: pedido de aprovação e comissão');
como($fred);
ok(! str_contains(req('GET', '/fornecedores')->getContent(), 'data-comissao'), 'dashboard do vendedor: sem comissão');
como($admin);
$r = req('POST', "/fornecedores/propostas/{$pa->id}/recusar-desconto", ['obs' => '']);
ok($pa->fresh()->status === 'aguardando_aprovacao', 'admin: recusar sem observação não muda nada');
req('POST', "/fornecedores/propostas/{$pa->id}/recusar-desconto", ['obs' => 'Até 20% só']);
ok($pa->fresh()->status === 'rascunho' && $pa->fresh()->aprovacao_obs === 'Até 20% só', 'admin recusa pela tela: rascunho com observação');
como($fred);
ok(str_contains(req('GET', "/fornecedores/propostas/{$pa->id}/editar")->getContent(), 'Até 20% só'), 'vendedor vê a observação do admin ao editar');
req('PUT', "/fornecedores/propostas/{$pa->id}", ['participantes' => 1, 'desconto_tipo' => 'percentual', 'desconto' => '20', 'validade' => '2026-12-10', 'acao' => 'gerar']);
ok($pa->fresh()->status === 'pronta', 'vendedor ajusta para 20% e gera: pronta sem nova aprovação');
// configurações (admin)
como($admin);
ok(str_contains(req('GET', '/fornecedores/configuracoes')->getContent(), 'id="config-propostas"'), 'Configurações: seção de propostas para o admin');
$base = ['tabela_1' => '1.490,00', 'tabela_2' => '2.190,00', 'tabela_5' => '3.990,00', 'pessoa_extra' => '798,00', 'pix_percentual' => 10, 'parcelas' => 10,
    'desconto_max_vendedor' => 15, 'desconto_max_gestor' => 25, 'validade_dias' => 7, 'ultima_data_venda' => '2027-01-19', 'meta_total' => 60, 'meta_por_vendedor' => 20,
    'vagas' => 80, 'comissao_percentual' => 5, 'bonus_valor' => '2.000,00', 'bonus_acima_de' => '50.000,00', 'pix_acumula_desconto' => '1'];
req('PUT', '/fornecedores/configuracoes/propostas', ['tabela_5' => '9.990,00'] + $base);
ok(str_contains((string) session('error'), 'preço por pessoa sobe'), 'tabela em que o preço por pessoa sobe é recusada');
req('PUT', '/fornecedores/configuracoes/propostas', $base);
app(ConfigService::class)->limpar();
ok(preco()->regras()['desconto_max_vendedor'] == 15 && preco()->calcular(1, 'percentual', 16, 'vendedor')['excede_limite'] && ! preco()->calcular(1, 'percentual', 24, 'gestor')['excede_limite'],
    'admin muda limites em Configurações (vendedor 15%, gestor 25%) e o cálculo segue');
app(ConfigService::class)->salvar(['propostas' => []]);

// ======================================================================== T12 link público
secao('T12 · link público');
como(null);
$l9 = novoLead($fred); $p9 = svc()->salvar(dados($l9), $fred, true);
$r = req('GET', '/proposta/'.$p9->token); erro500($r);
$h = $r->getContent();
ok($r->getStatusCode() === 200 && str_contains($h, $p9->numero) && str_contains($h, 'Baixar PDF') && str_contains($h, '<meta name="robots" content="noindex, nofollow">')
    && $r->headers->get('X-Robots-Tag') === 'noindex, nofollow', 'link público: versão web, botão "Baixar PDF", noindex (meta e cabeçalho)');
ok(str_contains($h, 'class="modo-web"') && str_contains($h, '@media screen and (max-width:820px)'), 'versão web responsiva');
$p9->refresh();
ok($p9->status === 'visualizada' && $p9->visualizacoes === 1 && PropostaVisualizacao::where('proposta_id', $p9->id)->where('ip', '127.0.0.1')->exists(), 'primeira abertura: visualizada, com IP e user agent');
req('GET', '/proposta/'.$p9->token, [], ['HTTP_USER_AGENT' => 'WhatsApp/2.24.1 A']);
ok($p9->fresh()->visualizacoes === 1 && PropostaVisualizacao::where('proposta_id', $p9->id)->where('robo', true)->count() === 1, 'prévia do WhatsApp pelo link: robô, não conta');
como($fred);
req('GET', '/proposta/'.$p9->token);
ok($p9->fresh()->visualizacoes === 1 && PropostaVisualizacao::where('proposta_id', $p9->id)->count() === 2, 'usuário logado no painel abrindo o link: não conta nem registra');
como(null);
$r = req('GET', '/proposta/'.str_repeat('a', 48));
ok($r->getStatusCode() === 404 && str_contains($r->getContent(), 'Proposta indisponível') && ! str_contains($r->getContent(), 'R$'), 'token inválido: página neutra 404, sem dados');
ok(req('GET', '/proposta/curto')->getStatusCode() === 404 && req('GET', '/proposta/'.str_repeat('a', 48).'/pdf')->getStatusCode() === 404, 'token mal formado e PDF de token inválido: 404');
ok(req('GET', '/proposta/'.$p6->token)->getStatusCode() === 404, 'proposta cancelada: página neutra 404');
$r = req('GET', '/proposta/'.$p8->token);
ok($r->getStatusCode() === 200 && str_contains($r->getContent(), 'Esta proposta expirou') && ! str_contains($r->getContent(), 'R$') && ! str_contains($r->getContent(), e($l8->nome_exibido)),
    'expirada: aviso sem valores e sem o nome da empresa');
ok(! str_contains($h, (string) $pv1->numero) && ! str_contains($h, e($lv->nome_exibido)), 'link mostra só a proposta daquele token');

// ======================================================================== T13 PDF: drivers navegador e gotenberg
secao('T13 · PDF (navegador e Gotenberg simulado)');
config(['fornecedores.pdf.driver' => 'navegador', 'fornecedores.pdf.gotenberg_url' => '']);
como($fred);
$r = req('GET', "/fornecedores/propostas/{$p9->id}/pdf");
ok($r->getStatusCode() === 302 && $r->headers->get('Location') === route('forn.propostas.imprimir', $p9), 'driver navegador: "Baixar PDF" abre a versão de impressão');
$h = req('GET', "/fornecedores/propostas/{$p9->id}/imprimir")->getContent();
ok(str_contains($h, '@page{size:A4;margin:0}') && str_contains($h, 'window.print()') && substr_count($h, '<section class="page') === 7, 'versão de impressão: @page A4, 7 páginas e o diálogo de impressão');
como(null);
$r = req('GET', '/proposta/'.$p9->token.'/pdf');
ok($r->getStatusCode() === 302 && $r->headers->get('Location') === route('proposta.publica.imprimir', $p9->token), 'link público sem Gotenberg: "Baixar PDF" vai para a impressão');
ok(str_contains(req('GET', '/proposta/'.$p9->token)->getContent(), 'href="'.route('proposta.publica.imprimir', $p9->token).'"'), 'botão da versão web aponta para a impressão (driver navegador)');

Storage::fake('local');
config(['fornecedores.pdf.driver' => 'gotenberg', 'fornecedores.pdf.gotenberg_url' => 'http://gotenberg:3000']);
$pdfFalso = "%PDF-1.7\n".str_repeat('x', 900 * 1024)."\n%%EOF";
$GLOBALS['gotenberg_fora'] = false;
Http::fake(fn ($req) => $GLOBALS['gotenberg_fora'] ? Http::response('erro interno', 503) : Http::response($pdfFalso, 200, ['Content-Type' => 'application/pdf']));
como($fred);
$l10 = novoLead($fred);
req('POST', '/fornecedores/propostas', ['lead_id' => $l10->id, 'participantes' => 5, 'desconto_tipo' => 'percentual', 'desconto' => '0', 'validade' => '2026-12-10', 'acao' => 'gerar']);
$p10 = Proposta::where('lead_id', $l10->id)->first();
ok($p10 && $p10->pdf_caminho && Storage::disk('local')->exists($p10->pdf_caminho) && str_starts_with($p10->pdf_caminho, 'fornecedores/propostas/2026/') && $p10->pdf_bytes === strlen($pdfFalso),
    'driver gotenberg: PDF gerado na hora e guardado fora de public/ ('.$p10?->pdf_caminho.')');
$enviado = null;
Http::assertSent(function ($req) use (&$enviado) {
    if (! str_contains($req->url(), '/forms/chromium/convert/html')) { return false; }
    $enviado = $req;
    return true;
});
$partes = collect($enviado?->data() ?? []);
$arquivos = $partes->where('name', 'files')->pluck('filename')->all();
$campos = $partes->whereNotIn('name', ['files'])->pluck('contents', 'name')->all();
ok(in_array('index.html', $arquivos, true) && in_array('capa.jpg', $arquivos, true) && in_array('sora.woff2', $arquivos, true) && count($arquivos) === count(PropostaPdfService::assets()) + 1,
    'Gotenberg recebe index.html + '.count(PropostaPdfService::assets()).' assets no multipart (sem rede no contêiner)');
ok(($campos['paperWidth'] ?? null) === '8.27' && ($campos['preferCssPageSize'] ?? null) === 'true' && ($campos['printBackground'] ?? null) === 'true' && ($campos['marginTop'] ?? null) === '0', 'A4, fundo impresso, margens 0, @page do CSS');
$html = (string) ($partes->firstWhere('filename', 'index.html')['contents'] ?? '');
ok(str_contains($html, $p10->numero) && str_contains($html, "url('capa.jpg')") && ! str_contains($html, 'http'), 'HTML enviado: modo pdf, assets por nome, nenhuma URL externa');
$r = req('GET', "/fornecedores/propostas/{$p10->id}/pdf");
ok($r->getStatusCode() === 200 && str_contains((string) $r->headers->get('Content-Disposition'), $p10->numero) && str_contains((string) $r->headers->get('Content-Type'), 'application/pdf'), 'painel: "Baixar PDF" devolve o arquivo');
como(null);
$r = req('GET', '/proposta/'.$p10->token.'/pdf');
ok($r->getStatusCode() === 200 && str_contains((string) $r->headers->get('Content-Type'), 'application/pdf'), 'link público: PDF pelo token');
como($fred);
$caminhoAntes = $p10->pdf_caminho;
Storage::disk('local')->put($caminhoAntes, 'velho');
req('PUT', "/fornecedores/propostas/{$p10->id}", ['participantes' => 4, 'desconto_tipo' => 'percentual', 'desconto' => '0', 'validade' => '2026-12-10', 'acao' => 'gerar']);
$p10->refresh();
ok(str_starts_with(Storage::disk('local')->get($p10->pdf_caminho), '%PDF') && $p10->participantes === 4, 'mudou antes do envio: PDF refeito');
svc()->marcarEnviada($p10, $fred, 'link');
$gerado = $p10->fresh()->pdf_gerado_em;
req('GET', "/fornecedores/propostas/{$p10->id}/pdf");
ok($p10->fresh()->pdf_gerado_em->eq($gerado) && lanca(fn () => svc()->salvar(dados($l10), $fred, true, $p10->fresh())), 'depois de enviada: o PDF não muda e a proposta não pode ser editada');
// falha do Gotenberg: avisa e cai na impressão
$GLOBALS['gotenberg_fora'] = true;
$l11 = novoLead($fred);
req('POST', '/fornecedores/propostas', ['lead_id' => $l11->id, 'participantes' => 1, 'desconto_tipo' => 'percentual', 'validade' => '2026-12-10', 'acao' => 'gerar']);
$p11 = Proposta::where('lead_id', $l11->id)->first();
ok($p11->status === 'pronta' && ! $p11->pdf_caminho && str_contains((string) session('error'), 'Versão para imprimir')
    && \App\Models\Fornecedores\Execucao::where('workflow', 'proposta-pdf')->where('referencia_id', $p11->id)->where('status', 'erro')->exists(), 'Gotenberg fora do ar: proposta pronta, aviso, erro em Execuções');
ok(req('GET', "/fornecedores/propostas/{$p11->id}/pdf")->headers->get('Location') === route('forn.propostas.imprimir', $p11), 'Gotenberg fora do ar: "Baixar PDF" cai na impressão');
config(['fornecedores.pdf.driver' => 'navegador', 'fornecedores.pdf.gotenberg_url' => '']);

// ======================================================================== T14 WhatsApp pela proposta
secao('T14 · WhatsApp pela proposta');
$l12 = novoLead($fred, ['contato_whatsapp' => null]);
$p12 = svc()->salvar(dados($l12), $fred, true);
$h = req('GET', "/fornecedores/propostas/{$p12->id}")->getContent();
ok(str_contains($h, 'Registre uma tentativa de ligação antes') && ! str_contains($h, route('forn.propostas.whatsapp', $p12)), 'sem ligação registrada: botão de WhatsApp escondido, com o aviso; "Copiar link" disponível');
$tel = $l12->empresa->telefone;
$r = req('POST', "/fornecedores/propostas/{$p12->id}/whatsapp", ['telefone' => $tel]);
ok($r->getStatusCode() === 302 && str_contains((string) session('error'), 'Registre uma tentativa de ligação antes') && $p12->fresh()->status === 'pronta', 'POST direto sem ligação: recusado');
req('POST', "/fornecedores/leads/{$l12->id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'nao_atendeu', 'telefone' => $tel]);
$r = req('POST', "/fornecedores/propostas/{$p12->id}/whatsapp", ['telefone' => $tel]);
$loc = (string) $r->headers->get('Location');
parse_str((string) parse_url($loc, PHP_URL_QUERY), $qs);
ok(str_starts_with($loc, 'https://wa.me/55'.$tel.'?text=') && str_contains($qs['text'] ?? '', $p12->linkPublico()) && str_contains($qs['text'] ?? '', 'Olá, Mariana'), 'depois de "não atendeu": wa.me com mensagem curta e o link');
$p12->refresh(); $l12->refresh();
ok($p12->status === 'enviada' && LeadAtividade::where('lead_id', $l12->id)->where('tipo', 'whatsapp')->exists() && $l12->ultimo_contato_em, 'WhatsApp: proposta enviada, atividade de WhatsApp e último contato');
$r = req('POST', "/fornecedores/propostas/{$p9->id}/enviada", [], ['HTTP_ACCEPT' => 'application/json']);
ok($r->getStatusCode() === 200 && json_decode($r->getContent(), true)['ok'] === true, 'Copiar link (AJAX) responde ok');
$p13 = svc()->salvar(dados(novoLead($fred)), $fred, true);
req('POST', "/fornecedores/propostas/{$p13->id}/enviada", [], ['HTTP_ACCEPT' => 'application/json']);
ok($p13->fresh()->status === 'enviada', 'Copiar link: pronta → enviada');

// ======================================================================== T15 métricas e comissão
secao('T15 · métricas e comissão');
$l14 = novoLead($vera);
$p14 = svc()->salvar(dados($l14, ['participantes' => 15]), $vera, true);
svc()->pagar($p14, $vera, 'boleto', '51.000,00');
$mAdm = app(\App\Services\Fornecedores\PropostaMetricasService::class)->resumo($admin);
$linhaVera = collect($mAdm['vendedores'])->firstWhere('id', $vera->id);
$linhaFred = collect($mAdm['vendedores'])->firstWhere('id', $fred->id);
ok($linhaVera && $linhaVera['comissao']['base'] == 2550.0 && $linhaVera['comissao']['bonus'] == 2000.0 && $linhaVera['comissao']['total'] == 4550.0, 'comissão: 5% de R$ 51.000 + bônus de R$ 2.000 (passou de R$ 50.000) = R$ 4.550');
$vendidoFred = (float) Proposta::where('consultor_id', $fred->id)->where('status', 'paga')->sum('valor_pago');
ok($linhaFred && abs($linhaFred['vendido_campanha'] - $vendidoFred) < 0.01 && $linhaFred['comissao']['bonus'] == 0.0 && abs($linhaFred['comissao']['total'] - round($vendidoFred * 0.05, 2)) < 0.01, 'comissão sem bônus abaixo de R$ 50.000');
$pagasTotal = (int) Proposta::where('status', 'paga')->sum('participantes');
ok($mAdm['meta']['vendidas'] === $pagasTotal && $mAdm['meta']['vagas_restantes'] === 80 - $pagasTotal && $mAdm['meta']['total'] === 60, "inscrições vendidas ({$pagasTotal}) × meta 60 e vagas restantes");
ok($mAdm['funil']['geradas'] === Proposta::whereNotNull('numero')->count() && $mAdm['funil']['pagas'] === Proposta::where('status', 'paga')->count()
    && $mAdm['funil']['recusadas'] === 2 && $mAdm['funil']['expiradas'] >= 1, 'funil: geradas, pagas, recusadas e expiradas batem com o banco');
ok($mAdm['taxas']['visualizacao'] !== null && $mAdm['valor_vendido'] > 0 && $mAdm['ticket_medio'] > 0, 'taxas, valor vendido e ticket médio calculados');
$mVend = app(\App\Services\Fornecedores\PropostaMetricasService::class)->resumo($fred);
$mGest = app(\App\Services\Fornecedores\PropostaMetricasService::class)->resumo($gestor);
ok(! $mVend['mostra_comissao'] && ! isset($mVend['vendedores'][0]['comissao']) && ! isset($mVend['comissao_total']) && ! $mGest['mostra_comissao'] && ! isset($mGest['vendedores'][0]['comissao']),
    'comissão só existe no resultado do admin (vendedor e gestor: nem o número)');
ok(collect($mVend['vendedores'])->pluck('id')->all() === [$fred->id] && $mVend['funil']['geradas'] === Proposta::whereNotNull('numero')->where('consultor_id', $fred->id)->count(),
    'métricas do vendedor: só as propostas em que ele é o consultor');
$mFiltro = app(\App\Services\Fornecedores\PropostaMetricasService::class)->resumo($admin, null, null, $vera->id);
ok($mFiltro['meta']['vendidas'] === 15 && collect($mFiltro['vendedores'])->pluck('id')->all() === [$vera->id], 'filtro por vendedor: inscrições da Vera (15)');
$mPeriodo = app(\App\Services\Fornecedores\PropostaMetricasService::class)->resumo($admin, '2027-01-01', '2027-01-05');
ok($mPeriodo['funil']['geradas'] === 0, 'filtro de período sem emissões: zero');
como($admin);
$h = req('GET', '/fornecedores/propostas?vendedor='.$vera->id)->getContent();
ok(str_contains($h, 'R$ 4.550,00'), 'tela do admin mostra a comissão estimada');

// ======================================================================== T16 lead: exclusão e mesclagem
secao('T16 · exclusão e mesclagem com propostas');
$r = req('DELETE', "/fornecedores/leads/{$l9->id}", ['confirmacao' => $l9->nome_exibido]);
ok(Lead::find($l9->id) && str_contains((string) session('error'), 'proposta emitida'), 'lead com proposta emitida não pode ser excluído');
$lr = novoLead($fred); svc()->salvar(dados($lr), $fred, false);
req('DELETE', "/fornecedores/leads/{$lr->id}", ['confirmacao' => $lr->nome_exibido]);
ok(! Lead::find($lr->id) && Proposta::where('lead_id', $lr->id)->doesntExist(), 'lead só com rascunho: excluído junto com o rascunho');

// ======================================================================== T17 LP com os fatos oficiais
secao('T17 · LP com os fatos oficiais (config único)');
como(null);
$r = req('GET', '/sejafornecedor'); erro500($r);
$t = preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/is', '', $r->getContent())), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
$deve = [
    'até 60 dias depois do evento, ou antes, se você já tiver uma licitação em vista' => 'consultoria: até 60 dias ou antes',
    'presencial ou online' => 'consultoria presencial ou online',
    '10x de R$ 219 no cartão' => 'card de 2: parcela', 'ou R$ 1.971,00 no Pix' => 'card de 2: Pix',
    '10x de R$ 399 no cartão' => 'card de 5: parcela', 'ou R$ 3.591,00 no Pix' => 'card de 5: Pix',
    'Das 9h às 17h, almoço livre das 12h às 14h' => 'horário com almoço livre',
    'Rua Voluntários da Pátria, 547, Centro, Curitiba/PR' => 'endereço completo',
    'Tem estacionamento?' => 'FAQ estacionamento', 'Uber' => 'acesso por Uber',
    'Materiais práticos e checklists' => 'materiais práticos', 'Gravação das aulas para quem faltar um dia' => 'gravação das aulas',
    '600municípios atendidos pela Unyflex' => '+600 municípios na faixa de prova', 'Sua empresa sai cadastrada no Compras.gov.br' => 'cadastro no Compras.gov.br',
    'você já vende para o governo e quer vender mais' => 'público: quem já vende para o governo', 'MEI' => 'MEI pode participar',
    'E se eu faltar um dia?' => 'FAQ faltar um dia', 'Posso transferir minha vaga?' => 'FAQ transferência', 'Qual a política de cancelamento?' => 'FAQ cancelamento',
    'Vou com mais de 5 pessoas?' => 'FAQ mais de 5', '3, 4 ou mais de 5 participantes: fale com um consultor' => 'card de equipe: fale com um consultor',
    'Em todos os planos: Pix com 10% de desconto ou até 10x sem juros no cartão' => 'Pix e 10x valem para todos os planos',
];
$faltam = array_values(array_filter(array_keys($deve), fn ($k) => ! str_contains($t, $k)));
ok(! $faltam, 'LP com os fatos oficiais'.($faltam ? ' — faltam: '.implode(' | ', array_map(fn ($k) => $deve[$k], $faltam)) : ''));
ok(substr_count($t, 'Consultoria de 1 hora por empresa') >= 2 + 1, '"1 hora por empresa" nos planos de 2 e de 5 (e na nota da consultoria)');
ok(! str_contains($t, 'confirma as condições') && ! str_contains($t, 'ainda não está formalizada') && ! str_contains($t, 'em até 30 dias'), 'saíram: "consultor confirma as condições", "não formalizada" e "30 dias"');
config(['imersao_sejafornecedor.mentores.giovani.nome' => 'Giovani Trocado', 'imersao_sejafornecedor.professores.jose_augusto.cargo_lp' => 'Cargo Trocado']);
app(ConfigService::class)->salvar(['propostas' => ['tabela' => [1 => 1290, 2 => 2190, 5 => 3990]]]);
$h2 = req('GET', '/sejafornecedor')->getContent();
ok(str_contains($h2, 'Giovani Trocado') && str_contains($h2, 'Cargo Trocado') && str_contains($h2, '<b>1.290</b>') && str_contains($h2, 'Individual · R$ 1.290') && str_contains($h2, '10x de R$ 129'),
    'LP lê professores, mentores e preços da fonte única (config da imersão + Configurações › Propostas)');
config(['imersao_sejafornecedor.mentores.giovani.nome' => 'Giovani Piovan', 'imersao_sejafornecedor.professores.jose_augusto.cargo_lp' => 'Procurador da Câmara Municipal de Curitiba']);
app(ConfigService::class)->salvar(['propostas' => []]);
ok(substr_count(req('GET', '/sejafornecedor')->getContent(), '<article class="mentor rv">') === 4, 'LP mantém os 4 cards de mentores (Gabriela incluída)');
$envFora = [];
foreach (['app/Services/Fornecedores', 'app/Http/Controllers/Fornecedores', 'app/Models/Fornecedores', 'resources/views/fornecedores/propostas'] as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS)) as $arq) {
        if (preg_match("/\\benv\\(\\s*'/", file_get_contents($arq->getPathname()))) { $envFora[] = $arq->getFilename(); }
    }
}
ok(! $envFora && ! preg_match("/\\benv\\(\\s*'/", file_get_contents($root.'/config/imersao_sejafornecedor.php')), 'nenhum env() fora de config/ (e nenhum no config da imersão)'.($envFora ? ': '.implode(', ', $envFora) : ''));

// ======================================================================== T18 PDF real (Chromium local)
secao('T18 · PDF real no Chromium local (tamanho e páginas)');
$chrome = getenv('FORN_TESTE_CHROME') ?: (is_file('C:\Program Files\Google\Chrome\Application\chrome.exe') ? 'C:\Program Files\Google\Chrome\Application\chrome.exe' : '');
// Proposta igual ao exemplo do protótipo (Construtora Exemplo Ltda, 3 pessoas, 10%, A/C Mariana Souza, consultor Frederico).
$fredP = Usuario::create(['nome' => 'Frederico Weirich', 'email' => 'frederico@unyflex.com.br', 'password' => 'senha-forte-1', 'papel' => 'vendedor', 'ativo' => true, 'telefone' => '41999990000']);
$lEx = Lead::create(['etapa' => 'contatado', 'responsavel_id' => $fredP->id, 'origem' => 'lp', 'empresa_nome_informada' => 'Construtora Exemplo Ltda',
    'cidade_informada' => 'Curitiba/PR', 'contato_nome' => 'Mariana Souza', 'contato_whatsapp' => '41988880000', 'etapa_alterada_em' => now()]);
$pEx = svc()->salvar(dados($lEx, ['participantes' => 3, 'desconto' => 10, 'validade' => '2026-12-08', 'contato_ac' => 'Mariana Souza']), $fredP, true);
$dirVis = getenv('FORN_PROPOSTA_VISUAL') ?: (sys_get_temp_dir().DIRECTORY_SEPARATOR.'forn_proposta_'.bin2hex(random_bytes(4)));
@mkdir($dirVis, 0777, true);
file_put_contents($dirVis.'/index.html', app(PropostaPdfService::class)->html($pEx, 'pdf'));
foreach (PropostaPdfService::assets() as $nome => $arq) { copy($arq, $dirVis.'/'.$nome); }
$sCom = $pEx->snapshot; $sCom['observacao'] = 'Condição válida para fechamento até sexta-feira, com a turma confirmada.'; $sCom['participantes_nomes'] = ['Mariana Souza', 'Carlos Lima', 'Ana Prado'];
file_put_contents($dirVis.'/index-com-observacao.html', view('fornecedores.propostas.documento', ['s' => $sCom, 'modo' => 'pdf'])->render());
if ($chrome === '') {
    echo "  (Chrome não encontrado: defina FORN_TESTE_CHROME para medir o PDF real)\n";
} else {
    foreach (['index' => 'proposta.pdf', 'index-com-observacao' => 'proposta-com-observacao.pdf'] as $html => $pdf) {
        $saida = $dirVis.DIRECTORY_SEPARATOR.$pdf;
        @unlink($saida);
        $cmd = '"'.$chrome.'" --headless=new --disable-gpu --no-pdf-header-footer --no-first-run --disable-extensions --allow-file-access-from-files'
            .' --run-all-compositor-stages-before-draw --virtual-time-budget=8000 --print-to-pdf="'.$saida.'" "file:///'.str_replace('\\', '/', $dirVis).'/'.$html.'.html"';
        exec($cmd.' 2>&1', $out, $rc);
        $bytes = is_file($saida) ? filesize($saida) : 0;
        $conteudo = $bytes ? file_get_contents($saida) : '';
        $paginas = preg_match_all('/\/Type\s*\/Page[^s]/', $conteudo);
        ok($bytes > 0 && $bytes < 3 * 1024 * 1024 && $paginas === 7, "{$pdf}: {$paginas} páginas A4, ".number_format($bytes / 1048576, 2, ',', '.').' MB (meta < 3 MB)');
    }
    echo "  arquivos em {$dirVis}\n";
}

forn_teste_fim();
