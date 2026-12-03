<?php

/*
| Bateria dos pagamentos das propostas pelo Asaas (009).
| NÃO rode direto: php tests/fornecedores/rodar.php --suite=pagamentos
| Sem rede: o HTTP do Asaas é simulado (Http::fake) por um "Asaas de mentira" com estado
| (clientes, cobranças, parcelamentos, remoções). Nenhuma chave real é usada.
*/

require __DIR__.'/_bootstrap.php';

use App\Models\Enrollment;
use App\Models\Fornecedores\AsaasEvento;
use App\Models\Fornecedores\Empresa;
use App\Models\Fornecedores\Execucao;
use App\Models\Fornecedores\Lead;
use App\Models\Fornecedores\LeadAtividade;
use App\Models\Fornecedores\Pagamento;
use App\Models\Fornecedores\Proposta;
use App\Models\Fornecedores\Usuario;
use App\Services\Fornecedores\Instalacao;
use App\Services\Fornecedores\PagamentoPropostaService as PPS;
use App\Services\Fornecedores\PropostaPrecoService as Preco;
use App\Services\Fornecedores\PropostaService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

forn_teste_schema(7);
Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'America/Sao_Paulo')); // terça-feira

$TOKEN = str_repeat('Zx9y', 16);
config([
    'asaas.api_key' => '$aact_hmlg_000000000000_teste', 'asaas.base_url' => 'https://asaas.teste/api', 'asaas.webhook_token' => $TOKEN,
    'fornecedores.pagamentos.notificar_cliente' => false,
    'fornecedores.pagamentos.limite_ip_minuto' => 1000, 'fornecedores.pagamentos.limite_token_hora' => 1000,
]);

