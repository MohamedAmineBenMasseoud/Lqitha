<?php
/**
 * L'auteur marque son annonce comme résolue (objet récupéré en dehors de Lqitha).
 */
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';

// Action seulement en POST, avec vérification du jeton CSRF
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
csrf_check();

// Recherche de l'annonce
$id = (int) ($_POST['id'] ?? 0);
$stmt = $pdo->prepare('SELECT user_id, status FROM posts WHERE id = :id');
$stmt->execute(['id' => $id]);
$post = $stmt->fetch();

// Seul l'auteur peut clôturer son annonce
if (!$post || (int) $post['user_id'] !== (int) $currentUser['id']) {
    http_response_code(403);
    flash('danger', 'Action non autorisée.');
    redirect('index.php');
}

// Transaction : l'annonce et les réclamations sont mises à jour ensemble
if ($post['status'] === 'ouvert') {
    $pdo->beginTransaction();
    $pdo->prepare("UPDATE posts SET status = 'rendu' WHERE id = :id")->execute(['id' => $id]);

    // Les discussions encore ouvertes sur cette annonce sont prévenues puis fermées
    $stmt = $pdo->prepare("SELECT id FROM claims WHERE post_id = :id AND status = 'acceptee'");
    $stmt->execute(['id' => $id]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $claimId) {
        $pdo->prepare("INSERT INTO messages (claim_id, sender_id, kind, body) VALUES (:claim, NULL, 'system', :body)")
            ->execute(['claim' => $claimId, 'body' => "L'annonce a été clôturée par son auteur (objet récupéré en dehors de Lqitha). Merci pour votre aide !"]);
    }
    // Toutes les demandes encore ouvertes passent en « refusée »
    $pdo->prepare("UPDATE claims SET status = 'refusee' WHERE post_id = :id AND status IN ('en_attente', 'acceptee')")->execute(['id' => $id]);

    $pdo->commit();
    flash('success', 'Annonce marquée comme résolue. Tant mieux ! 🎉');
}

redirect("posts/details.php?id=$id");
