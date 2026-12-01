<?php
/**
 * Point d'entrée commun : inclus au tout début de chaque page.
 * Démarre la session, ouvre la connexion PDO et charge les fonctions.
 */

date_default_timezone_set('Africa/Tunis');

// Constantes de l'application
define('APP_NAME', 'Lqitha');
define('ROOT_DIR', dirname(__DIR__));
define('UPLOAD_DIR', ROOT_DIR . '/uploads/');
define('MAX_UPLOAD_SIZE', 3 * 1024 * 1024);   // 3 Mo
define('POINTS_PER_RETURN', 10);              // points gagnés par le héros qui rend un objet
define('MATCH_RADIUS_KM', 3);                 // rayon de recherche des correspondances
define('PER_PAGE', 9);                        // annonces par page
define('MAX_LOGIN_ATTEMPTS', 5);              // tentatives avant blocage (5 minutes)
define('REMEMBER_COOKIE', 'lqitha_remember'); // cookie « Se souvenir de moi »
define('REMEMBER_DAYS', 7);                   // durée glissante : repoussée à chaque visite

/*
 * Adresse de base de l'application (ex. "/lqitha" sous WAMP, "" à la racine d'un serveur).
 * Les pages sont rangées dans des dossiers (posts/, chat/, admin/...) : la balise <base href>
 * du layout et la fonction redirect() s'appuient sur BASE_URL pour que tous les liens
 * relatifs ("posts/details.php?id=3") partent toujours de la racine du projet.
 */
$scriptFile = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
$rootReal = realpath(ROOT_DIR) ?: ROOT_DIR;
$relative = '';
if ($scriptFile !== '' && stripos($scriptFile, $rootReal) === 0) {
    $relative = str_replace('\\', '/', substr($scriptFile, strlen($rootReal)));   // ex. "/posts/details.php"
}
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$baseUrl = ($relative !== '' && str_ends_with($scriptName, $relative))
    ? substr($scriptName, 0, -strlen($relative))
    : rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
define('BASE_URL', $baseUrl);                     // ex. "/lqitha"
define('CURRENT_PAGE', ltrim($relative, '/'));    // ex. "posts/details.php" (lien actif du menu)
unset($scriptFile, $rootReal, $relative, $scriptName, $baseUrl);

// Cookie de session sécurisé (inaccessible au JavaScript, protégé contre le CSRF inter-sites)
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once ROOT_DIR . '/config/dbconnect.php';
require_once __DIR__ . '/functions.php';

// « Se souvenir de moi » : sans session ouverte, on tente la reconnexion par cookie ;
// avec une session, on repousse l'échéance de 7 jours (fenêtre glissante).
if (!is_logged_in()) {
    remember_login($pdo);
} else {
    remember_touch($pdo);
}
