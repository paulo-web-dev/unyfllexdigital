<?php

/*
|--------------------------------------------------------------------------
| Bootstrap SEGURO das baterias do módulo Fornecedores
|--------------------------------------------------------------------------
| NÃO é suíte do PHPUnit (fica fora de phpunit.xml) e NÃO roda sozinho:
| use sempre  php tests/fornecedores/rodar.php  (ver docs/fornecedores/TESTES.md).
|
| Este arquivo SE RECUSA a rodar se a conexão apontar para qualquer coisa que não seja:
|   - um SQLite temporário criado pelo rodar.php (sys_get_temp_dir()/forn_teste_XXXXXXXX.sqlite, vazio); ou
|   - o banco isolado criado pelo rodar.php (127.0.0.1, porta própria ≠ 3306, banco forn_teste_XXXXXXXX
|     contendo a tabela-marcador com a chave secreta daquela execução).
| As checagens acontecem ANTES de o Laravel subir (variáveis de ambiente) e DEPOIS
| (configuração efetiva + consulta ao próprio banco). O .env (produção) nunca é usado.
*/

if (PHP_SAPI !== 'cli') {
    exit("Somente linha de comando.\n");
}

function forn_abortar(string $msg): never
{
    fwrite(STDERR, "\n*** TESTE ABORTADO — nada foi executado no banco ***\n{$msg}\n\n");
    exit(2);
}

// ------------------------------------------------------------------ 1. antes do Laravel
$FORN_MODO = getenv('FORN_TESTE_MODO') ?: '';
$FORN_ESPERADO = [];

if ($FORN_MODO === 'sqlite') {
    $arq = (string) getenv('FORN_TESTE_SQLITE');
    $dirTemp = realpath(sys_get_temp_dir());
    if ($arq === '' || ! is_file($arq)) {
        forn_abortar('SQLite de teste inexistente. Rode pelo tests/fornecedores/rodar.php.');
    }
    if (realpath(dirname($arq)) !== $dirTemp || ! preg_match('/^forn_teste_[a-f0-9]{8}\.sqlite$/', basename($arq))) {
        forn_abortar("Recusado: o SQLite precisa ser um arquivo forn_teste_XXXXXXXX.sqlite no diretório temporário do sistema ({$dirTemp}). Recebido: {$arq}");
    }
    if (filesize($arq) !== 0) {
        forn_abortar("Recusado: o SQLite de teste precisa começar vazio (criado agora pelo rodar.php). {$arq} tem ".filesize($arq).' bytes.');
    }
    if (getenv('DB_CONNECTION') !== 'sqlite' || getenv('DB_DATABASE') !== $arq) {
        forn_abortar('Recusado: DB_CONNECTION/DB_DATABASE do ambiente não batem com o SQLite de teste.');
    }
    $FORN_ESPERADO = ['driver' => 'sqlite', 'database' => $arq];
} elseif ($FORN_MODO === 'isolado') {
    $host = (string) getenv('FORN_TESTE_HOST');
    $porta = (int) getenv('FORN_TESTE_PORTA');
    $banco = (string) getenv('FORN_TESTE_BANCO');
    $chave = (string) getenv('FORN_TESTE_CHAVE');
    if ($host !== '127.0.0.1') {
        forn_abortar("Recusado: o banco isolado precisa estar em 127.0.0.1 (recebido host '{$host}').");
    }
    if ($porta < 1024 || $porta > 65535 || $porta === 3306) {
        forn_abortar("Recusado: porta {$porta} não é a de um servidor isolado (precisa ser 1024–65535 e diferente de 3306).");
    }
    if (! preg_match('/^forn_teste_[a-f0-9]{8}$/', $banco)) {
        forn_abortar("Recusado: o nome do banco precisa ser forn_teste_XXXXXXXX (recebido '{$banco}').");
    }
    if (! preg_match('/^[a-f0-9]{32}$/', $chave)) {
        forn_abortar('Recusado: chave da execução ausente. Rode pelo tests/fornecedores/rodar.php.');
    }
    if (getenv('DB_CONNECTION') !== 'mysql' || getenv('DB_HOST') !== $host || (int) getenv('DB_PORT') !== $porta || getenv('DB_DATABASE') !== $banco) {
        forn_abortar('Recusado: DB_* do ambiente não batem com o banco isolado (host/porta/banco).');
    }
    $FORN_ESPERADO = ['driver' => 'mysql', 'host' => $host, 'port' => $porta, 'database' => $banco, 'chave' => $chave];
} else {
    forn_abortar("Rode as baterias pelo orquestrador:\n  php tests/fornecedores/rodar.php\nEle cria um SQLite temporário e/ou um MySQL/MariaDB isolado. Ver docs/fornecedores/TESTES.md.");
}

// ------------------------------------------------------------------ 2. Laravel
$root = realpath(__DIR__.'/../..');
chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

// Todas as conexões que não são a de teste apontam para um endereço morto.
$conexoes = config('database.connections');
foreach (array_keys($conexoes) as $nome) {
    if (isset($conexoes[$nome]['host'])) {
        config(["database.connections.{$nome}.host" => '127.0.0.254', "database.connections.{$nome}.port" => '1', "database.connections.{$nome}.password" => 'x']);
    }
}
if ($FORN_MODO === 'sqlite') {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $FORN_ESPERADO['database']]);
} else {
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.host' => $FORN_ESPERADO['host'],
        'database.connections.mysql.port' => (string) $FORN_ESPERADO['port'],
        'database.connections.mysql.database' => $FORN_ESPERADO['database'],
        'database.connections.mysql.username' => 'root',
        'database.connections.mysql.password' => '',
    ]);
}
foreach (array_keys($conexoes) as $nome) {
    DB::purge($nome);
}
config([
    'mail.default' => 'array', 'session.driver' => 'array', 'cache.default' => 'array', 'queue.default' => 'sync',
    'fornecedores.n8n.secret' => 'segredo-teste',
    'fornecedores.n8n.webhook_busca_pncp' => 'https://n8n.exemplo.test/webhook/forn',
    'fornecedores.cnpj.webhook' => 'https://n8n.exemplo.test/webhook/enriq',
    'fornecedores.n8n.callback_base' => 'https://tunel.exemplo.test',
]);

