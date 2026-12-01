<?php
/**
 * Déconnexion : destruction complète de la session puis retour à la page de connexion.
 */

require __DIR__ . '/../includes/bootstrap.php';

// Déconnexion uniquement par formulaire POST (protégé par jeton CSRF)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
csrf_check();

// On oublie aussi cet appareil (jeton « Se souvenir de moi » supprimé de la base, cookie effacé)
remember_forget($pdo);

// Suppression des variables de session, du cookie et de la session côté serveur
$_SESSION = [];
$params = session_get_cookie_params();
setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
session_destroy();

redirect('auth/login.php');
