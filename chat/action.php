<?php
/**
 * Actions de discussion (POST + jeton CSRF) :
 *   send           message texte et/ou photo
 *   meetup         proposition de rendez-vous
 *   meetup_answer  accepter / refuser un rendez-vous
 *   cancel         "Ce n'est pas le bon objet" (ferme cette discussion)
 *   received       l'auteur confirme que l'objet a réellement été remis (clôture l'annonce)
 * Répond en JSON pour les appels fetch(), sinon redirige (fonctionne aussi sans JavaScript).
 */
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';
require ROOT_DIR . '/includes/chat.php';

// Appel en fetch() (JSON) ou formulaire classique ?
$wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

/** Termine la requête : JSON (fetch) ou message flash + redirection. */
function respond(bool $ok, string $message, int $claimId, bool $json): void
{
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        if (!$ok) {
            http_response_code(422);
        }
        echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($message !== '') {
        flash($ok ? 'success' : 'danger', $message);
    }
    redirect($claimId ? "chat/messages.php?c=$claimId" : 'chat/messages.php');
}

// Action seulement en POST, avec vérification du jeton CSRF
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('chat/messages.php');
}
csrf_check();

// Discussion concernée et action demandée
$userId = (int) $currentUser['id'];
$claimId = (int) ($_POST['claim_id'] ?? 0);
$action = $_POST['action'] ?? '';

// L'utilisateur doit participer à la discussion, et celle-ci doit être encore ouverte
$conv = get_conversation($pdo, $claimId, $userId);
if (!$conv) {
    respond(false, 'Discussion introuvable.', 0, $wantsJson);
}
if (!$conv['can_write']) {
    respond(false, 'Cette discussion est fermée.', $claimId, $wantsJson);
}

// Traitement selon l'action demandée
switch ($action) {
    /* ---------------------------------------------------------------- */
    case 'send':
        // Texte du message (facultatif si une photo est jointe)
        $body = test_input($_POST['body'] ?? '');
        if (str_len($body) > 2000) {
            respond(false, 'Message trop long (2000 caractères maximum).', $claimId, $wantsJson);
        }
        // Photo privée, rangée dans uploads/chat (accès direct interdit par .htaccess)
        $photo = upload_image($_FILES['photo'] ?? null, 'chat', $uploadError);
        if ($uploadError) {
            respond(false, $uploadError, $claimId, $wantsJson);
        }
        // Il faut au moins un texte ou une photo
        if ($body === '' && !$photo) {
            respond(false, 'Écrivez un message ou ajoutez une photo.', $claimId, $wantsJson);
        }
        // Enregistrement du message (NULL si pas de texte)
        $pdo->prepare("INSERT INTO messages (claim_id, sender_id, kind, body, photo) VALUES (:claim, :sender, 'text', :body, :photo)")
            ->execute(['claim' => $claimId, 'sender' => $userId, 'body' => $body !== '' ? $body : null, 'photo' => $photo]);
        respond(true, '', $claimId, $wantsJson);
        break;

    /* ---------------------------------------------------------------- */
    case 'meetup':
        // Date au format du champ <input type="datetime-local">, lieu et petit mot facultatif
        $when = date_create_from_format('Y-m-d\TH:i', (string) ($_POST['meetup_at'] ?? ''));
        $place = test_input($_POST['meetup_place'] ?? '');
        $note = test_input($_POST['body'] ?? '');

        // Le rendez-vous doit être dans le futur, et au plus dans 60 jours
        if (!$when || $when < date_create('-5 minutes') || $when > date_create('+60 days')) {
            respond(false, 'Choisissez une date et une heure à venir (dans les 60 prochains jours).', $claimId, $wantsJson);
        }
        if (str_len($place) < 3 || str_len($place) > 150) {
            respond(false, 'Indiquez le lieu du rendez-vous (3 à 150 caractères).', $claimId, $wantsJson);
        }
        if (str_len($note) > 500) {
            respond(false, 'Le petit mot est trop long (500 caractères maximum).', $claimId, $wantsJson);
        }
        // Enregistrement de la proposition (statut « propose » en attente de réponse)
        $pdo->prepare(
            "INSERT INTO messages (claim_id, sender_id, kind, body, meetup_at, meetup_place, meetup_status)
             VALUES (:claim, :sender, 'meetup', :body, :at, :place, 'propose')"
        )->execute([
            'claim'  => $claimId,
            'sender' => $userId,
            'body'   => $note !== '' ? $note : null,
            'at'     => $when->format('Y-m-d H:i:00'),
            'place'  => $place,
        ]);
        respond(true, '', $claimId, $wantsJson);
        break;

    /* ---------------------------------------------------------------- */
    case 'meetup_answer':
        // Proposition concernée et réponse (accepter ou refuser)
        $messageId = (int) ($_POST['message_id'] ?? 0);
        $accept = ($_POST['answer'] ?? '') === 'accept';

        // La proposition doit appartenir à cette discussion
        $stmt = $pdo->prepare("SELECT * FROM messages WHERE id = :id AND claim_id = :claim AND kind = 'meetup'");
        $stmt->execute(['id' => $messageId, 'claim' => $claimId]);
        $meetup = $stmt->fetch();

        // On ne répond qu'une fois, et pas à sa propre proposition
        if (!$meetup || $meetup['meetup_status'] !== 'propose') {
            respond(false, 'Cette proposition a déjà reçu une réponse.', $claimId, $wantsJson);
        }
        if ((int) $meetup['sender_id'] === $userId) {
            respond(false, 'Vous ne pouvez pas répondre à votre propre proposition.', $claimId, $wantsJson);
        }

        // Transaction : nouveau statut du rendez-vous + message système dans la discussion
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE messages SET meetup_status = :status WHERE id = :id')
            ->execute(['status' => $accept ? 'accepte' : 'refuse', 'id' => $messageId]);
        add_system_message($pdo, $claimId, $accept
            ? 'Rendez-vous confirmé : ' . fr_date($meetup['meetup_at'], true) . ' — ' . $meetup['meetup_place'] . '.'
            : $currentUser['prenom'] . ' a refusé le rendez-vous proposé. Proposez un autre créneau !');
        $pdo->commit();
        respond(true, '', $claimId, $wantsJson);
        break;

    /* ---------------------------------------------------------------- */
    case 'cancel':
        // « Ce n'est pas le bon objet » (includes/chat.php)
        if (!$conv['can_cancel'] || !cancel_handover($pdo, $conv, $currentUser)) {
            respond(false, 'Cette discussion ne peut plus être annulée.', $claimId, $wantsJson);
        }
        respond(true, 'Discussion fermée : l\'annonce reste ouverte pour les autres demandes.', $claimId, $wantsJson);
        break;

    /* ---------------------------------------------------------------- */
    case 'received':
        // Seul l'auteur de l'annonce confirme que l'objet a réellement été remis
        if (!$conv['can_confirm']) {
            respond(false, 'Seul l\'auteur de l\'annonce peut confirmer la remise.', $claimId, $wantsJson);
        }
        // Clôture de l'annonce et attribution des points (transaction dans includes/chat.php)
        if (!confirm_received($pdo, $conv)) {
            respond(false, 'Cette annonce est déjà clôturée.', $claimId, $wantsJson);
        }
        respond(true, '🎉 Remise confirmée : l\'annonce est clôturée. Merci !', $claimId, $wantsJson);
        break;

    // Action inconnue
    default:
        respond(false, 'Action inconnue.', $claimId, $wantsJson);
}
