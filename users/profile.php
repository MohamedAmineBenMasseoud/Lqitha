<?php
/**
 * Profil : le mien (modifiable) ou celui d'un autre membre (users/profile.php?id=3, lecture seule).
 */
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';

// Profil demandé (le mien par défaut) ; seul mon propre profil est modifiable
$profileId = (int) ($_GET['id'] ?? $currentUser['id']);
$isMe = $profileId === (int) $currentUser['id'];
$errors = [];

/* ---------------------- Traitement des formulaires (mon profil) ---------------------- */
if ($isMe && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    // Formulaire 1 : modification des informations personnelles
    if ($action === 'update_profile') {
        $nom = test_input($_POST['nom'] ?? '');
        $prenom = test_input($_POST['prenom'] ?? '');
        $telephone = preg_replace('/\s+/', '', test_input($_POST['telephone'] ?? ''));

        // Validation des champs
        if (str_len($nom) < 2 || str_len($nom) > 60) {
            $errors['nom'] = 'Le nom doit contenir entre 2 et 60 caractères.';
        }
        if (str_len($prenom) < 2 || str_len($prenom) > 60) {
            $errors['prenom'] = 'Le prénom doit contenir entre 2 et 60 caractères.';
        }
        if ($telephone !== '' && !preg_match('/^(\+216)?[2-9]\d{7}$/', $telephone)) {
            $errors['telephone'] = 'Numéro tunisien invalide (8 chiffres).';
        }

        // Nouvelle photo de profil facultative (on garde l'ancienne sinon)
        $avatar = $currentUser['avatar'];
        if (!$errors) {
            $newAvatar = upload_image($_FILES['avatar'] ?? null, 'avatars', $uploadError);
            if ($uploadError) {
                $errors['avatar'] = $uploadError;
            } elseif ($newAvatar) {
                $avatar = $newAvatar;
            }
        }

        // Aucune erreur : mise à jour en base, puis suppression de l'ancienne photo
        if (!$errors) {
            $pdo->prepare('UPDATE users SET nom = :nom, prenom = :prenom, telephone = :tel, avatar = :avatar WHERE id = :id')
                ->execute([
                    'nom'    => $nom,
                    'prenom' => $prenom,
                    'tel'    => $telephone !== '' ? $telephone : null,
                    'avatar' => $avatar,
                    'id'     => $currentUser['id'],
                ]);
            if ($avatar !== $currentUser['avatar']) {
                delete_upload('avatars', $currentUser['avatar']);
            }
            flash('success', 'Profil mis à jour.');
            redirect('users/profile.php#settings');
        }
        // Formulaire 2 : changement du mot de passe
    } elseif ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['new_password_confirm'] ?? '';

        // Le mot de passe actuel est vérifié avant d'accepter le nouveau
        $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id');
        $stmt->execute(['id' => $currentUser['id']]);
        if (!password_verify($current, $stmt->fetchColumn())) {
            $errors['current_password'] = 'Mot de passe actuel incorrect.';
        } elseif (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
            $errors['new_password'] = 'Au moins 8 caractères, avec des lettres et des chiffres.';
        } elseif ($new !== $confirm) {
            $errors['new_password_confirm'] = 'Les deux mots de passe ne correspondent pas.';
        }

        // Nouveau mot de passe haché ; nouvel identifiant de session par sécurité
        if (!$errors) {
            $pdo->prepare('UPDATE users SET password = :p WHERE id = :id')
                ->execute(['p' => password_hash($new, PASSWORD_DEFAULT), 'id' => $currentUser['id']]);
            session_regenerate_id(true);

            // Nouveau mot de passe : tous les appareils mémorisés sont déconnectés,
            // sauf celui-ci s'il était mémorisé (on lui redonne un jeton neuf)
            $wasRemembered = !empty($_SESSION['remember_selector']);
            remember_forget_all($pdo, (int) $currentUser['id']);
            unset($_SESSION['remember_selector'], $_SESSION['remember_touched']);
            if ($wasRemembered) {
                remember_issue($pdo, (int) $currentUser['id']);
            }
            flash('success', 'Mot de passe modifié.');
            redirect('users/profile.php#settings');
        }
    }
}

/* ---------------------- Données du profil ---------------------- */
$stmt = $pdo->prepare('SELECT id, nom, prenom, email, telephone, avatar, role, points, created_at FROM users WHERE id = :id');
$stmt->execute(['id' => $profileId]);
$profile = $stmt->fetch();

// Membre introuvable
if (!$profile) {
    flash('warning', 'Ce membre n\'existe pas.');
    redirect('index.php');
}

// Statistiques
$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS total,
            SUM(status = 'ouvert') AS ouverts,
            SUM(status = 'rendu')  AS rendus
     FROM posts WHERE user_id = :id"
);
$stmt->execute(['id' => $profileId]);
$stats = $stmt->fetch();

// Rang du membre dans le classement des héros
$stmt = $pdo->prepare('SELECT COUNT(*) + 1 FROM users WHERE points > :points');
$stmt->execute(['points' => $profile['points']]);
$rank = (int) $stmt->fetchColumn();

// Annonces du membre
$stmt = $pdo->prepare(
    "SELECT p.*, c.nom AS categorie, c.icone, u.prenom, u.nom AS user_nom, u.avatar,
            (SELECT COUNT(*) FROM claims cl WHERE cl.post_id = p.id) AS nb_claims
     FROM posts p
     JOIN categories c ON c.id = p.category_id
     JOIN users u ON u.id = p.user_id
     WHERE p.user_id = :id " .
     // Les annonces "rendu" ne sont visibles que sur son propre profil (ou par un administrateur)
     ($isMe || is_admin() ? '' : "AND p.status = 'ouvert' ") .
    "ORDER BY p.status = 'rendu', p.created_at DESC"
);
$stmt->execute(['id' => $profileId]);
$posts = $stmt->fetchAll();

// Réclamations : seulement sur mon propre profil
$claimsReceived = $claimsSent = [];
if ($isMe) {
    // Réclamations reçues sur mes annonces
    $stmt = $pdo->prepare(
        "SELECT c.*, p.titre, p.type, p.status AS post_status, u.prenom, u.nom, u.avatar
         FROM claims c
         JOIN posts p ON p.id = c.post_id
         JOIN users u ON u.id = c.claimer_id
         WHERE p.user_id = :id
         ORDER BY c.status = 'en_attente' DESC, c.created_at DESC"
    );
    $stmt->execute(['id' => $profileId]);
    $claimsReceived = $stmt->fetchAll();

    // Réclamations que j'ai envoyées
    $stmt = $pdo->prepare(
        'SELECT c.*, p.titre, p.type, p.status AS post_status, u.prenom AS owner_prenom
         FROM claims c
         JOIN posts p ON p.id = c.post_id
         JOIN users u ON u.id = p.user_id
         WHERE c.claimer_id = :id
         ORDER BY c.created_at DESC'
    );
    $stmt->execute(['id' => $profileId]);
    $claimsSent = $stmt->fetchAll();
}

// Badge honorifique selon les points, puis variables transmises à la vue
$hero = hero_badge((int) $profile['points']);
$title = $isMe ? 'Mon profil' : $profile['prenom'] . ' ' . $profile['nom'];
$template = 'users/profile.phtml';
include ROOT_DIR . '/views/layout.phtml';
