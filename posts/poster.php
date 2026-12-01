<?php
/**
 * Affiche imprimable (A4) avec QR code menant à l'annonce :
 * à coller dans le quartier, à la mosquée, au café...
 */
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';
require ROOT_DIR . '/includes/posts.php';

// Annonce à imprimer (mêmes droits d'accès que la page de détail)
$id = (int) ($_GET['id'] ?? 0);
$post = find_post($pdo, $id);
if (!$post || !can_view_post($pdo, $post, $currentUser)) {
    flash('warning', 'Annonce introuvable.');
    redirect('index.php');
}

// URL absolue de l'annonce (encodée dans le QR code)
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$postUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . url('posts/details.php?id=' . $id);

// $bare : page sans barre de navigation ni pied de page ; $useQr : charge la bibliothèque QR code
$title = 'Affiche — ' . $post['titre'];
$template = 'posts/poster.phtml';
$bare = true;
$useQr = true;
include ROOT_DIR . '/views/layout.phtml';
