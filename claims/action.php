<?php
/**
 * Acceptation / refus d'une demande (réclamation) par l'auteur de l'annonce.
 * Accepter ouvre une discussion privée ; plusieurs demandes peuvent être acceptées en parallèle.
 */
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';

// Action seulement en POST, avec vérification du jeton CSRF
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
csrf_check();

// Réclamation concernée et action demandée (accept / refuse)
$claimId = (int) ($_POST['claim_id'] ?? 0);
$action = $_POST['action'] ?? '';

// On charge la réclamation avec l'auteur et l'état de l'annonce
$stmt = $pdo->prepare(
    'SELECT c.*, p.user_id AS owner_id, p.type AS post_type, p.status AS post_status
     FROM claims c JOIN posts p ON p.id = c.post_id
     WHERE c.id = :id'
);
$stmt->execute(['id' => $claimId]);
$claim = $stmt->fetch();

// Seul l'auteur de l'annonce peut accepter ou refuser
if (!$claim || (int) $claim['owner_id'] !== (int) $currentUser['id']) {
    http_response_code(403);
    flash('danger', 'Action non autorisée.');
    redirect('index.php');
}

// Page de retour : la section « réclamations » de l'annonce
$back = 'posts/details.php?id=' . (int) $claim['post_id'] . '#claims';

// Une demande déjà traitée (ou une annonce déjà clôturée) ne peut plus changer
if ($claim['status'] !== 'en_attente' || $claim['post_status'] !== 'ouvert') {
    flash('info', 'Cette réclamation a déjà été traitée.');
    redirect($back);
}

// Refus : la demande passe simplement en « refusée »
if ($action === 'refuse') {
    $pdo->prepare("UPDATE claims SET status = 'refusee' WHERE id = :id")->execute(['id' => $claimId]);
    flash('info', 'Réclamation refusée.');
    redirect($back);
}

if ($action === 'accept') {
    // Accepter = ouvrir une discussion pour vérifier l'objet et organiser la remise.
    // L'annonce RESTE OUVERTE (les autres demandes restent en attente) : elle ne sera clôturée
    // que lorsque l'auteur confirmera avoir réellement remis / récupéré l'objet (chat/action.php "received").
    // Transaction : la demande acceptée et le premier message système sont enregistrés ensemble
    $pdo->beginTransaction();
    $pdo->prepare("UPDATE claims SET status = 'acceptee' WHERE id = :id AND status = 'en_attente'")
        ->execute(['id' => $claimId]);
    $pdo->prepare("INSERT INTO messages (claim_id, sender_id, kind, body) VALUES (:claim, NULL, 'system', :body)")
        ->execute([
            'claim' => $claimId,
            'body'  => $claim['post_type'] === 'perdu'
                ? "Demande acceptée ! Vérifiez ensemble que c'est bien l'objet et organisez la remise. Une fois l'objet récupéré, l'auteur de l'annonce le confirmera ici."
                : "Demande acceptée ! Vérifiez ensemble que c'est bien l'objet et organisez la remise. Une fois l'objet rendu, l'auteur de l'annonce le confirmera ici.",
        ]);
    $pdo->commit();

    flash('success', '💬 Demande acceptée : la discussion est ouverte. Confirmez la remise ici une fois l\'objet ' . ($claim['post_type'] === 'perdu' ? 'récupéré.' : 'rendu.'));
    redirect("chat/messages.php?c=$claimId");
}

redirect($back);