// ------------------------------------------------------------------ requisições
$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
function req($method, $uri, $data = [], array $server = [])
{
    global $http;
    $r = Illuminate\Http\Request::create($uri, $method, $data, [], [], $server + ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (BateriaPagamentos)']);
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
function pps(): PPS { return app(PPS::class); }
function webhook(array $payload, ?string $token = null)
{
    global $http, $TOKEN;
    $r = Illuminate\Http\Request::create('/webhooks/asaas', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        'REMOTE_ADDR' => '127.0.0.1', 'HTTP_ASAAS_ACCESS_TOKEN' => $token ?? $TOKEN], json_encode($payload));
    $resp = $http->handle($r);
    $http->terminate($r, $resp);

    return $resp;
}
$ipSeq = 0;
/** POST na página pública de pagamento (cada chamada de um IP diferente, salvo indicação). */
function pagar(Proposta $p, string $forma, int $parcelas = 1, array $pagador = [], ?string $ip = null, array $extra = [])
{
    global $ipSeq; $ipSeq++;
    como(null);

    return req('POST', '/proposta/'.$p->token.'/pagar', $extra + $pagador + ['forma' => $forma, 'parcelas' => $parcelas] + pagador(), ['REMOTE_ADDR' => $ip ?? '10.1.'.intdiv($ipSeq, 250).'.'.($ipSeq % 250 + 1)]);
}

// ------------------------------------------------------------------ CPF/CNPJ válidos
function cpfValido(int $base): string
{
    $n = str_split(str_pad((string) $base, 9, '0', STR_PAD_LEFT));
    for ($t = 9; $t < 11; $t++) { $s = 0; for ($i = 0; $i < $t; $i++) { $s += $n[$i] * (($t + 1) - $i); } $n[] = ((10 * $s) % 11) % 10; }

    return implode('', $n);
}
function cnpjValido(int $base): string
{
    $n = array_map('intval', str_split(str_pad((string) $base, 8, '0', STR_PAD_LEFT).'0001'));
    foreach ([[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $pesos) {
        $s = 0; foreach ($pesos as $i => $p) { $s += $n[$i] * $p; } $r = $s % 11; $n[] = $r < 2 ? 0 : 11 - $r;
    }

    return implode('', $n);
}
function pagador(array $extra = []): array
{
    return $extra + ['nome' => 'Construtora Pagadora Ltda', 'cpf_cnpj' => cnpjValido(11222333), 'email' => 'financeiro@pagadora.test', 'telefone' => '(41) 99876-5432'];
}

// ------------------------------------------------------------------ Asaas de mentira
$GLOBALS['asaas'] = ['clientes' => [], 'cobrancas' => [], 'seq' => 0, 'falhar' => null, 'chamadas' => []];
Http::fake(function ($req) {
    $A = &$GLOBALS['asaas'];
    $m = $req->method();
    $path = preg_replace('#^/api#', '', (string) parse_url($req->url(), PHP_URL_PATH));
    parse_str((string) parse_url($req->url(), PHP_URL_QUERY), $q);
    $dados = $m === 'GET' ? $q : (array) $req->data();
    $A['chamadas'][] = ['m' => $m, 'p' => $path, 'd' => $dados, 'h' => $req->header('access_token')[0] ?? null];
    if ($A['falhar'] && preg_match($A['falhar'], "{$m} {$path}")) {
        return Http::response(['errors' => [['code' => 'simulado', 'description' => 'Falha simulada do Asaas']]], 400);
    }
    $novo = function ($pre) use (&$A) { return $pre.'_'.(++$A['seq']); };
    if ($m === 'GET' && $path === '/v3/customers') {
        $d = array_values(array_filter($A['clientes'], fn ($c) => $c['cpfCnpj'] === ($q['cpfCnpj'] ?? null)));

        return Http::response(['object' => 'list', 'data' => $d, 'totalCount' => count($d)]);
    }
    if ($m === 'GET' && preg_match('#^/v3/customers/(\w+)$#', $path, $mm)) {
        return isset($A['clientes'][$mm[1]]) ? Http::response($A['clientes'][$mm[1]]) : Http::response(['errors' => [['code' => 'not_found', 'description' => 'Cliente não encontrado']]], 404);
    }
    if ($m === 'POST' && $path === '/v3/customers') {
        $c = $dados + ['id' => $novo('cus'), 'deleted' => false];
        $A['clientes'][$c['id']] = $c;

        return Http::response($c);
    }
    if ($m === 'POST' && $path === '/v3/payments') {
        if (isset($dados['installmentValue'])) {
            return Http::response(['errors' => [['code' => 'invalid', 'description' => 'Informe só totalValue ou só installmentValue']]], 400);
        }
        $base = ['billingType' => $dados['billingType'], 'externalReference' => $dados['externalReference'], 'customer' => $dados['customer'],
            'dueDate' => $dados['dueDate'], 'status' => 'PENDING', 'deleted' => false];
        if (! empty($dados['installmentCount'])) {
            $ins = $novo('ins'); $n = (int) $dados['installmentCount']; $tot = (int) round($dados['totalValue'] * 100); $pc = intdiv($tot, $n); $primeira = null;
            for ($i = 1; $i <= $n; $i++) {
                $pid = $novo('pay');
                $A['cobrancas'][$pid] = $base + ['id' => $pid, 'installment' => $ins, 'installmentNumber' => $i, 'value' => ($i < $n ? $pc : $tot - $pc * ($n - 1)) / 100,
                    'invoiceUrl' => "https://sandbox.asaas.test/i/{$pid}"];
                $primeira ??= $pid;
            }

            return Http::response($A['cobrancas'][$primeira]);
        }
        $pid = $novo('pay');
        $A['cobrancas'][$pid] = $base + ['id' => $pid, 'value' => $dados['value'], 'invoiceUrl' => "https://sandbox.asaas.test/i/{$pid}"];

        return Http::response($A['cobrancas'][$pid]);
    }
    if ($m === 'GET' && preg_match('#^/v3/payments/(\w+)$#', $path, $mm)) {
        return isset($A['cobrancas'][$mm[1]]) ? Http::response($A['cobrancas'][$mm[1]]) : Http::response(['errors' => [['description' => 'não encontrada']]], 404);
    }
    if ($m === 'GET' && preg_match('#^/v3/installments/(\w+)/payments$#', $path, $mm)) {
        return Http::response(['data' => array_values(array_filter($A['cobrancas'], fn ($c) => ($c['installment'] ?? null) === $mm[1]))]);
    }
    if ($m === 'DELETE' && preg_match('#^/v3/payments/(\w+)$#', $path, $mm)) {
        $A['cobrancas'][$mm[1]]['deleted'] = true;

        return Http::response(['deleted' => true, 'id' => $mm[1]]);
    }
    if ($m === 'DELETE' && preg_match('#^/v3/installments/(\w+)$#', $path, $mm)) {
        foreach ($A['cobrancas'] as $k => $c) {
            if (($c['installment'] ?? null) === $mm[1]) { $A['cobrancas'][$k]['deleted'] = true; }
        }

        return Http::response(['deleted' => true, 'id' => $mm[1]]);
    }

    return Http::response(['errors' => [['description' => "rota não simulada {$m} {$path}"]]], 500);
});
function chamadas(string $m, string $padrao): array
{
    return array_values(array_filter($GLOBALS['asaas']['chamadas'], fn ($c) => $c['m'] === $m && preg_match($padrao, $c['p'])));
}
function ultima(string $m, string $padrao): ?array { $c = chamadas($m, $padrao); return $c ? end($c) : null; }
function cobrancaAsaas(Pagamento $pg, int $parcela = 1): array
{
    foreach ($GLOBALS['asaas']['cobrancas'] as $c) {
        if ($pg->asaas_installment_id ? (($c['installment'] ?? null) === $pg->asaas_installment_id && $c['installmentNumber'] === $parcela) : $c['id'] === $pg->asaas_payment_id) {
            return $c;
        }
    }

    return [];
}
$evt = 0;
function evento(string $tipo, array $cobranca, array $extra = [], ?string $id = null): array
{
    global $evt; $evt++;
    $status = ['PAYMENT_CONFIRMED' => 'CONFIRMED', 'PAYMENT_RECEIVED' => 'RECEIVED', 'PAYMENT_OVERDUE' => 'OVERDUE', 'PAYMENT_REFUNDED' => 'REFUNDED',
        'PAYMENT_CHARGEBACK_REQUESTED' => 'CHARGEBACK_REQUESTED', 'PAYMENT_DELETED' => $cobranca['status'] ?? 'PENDING'][$tipo] ?? ($cobranca['status'] ?? 'PENDING');

    return ['id' => $id ?? 'evt_teste_'.$evt, 'event' => $tipo, 'dateCreated' => '2026-12-01 12:00:00', 'payment' => $extra + ['status' => $status] + $cobranca];
}

// ------------------------------------------------------------------ dados
$admin = Usuario::create(['nome' => 'Paulo Admin', 'email' => 'paulo@t.local', 'password' => 'senha-forte-1', 'papel' => 'admin', 'ativo' => true]);
$gestor = Usuario::create(['nome' => 'Gil Gestor', 'email' => 'gil@t.local', 'password' => 'senha-forte-1', 'papel' => 'gestor', 'ativo' => true]);
$fred = Usuario::create(['nome' => 'Frederico Weirich', 'email' => 'frederico@t.local', 'password' => 'senha-forte-1', 'papel' => 'vendedor', 'ativo' => true, 'telefone' => '41999990000']);
$vera = Usuario::create(['nome' => 'Vera Vendedora', 'email' => 'vera@t.local', 'password' => 'senha-forte-1', 'papel' => 'vendedor', 'ativo' => true]);
$seq = 0;
function novoLead(Usuario $resp, array $extra = []): Lead
{
    global $seq; $seq++;
    $e = Empresa::create(['cnpj' => cnpjValido(30000000 + $seq), 'razao_social' => "Construtora Exemplo {$seq} Ltda", 'municipio' => 'Curitiba', 'uf' => 'PR',
        'telefone' => '4133330'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT), 'email' => "contato{$seq}@exemplo.test", 'enriquecimento_status' => 'ok']);

    return Lead::create($extra + ['empresa_id' => $e->id, 'etapa' => 'contatado', 'responsavel_id' => $resp->id, 'etapa_alterada_em' => now(),
        'contato_nome' => 'Mariana Souza', 'contato_email' => "mariana{$seq}@exemplo.test", 'contato_whatsapp' => '4199876'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT), 'origem' => 'pncp']);
}
function novaProposta(Usuario $u, array $extra = [], ?Lead $lead = null): Proposta
{
    $lead ??= novoLead($u);

    return svc()->salvar($extra + ['lead_id' => $lead->id, 'participantes' => 3, 'desconto_tipo' => 'percentual', 'desconto' => 10,
        'validade' => '2026-12-08', 'contato_ac' => 'Mariana Souza'], $u, true)->fresh();
}

// ======================================================================== P1 schema
secao('P1 · 009 e diagnóstico');
$diag = Instalacao::diagnosticoPagamentos();
ok(Instalacao::pagamentos() && $diag['ok'] === true && $diag['tabelas_faltando'] === [] && $diag['colunas_faltando'] === [], 'diagnosticoPagamentos() ok depois do 009');
ok($diag['asaas_ambiente'] === 'sandbox' && $diag['webhook_token_configurado'] === true && ! str_contains(json_encode($diag), 'aact_hmlg_000'), 'diagnóstico mostra o ambiente (sandbox) sem expor a chave');
if ($FORN_MODO === 'isolado') {
    try {
        DB::unprepared(file_get_contents($root.'/database/fornecedores/009_pagamentos.sql'));
        $tipo = DB::selectOne("SELECT COLUMN_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forn_execucoes' AND COLUMN_NAME = 'tipo'");
        ok(str_contains((string) ($tipo->t ?? ''), "'pagamento'") && str_contains((string) $tipo->t, "'lp'"), '009 rodado duas vezes sem erro (idempotente); forn_execucoes aceita "pagamento" e mantém os tipos antigos');
    } catch (Throwable $e) {
        ok(false, '009 idempotente: '.$e->getMessage());
    }
    Instalacao::limpar();
}

// ======================================================================== P2 valores e vencimento
secao('P2 · valores do snapshot e vencimento');
$p1 = novaProposta($fred);
$o = pps()->opcoes($p1);
ok($o['final'] === 251100 && $o['pix'] === 225990 && $o['pix_aplicavel'] && $o['parcelas_max'] === 10, 'opções do snapshot: final R$ 2.511,00, Pix R$ 2.259,90 (10%), até 10x');
ok($o['parcelas'][1] === ['parcela' => 251100, 'ultima' => 251100] && $o['parcelas'][3]['parcela'] === 83700 && $o['parcelas'][10]['parcela'] === 25110
    && $o['parcelas'][7] === ['parcela' => 35871, 'ultima' => 35874], 'parcelas como o Asaas divide (diferença na última): 3x 837,00 · 10x 251,10 · 7x 358,71 + última 358,74');
ok($o['boleto_vencimento'] === '2026-12-04', 'boleto: terça 01/12 + 3 dias úteis = sexta 04/12');
$fer = (array) config('fornecedores.pagamentos.feriados');
ok(PPS::somarDiasUteis(Carbon::parse('2026-12-23'), 3, $fer)->toDateString() === '2026-12-29', 'dias úteis: quarta 23/12 + 3 = 24/12, (pula Natal e fim de semana) 28/12, 29/12');
ok(PPS::somarDiasUteis(Carbon::parse('2026-11-13'), 1, $fer)->toDateString() === '2026-11-16' && PPS::somarDiasUteis(Carbon::parse('2026-11-19'), 1, $fer)->toDateString() === '2026-11-23',
    'feriados fixos: sexta 13/11 + 1 = segunda 16/11; 19/11 + 1 pula 20/11 (Consciência Negra) → 23/11');
ok(PPS::somarDiasUteis(Carbon::parse('2026-12-31'), 1, $fer)->toDateString() === '2027-01-04', '31/12 + 1 pula 01/01 e o fim de semana → 04/01/2027');
Carbon::setTestNow(Carbon::parse('2027-01-15 10:00:00', 'America/Sao_Paulo'));
ok(pps()->vencimento('boleto')->toDateString() === '2027-01-19' && pps()->vencimento('pix')->toDateString() === '2027-01-16', 'perto do evento: boleto para em 19/01/2027 (última data de venda); Pix vence amanhã');
Carbon::setTestNow(Carbon::parse('2027-01-20 10:00:00', 'America/Sao_Paulo'));
ok(lanca(fn () => pps()->vencimento('pix'), 'período de inscrições terminou'), 'depois de 19/01/2027: nenhuma cobrança é criada');
Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'America/Sao_Paulo'));
$falsa = $p1->replicate(); $s = $falsa->snapshot; $s['valores']['final'] = 300000; $s['valores']['pix'] = 270000; $falsa->snapshot = $s;
ok(lanca(fn () => pps()->opcoes($falsa), 'não conferem'), 'snapshot divergente das colunas da proposta: erro, nada é cobrado');
$zero = $p1->replicate(); $s = $zero->snapshot; $s['valores']['final'] = 0; $s['valores']['pix'] = 0; $zero->snapshot = $s;
ok(lanca(fn () => pps()->opcoes($zero), 'sem valor'), 'valor zero: erro');
ok(PPS::cpfValido(cpfValido(123456789)) && ! PPS::cpfValido('11111111111') && ! PPS::cpfValido('12345678900') && PPS::cnpjValido(cnpjValido(11222333)) && ! PPS::cnpjValido('11222333000100'),
    'validação de CPF e CNPJ (dígitos verificadores; repetidos recusados)');

