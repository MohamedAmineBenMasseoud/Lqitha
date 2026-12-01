<?php
/**
 * API JSON des notifications en direct (appelée toutes les 5 s par assets/js/notifications.js).
 * GET ?m=<dernier message notifié>&c=<dernière réclamation notifiée>   (-1 = premier appel)
 * Retourne : compteurs (messages non lus, réclamations en attente) + nouveaux événements.
 */
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/chat.php';

// Réponse en JSON, jamais mise en cache
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Réservé aux membres connectés
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentification requise.']);
    exit;
}
$userId = current_user_id();
session_write_close();   // lecture seule : ne bloque pas les autres requêtes de l'utilisateur

// Le compte existe-t-il encore ? (il a pu être supprimé par l'administrateur)
$stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id = :id');
$stmt->execute(['id' => $userId]);
if (!$stmt->fetchColumn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentification requise.']);
    exit;
}

// Réclamations en attente pas encore vues sur mes annonces (même calcul que la cloche de la barre de navigation)
$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM claims c JOIN posts p ON p.id = c.post_id
     WHERE p.user_id = :id AND c.status = 'en_attente' AND p.status = 'ouvert' AND c.seen_at IS NULL"
);
$stmt->execute(['id' => $userId]);
$pendingClaims = (int) $stmt->fetchColumn();

// Nouveaux événements depuis les curseurs envoyés par le navigateur (-1 par défaut)
$live = live_events($pdo, $userId, (int) ($_GET['m'] ?? -1), (int) ($_GET['c'] ?? -1));

// Réponse envoyée à assets/js/notifications.js
echo json_encode([
    'unread_messages' => unread_messages_count($pdo, $userId),
    'pending_claims'  => $pendingClaims,
    'last_msg'        => $live['last_msg'],
    'last_claim'      => $live['last_claim'],
    'events'          => $live['events'],
], JSON_UNESCAPED_UNICODE);
