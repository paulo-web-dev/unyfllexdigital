<?php

/*
|--------------------------------------------------------------------------
| Orquestrador das baterias do módulo Fornecedores
|--------------------------------------------------------------------------
| php tests/fornecedores/rodar.php [opções]      (documentação: docs/fornecedores/TESTES.md)
|
|   --banco=ambos|sqlite|isolado   padrão: ambos
|   --suite=todas|fase1|fase2|fase3|fase3b|lp|propostas|pagamentos|contatos|webhook|n8n  padrão: todas
|   --etapas=enriquecimento,leads  só na fase2 (padrão: todas, em ordem)
|   --mysql-bin=DIR                pasta do mysqld (MySQL 8 de preferência; MariaDB também serve)
|                                  padrão: $FORN_TESTE_MYSQL_BIN, C:\xampp\mysql\bin, PATH
|
| NUNCA usa o banco do .env. Cria um SQLite vazio no diretório temporário e/ou SOBE UM
| SERVIDOR PRÓPRIO (datadir temporário, 127.0.0.1, porta livre ≠ 3306, sql_mode de produção),
| com um banco forn_teste_XXXXXXXX por suíte marcado com uma chave aleatória. As baterias
| (_bootstrap.php) recusam rodar em qualquer outra conexão. Tudo é apagado no fim.
*/

if (PHP_SAPI !== 'cli') {
    exit("Somente linha de comando.\n");
}

const FORN_SQL_MODE = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';
const FORN_WIN = PHP_OS_FAMILY === 'Windows';

$raiz = realpath(__DIR__.'/../..');
$opt = getopt('', ['banco:', 'suite:', 'etapas:', 'mysql-bin:', 'ajuda']);
if (isset($opt['ajuda'])) {
    echo file_get_contents(__FILE__, false, null, 0, 1400);
    exit(0);
}
$banco = $opt['banco'] ?? 'ambos';
$suite = $opt['suite'] ?? 'todas';
if (! in_array($banco, ['ambos', 'sqlite', 'isolado'], true) || ! in_array($suite, ['todas', 'fase1', 'fase2', 'fase3', 'fase3b', 'lp', 'propostas', 'pagamentos', 'contatos', 'webhook', 'n8n'], true)) {
    fwrite(STDERR, "Opção inválida. Use --banco=ambos|sqlite|isolado e --suite=todas|fase1|fase2|fase3|fase3b|lp|propostas|pagamentos|contatos|webhook|n8n\n");
    exit(2);
}
$suites = $suite === 'todas' ? ['fase1', 'fase2', 'fase3', 'fase3b', 'lp', 'propostas', 'pagamentos', 'contatos', 'webhook'] : ($suite === 'n8n' ? [] : [$suite]);
$etapas = $opt['etapas'] ?? '';

$resultados = [];
$falhou = false;

function hexa(int $bytes): string
{
    return bin2hex(random_bytes($bytes));
}

function msg(string $t): void
{
    echo "\n\033[1m▶ {$t}\033[0m\n";
}

/** Roda uma bateria num processo PHP separado, com o ambiente de teste. */
function rodarBateria(string $script, array $env): int
{
    global $raiz, $etapas;
    $base = getenv();
    $env += [
        'APP_ENV' => 'testing', 'MAIL_MAILER' => 'array', 'SESSION_DRIVER' => 'array',
        'CACHE_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'FORN_TESTE_ETAPAS' => $etapas,
    ];
    $p = proc_open([PHP_BINARY, $script], [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR], $pipes, $raiz, array_merge($base, $env));
    fclose($pipes[0]);

    return proc_close($p);
}

// ------------------------------------------------------------------ SQLite temporário
function rodarSqlite(string $suite): int
{
    global $raiz;
    $arq = sys_get_temp_dir().DIRECTORY_SEPARATOR.'forn_teste_'.hexa(4).'.sqlite';
    touch($arq);
    try {
        return rodarBateria($raiz."/tests/fornecedores/{$suite}.php", [
            'FORN_TESTE_MODO' => 'sqlite', 'FORN_TESTE_SQLITE' => $arq,
            'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $arq, 'DB_HOST' => '127.0.0.254', 'DB_PORT' => '1',
        ]);
    } finally {
        @unlink($arq);
    }
}

