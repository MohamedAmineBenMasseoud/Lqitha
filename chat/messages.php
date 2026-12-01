<?php
/**
 * Discussions : liste de mes conversations + conversation ouverte (chat/messages.php?c=<id réclamation>).
 */
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';
require ROOT_DIR . '/includes/chat.php';

// Liste de toutes mes discussions (colonne de gauche)
$userId = (int) $currentUser['id'];
$conversations = list_conversations($pdo, $userId);

// Discussion ouverte (colonne de droite) : vide tant qu'aucune n'est choisie
$conv = null;
$messages = [];
$meetup = null;
$activeId = (int) ($_GET['c'] ?? 0);

// Une discussion est demandée dans l'URL : on vérifie que j'y participe
if ($activeId > 0) {
    $conv = get_conversation($pdo, $activeId, $userId);
    if (!$conv) {
        flash('warning', 'Cette discussion n\'existe pas ou ne vous concerne pas.');
        redirect('chat/messages.php');
    }
    // On marque ses messages comme lus, puis on charge l'historique et le rendez-vous épinglé
    mark_read($pdo, $activeId, $userId);
    $messages = fetch_messages($pdo, $activeId);
    $meetup = confirmed_meetup($pdo, $activeId);

    // Les messages viennent d'être lus : on met à jour le compteur de la discussion et du badge
    foreach ($conversations as &$c) {
        if ((int) $c['claim_id'] === $activeId) {
            $c['unread'] = 0;
        }
    }
    unset($c);
    $unreadMessages = unread_messages_count($pdo, $userId);
}

// Dernier message affiché : point de départ du rafraîchissement automatique (assets/js/chat.js)
$lastId = $messages ? (int) end($messages)['id'] : 0;
// Variables transmises à la vue ; $pageScripts ajoute le script du chat en bas de page
$title = $conv ? 'Discussion avec ' . $conv['prenom'] : 'Discussions';
$template = 'chat/messages.phtml';
$pageScripts = ['assets/js/chat.js'];
include ROOT_DIR . '/views/layout.phtml';
