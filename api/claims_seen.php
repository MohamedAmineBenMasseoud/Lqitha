<?php
/**
 * API JSON : marque comme « vues » les réclamations reçues sur mes annonces.
 * Appelée (POST + jeton CSRF) par assets/js/app.js à l'ouverture de l'onglet « Reçues » du profil :
 * la cloche de la barre de navigation s'éteint jusqu'à la prochaine réclamation.
 */
require __DIR__ . '/../includes/bootstrap.php';

// Réponse en JSON, jamais mise en cache
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Réservé aux membres connectés
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentification requise.']);
    exit;
}
// Modification de données : seulement en POST, avec vérification du jeton CSRF
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Méthode non autorisée.']);
    exit;
}
csrf_check();

// UPDATE avec jointure : seulement les réclamations reçues sur MES annonces
$stmt = $pdo->prepare(
    "UPDATE claims c
     JOIN posts p ON p.id = c.post_id
     SET c.seen_at = NOW()
     WHERE p.user_id = :id AND c.seen_at IS NULL"
);
$stmt->execute(['id' => current_user_id()]);

// rowCount() = nombre de réclamations marquées comme vues
echo json_encode(['ok' => true, 'marked' => $stmt->rowCount(), 'pending_claims' => 0]);
