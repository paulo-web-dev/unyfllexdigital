<?php

/*
| Bootstrap SEGURO da bateria do Dados Gerenciais. Não roda sozinho: use
|   php tests/dados-gerenciais/rodar.php
| Recusa qualquer conexão que não seja o MySQL descartável criado pelo rodar.php
| (127.0.0.1, porta ≠ 3306, banco dg_teste_XXXXXXXX com a tabela-marcador da execução).
*/

if (PHP_SAPI !== 'cli') {
    exit("Somente linha de comando.\n");
}

function dg_abortar(string $msg): never
{
    fwrite(STDERR, "\n*** TESTE ABORTADO — nada foi executado no banco ***\n{$msg}\n\n");
    exit(2);
}

$host = (string) getenv('DG_TESTE_HOST');
$porta = (int) getenv('DG_TESTE_PORTA');
$banco = (string) getenv('DG_TESTE_BANCO');
$chave = (string) getenv('DG_TESTE_CHAVE');
if ($host !== '127.0.0.1' || $porta < 1024 || $porta === 3306 || ! preg_match('/^dg_teste_[a-f0-9]{8}$/', $banco) || ! preg_match('/^[a-f0-9]{32}$/', $chave)) {
    dg_abortar("Rode pelo orquestrador:\n  php tests/dados-gerenciais/rodar.php");
}
if (getenv('DB_CONNECTION') !== 'mysql' || getenv('DB_HOST') !== $host || (int) getenv('DB_PORT') !== $porta || getenv('DB_DATABASE') !== $banco) {
    dg_abortar('Recusado: DB_* do ambiente não batem com o banco isolado.');
}

$root = realpath(__DIR__.'/../..');
chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

// Toda conexão com host aponta para um endereço morto; só a de teste é reconfigurada.
$conexoes = config('database.connections');
foreach (array_keys($conexoes) as $nome) {
    if (isset($conexoes[$nome]['host'])) {
        config(["database.connections.{$nome}.host" => '127.0.0.254', "database.connections.{$nome}.port" => '1', "database.connections.{$nome}.password" => 'x']);
    }
}
config([
    'database.default' => 'mysql',
    'database.connections.mysql.host' => $host,
    'database.connections.mysql.port' => (string) $porta,
    'database.connections.mysql.database' => $banco,
    'database.connections.mysql.username' => 'root',
    'database.connections.mysql.password' => '',
]);
foreach (array_keys($conexoes) as $nome) {
    DB::purge($nome);
}
config([
    'mail.default' => 'array', 'session.driver' => 'array', 'cache.default' => 'array', 'queue.default' => 'sync',
    'dados_gerenciais.domain' => null,
    'dados_gerenciais.n8n.secret' => 'segredo-teste',
    'dados_gerenciais.n8n.webhook_coleta' => 'https://n8n.exemplo.test/webhook/dados/coleta-municipio',
    'dados_gerenciais.n8n.callback_base' => 'https://tunel.exemplo.test',
]);

$cfg = DB::connection()->getConfig();
if (($cfg['host'] ?? null) !== $host || (int) ($cfg['port'] ?? 0) !== $porta || ($cfg['database'] ?? null) !== $banco) {
    dg_abortar('Recusado: conexão efetiva diferente do banco isolado.');
}
try {
    $atual = DB::selectOne('SELECT DATABASE() AS b');
    $marca = DB::selectOne('SELECT chave FROM dg_teste_marcador LIMIT 1');
} catch (Throwable $e) {
    dg_abortar('Recusado: banco sem a tabela-marcador do rodar.php ('.$e->getMessage().').');
}
if (($atual->b ?? null) !== $banco || ! hash_equals($chave, (string) ($marca->chave ?? ''))) {
    dg_abortar('Recusado: tabela-marcador não confere com esta execução.');
}

$GLOBALS['falhas'] = 0;
$GLOBALS['oks'] = 0;
$GLOBALS['dg_fim'] = false;
register_shutdown_function(function () {
    if (empty($GLOBALS['dg_fim'])) {
        echo PHP_EOL.'*** BATERIA INTERROMPIDA antes do fim (exceção ou exit): conta como FALHA ***'.PHP_EOL;
        exit(1);
    }
});

function ok($c, $m)
{
    echo ($c ? '  ok    ' : '  FALHA ').$m.PHP_EOL;
    $c ? $GLOBALS['oks']++ : $GLOBALS['falhas']++;
}

function secao($t)
{
    echo "== {$t}\n";
}

function dg_schema(array $arquivos = ['001_fase0.sql', '002_fase1.sql']): void
{
    global $root;
    foreach ($arquivos as $a) {
        DB::unprepared(file_get_contents($root.'/database/dados-gerenciais/'.$a));
    }
    App\Services\DadosGerenciais\Instalacao::limpar();
}

function dg_fim(): never
{
    $GLOBALS['dg_fim'] = true;
    $f = $GLOBALS['falhas'];
    $o = $GLOBALS['oks'];
    echo PHP_EOL.($f === 0 ? "TUDO OK ({$o} verificações)" : "{$f} FALHA(S) de ".($f + $o)).PHP_EOL;
    exit($f ? 1 : 0);
}