// ------------------------------------------------------------------ servidor isolado
function acharMysqld(?string $dir): ?string
{
    $exe = FORN_WIN ? 'mysqld.exe' : 'mysqld';
    $candidatos = array_filter([$dir, getenv('FORN_TESTE_MYSQL_BIN') ?: null, FORN_WIN ? 'C:\\xampp\\mysql\\bin' : null, '/usr/sbin', '/usr/bin', '/usr/local/mysql/bin', '/opt/homebrew/bin', '/usr/local/bin']);
    foreach ($candidatos as $d) {
        if (is_file($d.DIRECTORY_SEPARATOR.$exe)) {
            return realpath($d.DIRECTORY_SEPARATOR.$exe);
        }
    }
    $achado = trim((string) shell_exec(FORN_WIN ? 'where mysqld 2>NUL' : 'command -v mysqld 2>/dev/null'));

    return $achado !== '' ? strtok($achado, "\r\n") : null;
}

function portaLivre(): int
{
    do {
        $s = stream_socket_server('tcp://127.0.0.1:0', $en, $es);
        $porta = (int) substr(strrchr(stream_socket_get_name($s, false), ':'), 1);
        fclose($s);
    } while ($porta === 3306);

    return $porta;
}

function apagarDir(string $d): void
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

/** Sobe um servidor descartável. Retorna ['proc','porta','base','pdo','versao']. */
function subirServidor(string $mysqld): array
{
    $versao = trim((string) shell_exec(escapeshellarg($mysqld).' --version'));
    $maria = stripos($versao, 'mariadb') !== false;
    $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'forn_teste_mysql_'.hexa(4);
    $dados = $base.DIRECTORY_SEPARATOR.'data';
    $log = $base.DIRECTORY_SEPARATOR.'servidor.log';
    mkdir($base, 0700, true);
    $porta = portaLivre();
    $bin = dirname($mysqld);

    // Inicializa o datadir
    if ($maria) {
        $install = null;
        foreach (['mariadb-install-db', 'mysql_install_db'] as $n) {
            foreach ([$bin, $bin.'/../scripts', '/usr/bin'] as $d) {
                $c = $d.DIRECTORY_SEPARATOR.$n.(FORN_WIN ? '.exe' : '');
                if (is_file($c)) {
                    $install = $c;
                    break 2;
                }
            }
        }
        if (! $install) {
            throw new RuntimeException('mariadb-install-db/mysql_install_db não encontrado junto do mysqld.');
        }
        $cmd = FORN_WIN
            ? [$install, "--datadir={$dados}", "--port={$porta}"]
            : [$install, '--no-defaults', "--datadir={$dados}", '--auth-root-authentication-method=normal', '--skip-test-db', "--basedir=".dirname($bin)];
    } else {
        $cmd = [$mysqld, '--no-defaults', '--initialize-insecure', "--datadir={$dados}"];
    }
    $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes);
    fclose($pipes[0]);
    if (proc_close($p) !== 0) {
        throw new RuntimeException("Falha ao inicializar o datadir. Log: {$log}");
    }

    // Sobe o servidor
    $args = [$mysqld];
    $args[] = ($maria && FORN_WIN && is_file($dados.'/my.ini')) ? "--defaults-file={$dados}".DIRECTORY_SEPARATOR.'my.ini' : '--no-defaults';
    array_push($args, "--datadir={$dados}", "--port={$porta}", '--bind-address=127.0.0.1', '--sql-mode='.FORN_SQL_MODE);
    if (! FORN_WIN) {
        array_push($args, "--socket={$base}/mysqld.sock", "--pid-file={$base}/mysqld.pid");
        if (function_exists('posix_getuid') && posix_getuid() === 0) {
            $args[] = '--user=root';
        }
    }
    if (! $maria) {
        $args[] = '--mysqlx=OFF';
    }
    $proc = proc_open($args, [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes);
    fclose($pipes[0]);

    $pdo = null;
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
        @proc_terminate($proc);
        throw new RuntimeException("O servidor isolado não subiu. Últimas linhas do log ({$log}):\n".implode("\n", array_slice(file($log) ?: [], -15)));
    }
    $pdo->exec("SET GLOBAL sql_mode = '".FORN_SQL_MODE."'");

    return ['proc' => $proc, 'porta' => $porta, 'base' => $base, 'pdo' => $pdo, 'versao' => $versao, 'modo' => $pdo->query('SELECT @@GLOBAL.sql_mode')->fetchColumn()];
}

