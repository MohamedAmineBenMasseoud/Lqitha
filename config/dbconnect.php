<?php
/**
 * Connexion à la base de données avec PDO.
 * Ce fichier est inclus (une seule fois) par includes/bootstrap.php.
 */

require_once __DIR__ . '/env.php';

// Définition des constantes de connexion (variables d'environnement en prod/cloud, valeurs WAMP par défaut)
$dbConfig = db_resolve_config();

define('DB_HOST', $dbConfig['host']);
define('DB_PORT', $dbConfig['port']);      // WAMP : 3306 pour MySQL, 3307 pour MariaDB
define('DB_NAME', $dbConfig['name']);
define('DB_USER', $dbConfig['user']);
define('DB_PASS', $dbConfig['pass']);

$pdoOptions = [];
if ($dbConfig['ssl_ca'] !== '' && defined('PDO::MYSQL_ATTR_SSL_CA')) {
    $pdoOptions[PDO::MYSQL_ATTR_SSL_CA] = $dbConfig['ssl_ca'];
}
unset($dbConfig);

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        $pdoOptions
    );
    // Traitement des erreurs par exceptions
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // Fetch par défaut : tableau associatif
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    // Fuseau horaire de la Tunisie (UTC+1) pour NOW(), CURDATE()...
    $pdo->exec("SET time_zone = '+01:00'");
} catch (PDOException $e) {
    http_response_code(500);
    die('Erreur de connexion à la base de données : ' . $e->getMessage());
}