// ======================================================================== P3 página pública
secao('P3 · página /proposta/{token}/pagar');
como(null);
$r = req('GET', '/proposta/'.$p1->token.'/pagar');
$h = $r->getContent();
erro500($r);
ok($r->getStatusCode() === 200 && str_contains((string) $r->headers->get('X-Robots-Tag'), 'noindex') && str_contains($h, '<meta name="robots" content="noindex, nofollow">'), 'página pública 200 com noindex (header e meta)');
ok(str_contains($h, 'R$ 2.259,90') && str_contains($h, '10x de R$ 251,10') && str_contains($h, '3x de R$ 837,00') && str_contains($h, 'Vence em 04/12/2026') && str_contains($h, '3 participantes'),
    'mostra Pix com 10%, cartão de 1x a 10x, boleto com vencimento e os participantes');
$emp = $p1->lead->empresa;
ok(str_contains($h, 'value="'.e($emp->razao_social).'"') && str_contains($h, 'value="'.$emp->cnpj.'"') && str_contains($h, 'mariana'), 'pagador pré-preenchido com a razão social e o CNPJ da empresa do lead (pode trocar)');
ok(! preg_match('/name="(numero|cartao|card|ccv|cvv|validade_cartao)/i', $h), 'a página não tem campo de cartão (o cartão é digitado só na fatura do Asaas)');
$web = req('GET', '/proposta/'.$p1->token)->getContent();
ok(str_contains($web, 'href="'.route('proposta.publica.pagar', $p1->token).'"') && str_contains($web, 'Pagar agora'), 'link público da proposta ganha o "Pagar agora"');
ok(req('GET', '/proposta/'.str_repeat('a', 48).'/pagar')->getStatusCode() === 404 && req('GET', '/proposta/curto/pagar')->getStatusCode() === 404, 'token inválido: página neutra 404');
$pAguard = novaProposta($fred, ['desconto' => 30]);
ok($pAguard->status === 'aguardando_aprovacao' && req('GET', '/proposta/'.$pAguard->token.'/pagar')->getStatusCode() === 404, 'aguardando aprovação: 404 (nada vaza)');
$pCanc = novaProposta($fred);
svc()->cancelar($pCanc, $fred);
ok(req('GET', '/proposta/'.$pCanc->token.'/pagar')->getStatusCode() === 404, 'cancelada: 404');

// ======================================================================== P4 criar cobranças
secao('P4 · cobranças por forma (valores calculados no servidor)');
$antesClientes = count(chamadas('POST', '#^/v3/customers$#'));
$r = pagar($p1, 'pix', 1, [], null, ['valor' => '1,00', 'value' => 1, 'valor_centavos' => 100]);
erro500($r);
$pgPix = Pagamento::where('proposta_id', $p1->id)->where('forma', 'pix')->first();
$cPix = ultima('POST', '#^/v3/payments$#');
ok($r->getStatusCode() === 302 && $pgPix && $r->headers->get('Location') === $pgPix->invoice_url && str_starts_with($pgPix->invoice_url, 'https://sandbox.asaas.test/i/'), 'Pix: redireciona para a invoiceUrl do Asaas');
ok($cPix['d']['billingType'] === 'PIX' && (float) $cPix['d']['value'] === 2259.90 && $pgPix->valor_centavos === 225990 && ! isset($cPix['d']['discount']),
    'Pix: R$ 2.259,90 (snapshot com 10%), sem "discount" do Asaas; valor do navegador ignorado');
ok($cPix['d']['dueDate'] === '2026-12-02' && $pgPix->external_reference === $p1->numero.'-P'.$pgPix->id && preg_match('/^PROP-FORN-2026-\d{4}-P\d+$/', $cPix['d']['externalReference']) === 1
    && $cPix['d']['externalReference'] === $pgPix->external_reference, "externalReference {$pgPix->external_reference} (só letras, números e hífen); Pix vence amanhã");
$cli = ultima('POST', '#^/v3/customers$#');
ok(count(chamadas('POST', '#^/v3/customers$#')) === $antesClientes + 1 && $cli['d']['notificationDisabled'] === true && $cli['d']['cpfCnpj'] === pagador()['cpf_cnpj']
    && $cli['d']['mobilePhone'] === '41998765432' && $cli['d']['externalReference'] === 'FORN-LEAD-'.$p1->lead_id, 'cliente criado (não existia) com notificationDisabled=true, CNPJ e telefone só com dígitos');
ok(ultima('GET', '#^/v3/customers$#')['d']['cpfCnpj'] === pagador()['cpf_cnpj'], 'antes de criar, procura o cliente por cpfCnpj (o Asaas permite duplicados)');
$lead1 = $p1->lead()->with('empresa')->first();
ok($lead1->asaas_customer_id === $pgPix->asaas_customer_id && $lead1->empresa->asaas_customer_id === null, 'customer_id guardado no lead (a empresa só guarda quando o documento é o CNPJ dela)');
ok($pgPix->pagador_cpf_cnpj === pagador()['cpf_cnpj'] && $pgPix->pagador_telefone === '41998765432' && $pgPix->status === 'pendente' && $pgPix->vencimento->toDateString() === '2026-12-02',
    'pagamento local: pagador, status pendente e vencimento');
