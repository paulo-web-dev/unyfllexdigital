<?php

/*
|--------------------------------------------------------------------------
| Orquestrador da bateria do ambiente Dados Gerenciais
|--------------------------------------------------------------------------
| php tests/dados-gerenciais/rodar.php [--mysql-bin=DIR]
|
| NUNCA usa o banco do .env. Sobe um MySQL 8 DESCARTÁVEL (datadir temporário, 127.0.0.1,
| porta livre ≠ 3306, sql_mode de produção com ONLY_FULL_GROUP_BY), cria um banco
| dg_teste_XXXXXXXX (um por bateria) com uma tabela-marcador de chave aleatória e roda, em
| processos separados, fase1.php (SQL 001 + 002, sem o 003) e fase1_1.php (001 + 002 + 003),
| mais as simulações dos workflows do n8n (Node). Tudo é apagado no fim.
| Só MySQL: os SQL e algumas consultas (UPDATE ... JOIN, FIELD) são específicos do MySQL.
|
| mysqld procurado em: --mysql-bin, $DG_TESTE_MYSQL_BIN, $FORN_TESTE_MYSQL_BIN,
| C:\Users\<usuário>\mysql-8.4\mysql-8.4.13.1-winx64\bin, PATH.
*/

if (PHP_SAPI !== 'cli') {
    exit("Somente linha de comando.\n");
}

const DG_SQL_MODE = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';
const DG_WIN = PHP_OS_FAMILY === 'Windows';

$raiz = realpath(__DIR__.'/../..');
$opt = getopt('', ['mysql-bin:']);

function dg_hexa(int $bytes): string
{
    return bin2hex(random_bytes($bytes));
}

function dg_acharMysqld(?string $dir): ?string
{
    $exe = DG_WIN ? 'mysqld.exe' : 'mysqld';
    $home = getenv('USERPROFILE') ?: getenv('HOME') ?: '';
    $candidatos = array_filter([
        $dir, getenv('DG_TESTE_MYSQL_BIN') ?: null, getenv('FORN_TESTE_MYSQL_BIN') ?: null,
        $home ? $home.'/mysql-8.4/mysql-8.4.13.1-winx64/bin' : null, '/usr/sbin', '/usr/bin', '/usr/local/mysql/bin', '/opt/homebrew/bin',
    ]);
    foreach ($candidatos as $d) {
        if (is_file($d.DIRECTORY_SEPARATOR.$exe)) {
            return realpath($d.DIRECTORY_SEPARATOR.$exe);
        }
    }
    $achado = trim((string) shell_exec(DG_WIN ? 'where mysqld 2>NUL' : 'command -v mysqld 2>/dev/null'));

    return $achado !== '' ? strtok($achado, "\r\n") : null;
}

function dg_portaLivre(): int
{
    do {
        $s = stream_socket_server('tcp://127.0.0.1:0');
        $porta = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1);
        fclose($s);
    } while ($porta === 3306);

    return $porta;
}