// ------------------------------------------------------------------ 3. depois do Laravel: o banco é mesmo o de teste?
$cfg = DB::connection()->getConfig();
if (DB::connection()->getDriverName() !== $FORN_ESPERADO['driver']) {
    forn_abortar('Recusado: a conexão efetiva não é '.$FORN_ESPERADO['driver'].'.');
}
if ($FORN_MODO === 'sqlite') {
    if (($cfg['database'] ?? null) !== $FORN_ESPERADO['database']) {
        forn_abortar('Recusado: a conexão efetiva não aponta para o SQLite temporário.');
    }
} else {
    if (($cfg['host'] ?? null) !== $FORN_ESPERADO['host'] || (int) ($cfg['port'] ?? 0) !== $FORN_ESPERADO['port'] || ($cfg['database'] ?? null) !== $FORN_ESPERADO['database']) {
        forn_abortar('Recusado: host/porta/banco efetivos diferentes do banco isolado.');
    }
    try {
        $atual = DB::selectOne('SELECT DATABASE() AS b');
        $marca = DB::selectOne('SELECT chave FROM forn_teste_marcador LIMIT 1');
    } catch (Throwable $e) {
        forn_abortar('Recusado: o banco não tem a tabela-marcador criada pelo rodar.php ('.$e->getMessage().').');
    }
    if (($atual->b ?? null) !== $FORN_ESPERADO['database'] || ! hash_equals($FORN_ESPERADO['chave'], (string) ($marca->chave ?? ''))) {
        forn_abortar('Recusado: a tabela-marcador não confere com esta execução. Este não é o banco criado pelo rodar.php.');
    }
}

// ------------------------------------------------------------------ 4. helpers comuns
$GLOBALS['falhas'] = 0;
$GLOBALS['oks'] = 0;
$GLOBALS['forn_chegou_ao_fim'] = false;

// Exceção não tratada no meio da bateria (o handler do Laravel imprime e pode sair com código 0):
// se forn_teste_fim() não rodou, a bateria FALHA.
register_shutdown_function(function () {
    if (empty($GLOBALS['forn_chegou_ao_fim'])) {
        echo PHP_EOL.'*** BATERIA INTERROMPIDA antes do fim (exceção ou exit): conta como FALHA ***'.PHP_EOL;
        exit(1);
    }
});

function ok($c, $m)
{
    echo ($c ? '  ok   ' : '  FALHA ').$m.PHP_EOL;
    $c ? $GLOBALS['oks']++ : $GLOBALS['falhas']++;
}

function secao($t)
{
    echo "== {$t}\n";
}

require __DIR__.'/_guarda_sql.php';

/** Cria o schema da fase: SQLite via Schema builder; banco isolado via os SQL REAIS do módulo. */
function forn_teste_schema(int $fase): void
{
    global $FORN_MODO, $root;
    if ($FORN_MODO === 'isolado') {
        $arquivos = ['001_fase0.sql', '002_fase1.sql', '003_fase1_ajustes.sql'];
        if ($fase >= 2) {
            $arquivos[] = '004_fase2.sql';
        }
        if ($fase >= 3) {
            $arquivos[] = '005_fase3.sql';
        }
        if ($fase >= 4) { // 4 = Fase 3B
            $arquivos[] = '006_fase3b.sql';
        }
        if ($fase >= 5) { // 5 = LP "Seja Fornecedor"
            $arquivos[] = '007_lp_sejafornecedor.sql';
        }
        if ($fase >= 6) { // 6 = Propostas
            $arquivos[] = '008_propostas.sql';
        }
        if ($fase >= 7) { // 7 = Pagamentos pelo Asaas
            $arquivos[] = '009_pagamentos.sql';
        }
        if ($fase >= 8) { // 8 = Vários contatos por lead
            $arquivos[] = '010_contatos.sql';
        }
        foreach ($arquivos as $a) {
            DB::unprepared(file_get_contents($root.'/database/fornecedores/'.$a));
        }
        if ($fase >= 2) {
            DB::table('forn_config')->delete(); // a bateria parte dos padrões do código
        }
    } else {
        require_once __DIR__.'/_schema_sqlite.php';
        forn_schema_sqlite($fase);
    }
    App\Services\Fornecedores\Instalacao::limpar();
    (new App\Services\Fornecedores\ConfigService)->limpar();
}

function forn_teste_fim(): never
{
    global $FORN_MODO;
    $GLOBALS['forn_chegou_ao_fim'] = true;
    secao('Trava ONLY_FULL_GROUP_BY (MySQL 8)');
    forn_conferir_full_group_by();
    $f = $GLOBALS['falhas'];
    $o = $GLOBALS['oks'];
    echo PHP_EOL.($f === 0 ? "TUDO OK ({$o} verificações, banco: {$FORN_MODO})" : "{$f} FALHA(S) de ".($f + $o)." (banco: {$FORN_MODO})").PHP_EOL;
    exit($f ? 1 : 0);
}