ok(LeadAtividade::where('lead_id', $p1->lead_id)->where('descricao', 'like', 'Cliente gerou cobrança no Asaas: Pix%')->exists(), 'timeline: "Cliente gerou cobrança no Asaas: Pix"');
ok(Execucao::where('tipo', 'pagamento')->where('workflow', 'asaas:criar_cobranca')->where('status', 'sucesso')->where('referencia_id', $p1->id)->exists(), 'forn_execucoes tipo pagamento (sucesso)');
$chaveVazou = collect($GLOBALS['asaas']['chamadas'])->contains(fn ($c) => $c['h'] !== '$aact_hmlg_000000000000_teste');
ok(! $chaveVazou, 'todas as chamadas usam a chave do config/asaas.php (mesmo cliente HTTP do checkout)');

// mesma forma de novo: reaproveita
$nPay = count(chamadas('POST', '#^/v3/payments$#'));
$r = pagar($p1, 'pix');
ok($r->headers->get('Location') === $pgPix->invoice_url && count(chamadas('POST', '#^/v3/payments$#')) === $nPay && Pagamento::where('proposta_id', $p1->id)->count() === 1,
    'voltou e escolheu Pix de novo: reaproveita a cobrança pendente (sem criar outra)');

// cartão 3x: usa o cliente guardado
$nCli = count(chamadas('POST', '#^/v3/customers$#'));
$r = pagar($p1, 'cartao', 3);
$c3 = ultima('POST', '#^/v3/payments$#');
$pg3 = Pagamento::where('proposta_id', $p1->id)->where('forma', 'cartao')->where('parcelas', 3)->first();
ok($pg3 && $r->headers->get('Location') === $pg3->invoice_url && $c3['d']['billingType'] === 'CREDIT_CARD' && $c3['d']['installmentCount'] === 3 && (float) $c3['d']['totalValue'] === 2511.00
    && ! isset($c3['d']['installmentValue']) && ! isset($c3['d']['value']) && ! isset($c3['d']['creditCard']), 'cartão 3x: installmentCount 3 + totalValue R$ 2.511,00 (sem installmentValue e sem dados de cartão)');
ok($pg3->asaas_installment_id && $pg3->valor_centavos === 251100 && count(chamadas('POST', '#^/v3/customers$#')) === $nCli && ultima('GET', '#^/v3/customers/cus_#') !== null,
    'cartão 3x: parcelamento guardado; cliente reaproveitado pelo id guardado (sem criar outro)');
ok($pgPix->fresh()->status === 'pendente', 'outra forma: cria nova cobrança e deixa a anterior pendente');
pagar($p1, 'cartao', 1);
$c1 = ultima('POST', '#^/v3/payments$#');
ok($c1['d']['billingType'] === 'CREDIT_CARD' && (float) $c1['d']['value'] === 2511.00 && ! isset($c1['d']['installmentCount']), 'cartão 1x: value R$ 2.511,00, sem parcelamento');
pagar($p1, 'cartao', 10);
$c10 = ultima('POST', '#^/v3/payments$#');
ok($c10['d']['installmentCount'] === 10 && (float) $c10['d']['totalValue'] === 2511.00, 'cartão 10x: installmentCount 10, totalValue R$ 2.511,00');
pagar($p1, 'boleto', 7);
$cb = ultima('POST', '#^/v3/payments$#');
$pgBol = Pagamento::where('proposta_id', $p1->id)->where('forma', 'boleto')->first();
ok($cb['d']['billingType'] === 'BOLETO' && (float) $cb['d']['value'] === 2511.00 && $cb['d']['dueDate'] === '2026-12-04' && $pgBol->parcelas === 1, 'boleto à vista: R$ 2.511,00, vence 04/12 (3 dias úteis); parcelas ignoradas');
$n = Pagamento::count();
$r = pagar($p1, 'cartao', 11);
ok($r->getStatusCode() === 302 && str_contains((string) session('erro'), 'de 1 a 10 parcelas') && Pagamento::count() === $n, '11 parcelas: recusado');
$r = pagar($p1, 'cheque');
ok($r->getStatusCode() === 302 && Pagamento::count() === $n, 'forma inexistente: recusada pela validação');
$r = pagar($p1, 'pix', 1, ['cpf_cnpj' => '123.456.789-00']);
ok(str_contains((string) session('erro'), 'CPF ou CNPJ inválido') && Pagamento::count() === $n, 'CPF inválido: recusado antes de chamar o Asaas');
$r = pagar($p1, 'pix', 1, ['email' => 'nao-e-email']);
ok(str_contains((string) session('erro'), 'e-mail válido'), 'e-mail inválido: recusado');
// outro pagador (CPF) que JÁ existe no Asaas: reaproveita sem alterar
$cpf = cpfValido(987654321);
$GLOBALS['asaas']['clientes']['cus_existente'] = ['id' => 'cus_existente', 'cpfCnpj' => $cpf, 'name' => 'Aluno de minissérie', 'notificationDisabled' => false, 'deleted' => false];
$nCli = count(chamadas('POST', '#^/v3/customers#'));
pagar($p1, 'pix', 1, ['nome' => 'Maria Pessoa Física', 'cpf_cnpj' => substr($cpf, 0, 3).'.'.substr($cpf, 3, 3).'.'.substr($cpf, 6, 3).'-'.substr($cpf, 9)]);
$pgCpf = Pagamento::where('proposta_id', $p1->id)->where('pagador_cpf_cnpj', $cpf)->first();
ok($pgCpf && $pgCpf->asaas_customer_id === 'cus_existente' && count(chamadas('POST', '#^/v3/customers#')) === $nCli && chamadas('PUT', '#customers#') === []
    && $GLOBALS['asaas']['clientes']['cus_existente']['notificationDisabled'] === false, 'outro pagador já cliente no Asaas (ex.: minissérie): reaproveitado, sem alterar notificações');
ok($pgCpf->id !== $pgPix->id, 'mesmo Pix com outro pagador: nova cobrança (cliente diferente)');
// notificar_cliente ligado: cliente novo com notificações
config(['fornecedores.pagamentos.notificar_cliente' => true]);
$pN = novaProposta($fred);
pagar($pN, 'pix', 1, ['cpf_cnpj' => cnpjValido(44555666)]);
ok(ultima('POST', '#^/v3/customers$#')['d']['notificationDisabled'] === false, 'FORNECEDORES_ASAAS_NOTIFICAR_CLIENTE=true: cliente novo com notificationDisabled=false');
config(['fornecedores.pagamentos.notificar_cliente' => false]);
// documento = CNPJ da empresa do lead: guarda na empresa também
$pE = novaProposta($fred);
$cnpjE = $pE->lead->empresa->cnpj;
pagar($pE, 'boleto', 1, ['cpf_cnpj' => $cnpjE]);
ok($pE->lead->fresh()->empresa->asaas_customer_id === Pagamento::where('proposta_id', $pE->id)->value('asaas_customer_id'), 'pagador = CNPJ da empresa do lead: customer_id guardado na empresa também');
// falha do Asaas
$GLOBALS['asaas']['falhar'] = '#^POST /v3/payments$#';
$n = Pagamento::count();
$r = pagar($pE, 'pix');
ok($r->getStatusCode() === 302 && str_contains((string) session('erro'), 'Não foi possível gerar a cobrança agora') && Pagamento::count() === $n, 'Asaas fora: mensagem amigável e nenhum pagamento local pela metade');
ok(Execucao::where('tipo', 'pagamento')->where('status', 'erro')->where('erro', 'like', '%Falha simulada%')->exists(), 'falha registrada em forn_execucoes (erro do Asaas, sem o corpo inteiro)');
$GLOBALS['asaas']['falhar'] = null;