function dg_apagarDir(string $d): void
{
    if (! is_dir($d)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($d);
}

$mysqld = dg_acharMysqld($opt['mysql-bin'] ?? null);
if (! $mysqld) {
    fwrite(STDERR, "mysqld (MySQL 8) não encontrado. Informe --mysql-bin=PASTA.\n");
    exit(2);
}
$versao = trim((string) shell_exec(escapeshellarg($mysqld).' --version'));
if (stripos($versao, 'mariadb') !== false) {
    fwrite(STDERR, "Esta bateria exige MySQL 8 (encontrado: {$versao}).\n");
    exit(2);
}

$base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dg_teste_mysql_'.dg_hexa(4);
$dados = $base.DIRECTORY_SEPARATOR.'data';
$log = $base.DIRECTORY_SEPARATOR.'servidor.log';
mkdir($base, 0700, true);
$porta = dg_portaLivre();
$proc = null;
$pdo = null;

register_shutdown_function(function () use (&$proc, &$pdo, $base) {
    if ($pdo) {
        try {
            $pdo->exec('SHUTDOWN');
        } catch (Throwable) {
        }
    }
    for ($i = 0; $proc && $i < 60 && proc_get_status($proc)['running']; $i++) {
        usleep(500000);
    }
    if ($proc && proc_get_status($proc)['running']) {
        proc_terminate($proc);
        usleep(1000000);
    }
    dg_apagarDir($base);
});

echo "▶ Inicializando MySQL descartável ({$versao})\n";
$p = proc_open([$mysqld, '--no-defaults', '--initialize-insecure', "--datadir={$dados}"], [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes);
fclose($pipes[0]);
if (proc_close($p) !== 0) {
    fwrite(STDERR, "Falha ao inicializar o datadir. Log: {$log}\n");
    exit(1);
}

$args = [$mysqld, '--no-defaults', "--datadir={$dados}", "--port={$porta}", '--bind-address=127.0.0.1', '--sql-mode='.DG_SQL_MODE, '--mysqlx=OFF'];
if (! DG_WIN) {
    array_push($args, "--socket={$base}/mysqld.sock", "--pid-file={$base}/mysqld.pid");
}
$proc = proc_open($args, [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes);
fclose($pipes[0]);

for ($i = 0; $i < 120 && ! $pdo; $i++) {
    if (! proc_get_status($proc)['running']) {
        break;
    }
    try {
        $pdo = new PDO("mysql:host=127.0.0.1;port={$porta}", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } catch (PDOException) {
        usleep(500000);
    }
}
if (! $pdo) {
    fwrite(STDERR, "O servidor isolado não subiu. Log: {$log}\n".implode('', array_slice(file($log) ?: [], -15)));
    exit(1);
}
$pdo->exec("SET GLOBAL sql_mode = '".DG_SQL_MODE."'");
echo '  127.0.0.1:'.$porta.' · sql_mode='.$pdo->query('SELECT @@GLOBAL.sql_mode')->fetchColumn()."\n";

// Cada bateria num banco novo: fase1 SEM o 003 (comportamento antigo) e fase1_1 com 001 + 002 + 003.
$resultados = [];
foreach (['fase1', 'fase1_1'] as $bateria) {
    $banco = 'dg_teste_'.dg_hexa(4);
    $chave = dg_hexa(16);
    $pdo->exec("CREATE DATABASE `{$banco}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE `{$banco}`.dg_teste_marcador (chave CHAR(32) NOT NULL)");
    $pdo->prepare("INSERT INTO `{$banco}`.dg_teste_marcador (chave) VALUES (?)")->execute([$chave]);

    echo "
▶ Bateria {$bateria} · banco {$banco}
";
    $env = array_merge(getenv(), [
        'APP_ENV' => 'testing', 'MAIL_MAILER' => 'array', 'SESSION_DRIVER' => 'array', 'CACHE_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
        'DG_TESTE_HOST' => '127.0.0.1', 'DG_TESTE_PORTA' => (string) $porta, 'DG_TESTE_BANCO' => $banco, 'DG_TESTE_CHAVE' => $chave,
        'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) $porta, 'DB_DATABASE' => $banco, 'DB_USERNAME' => 'root', 'DB_PASSWORD' => '',
    ]);
    $b = proc_open([PHP_BINARY, $raiz."/tests/dados-gerenciais/{$bateria}.php"], [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR], $pipes, $raiz, $env);
    fclose($pipes[0]);
    $resultados[$bateria] = proc_close($b) === 0;
    $pdo->exec("DROP DATABASE `{$banco}`");
}

// Simulações dos workflows do n8n (Node), se houver node no PATH.
$node = trim((string) shell_exec(DG_WIN ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));
if ($node !== '') {
    foreach (['simular.mjs' => 'coleta-municipio.json', 'simular-uf.mjs' => 'coleta-uf.json'] as $script => $wf) {
        echo "
▶ Simulação n8n · {$wf}
";
        $b = proc_open(['node', $raiz.'/tests/dados-gerenciais/n8n/'.$script, $raiz.'/docs/dados-gerenciais/n8n/'.$wf], [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR], $pipes, $raiz);
        fclose($pipes[0]);
        $resultados['n8n '.$wf] = proc_close($b) === 0;
    }
} else {
    echo '
(node não encontrado: simulações do n8n puladas)
';
}

echo '
';
foreach ($resultados as $nome => $okb) {
    echo ($okb ? 'OK     ' : 'FALHOU ').$nome.'
';
}
exit(in_array(false, $resultados, true) ? 1 : 0);
