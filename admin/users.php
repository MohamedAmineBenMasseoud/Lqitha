<?php
/**
 * Administration : liste des membres, recherche, changement de rôle et suppression de compte.
 */

// Initialisation, accès réservé aux administrateurs
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/admin.php';

/* ---------------------- Actions (POST) ---------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // Membre concerné et action demandée
    $userId = (int) ($_POST['user_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    // Protection : l'administrateur ne peut pas se retirer ses droits ni se supprimer
    if ($userId === (int) $currentUser['id']) {
        flash('warning', 'Vous ne pouvez pas modifier votre propre compte depuis cette page.');
        redirect('admin/users.php');
    }

    // Membre ciblé
    $stmt = $pdo->prepare('SELECT id, prenom, role, avatar FROM users WHERE id = :id');
    $stmt->execute(['id' => $userId]);
    $target = $stmt->fetch();

    if (!$target) {
        flash('warning', 'Utilisateur introuvable.');
        // Bascule du rôle : user <-> admin
    } elseif ($action === 'toggle_role') {
        $newRole = $target['role'] === 'admin' ? 'user' : 'admin';
        $pdo->prepare('UPDATE users SET role = :role WHERE id = :id')->execute(['role' => $newRole, 'id' => $userId]);
        flash('success', $target['prenom'] . ($newRole === 'admin' ? ' est maintenant administrateur.' : ' n\'est plus administrateur.'));
    } elseif ($action === 'delete') {
        // On récupère les photos avant suppression (annonces supprimées en cascade)
        $stmt = $pdo->prepare('SELECT photo FROM posts WHERE user_id = :id AND photo IS NOT NULL');
        $stmt->execute(['id' => $userId]);
        $photos = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // Photos des discussions auxquelles il participe (supprimées en cascade)
        $stmt = $pdo->prepare(
            'SELECT m.photo FROM messages m
             JOIN claims c ON c.id = m.claim_id
             JOIN posts p ON p.id = c.post_id
             WHERE m.photo IS NOT NULL AND (p.user_id = :id1 OR c.claimer_id = :id2)'
        );
        $stmt->execute(['id1' => $userId, 'id2' => $userId]);
        $chatPhotos = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // Suppression du compte (annonces, réclamations et messages supprimés en cascade)
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $userId]);

        // Puis suppression des fichiers devenus inutiles
        foreach ($photos as $photo) {
            delete_upload('posts', $photo);
        }
        foreach ($chatPhotos as $chatPhoto) {
            delete_upload('chat', $chatPhoto);
        }
        delete_upload('avatars', $target['avatar']);
        flash('success', 'Le compte de ' . $target['prenom'] . ' a été supprimé.');
    }
    redirect('admin/users.php');
}

/* ---------------------- Liste ---------------------- */
// Recherche facultative par nom, prénom ou e-mail
$q = test_input($_GET['q'] ?? '');
$sql = "SELECT u.id, u.nom, u.prenom, u.email, u.avatar, u.role, u.points, u.created_at,
               COUNT(p.id) AS nb_posts
        FROM users u
        LEFT JOIN posts p ON p.user_id = u.id";
$params = [];
if ($q !== '') {
    $sql .= ' WHERE u.nom LIKE :q1 OR u.prenom LIKE :q2 OR u.email LIKE :q3';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $params = ['q1' => $like, 'q2' => $like, 'q3' => $like];
}
$sql .= ' GROUP BY u.id, u.nom, u.prenom, u.email, u.avatar, u.role, u.points, u.created_at
          ORDER BY u.created_at DESC';
// Exécution de la requête préparée
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

// Variables transmises à la vue
$title = 'Utilisateurs';
$template = 'admin/users.phtml';
include ROOT_DIR . '/views/layout.phtml';
