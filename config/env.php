<?php
/**
 * Résolution des paramètres de connexion MySQL/MariaDB.
 * Priorité : variables d'environnement (Docker / PaaS / Codespaces), sinon valeurs WAMP par défaut.
 */
function db_resolve_config(): array
{
    $localFile = __DIR__ . '/local.php';
    if (is_file($localFile)) {
        $local = require $localFile;
        if (is_array($local)) {
            return array_merge([
                'host'   => 'localhost',
                'port'   => '3306',
                'name'   => 'lqitha',
                'user'   => 'root',
                'pass'   => '',
                'ssl_ca' => '',
            ], $local);
        }
    }

    $dbUrl = getenv('MYSQL_URL') ?: (getenv('DATABASE_URL') ?: '');
    $parsed = ($dbUrl !== '' && str_starts_with($dbUrl, 'mysql')) ? parse_url($dbUrl) : false;

    $pass = getenv('DB_PASS');
    if ($pass === false) {
        $pass = getenv('MYSQLPASSWORD');
    }
    if ($pass === false) {
        $pass = isset($parsed['pass']) ? rawurldecode($parsed['pass']) : '';
    }

    $sslCa = getenv('DB_SSL_CA');

    return [
        'host'   => getenv('DB_HOST') ?: (getenv('MYSQLHOST') ?: ($parsed['host'] ?? 'localhost')),
        'port'   => (string) (getenv('DB_PORT') ?: (getenv('MYSQLPORT') ?: ($parsed['port'] ?? '3306'))),
        'name'   => getenv('DB_NAME') ?: (getenv('MYSQLDATABASE') ?: (isset($parsed['path']) && $parsed['path'] !== '/' ? ltrim($parsed['path'], '/') : 'lqitha')),
        'user'   => getenv('DB_USER') ?: (getenv('MYSQLUSER') ?: ($parsed['user'] ?? 'root')),
        'pass'   => $pass,
        'ssl_ca' => ($sslCa !== false && $sslCa !== '') ? $sslCa : '',
    ];
}
