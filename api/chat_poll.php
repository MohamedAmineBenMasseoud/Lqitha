<?php
/**
 * API JSON de rafraîchissement d'une discussion (appelée toutes les 3 s par assets/js/chat.js).
 * GET ?c=<id réclamation>&after=<dernier id reçu>
 * Retourne : nouveaux messages (HTML), propositions de rendez-vous (statut à jour),
 *            rendez-vous épinglé, dernier message lu, état ouvert/fermé.
 */
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/chat.php';

// Réponse en JSON, jamais mise en cache par le navigateur
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Vérification de la session : l'utilisateur doit exister en base
$stmt = $pdo->prepare('SELECT id, prenom, role FROM users WHERE id = :id');
$stmt->execute(['id' => current_user_id()]);
$currentUser = $stmt->fetch();
if (!$currentUser) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentification requise.']);
    exit;
}

csrf_token();             // s'assure que le jeton existe (utilisé dans les boutons des rendez-vous)
session_write_close();    // libère la session : le rafraîchissement ne bloque pas l'envoi des messages

// Paramètres de la requête : discussion demandée et dernier message déjà affiché
$userId = (int) $currentUser['id'];
$claimId = (int) ($_GET['c'] ?? 0);
$after = max(0, (int) ($_GET['after'] ?? 0));

// La discussion doit exister ET l'utilisateur doit y participer
$conv = get_conversation($pdo, $claimId, $userId);
if (!$conv) {
    http_response_code(404);
    echo json_encode(['error' => 'Discussion introuvable.']);
    exit;
}

// Les messages reçus sont marqués comme lus, puis on récupère les nouveaux
mark_read($pdo, $claimId, $userId);
$messages = fetch_messages($pdo, $claimId, $after);

// Propositions de rendez-vous déjà affichées : leur statut a pu changer
$meetups = [];
foreach (fetch_meetups($pdo, $claimId) as $m) {
    if ((int) $m['id'] <= $after) {
        $meetups[] = ['id' => (int) $m['id'], 'html' => render_messages([$m], $conv, $userId)];
    }
}

// Accusés de lecture : plus grand id de MES messages lus par l'autre participant
$stmt = $pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM messages WHERE claim_id = :claim AND sender_id = :me AND read_at IS NOT NULL');
$stmt->execute(['claim' => $claimId, 'me' => $userId]);

// Rendez-vous confirmé épinglé en haut de la discussion (rendu en HTML)
$meetup = confirmed_meetup($pdo, $claimId);
ob_start();
include ROOT_DIR . '/views/partials/chat_pinned.phtml';
$pinned = ob_get_clean();

// Réponse envoyée à assets/js/chat.js
echo json_encode([
    'html'     => render_messages($messages, $conv, $userId),
    'last_id'  => $messages ? (int) end($messages)['id'] : $after,
    'meetups'  => $meetups,
    'pinned'   => $pinned,
    'read_upto' => (int) $stmt->fetchColumn(),
    'open'     => $conv['can_write'],
    'state'    => $conv['claim_status'] . '|' . $conv['post_status'],   // changement -> la page se recharge
], JSON_UNESCAPED_UNICODE);
