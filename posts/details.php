<?php
/**
 * Détail d'une annonce — le « R » du CRUD : description, carte, correspondances,
 * réclamations reçues (pour l'auteur) ou bouton de réclamation (pour les autres membres).
 */

// Initialisation, accès réservé aux membres, fonctions des annonces
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';
require ROOT_DIR . '/includes/posts.php';

// Identifiant reçu dans l'URL : posts/details.php?id=12
$id = (int) ($_GET['id'] ?? 0);
$post = find_post($pdo, $id);

if (!$post || !can_view_post($pdo, $post, $currentUser)) {
    // Même message pour une annonce rendue non accessible : on ne révèle pas qu'elle existe
    flash('warning', 'Cette annonce n\'existe pas ou n\'est plus disponible.');
    redirect('index.php');
}

// Droits de l'utilisateur sur cette annonce
$isOwner = (int) $post['user_id'] === (int) $currentUser['id'];
$canManage = $isOwner || is_admin();

// Correspondances (seulement si l'annonce est encore ouverte)
$matches = $post['status'] === 'ouvert' ? find_matches($pdo, $post) : [];

$claims = [];
$myClaim = null;
if ($canManage) {
    // L'auteur voit toutes les réclamations reçues
    $stmt = $pdo->prepare(
        "SELECT c.*, u.prenom, u.nom, u.avatar, u.email, u.telephone, u.points
         FROM claims c
         JOIN users u ON u.id = c.claimer_id
         WHERE c.post_id = :id
         ORDER BY FIELD(c.status, 'conclue', 'acceptee', 'en_attente', 'refusee'), c.created_at DESC"
    );
    $stmt->execute(['id' => $id]);
    $claims = $stmt->fetchAll();
}
if (!$isOwner) {
    // Les autres membres voient leur dernière demande sur cette annonce
    $stmt = $pdo->prepare('SELECT * FROM claims WHERE post_id = :post AND claimer_id = :user ORDER BY id DESC LIMIT 1');
    $stmt->execute(['post' => $id, 'user' => $currentUser['id']]);
    $myClaim = $stmt->fetch() ?: null;
}

// On peut envoyer une demande si l'annonce est ouverte et qu'on n'en a pas déjà une en cours
// (après un refus, une nouvelle demande est possible)
$canClaim = !$isOwner && $post['status'] === 'ouvert'
    && (!$myClaim || $myClaim['status'] === 'refusee');
// Nombre de jours écoulés depuis la perte / la découverte
$days = date_diff(date_create($post['date_event']), date_create('today'))->days;

// Variables transmises à la vue
$title = $post['titre'];
$template = 'posts/details.phtml';
$useMap = true;
include ROOT_DIR . '/views/layout.phtml';
