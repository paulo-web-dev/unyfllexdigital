<?php

/*
| Regressão do webhook do Asaas das MINISSÉRIES (POST /webhooks/asaas).
| NÃO rode direto: php tests/fornecedores/rodar.php --suite=webhook
| Usa o banco descartável do orquestrador; cria só as colunas de enrollments/students que o webhook usa.
| Token: certo aceita, errado recusa, vazio (no header ou no config) recusa — falha fechado, hash_equals.
| O evento PagamentoAprovado é simulado (Event::fake): nenhum e-mail sai.
*/

require __DIR__.'/_bootstrap.php';

use App\Events\PagamentoAprovado;
use App\Models\Enrollment;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

forn_teste_schema(1); // sem as tabelas de pagamento das propostas: o webhook segue só o fluxo das minisséries

Schema::create('students', function (Blueprint $t) {
    $t->id(); $t->string('name')->nullable(); $t->string('email')->nullable(); $t->string('cpf', 20)->nullable(); $t->string('log')->nullable(); $t->timestamps();
});
Schema::create('enrollments', function (Blueprint $t) {
    $t->id(); $t->unsignedBigInteger('student_id'); $t->unsignedBigInteger('classes_id')->nullable(); $t->string('modality', 30)->nullable();
    $t->string('status', 30)->default('not_checked'); $t->string('transaction_code', 60)->nullable(); $t->string('wallet')->nullable();
    $t->string('log')->nullable(); $t->string('canceledLog')->nullable(); $t->timestamps();
});

$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
function webhook(array $payload, ?string $token)
{
    global $http;
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '127.0.0.1'];
    if ($token !== null) {
        $server['HTTP_ASAAS_ACCESS_TOKEN'] = $token;
    }
    $r = Illuminate\Http\Request::create('/webhooks/asaas', 'POST', [], [], [], $server, json_encode($payload));
    $resp = $http->handle($r);
    $http->terminate($r, $resp);

    return $resp;
}
function evento(string $tipo, string $paymentId, array $extra = []): array
{
    return ['id' => 'evt_'.bin2hex(random_bytes(6)), 'event' => $tipo, 'payment' => $extra + ['id' => $paymentId, 'status' => 'CONFIRMED', 'value' => 197.0, 'billingType' => 'PIX']];
}

$TOKEN = str_repeat('a1B2', 16); // 64 caracteres, como o de produção
Event::fake([PagamentoAprovado::class]);

$aluno = DB::table('students')->insertGetId(['name' => 'Aluno Teste', 'email' => 'aluno@t.local', 'cpf' => '00000000000', 'created_at' => now(), 'updated_at' => now()]);
$m = fn (string $pay, int $curso = 2218) => Enrollment::create(['student_id' => $aluno, 'classes_id' => $curso, 'modality' => 'minisserie', 'status' => 'not_checked', 'transaction_code' => $pay, 'wallet' => 'Matrícula automatica ASAAS']);

// ======================================================================== W1 token
secao('W1 · token do webhook (falha fechado)');
config(['asaas.webhook_token' => $TOKEN]);
$e1 = $m('pay_w1');
$r = webhook(evento('PAYMENT_CONFIRMED', 'pay_w1'), 'errado');
ok($r->getStatusCode() === 401 && $e1->fresh()->status === 'not_checked', 'token errado: 401 e a matrícula não muda');
$r = webhook(evento('PAYMENT_CONFIRMED', 'pay_w1'), null);
ok($r->getStatusCode() === 401 && $e1->fresh()->status === 'not_checked', 'sem header: 401');
$r = webhook(evento('PAYMENT_CONFIRMED', 'pay_w1'), '');
ok($r->getStatusCode() === 401, 'header vazio: 401');
$r = webhook(evento('PAYMENT_CONFIRMED', 'pay_w1'), substr($TOKEN, 0, 63));
ok($r->getStatusCode() === 401, 'token quase igual (63 de 64 caracteres): 401');
config(['asaas.webhook_token' => '']);
$r = webhook(evento('PAYMENT_CONFIRMED', 'pay_w1'), '');
ok($r->getStatusCode() === 401 && $e1->fresh()->status === 'not_checked', 'token NÃO configurado: recusa tudo, inclusive header vazio (antes aceitava qualquer chamada)');
$r = webhook(evento('PAYMENT_CONFIRMED', 'pay_w1'), 'qualquer');
ok($r->getStatusCode() === 401, 'token não configurado: recusa qualquer header');
config(['asaas.webhook_token' => null]);
ok(webhook(evento('PAYMENT_CONFIRMED', 'pay_w1'), 'x')->getStatusCode() === 401, 'token null no config: recusa');
config(['asaas.webhook_token' => $TOKEN]);
$r = webhook(evento('PAYMENT_CONFIRMED', 'pay_w1'), $TOKEN);
ok($r->getStatusCode() === 200 && ($r->getData(true)['received'] ?? null) === true, 'token certo: 200 {"received":true}');
$src = file_get_contents($root.'/app/Http/Controllers/WebhookController.php');
ok(str_contains($src, 'hash_equals($token, $recebido)') && ! str_contains($src, "!== \$token"), 'comparação em tempo constante (hash_equals)');

