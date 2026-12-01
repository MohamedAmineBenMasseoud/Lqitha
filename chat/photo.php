<?php
/**
 * Sert une photo de discussion UNIQUEMENT aux deux participants.
 * Les fichiers sont dans uploads/chat, dont l'accès direct est interdit (.htaccess).
 */
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';
require ROOT_DIR . '/includes/chat.php';

// Message contenant la photo demandée (?id=<id du message>)
$stmt = $pdo->prepare('SELECT claim_id, photo FROM messages WHERE id = :id AND photo IS NOT NULL');
$stmt->execute(['id' => (int) ($_GET['id'] ?? 0)]);
$msg = $stmt->fetch();

// L'utilisateur doit participer à la discussion : sinon 404 (on ne révèle pas que la photo existe)
if (!$msg || !get_conversation($pdo, (int) $msg['claim_id'], (int) $currentUser['id'])) {
    http_response_code(404);
    exit;
}

// Chemin du fichier (basename() empêche de sortir du dossier uploads/chat)
$path = UPLOAD_DIR . 'chat/' . basename($msg['photo']);
if (!is_file($path)) {
    http_response_code(404);
    exit;
}

// On vérifie le vrai type du fichier avant de l'envoyer
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
    http_response_code(415);
    exit;
}

// Envoi de l'image au navigateur
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=86400');   // cache du navigateur uniquement, jamais partagé
header('X-Content-Type-Options: nosniff');
readfile($path);
