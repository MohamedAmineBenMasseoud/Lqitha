<?php
/**
 * Suppression d'une annonce (auteur ou administrateur).
 * Requête POST + jeton CSRF : un simple lien ne peut pas supprimer une annonce.
 */
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';

// Accès direct par l'URL (GET) refusé
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
csrf_check();

// Recherche de l'annonce à supprimer
$id = (int) ($_POST['id'] ?? 0);
$stmt = $pdo->prepare('SELECT id, user_id, photo FROM posts WHERE id = :id');
$stmt->execute(['id' => $id]);
$post = $stmt->fetch();

if (!$post) {
    flash('warning', 'Annonce introuvable.');
    redirect('index.php');
}
// Seul l'auteur ou un administrateur peut supprimer
if ((int) $post['user_id'] !== (int) $currentUser['id'] && !is_admin()) {
    http_response_code(403);
    flash('danger', 'Vous ne pouvez supprimer que vos propres annonces.');
    redirect('index.php');
}

// Photos des discussions liées à l'annonce (à supprimer du disque après la suppression en base)
$stmt = $pdo->prepare(
    'SELECT m.photo FROM messages m JOIN claims c ON c.id = m.claim_id
     WHERE c.post_id = :id AND m.photo IS NOT NULL'
);
$stmt->execute(['id' => $id]);
$chatPhotos = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Les réclamations et les messages liés sont supprimés automatiquement (ON DELETE CASCADE)
$pdo->prepare('DELETE FROM posts WHERE id = :id')->execute(['id' => $id]);
// Suppression des fichiers devenus inutiles (photo de l'annonce et photos du chat)
delete_upload('posts', $post['photo']);
foreach ($chatPhotos as $chatPhoto) {
    delete_upload('chat', $chatPhoto);
}

flash('success', 'Annonce supprimée.');

// Retour vers une page autorisée uniquement
$allowed = ['index.php', 'users/profile.php', 'admin/dashboard.php'];
$back = $_POST['back'] ?? 'index.php';
redirect(in_array($back, $allowed, true) ? $back : 'index.php');
