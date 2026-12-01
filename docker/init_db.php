<?php
/**
 * Script d'initialisation exécuté au démarrage du conteneur Docker.
 * Attend que MySQL/MariaDB réponde, puis importe database/lqitha.sql si la table "users" n'existe pas encore.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/env.php';

$cfg = db_resolve_config();

// Ne rien tenter si aucun hôte distant/conteneur n'est configuré
if ($cfg['host'] === 'localhost' && getenv('DB_HOST') === false && getenv('MYSQLHOST') === false) {
    exit(0);
}

$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $cfg['host'], $cfg['port'], $cfg['name']);
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
if ($cfg['ssl_ca'] !== '' && defined('PDO::MYSQL_ATTR_SSL_CA')) {
    $options[PDO::MYSQL_ATTR_SSL_CA] = $cfg['ssl_ca'];
}

$pdo = null;
for ($attempt = 1; $attempt <= 20; $attempt++) {
    try {
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], $options);
        break;
    } catch (PDOException $e) {
        fwrite(STDERR, "[lqitha-init] Waiting for MySQL ({$attempt}/20): {$e->getMessage()}\n");
        sleep(2);
    }
}

if (!$pdo) {
    fwrite(STDERR, "[lqitha-init] Could not connect to MySQL; skipping auto-import.\n");
    exit(0);
}

$exists = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
if ($exists !== false) {
    exit(0);
}

$sqlFile = dirname(__DIR__) . '/database/lqitha.sql';
if (!is_file($sqlFile)) {
    exit(0);
}

$sql = file_get_contents($sqlFile);
if ($sql === false) {
    exit(1);
}

// Adapter le dump pour une base déjà créée par l'hébergeur / le conteneur
$sql = preg_replace('/^\s*(DROP\s+DATABASE|CREATE\s+DATABASE|USE)\b[^;]*;\s*$/mi', '', $sql);

$tmpFile = tempnam(sys_get_temp_dir(), 'lqitha_sql_');
file_put_contents($tmpFile, $sql);

$cmd = sprintf(
    'mysql --host=%s --port=%s --user=%s --default-character-set=utf8mb4 %s %s < %s',
    escapeshellarg($cfg['host']),
    escapeshellarg($cfg['port']),
    escapeshellarg($cfg['user']),
    $cfg['ssl_ca'] !== '' ? '--ssl-ca=' . escapeshellarg($cfg['ssl_ca']) : '',
    escapeshellarg($cfg['name']),
    escapeshellarg($tmpFile)
);

$env = $_ENV;
if ($cfg['pass'] !== '') {
    $env['MYSQL_PWD'] = $cfg['pass'];
}

$proc = proc_open($cmd, [1 => STDOUT, 2 => STDERR], $pipes, null, $env);
$exitCode = is_resource($proc) ? proc_close($proc) : 1;
@unlink($tmpFile);

if ($exitCode === 0) {
    fwrite(STDOUT, "[lqitha-init] Imported database/lqitha.sql into {$cfg['name']}.\n");
} else {
    fwrite(STDERR, "[lqitha-init] Failed to import database/lqitha.sql (exit {$exitCode}).\n");
}
exit($exitCode);