// ======================================================================== P5 bloqueios por status
secao('P5 · bloqueios por status');
$pExp = novaProposta($fred);
$pExp->forceFill(['status' => 'expirada', 'expirada_em' => now()])->save();
$r = pagar($pExp, 'pix');
ok($r->getStatusCode() === 302 && Pagamento::where('proposta_id', $pExp->id)->exists(), 'expirada: aceita pagamento (como no "Marcar como paga")');
$pRec = novaProposta($fred);
svc()->recusar($pRec, $fred, 'Sem orçamento');
$h = req('GET', '/proposta/'.$pRec->token.'/pagar')->getContent();
pagar($pRec, 'pix');
ok(str_contains($h, 'foi encerrada') && ! Pagamento::where('proposta_id', $pRec->id)->exists(), 'recusada: página avisa e o POST não cria cobrança');
ok(pagar($pCanc, 'pix')->getStatusCode() === 404 && pagar($pAguard, 'pix')->getStatusCode() === 404, 'cancelada e aguardando aprovação: POST 404');
$pManual = novaProposta($fred);
svc()->pagar($pManual->fresh(), $fred, 'pix');
$h = req('GET', '/proposta/'.$pManual->token.'/pagar')->getContent();
pagar($pManual, 'pix');
ok(str_contains($h, 'já está paga') && ! Pagamento::where('proposta_id', $pManual->id)->exists(), 'paga: "já está paga" e nenhuma cobrança nova');
ok(! str_contains(req('GET', '/proposta/'.$pManual->token)->getContent(), 'Pagar agora'), 'paga: o link público não mostra "Pagar agora"');

// ======================================================================== P6 webhook: Pix
secao('P6 · webhook: Pix confirmado');
$r = webhook(evento('PAYMENT_CONFIRMED', cobrancaAsaas($pgPix)), 'token-errado');
ok($r->getStatusCode() === 401 && $pgPix->fresh()->status === 'pendente' && AsaasEvento::count() === 0, 'token errado: 401, nada registrado');
$atvAntes = LeadAtividade::where('lead_id', $p1->lead_id)->count();
$ePix = evento('PAYMENT_CONFIRMED', cobrancaAsaas($pgPix), ['creditCard' => ['creditCardNumber' => '8829', 'creditCardBrand' => 'VISA', 'creditCardToken' => 'tok_segredo']]);
$r = webhook($ePix);
$p1->refresh(); $pgPix->refresh(); $lead1->refresh();
ok($r->getStatusCode() === 200 && $pgPix->status === 'paga' && $pgPix->valor_pago_centavos === 225990 && $pgPix->status_asaas === 'CONFIRMED' && $pgPix->pago_em, 'cobrança Pix paga (R$ 2.259,90)');
ok($p1->status === 'paga' && (float) $p1->valor_pago === 2259.90 && $p1->forma_pagamento === 'pix' && $p1->paga_em, 'proposta paga com o valor efetivamente pago e a forma');
ok($lead1->etapa === 'matriculado' && $lead1->inscricoes_vendidas === 3 && (float) $lead1->valor_vendido === 2259.90, 'lead matriculado; inscrições e valor vendido recalculados');
ok(LeadAtividade::where('lead_id', $p1->lead_id)->where('descricao', 'like', 'Pagamento confirmado: Pix R$ 2.259,90%')->exists()
    && LeadAtividade::where('lead_id', $p1->lead_id)->where('descricao', 'like', 'Inscrição confirmada:%via Asaas%')->exists(), 'timeline: "Pagamento confirmado: Pix R$ 2.259,90" e "Inscrição confirmada … via Asaas"');
$irmas = Pagamento::where('proposta_id', $p1->id)->where('id', '<>', $pgPix->id)->get();
ok($irmas->count() === 5 && $irmas->every(fn ($i) => $i->status === 'cancelada' && $i->motivo_cancelamento === 'Outra cobrança da proposta foi paga'), 'as 5 cobranças irmãs pendentes foram canceladas');
$delInst = array_column(chamadas('DELETE', '#^/v3/installments/#'), 'p');
$delPay = array_column(chamadas('DELETE', '#^/v3/payments/#'), 'p');
ok(in_array('/v3/installments/'.$pg3->asaas_installment_id, $delInst, true) && in_array('/v3/payments/'.$pgBol->asaas_payment_id, $delPay, true) && ! in_array('/v3/payments/'.$pg3->asaas_payment_id, $delPay, true),
    'no Asaas: parcelamento inteiro removido (DELETE /v3/installments) e cobranças à vista removidas (DELETE /v3/payments)');
$ev = AsaasEvento::where('event_id', $ePix['id'])->first();
ok($ev && $ev->processado_em && $ev->pagamento_id === $pgPix->id && ($ev->payload['payment']['creditCard'] ?? null) === ['creditCardBrand' => 'VISA'] && ! str_contains(json_encode($ev->payload), 'tok_segredo'),
    'evento gravado (forn_asaas_eventos) sem número nem token do cartão');
ok(Execucao::where('tipo', 'pagamento')->where('workflow', 'asaas:webhook')->where('status', 'sucesso')->where('referencia_id', $p1->id)->exists(), 'forn_execucoes: webhook registrado');
$atv = LeadAtividade::where('lead_id', $p1->lead_id)->count();
$r = webhook($ePix);
ok($r->getStatusCode() === 200 && LeadAtividade::where('lead_id', $p1->lead_id)->count() === $atv && AsaasEvento::where('event_id', $ePix['id'])->count() === 1, 'evento repetido (mesmo id): ignorado, 200');
$r = webhook(evento('PAYMENT_RECEIVED', cobrancaAsaas($pgPix)));
ok($r->getStatusCode() === 200 && LeadAtividade::where('lead_id', $p1->lead_id)->count() === $atv && (float) $p1->fresh()->valor_pago === 2259.90, 'PAYMENT_RECEIVED depois do CONFIRMED: não duplica');
$irmaBol = $irmas->firstWhere('forma', 'boleto');
$r = webhook(evento('PAYMENT_DELETED', cobrancaAsaas($irmaBol), ['deleted' => true]));
ok($r->getStatusCode() === 200 && $irmaBol->fresh()->alerta === null && str_contains((string) AsaasEvento::latest('id')->first()->resultado, 'esperada'), 'PAYMENT_DELETED da irmã que nós cancelamos: esperado, sem alerta');

// ======================================================================== P7 webhook: boleto
secao('P7 · webhook: boleto');
$p2 = novaProposta($fred);
pagar($p2, 'boleto');
$pgB = Pagamento::where('proposta_id', $p2->id)->first();
webhook(evento('PAYMENT_RECEIVED', cobrancaAsaas($pgB)));
$p2->refresh();
ok($pgB->fresh()->status === 'paga' && $p2->status === 'paga' && (float) $p2->valor_pago === 2511.00 && $p2->forma_pagamento === 'boleto', 'boleto compensado (PAYMENT_RECEIVED): proposta paga R$ 2.511,00');
ok(LeadAtividade::where('lead_id', $p2->lead_id)->where('descricao', 'like', 'Pagamento confirmado: Boleto R$ 2.511,00%')->exists(), 'timeline: "Pagamento confirmado: Boleto"');

