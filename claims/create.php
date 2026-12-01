<?php
/**
 * Envoi d'une réclamation : "C'est à moi !" (objet trouvé) ou "Je l'ai trouvé !" (objet perdu).
 */
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';
require ROOT_DIR . '/includes/posts.php';

// Action seulement en POST, avec vérification du jeton CSRF
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
csrf_check();

// Annonce réclamée
$postId = (int) ($_POST['post_id'] ?? 0);
$post = find_post($pdo, $postId);
$back = "posts/details.php?id=$postId";

// Vérifications : annonce existante, pas la mienne, encore ouverte
if (!$post) {
    flash('warning', 'Annonce introuvable.');
    redirect('index.php');
}
if ((int) $post['user_id'] === (int) $currentUser['id']) {
    flash('warning', 'Vous ne pouvez pas réclamer votre propre annonce.');
    redirect($back);
}
if ($post['status'] !== 'ouvert') {
    flash('info', 'Cette annonce est déjà résolue.');
    redirect($back);
}

// Réponse à la question secrète et message pour l'auteur
$reponse = test_input($_POST['reponse'] ?? '');
$message = test_input($_POST['message'] ?? '');

// La réponse n'est demandée que si l'annonce a une question secrète
$hasQuestion = $post['type'] === 'trouve' && !empty($post['secret_question']);
if ($hasQuestion && (str_len($reponse) < 1 || str_len($reponse) > 255)) {
    flash('danger', 'Répondez à la question secrète pour prouver que l\'objet est à vous.');
    redirect($back);
}
// Longueur du message
if (str_len($message) < 10 || str_len($message) > 1000) {
    flash('danger', 'Votre message doit contenir entre 10 et 1000 caractères.');
    redirect($back);
}

// Plusieurs personnes peuvent envoyer une demande, et on peut en renvoyer une après un refus ;
// mais pas deux demandes en cours (en attente ou acceptée) sur la même annonce.
$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM claims WHERE post_id = :post AND claimer_id = :user AND status IN ('en_attente', 'acceptee')"
);
$stmt->execute(['post' => $postId, 'user' => $currentUser['id']]);
if ($stmt->fetchColumn() > 0) {
    flash('info', 'Vous avez déjà une demande en cours pour cette annonce.');
    redirect($back);
}

// Enregistrement de la demande (statut « en_attente » par défaut dans la base)
$stmt = $pdo->prepare(
    'INSERT INTO claims (post_id, claimer_id, reponse, message) VALUES (:post, :user, :reponse, :message)'
);
$stmt->execute([
    'post'    => $postId,
    'user'    => $currentUser['id'],
    'reponse' => $hasQuestion ? $reponse : null,
    'message' => $message,
]);
flash('success', 'Demande envoyée ! ' . $post['prenom'] . ' va l\'examiner.');

redirect($back);
