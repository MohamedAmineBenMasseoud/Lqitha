<?php
/**
 * Carte interactive (Leaflet) de toutes les annonces ouvertes de Bizerte.
 */

// Initialisation et accès réservé aux membres
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';

// Toutes les annonces ouvertes, pour la carte interactive
$markers = $pdo->query(
    "SELECT p.id, p.user_id, p.type, p.titre, p.lieu, p.lat, p.lng, p.photo, p.date_event, c.nom AS categorie, c.icone
     FROM posts p JOIN categories c ON c.id = p.category_id
     WHERE p.status = 'ouvert' AND p.lat IS NOT NULL AND p.lng IS NOT NULL
     ORDER BY p.created_at DESC"
)->fetchAll();

// Mise en forme pour le JavaScript (nombres, URL de la photo, date jj/mm/aaaa, « mon annonce »)
foreach ($markers as &$m) {
    $m['lat'] = (float) $m['lat'];
    $m['lng'] = (float) $m['lng'];
    $m['photo'] = $m['photo'] ? photo_url($m['photo']) : null;
    $m['date'] = date_format(date_create($m['date_event']), 'd/m/Y');
    $m['mine'] = (int) $m['user_id'] === (int) $currentUser['id'];
    unset($m['user_id'], $m['date_event']);
}
unset($m);

// Annonces ouvertes sans repère (objets perdus à un endroit inconnu) : absentes de la carte
$unlocated = (int) $pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'ouvert' AND lat IS NULL")->fetchColumn();

// Nombre d'annonces perdues / trouvées affichées sur la carte
$counts = ['perdu' => 0, 'trouve' => 0];
foreach ($markers as $m) {
    $counts[$m['type']]++;
}

// Variables transmises à la vue
$title = 'Carte';
$template = 'posts/map.phtml';
$useMap = true;
include ROOT_DIR . '/views/layout.phtml';