// ======================================================================== P8 webhook: cartão parcelado
secao('P8 · webhook: cartão 10x');
$p3 = novaProposta($fred, ['participantes' => 4, 'desconto' => 0]);
pagar($p3, 'cartao', 10);
$pgC = Pagamento::where('proposta_id', $p3->id)->first();
$parcelas = array_values(array_filter($GLOBALS['asaas']['cobrancas'], fn ($c) => ($c['installment'] ?? null) === $pgC->asaas_installment_id));
$total = array_sum(array_map(fn ($c) => (int) round($c['value'] * 100), $parcelas));
ok(count($parcelas) === 10 && $total === 339000 && $pgC->valor_centavos === 339000, 'parcelamento de 10x somando R$ 3.390,00 (4 pessoas, sem desconto)');
webhook(evento('PAYMENT_CONFIRMED', $parcelas[0]));
$p3->refresh();
ok($p3->status === 'paga' && (float) $p3->valor_pago === 3390.00 && $p3->forma_pagamento === 'cartao' && $pgC->fresh()->valor_pago_centavos === 339000,
    '1ª parcela confirmada: proposta paga com a soma das parcelas (R$ 3.390,00), não só R$ 339,00');
$pagoEm = $p3->paga_em;
webhook(evento('PAYMENT_CONFIRMED', $parcelas[1]));
webhook(evento('PAYMENT_CONFIRMED', $parcelas[9]));
$p3->refresh();
ok($p3->paga_em->eq($pagoEm) && (float) $p3->valor_pago === 3390.00 && LeadAtividade::where('lead_id', $p3->lead_id)->where('descricao', 'like', 'Pagamento confirmado:%')->count() === 1
    && $p3->lead->fresh()->inscricoes_vendidas === 4, 'parcelas seguintes confirmadas: nada duplica (1 atividade, 4 inscrições)');
ok(LeadAtividade::where('lead_id', $p3->lead_id)->where('descricao', 'like', 'Pagamento confirmado: Cartão 10x R$ 3.390,00%')->exists(), 'timeline: "Pagamento confirmado: Cartão 10x"');
// consulta do parcelamento falhou: usa o total cobrado
$p3b = novaProposta($fred);
pagar($p3b, 'cartao', 3);
$pgC3 = Pagamento::where('proposta_id', $p3b->id)->first();
$GLOBALS['asaas']['falhar'] = '#^GET /v3/installments/#';
webhook(evento('PAYMENT_CONFIRMED', cobrancaAsaas($pgC3)));
$GLOBALS['asaas']['falhar'] = null;
ok((float) $p3b->fresh()->valor_pago === 2511.00, 'consulta do parcelamento fora do ar: valor pago = total cobrado');

// ======================================================================== P9 vencido, estorno, chargeback, remoção, duplicidade
secao('P9 · alertas (sem desfazer a venda)');
$p4 = novaProposta($fred);
pagar($p4, 'boleto');
$pgV = Pagamento::where('proposta_id', $p4->id)->first();
webhook(evento('PAYMENT_OVERDUE', cobrancaAsaas($pgV)));
$pgV->refresh();
ok($pgV->status === 'vencida' && $pgV->alerta === 'vencida' && $p4->fresh()->status === 'pronta', 'PAYMENT_OVERDUE: cobrança vencida + alerta; a proposta não muda');
webhook(evento('PAYMENT_REFUNDED', cobrancaAsaas($pgPix)));
$pgPix->refresh(); $p1->refresh();
ok($pgPix->status === 'estornada' && $pgPix->alerta === 'estorno' && $p1->status === 'paga' && $p1->lead->fresh()->etapa === 'matriculado' && (float) $p1->lead->fresh()->valor_vendido === 2259.90,
    'PAYMENT_REFUNDED: alerta de estorno; proposta continua paga e o lead matriculado (o admin decide)');
webhook(evento('PAYMENT_CHARGEBACK_REQUESTED', cobrancaAsaas($pgB)));
ok($pgB->fresh()->status === 'chargeback' && $pgB->fresh()->alerta === 'chargeback' && $p2->fresh()->status === 'paga', 'PAYMENT_CHARGEBACK_REQUESTED: alerta de chargeback; venda mantida');
$p5 = novaProposta($fred);
pagar($p5, 'pix');
$pgR = Pagamento::where('proposta_id', $p5->id)->first();
webhook(evento('PAYMENT_DELETED', cobrancaAsaas($pgR), ['deleted' => true]));
ok($pgR->fresh()->status === 'cancelada' && $pgR->fresh()->alerta === 'removida', 'PAYMENT_DELETED de cobrança que NÓS não cancelamos: cancelada + alerta "removida no Asaas"');
// duplicidade: o cliente pagou uma cobrança que já tinha sido cancelada por nós
$p6 = novaProposta($fred);
pagar($p6, 'pix'); pagar($p6, 'boleto');
[$pg6a, $pg6b] = Pagamento::where('proposta_id', $p6->id)->orderBy('id')->get()->all();
webhook(evento('PAYMENT_CONFIRMED', cobrancaAsaas($pg6a)));
ok($pg6b->fresh()->status === 'cancelada', 'Pix pago → boleto da mesma proposta cancelado');
webhook(evento('PAYMENT_RECEIVED', cobrancaAsaas($pg6b)));
$p6->refresh();
ok($pg6b->fresh()->status === 'paga' && $pg6b->fresh()->alerta === 'duplicado' && (float) $p6->valor_pago === 2259.90 && $p6->lead->fresh()->inscricoes_vendidas === 3,
    'boleto pago mesmo assim: alerta de duplicidade ao admin; a proposta não soma duas vezes');
// referência PROP-FORN desconhecida
$n = Execucao::where('tipo', 'pagamento')->where('status', 'erro')->count();
$r = webhook(['id' => 'evt_orfao', 'event' => 'PAYMENT_CONFIRMED', 'payment' => ['id' => 'pay_orfao', 'status' => 'CONFIRMED', 'value' => 10, 'externalReference' => 'PROP-FORN-2026-9999-P999']]);
ok($r->getStatusCode() === 200 && str_contains((string) AsaasEvento::where('event_id', 'evt_orfao')->value('resultado'), 'não encontrada') && Execucao::where('tipo', 'pagamento')->where('status', 'erro')->count() === $n + 1,
    'cobrança PROP-FORN- desconhecida: 200, evento registrado e execução com erro');
// falha no processamento: 200 mesmo assim
$p7 = novaProposta($fred);
pagar($p7, 'pix');
$pg7 = Pagamento::where('proposta_id', $p7->id)->first();
DB::table('forn_propostas')->where('id', $p7->id)->update(['snapshot' => json_encode(['comercial' => ['formas_pagamento' => ['deposito' => 'Depósito']]])]);
$r = webhook(evento('PAYMENT_CONFIRMED', cobrancaAsaas($pg7), [], 'evt_falha'));
$evF = AsaasEvento::where('event_id', 'evt_falha')->first();
ok($r->getStatusCode() === 200 && $evF && $evF->processado_em === null && str_starts_with((string) $evF->resultado, 'erro:') && $pg7->fresh()->status === 'pendente',
    'erro no processamento: responde 200 (não pausa a fila do Asaas), evento fica sem processado_em e com o erro');
DB::table('forn_propostas')->where('id', $p7->id)->update(['snapshot' => json_encode(Proposta::find($p1->id)->snapshot)]);

