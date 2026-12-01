<?php
/**
 * API JSON de recherche en direct (appelée en AJAX avec fetch() depuis index.php).
 * Retourne : { total, page, pages, html }
 */
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/posts.php';

// Réponse au format JSON
header('Content-Type: application/json; charset=utf-8');

// Réservé aux membres connectés
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentification requise.']);
    exit;
}

// Rôle de l'utilisateur : seuls les administrateurs peuvent lister les annonces "rendu"
$stmt = $pdo->prepare('SELECT id, role FROM users WHERE id = :id');
$stmt->execute(['id' => current_user_id()]);
$currentUser = $stmt->fetch();
if (!$currentUser) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentification requise.']);
    exit;
}

// Filtres reçus en GET et recherche paginée
$filters = parse_filters($_GET, $currentUser['role'] === 'admin');
$result = search_posts($pdo, $filters, max(1, (int) ($_GET['page'] ?? 1)));

// On réutilise la même vue PHTML que la page normale
ob_start();
include ROOT_DIR . '/views/partials/post_list.phtml';
$html = ob_get_clean();

// Réponse envoyée au script de recherche en direct (assets/js/app.js)
echo json_encode([
    'total' => $result['total'],
    'page'  => $result['page'],
    'pages' => $result['pages'],
    'url'   => filters_url($filters, $result['page']),
    'html'  => $html,
], JSON_UNESCAPED_UNICODE);