function descerServidor(?array $s): void
{
    if (! $s) {
        return;
    }
    try {
        $s['pdo']->exec('SHUTDOWN');
    } catch (Throwable) {
    }
    for ($i = 0; $i < 60 && proc_get_status($s['proc'])['running']; $i++) {
        usleep(500000);
    }
    if (proc_get_status($s['proc'])['running']) {
        proc_terminate($s['proc']);
        usleep(1000000);
    }
    apagarDir($s['base']);
}

function rodarIsolado(array $s, string $suite): int
{
    global $raiz;
    $banco = 'forn_teste_'.hexa(4);
    $chave = hexa(16);
    $s['pdo']->exec("CREATE DATABASE `{$banco}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $s['pdo']->exec("CREATE TABLE `{$banco}`.forn_teste_marcador (chave CHAR(32) NOT NULL)");
    $s['pdo']->prepare("INSERT INTO `{$banco}`.forn_teste_marcador (chave) VALUES (?)")->execute([$chave]);

    return rodarBateria($raiz."/tests/fornecedores/{$suite}.php", [
        'FORN_TESTE_MODO' => 'isolado', 'FORN_TESTE_HOST' => '127.0.0.1', 'FORN_TESTE_PORTA' => (string) $s['porta'],
        'FORN_TESTE_BANCO' => $banco, 'FORN_TESTE_CHAVE' => $chave,
        'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) $s['porta'], 'DB_DATABASE' => $banco,
        'DB_USERNAME' => 'root', 'DB_PASSWORD' => '',
    ]);
}

// ------------------------------------------------------------------ execução
if (in_array($banco, ['ambos', 'sqlite'], true)) {
    foreach ($suites as $su) {
        msg("{$su} · SQLite temporário");
        $rc = rodarSqlite($su);
        $resultados["{$su} · sqlite"] = $rc;
        $falhou = $falhou || $rc !== 0;
    }
}

if (in_array($banco, ['ambos', 'isolado'], true) && $suites) {
    $mysqld = acharMysqld($opt['mysql-bin'] ?? null);
    if (! $mysqld) {
        fwrite(STDERR, "\nmysqld não encontrado. Informe --mysql-bin=PASTA (MySQL 8 de preferência) ou rode só --banco=sqlite.\n");
        exit(2);
    }
    $servidor = null;
    register_shutdown_function(function () use (&$servidor) {
        descerServidor($servidor);
    });
    try {
        $servidor = subirServidor($mysqld);
        msg("Servidor isolado: {$servidor['versao']} · 127.0.0.1:{$servidor['porta']} · sql_mode={$servidor['modo']}");
        if (stripos($servidor['versao'], 'mariadb') !== false) {
            echo "  (MariaDB: a regra ONLY_FULL_GROUP_BY é mais frouxa que a do MySQL 8; a trava _guarda_sql.php cobre a diferença.)\n";
        }
        foreach ($suites as $su) {
            msg("{$su} · servidor isolado");
            $rc = rodarIsolado($servidor, $su);
            $resultados["{$su} · isolado"] = $rc;
            $falhou = $falhou || $rc !== 0;
        }
    } catch (Throwable $e) {
        fwrite(STDERR, "\nFalha no servidor isolado: ".$e->getMessage()."\n");
        $resultados['servidor isolado'] = 1;
        $falhou = true;
    } finally {
        descerServidor($servidor);
        $servidor = null;
    }
}

if ($suite === 'todas' || $suite === 'n8n') {
    $node = trim((string) shell_exec(FORN_WIN ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));
    if ($node === '') {
        echo "\n(node não encontrado: simulações dos workflows n8n puladas)\n";
    } else {
        msg('Workflows n8n (simulação)');
        $p = proc_open(['node', $raiz.'/tests/fornecedores/n8n/simular.mjs'], [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR], $pipes, $raiz);
        fclose($pipes[0]);
        $rc = proc_close($p);
        $resultados['n8n · simulação'] = $rc;
        $falhou = $falhou || $rc !== 0;
    }
}

echo "\n\033[1mResumo\033[0m\n";
foreach ($resultados as $nome => $rc) {
    echo '  '.($rc === 0 ? 'OK    ' : 'FALHOU').' '.$nome."\n";
}
exit($falhou ? 1 : 0);