// ======================================================================== P10 minisséries com o 009 instalado
secao('P10 · webhook das minisséries com o 009 instalado');
Schema::create('students', function (Blueprint $t) { $t->id(); $t->string('name')->nullable(); $t->string('email')->nullable(); $t->string('log')->nullable(); $t->timestamps(); });
Schema::create('enrollments', function (Blueprint $t) {
    $t->id(); $t->unsignedBigInteger('student_id'); $t->unsignedBigInteger('classes_id')->nullable(); $t->string('modality', 30)->nullable();
    $t->string('status', 30)->default('not_checked'); $t->string('transaction_code', 60)->nullable(); $t->string('wallet')->nullable();
    $t->string('log')->nullable(); $t->string('canceledLog')->nullable(); $t->timestamps();
});
Illuminate\Support\Facades\Event::fake([App\Events\PagamentoAprovado::class]);
$al = DB::table('students')->insertGetId(['name' => 'Aluno', 'created_at' => now(), 'updated_at' => now()]);
$enr = Enrollment::create(['student_id' => $al, 'classes_id' => 2218, 'modality' => 'minisserie', 'status' => 'not_checked', 'transaction_code' => 'pay_minisserie_1']);
$nEv = AsaasEvento::count();
$r = webhook(['id' => 'evt_mini', 'event' => 'PAYMENT_CONFIRMED', 'payment' => ['id' => 'pay_minisserie_1', 'status' => 'CONFIRMED', 'value' => 197, 'externalReference' => null]]);
ok($r->getStatusCode() === 200 && $enr->fresh()->status === 'checked' && Illuminate\Support\Facades\Event::dispatched(App\Events\PagamentoAprovado::class)->count() === 1 && AsaasEvento::count() === $nEv,
    'pagamento de minissérie: matrícula checked + PagamentoAprovado; nada gravado no fluxo das propostas');
$enr2 = Enrollment::create(['student_id' => $al, 'classes_id' => 2219, 'modality' => 'minisserie', 'status' => 'checked', 'transaction_code' => 'pay_minisserie_2']);
webhook(['id' => 'evt_mini2', 'event' => 'PAYMENT_REFUNDED', 'payment' => ['id' => 'pay_minisserie_2', 'status' => 'REFUNDED']]);
ok($enr2->fresh()->status === 'canceled', 'estorno de minissérie: continua cancelando a matrícula (regra antiga intacta)');

// ======================================================================== P11 painel e permissões
secao('P11 · painel e permissões (3 papéis)');
$p8 = novaProposta($fred);
pagar($p8, 'pix'); pagar($p8, 'boleto');
[$pg8a, $pg8b] = Pagamento::where('proposta_id', $p8->id)->orderBy('id')->get()->all();
como($fred);
$h = req('GET', "/fornecedores/propostas/{$p8->id}")->getContent();
ok(str_contains($h, 'Pagamento pelo Asaas') && str_contains($h, route('proposta.publica.pagar', $p8->token)) && str_contains($h, $pg8a->external_reference) && str_contains($h, $pg8a->invoice_url),
    'ficha da proposta: link de pagamento e lista de cobranças (forma, valor, status, fatura)');
ok(! str_contains($h, route('forn.pagamentos.cancelar', $pg8a)), 'vendedor: sem o botão "Cancelar cobrança"');
$hl = req('GET', "/fornecedores/leads/{$p8->lead_id}")->getContent();
ok(str_contains($hl, 'Copiar link de pagamento') && str_contains($hl, $pg8a->external_reference), 'ficha do lead: bloco Propostas com o link de pagamento e as cobranças');
$r = req('POST', "/fornecedores/propostas/{$p8->id}/pagamento/link", [], ['HTTP_ACCEPT' => 'application/json']);
ok($r->getStatusCode() === 200 && ($r->getData(true)['link'] ?? null) === route('proposta.publica.pagar', $p8->token) && $p8->fresh()->status === 'enviada', '"Copiar link de pagamento": devolve o link e marca a proposta como enviada');
// WhatsApp do pagamento: mesma regra de liberação
$tel = $p8->lead->contato_whatsapp;
$r = req('POST', "/fornecedores/propostas/{$p8->id}/pagamento/whatsapp", ['telefone' => $tel]);
ok($r->getStatusCode() === 302 && str_contains((string) session('error'), 'Registre uma tentativa de ligação antes'), 'WhatsApp do pagamento sem ligação registrada: recusado (mesma regra)');
req('POST', "/fornecedores/leads/{$p8->lead_id}/atividades", ['tipo' => 'ligacao', 'resultado' => 'nao_atendeu', 'telefone' => $tel]);
$r = req('POST', "/fornecedores/propostas/{$p8->id}/pagamento/whatsapp", ['telefone' => $tel]);
$loc = (string) $r->headers->get('Location');
parse_str((string) parse_url($loc, PHP_URL_QUERY), $qs);
ok(str_starts_with($loc, 'https://wa.me/55'.$tel.'?text=') && str_contains($qs['text'] ?? '', route('proposta.publica.pagar', $p8->token)) && str_contains($qs['text'] ?? '', 'até 10x'),
    'WhatsApp: wa.me com mensagem curta e o link /pagar');
ok(LeadAtividade::where('lead_id', $p8->lead_id)->where('descricao', 'like', 'Link de pagamento%enviado pelo WhatsApp')->exists() && LeadAtividade::where('lead_id', $p8->lead_id)->where('tipo', 'whatsapp')->exists()
    && $p8->lead->fresh()->ultimo_contato_em, 'registra atividade e conta como contato');
// Atualizar status (consulta o Asaas)
$GLOBALS['asaas']['cobrancas'][$pg8a->asaas_payment_id]['status'] = 'RECEIVED';
$r = req('POST', "/fornecedores/pagamentos/{$pg8a->id}/atualizar");
ok($r->getStatusCode() === 302 && $pg8a->fresh()->status === 'paga' && $p8->fresh()->status === 'paga' && $pg8b->fresh()->status === 'cancelada', '"Atualizar status": Asaas diz RECEIVED → paga (mesma regra do webhook, irmãs canceladas)');
$r = req('POST', "/fornecedores/pagamentos/{$pg8a->id}/atualizar");
ok(str_contains((string) session('success'), 'Status no Asaas: RECEIVED') && LeadAtividade::where('lead_id', $p8->lead_id)->where('descricao', 'like', 'Pagamento confirmado:%')->count() === 1, '"Atualizar status" de novo: só lê o status, não duplica');
// vendedor de outro lead: 404 em tudo
como($vera);
ok(req('GET', "/fornecedores/propostas/{$p8->id}")->getStatusCode() === 404
    && req('POST', "/fornecedores/propostas/{$p8->id}/pagamento/link", [], ['HTTP_ACCEPT' => 'application/json'])->getStatusCode() === 404
    && req('POST', "/fornecedores/propostas/{$p8->id}/pagamento/whatsapp")->getStatusCode() === 404
    && req('POST', "/fornecedores/pagamentos/{$pg8a->id}/atualizar")->getStatusCode() === 404
    && req('POST', "/fornecedores/pagamentos/{$pgPix->id}/resolver-alerta")->getStatusCode() === 404, 'outra vendedora: 404 no link, WhatsApp, atualizar e resolver alerta');
// cancelar: só gestor/admin
$p9 = novaProposta($fred);
pagar($p9, 'cartao', 5);
$pg9 = Pagamento::where('proposta_id', $p9->id)->first();
como($fred);
$r = req('POST', "/fornecedores/pagamentos/{$pg9->id}/cancelar");
ok($r->getStatusCode() === 403 && $pg9->fresh()->status === 'pendente', 'vendedor: "Cancelar cobrança" → 403');
ok(lanca(fn () => pps()->cancelar($pg9->fresh(), $fred), 'gestor ou administrador'), 'serviço também recusa o vendedor');
como($gestor);
ok(str_contains(req('GET', "/fornecedores/propostas/{$p9->id}")->getContent(), route('forn.pagamentos.cancelar', $pg9)), 'gestor vê o botão "Cancelar cobrança"');
$r = req('POST', "/fornecedores/pagamentos/{$pg9->id}/cancelar", ['motivo' => 'Cliente vai pagar por depósito']);
$pg9->refresh();
ok($r->getStatusCode() === 302 && $pg9->status === 'cancelada' && $pg9->cancelado_por === $gestor->id && in_array('/v3/installments/'.$pg9->asaas_installment_id, array_column(chamadas('DELETE', '#^/v3/installments/#'), 'p'), true),
    'gestor cancela: parcelamento removido no Asaas, cobrança cancelada com autor e motivo');