// ======================================================================== W2 fluxo das minisséries
secao('W2 · fluxo das minisséries intacto');
ok($e1->fresh()->status === 'checked', 'PAYMENT_CONFIRMED: matrícula checked');
ok(Event::dispatched(PagamentoAprovado::class)->count() === 1, 'PagamentoAprovado disparado uma vez');
webhook(evento('PAYMENT_RECEIVED', 'pay_w1'), $TOKEN);
ok($e1->fresh()->status === 'checked' && Event::dispatched(PagamentoAprovado::class)->count() === 1, 'PAYMENT_RECEIVED depois do CONFIRMED: já checked, o evento não dispara de novo');
$a = $m('pay_w2', 2218); $b = $m('pay_w2', 2219);
webhook(evento('PAYMENT_RECEIVED', 'pay_w2', ['billingType' => 'BOLETO']), $TOKEN);
ok($a->fresh()->status === 'checked' && $b->fresh()->status === 'checked', 'um pagamento com duas minisséries: as duas matrículas checked');
ok(Event::dispatched(PagamentoAprovado::class)->count() === 3, 'PagamentoAprovado: uma vez por matrícula');
$c = $m('pay_w3');
webhook(evento('PAYMENT_OVERDUE', 'pay_w3', ['status' => 'OVERDUE']), $TOKEN);
ok($c->fresh()->status === 'not_checked' && str_starts_with((string) $c->fresh()->log, 'boleto_vencido_'), 'PAYMENT_OVERDUE: not_checked + log boleto_vencido_');
$d = $m('pay_w4'); $d->forceFill(['status' => 'checked'])->save();
webhook(evento('PAYMENT_REFUNDED', 'pay_w4', ['status' => 'REFUNDED']), $TOKEN);
ok($d->fresh()->status === 'canceled' && str_starts_with((string) $d->fresh()->canceledLog, 'cancelado_via_asaas_'), 'PAYMENT_REFUNDED: canceled + canceledLog');
$e = $m('pay_w5');
webhook(evento('PAYMENT_DELETED', 'pay_w5', ['status' => 'PENDING', 'deleted' => true]), $TOKEN);
ok($e->fresh()->status === 'canceled', 'PAYMENT_DELETED: canceled');
$r = webhook(evento('PAYMENT_CONFIRMED', 'pay_inexistente'), $TOKEN);
ok($r->getStatusCode() === 200, 'pagamento sem matrícula: 200 (só registra no log)');
$r = webhook(['id' => 'evt_x', 'event' => 'PAYMENT_CHECKOUT_VIEWED', 'payment' => ['id' => 'pay_w1']], $TOKEN);
ok($r->getStatusCode() === 200 && $e1->fresh()->status === 'checked', 'evento não tratado: 200 e nada muda');
// externalReference de proposta SEM o 009 instalado: segue o fluxo das minisséries (não acha matrícula), nada quebra
$r = webhook(evento('PAYMENT_CONFIRMED', 'pay_prop', ['externalReference' => 'PROP-FORN-2026-0001-P1']), $TOKEN);
ok($r->getStatusCode() === 200, 'referência PROP-FORN- sem o 009 instalado: 200, sem erro');

// ======================================================================== W3 logs sem corpo de resposta
secao('W3 · AsaasService sem body_raw no log');
$svc = file_get_contents($root.'/app/Services/AsaasService.php');
ok(! str_contains($svc, 'body_raw'), 'nenhum trecho de corpo de resposta (body_raw) no log');
ok(! str_contains($svc, '->body()'), 'nenhum log nem exceção usa o corpo da resposta (só status HTTP e errors[] code/description)');
ok(! preg_match('/Log::(error|warning)\([^;]*\$dto->(email|cpf|nome|whatsapp)/s', $svc), 'logs de erro sem dados do cliente (e-mail, CPF, nome, telefone)');
$r = new ReflectionMethod(App\Services\AsaasService::class, 'errosDaResposta');
$falsa = new Illuminate\Http\Client\Response(new GuzzleHttp\Psr7\Response(400, [], json_encode(['errors' => [['code' => 'invalid_cpfCnpj', 'description' => 'CPF inválido', 'extra' => 'x']], 'customer' => ['email' => 'cliente@segredo.test']])));
ok($r->invoke(null, $falsa) === [['code' => 'invalid_cpfCnpj', 'description' => 'CPF inválido']], 'errosDaResposta(): só code e description de errors[], nada do resto do corpo');

forn_teste_fim();
