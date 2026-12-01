<?php
/**
 * Garde d'authentification : à inclure dans toutes les pages réservées aux membres.
 * Sans session ouverte, on ne peut accéder à aucune page de l'application.
 */

// Visiteur non connecté : redirection vers la page de connexion
if (!is_logged_in()) {
    // On mémorise la page demandée pour y revenir après la connexion
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
    }
    redirect('auth/login.php');
}

// On recharge l'utilisateur depuis la base à chaque requête :
// un compte supprimé ou un rôle modifié par l'admin est pris en compte immédiatement.
$stmt = $pdo->prepare('SELECT id, nom, prenom, email, telephone, avatar, role, points, created_at FROM users WHERE id = :id');
$stmt->execute(['id' => current_user_id()]);
$currentUser = $stmt->fetch();

if (!$currentUser) {
    remember_forget($pdo);   // compte supprimé : ses jetons ont disparu (ON DELETE CASCADE), on efface le cookie
    $_SESSION = [];
    session_regenerate_id(true);
    flash('warning', "Votre session a expiré, veuillez vous reconnecter.");
    redirect('auth/login.php');
}

// Réclamations en attente sur mes annonces que je n'ai pas encore vues (cloche de notification).
// Elles sont marquées « vues » à l'ouverture de l'onglet « Reçues » du profil (api/claims_seen.php).
$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM claims c
     JOIN posts p ON p.id = c.post_id
     WHERE p.user_id = :id AND c.status = 'en_attente' AND p.status = 'ouvert' AND c.seen_at IS NULL"
);
$stmt->execute(['id' => $currentUser['id']]);
$pendingClaims = (int) $stmt->fetchColumn();

// Messages non lus dans mes discussions (badge "Discussions")
$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM messages m
     JOIN claims c ON c.id = m.claim_id
     JOIN posts p ON p.id = c.post_id
     WHERE m.read_at IS NULL AND m.sender_id IS NOT NULL AND m.sender_id <> :me1
       AND (p.user_id = :me2 OR c.claimer_id = :me3)'
);
$stmt->execute(['me1' => $currentUser['id'], 'me2' => $currentUser['id'], 'me3' => $currentUser['id']]);
$unreadMessages = (int) $stmt->fetchColumn();