ok(lanca(fn () => pps()->cancelar($pg9->fresh(), $admin), 'pendentes ou vencidas'), 'cobrança já cancelada não é cancelada de novo');
$r = webhook(evento('PAYMENT_DELETED', cobrancaAsaas($pg9), ['deleted' => true]));
ok($pg9->fresh()->alerta === null, 'PAYMENT_DELETED depois do cancelamento pelo painel: esperado, sem alerta');
// alertas: admin resolve; vendedor só o de vencida
como($fred);
ok(lanca(fn () => pps()->resolverAlerta($pgPix->fresh(), $fred), 'administrador'), 'vendedor não resolve alerta de estorno');
$r = req('POST', "/fornecedores/pagamentos/{$pgV->id}/resolver-alerta");
ok($pgV->fresh()->alerta_resolvido_em && $pgV->fresh()->alerta_resolvido_por === $fred->id, 'vendedor resolve o alerta de boleto vencido da proposta dele');
como($admin);
req('POST', "/fornecedores/pagamentos/{$pgPix->id}/resolver-alerta");
ok($pgPix->fresh()->alerta_resolvido_em && $pgPix->fresh()->alerta_resolvido_por === $admin->id, 'admin resolve o alerta de estorno');

// ======================================================================== P12 dashboard e métricas
secao('P12 · dashboard (alertas) e métricas');
$p10 = novaProposta($fred);
pagar($p10, 'boleto');
webhook(evento('PAYMENT_OVERDUE', cobrancaAsaas(Pagamento::where('proposta_id', $p10->id)->first())));
como($admin);
$h = req('GET', '/fornecedores')->getContent();
ok(str_contains($h, 'data-alertas-pagamento') && str_contains($h, 'Chargeback') && str_contains($h, 'Pagamento em duplicidade') && str_contains($h, 'Removida no Asaas') && ! str_contains($h, '>Estorno<'),
    'dashboard do admin: chargeback, duplicidade e remoção (o estorno resolvido some)');
ok(str_contains($h, 'evento(s) do Asaas com erro'), 'dashboard do admin: aviso de evento do Asaas com erro de processamento');
ok(str_contains($h, 'data-alertas-vencidas') && str_contains($h, $p10->numero), 'admin vê os boletos vencidos');
como($fred);
$h = req('GET', '/fornecedores')->getContent();
ok(! str_contains($h, 'data-alertas-pagamento') && str_contains($h, 'data-alertas-vencidas') && str_contains($h, $p10->numero), 'vendedor: só o alerta de boleto vencido das propostas dele');
como($vera);
ok(! str_contains(req('GET', '/fornecedores')->getContent(), $p10->numero), 'outra vendedora não vê o boleto vencido do Fred');
como($admin);
$m = pps()->metricas();
$pixPago = (int) Pagamento::where('forma', 'pix')->where('status', 'paga')->sum('valor_pago_centavos');
ok($m['recebido']['pix']['total'] === $pixPago && $m['recebido']['cartao']['total'] === 339000 + 251100 && $m['recebido']['boleto']['total'] === (int) Pagamento::where('forma', 'boleto')->where('status', 'paga')->sum('valor_pago_centavos'),
    'métricas: recebido por forma (Pix, cartão, boleto) só com cobranças pagas');
ok($m['vencidas'] === 2 && $m['valor_vencido'] === 2 * 251100 && $m['pendentes'] === Pagamento::where('status', 'pendente')->count() && $m['pendentes'] > 0
    && $m['valor_pendente'] === (int) Pagamento::where('status', 'pendente')->sum('valor_centavos') && $m['tempo_medio_horas'] !== null && $m['pagas_asaas'] === 4,
    "métricas: {$m['pendentes']} pendente(s), 2 vencidas (o alerta resolvido não muda o status), tempo médio envio → pagamento de 4 propostas (estorno e chargeback ficam fora)");
$h = req('GET', '/fornecedores/propostas')->getContent();
ok(str_contains($h, 'data-pagamentos-metricas') && str_contains($h, 'Envio → pagamento'), 'tela Propostas (admin): quadro "Pagamentos pelo Asaas"');
como($gestor);
ok(! str_contains(req('GET', '/fornecedores/propostas')->getContent(), 'data-pagamentos-metricas'), 'gestor não vê as métricas de pagamento (só admin)');
como($fred);
ok(! str_contains(req('GET', '/fornecedores/propostas')->getContent(), 'data-pagamentos-metricas'), 'vendedor não vê as métricas de pagamento');
ok((float) $p3->lead->fresh()->valor_vendido === 3390.00, '"vendido" do lead = valor efetivamente recebido pelo Asaas');
como(null);

// ======================================================================== P13 limite de requisições
secao('P13 · limite de requisições no POST /pagar');
config(['fornecedores.pagamentos.limite_ip_minuto' => 3]);
$pL = novaProposta($fred);
$cods = [];
for ($i = 0; $i < 4; $i++) { $cods[] = pagar($pL, 'pix', 1, [], '10.9.9.9')->getStatusCode(); }
ok($cods === [302, 302, 302, 429], 'por IP: a 4ª tentativa no mesmo minuto recebe 429 ('.implode(',', $cods).')');
config(['fornecedores.pagamentos.limite_ip_minuto' => 1000, 'fornecedores.pagamentos.limite_token_hora' => 2]);
$pT = novaProposta($fred);
$cods = [];
for ($i = 0; $i < 3; $i++) { $cods[] = pagar($pT, 'pix')->getStatusCode(); }
ok($cods === [302, 302, 429], 'por token: a 3ª tentativa na hora (de IPs diferentes) recebe 429 ('.implode(',', $cods).')');
config(['fornecedores.pagamentos.limite_token_hora' => 1000]);
ok(req('GET', '/proposta/'.$pT->token.'/pagar')->getStatusCode() === 200, 'o GET da página não conta no limite do POST');

// ======================================================================== P14 segurança do código
secao('P14 · segurança');
$src = file_get_contents($root.'/app/Services/AsaasService.php');
$novos = substr($src, strpos($src, 'GENÉRICOS'), strpos($src, '// CANCELAR') - strpos($src, 'GENÉRICOS'));
ok(! str_contains($novos, '->body()') && ! str_contains($novos, 'apiKey') && ! str_contains($src, 'body_raw'), 'métodos novos do AsaasService não logam corpo de resposta nem a chave');
ok(count(glob($root.'/app/Services/*Asaas*.php')) === 1 && ! preg_match('/Http::(withHeaders|post|get)/', file_get_contents($root.'/app/Services/Fornecedores/PagamentoPropostaService.php')), 'um só cliente HTTP do Asaas (AsaasService), reaproveitado');
ok(count(array_filter(Illuminate\Support\Facades\Route::getRoutes()->getRoutes(), fn ($r) => str_contains($r->uri(), 'webhook') && str_contains($r->uri(), 'asaas'))) === 1, 'um só webhook do Asaas (POST /webhooks/asaas)');

forn_teste_fim();
