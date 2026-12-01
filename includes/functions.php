<?php
/**
 * Fonctions utilitaires de l'application.
 */

/* =====================================================================
 *  Entrées / sorties
 * ===================================================================== */

/**
 * Nettoie une donnée reçue d'un formulaire (trim + stripslashes).
 * L'échappement HTML (htmlspecialchars) est fait au moment de l'AFFICHAGE avec e(),
 * ce qui évite de stocker des "&amp;" dans la base et protège contre le XSS.
 * La protection contre l'injection SQL est assurée par prepare() + execute().
 */
function test_input($data): string
{
    $data = trim((string) $data);
    $data = stripslashes($data);
    // Remplace les séquences UTF-8 invalides (évite une erreur SQL "Incorrect string value")
    if (function_exists('mb_check_encoding') && !mb_check_encoding($data, 'UTF-8')) {
        $data = mb_convert_encoding($data, 'UTF-8', 'UTF-8');
    }
    return $data;
}

/** Échappe une valeur pour l'afficher dans du HTML (protection XSS). */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Longueur d'une chaîne UTF-8. */
function str_len(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

/** Tronque un texte proprement. */
function excerpt(string $text, int $max = 100): string
{
    if (str_len($text) <= $max) {
        return $text;
    }
    return function_exists('mb_substr')
        ? rtrim(mb_substr($text, 0, $max, 'UTF-8')) . '…'
        : rtrim(substr($text, 0, $max)) . '…';
}

/**
 * Redirection HTTP puis arrêt du script.
 * Un chemin relatif ("posts/details.php?id=3") part de la racine du projet (BASE_URL),
 * quel que soit le dossier de la page qui redirige.
 */
function redirect(string $url): void
{
    // Pas de schéma ("http:") ni de "/" au début : chemin relatif à la racine du projet
    if (!preg_match('#^([a-z][a-z0-9+.-]*:|/)#i', $url)) {
        $url = BASE_URL . '/' . $url;
    }
    header('Location: ' . $url);
    exit;
}

/** URL absolue (sur le serveur) d'un chemin du projet : url('posts/details.php?id=3'). */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

/* =====================================================================
 *  Messages flash (affichés une seule fois, sur la page suivante)
 * ===================================================================== */

/** Ajoute un message flash (type Bootstrap : success, danger, warning, info) à la session. */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** Récupère les messages flash puis les supprime : ils ne s'affichent qu'une fois. */
function get_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/* =====================================================================
 *  Sécurité : jeton CSRF
 * ===================================================================== */

/** Jeton CSRF de la session (créé au premier appel, 64 caractères aléatoires). */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Champ caché contenant le jeton CSRF, à placer dans chaque formulaire POST. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Vérifie le jeton CSRF d'un formulaire POST, sinon arrête la requête. */
function csrf_check(): void
{
    // Si le fichier envoyé dépasse post_max_size, PHP vide $_POST : on l'explique clairement.
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('danger', 'Le fichier envoyé est trop volumineux.');
        redirect($_SERVER['HTTP_REFERER'] ?? 'index.php');
    }
    // hash_equals() compare en temps constant (évite les attaques par mesure du temps)
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        die('Requête refusée : jeton de sécurité invalide. Rechargez la page et réessayez.');
    }
}

/* =====================================================================
 *  Utilisateur connecté
 * ===================================================================== */

/** Une session utilisateur est-elle ouverte ? */
function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

/** Identifiant de l'utilisateur connecté (0 si personne n'est connecté). */
function current_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

/** L'utilisateur connecté (chargé par includes/guards/auth.php) est-il administrateur ? */
function is_admin(): bool
{
    global $currentUser;
    return isset($currentUser['role']) && $currentUser['role'] === 'admin';
}

/** Connecte un utilisateur (nouvel identifiant de session contre la fixation de session). */
function login_user(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
}

/* =====================================================================
 *  « Se souvenir de moi » : un jeton par appareil, 7 jours glissants
 *  Cookie = selector:validator. La base ne garde que hash('sha256', validator) :
 *  même en cas de fuite de la base, impossible de fabriquer un cookie valide.
 * ===================================================================== */

/** Le site est-il servi en HTTPS ? (le cookie ne doit alors circuler qu'en HTTPS) */
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') === '443';
}

/** Pose le cookie (ou l'efface avec une date passée). Inaccessible au JavaScript. */
function remember_cookie(string $value, int $expires): void
{
    setcookie(REMEMBER_COOKIE, $value, [
        'expires'  => $expires,
        'path'     => BASE_URL === '' ? '/' : BASE_URL . '/',
        'secure'   => is_https(),          // HTTPS uniquement quand le site est servi en HTTPS
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Lit et valide le format du cookie : ['selector' => ..., 'validator' => ...] ou null. */
function remember_parse(): ?array
{
    $raw = $_COOKIE[REMEMBER_COOKIE] ?? '';
    if (!is_string($raw) || !preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $raw, $m)) {
        return null;
    }
    return ['selector' => $m[1], 'validator' => $m[2]];
}

/** Crée un jeton neuf pour cet appareil et pose le cookie pour REMEMBER_DAYS jours. */
function remember_issue(PDO $pdo, int $userId): void
{
    $pdo->exec('DELETE FROM remember_tokens WHERE expires_at < NOW()');   // petit ménage

    $selector = bin2hex(random_bytes(12));    // 24 caractères
    $validator = bin2hex(random_bytes(32));   // 64 caractères
    $expires = time() + REMEMBER_DAYS * 86400;

    $pdo->prepare(
        'INSERT INTO remember_tokens (user_id, selector, token_hash, user_agent, expires_at)
         VALUES (:user, :selector, :hash, :ua, FROM_UNIXTIME(:expires))'
    )->execute([
        'user'     => $userId,
        'selector' => $selector,
        'hash'     => hash('sha256', $validator),
        'ua'       => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        'expires'  => $expires,
    ]);

    remember_cookie($selector . ':' . $validator, $expires);
    $_SESSION['remember_selector'] = $selector;
    $_SESSION['remember_touched'] = time();
}

/** Sans session : reconnecte l'utilisateur si son cookie est valide, puis remplace le jeton (rotation). */
function remember_login(PDO $pdo): void
{
    $cookie = remember_parse();
    if ($cookie === null) {
        return;
    }

    $stmt = $pdo->prepare('SELECT id, user_id, token_hash FROM remember_tokens WHERE selector = :selector AND expires_at > NOW()');
    $stmt->execute(['selector' => $cookie['selector']]);
    $token = $stmt->fetch();
    if (!$token) {
        return;   // jeton expiré ou supprimé : l'utilisateur se reconnectera normalement
    }

    // Le jeton est utilisé une seule fois : on le supprime dans tous les cas
    $pdo->prepare('DELETE FROM remember_tokens WHERE id = :id')->execute(['id' => $token['id']]);

    if (!hash_equals($token['token_hash'], hash('sha256', $cookie['validator']))) {
        remember_cookie('', time() - 3600);   // sélecteur connu mais validateur faux : cookie falsifié
        return;
    }

    login_user((int) $token['user_id']);
    remember_issue($pdo, (int) $token['user_id']);   // nouveau jeton, nouvelle échéance de 7 jours
}

/** Avec une session : fenêtre glissante, l'échéance est repoussée (au plus une fois par heure). */
function remember_touch(PDO $pdo): void
{
    $selector = $_SESSION['remember_selector'] ?? null;
    if (!$selector || time() - (int) ($_SESSION['remember_touched'] ?? 0) < 3600) {
        return;
    }

    $cookie = remember_parse();
    $expires = time() + REMEMBER_DAYS * 86400;
    $stmt = $pdo->prepare('UPDATE remember_tokens SET expires_at = FROM_UNIXTIME(:expires) WHERE selector = :selector AND user_id = :user');
    $stmt->execute(['expires' => $expires, 'selector' => $selector, 'user' => current_user_id()]);

    if (!$cookie || $cookie['selector'] !== $selector || $stmt->rowCount() === 0) {
        unset($_SESSION['remember_selector'], $_SESSION['remember_touched']);   // jeton révoqué entre-temps
        return;
    }
    remember_cookie($cookie['selector'] . ':' . $cookie['validator'], $expires);
    $_SESSION['remember_touched'] = time();
}

/** Oublie cet appareil (déconnexion) : supprime son jeton et efface le cookie. */
function remember_forget(PDO $pdo): void
{
    $cookie = remember_parse();
    if ($cookie !== null) {
        $pdo->prepare('DELETE FROM remember_tokens WHERE selector = :selector')->execute(['selector' => $cookie['selector']]);
    }
    if (isset($_COOKIE[REMEMBER_COOKIE])) {
        remember_cookie('', time() - 3600);
    }
    unset($_SESSION['remember_selector'], $_SESSION['remember_touched']);
}

/** Oublie tous les appareils d'un utilisateur (ex. après un changement de mot de passe). */
function remember_forget_all(PDO $pdo, int $userId): void
{
    $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = :user')->execute(['user' => $userId]);
}

/* =====================================================================
 *  Upload d'images
 * ===================================================================== */

/**
 * Enregistre une image envoyée par formulaire dans uploads/$folder.
 * Retourne le nom du fichier, ou null si aucun fichier / erreur (voir $error).
 */
function upload_image(?array $file, string $folder, ?string &$error = null): ?string
{
    $error = null;
    // Aucun fichier choisi : ce n'est pas une erreur (la photo peut être facultative)
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    // Fichier trop lourd (limite de php.ini, du formulaire ou de l'application)
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > MAX_UPLOAD_SIZE) {
        $error = "L'image ne doit pas dépasser " . (MAX_UPLOAD_SIZE / 1024 / 1024) . ' Mo.';
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        $error = "L'envoi de l'image a échoué, veuillez réessayer.";
        return null;
    }

    // On vérifie le VRAI type du fichier (et non l'extension, facile à falsifier)
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);
    if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) {
        $error = 'Format non supporté : choisissez une image JPG, PNG, WEBP ou GIF.';
        return null;
    }

    // Nom aléatoire : impossible d'écraser un fichier ou de deviner un chemin
    $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $dest = UPLOAD_DIR . $folder . '/' . $name;

    if (!is_dir(UPLOAD_DIR . $folder)) {
        mkdir(UPLOAD_DIR . $folder, 0775, true);
    }
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        $error = "Impossible d'enregistrer l'image sur le serveur.";
        return null;
    }

    resize_image($dest, $mime);
    return $name;
}

/**
 * Redimensionne une image trop grande avec GD (gain de place et de vitesse).
 * Corrige aussi l'orientation des photos prises au téléphone (EXIF).
 */
function resize_image(string $path, string $mime, int $maxSize = 1200): void
{
    if (!extension_loaded('gd') || $mime === 'image/gif') {
        return;   // on garde les GIF tels quels (animations)
    }
    $orientation = 1;
    if ($mime === 'image/jpeg') {
        if (!function_exists('exif_read_data')) {
            return;   // sans EXIF on risque de faire pivoter la photo : on ne touche à rien
        }
        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);
    }

    // Image déjà assez petite et bien orientée : rien à faire
    [$width, $height] = getimagesize($path);
    if (max($width, $height) <= $maxSize && $orientation === 1) {
        return;
    }

    // Chargement de l'image en mémoire selon son format
    switch ($mime) {
        case 'image/jpeg': $img = @imagecreatefromjpeg($path); break;
        case 'image/png':  $img = @imagecreatefrompng($path);  break;
        case 'image/webp': $img = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false; break;
        default: $img = false;
    }
    if (!$img) {
        return;
    }

    // Rotation selon l'orientation EXIF
    $angles = [3 => 180, 6 => -90, 8 => 90];
    if (isset($angles[$orientation])) {
        $rotated = imagerotate($img, $angles[$orientation], 0);
        imagedestroy($img);
        $img = $rotated;
    }

    // Réduction : le plus grand côté est ramené à $maxSize pixels (proportions conservées)
    if (max(imagesx($img), imagesy($img)) > $maxSize) {
        $scaled = imagesx($img) >= imagesy($img)
            ? imagescale($img, $maxSize)
            : imagescale($img, (int) round(imagesx($img) * $maxSize / imagesy($img)), $maxSize);
        imagedestroy($img);
        $img = $scaled;
    }

    // Réécriture du fichier (qualité 82 % : bon compromis poids / netteté)
    switch ($mime) {
        case 'image/jpeg': imagejpeg($img, $path, 82); break;
        case 'image/png':  imagealphablending($img, false); imagesavealpha($img, true); imagepng($img, $path, 6); break;
        case 'image/webp': imagewebp($img, $path, 82); break;
    }
    imagedestroy($img);
}

/** Supprime un fichier envoyé (ex. ancienne photo remplacée). */
function delete_upload(string $folder, ?string $name): void
{
    // basename() refuse les chemins du type "../config/dbconnect.php" (sécurité)
    if (!$name || basename($name) !== $name) {
        return;
    }
    $path = UPLOAD_DIR . $folder . '/' . $name;
    if (is_file($path)) {
        @unlink($path);
    }
}

/** Chemin (relatif à la racine du projet) de la photo de profil d'un membre. */
function avatar_url(?string $avatar): string
{
    return 'uploads/avatars/' . rawurlencode((string) $avatar);
}

/** Chemin (relatif à la racine du projet) de la photo d'une annonce. */
function photo_url(?string $photo): string
{
    return 'uploads/posts/' . rawurlencode((string) $photo);
}

/* =====================================================================
 *  Dates (date_create / date_diff)
 * ===================================================================== */

/** "il y a 3 jours", "il y a 2 h"... */
function time_ago(string $datetime): string
{
    // date_diff() calcule l'écart entre la date donnée et maintenant
    $date = date_create($datetime);
    $diff = date_diff($date, date_create());

    // Date dans le futur (petit décalage d'horloge) : on affiche « à l'instant »
    if ($diff->invert) {
        return "à l'instant";
    }
    // On affiche seulement la plus grande unité : années, mois, jours, heures puis minutes
    if ($diff->y > 0) {
        return 'il y a ' . $diff->y . ' an' . ($diff->y > 1 ? 's' : '');
    }
    if ($diff->m > 0) {
        return 'il y a ' . $diff->m . ' mois';
    }
    if ($diff->d > 0) {
        return $diff->d === 1 ? 'hier' : 'il y a ' . $diff->d . ' jours';
    }
    if ($diff->h > 0) {
        return 'il y a ' . $diff->h . ' h';
    }
    if ($diff->i > 0) {
        return 'il y a ' . $diff->i . ' min';
    }
    return "à l'instant";
}

/** "24 novembre 2026" */
function fr_date(string $date, bool $withTime = false): string
{
    $months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet',
               'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    // date_format 'j' = jour sans zéro, 'n' = numéro du mois (1 à 12)
    $d = date_create($date);
    $text = date_format($d, 'j') . ' ' . $months[(int) date_format($d, 'n') - 1] . ' ' . date_format($d, 'Y');
    return $withTime ? $text . ' à ' . date_format($d, 'H\hi') : $text;
}

/** Nom court d'un mois : "nov. 2026" */
function fr_month_short(DateTimeInterface $d): string
{
    $months = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    return $months[(int) $d->format('n') - 1] . ' ' . $d->format('Y');
}

/* =====================================================================
 *  Libellés & gamification
 * ===================================================================== */

/** Libellé du lieu (ou "Lieu inconnu" pour un objet perdu sans lieu précisé). */
function lieu_label(?string $lieu): string
{
    return $lieu !== null && $lieu !== '' ? $lieu : 'Lieu inconnu';
}

/** Libellé lisible du type d'annonce. */
function type_label(string $type): string
{
    return $type === 'perdu' ? 'Perdu' : 'Trouvé';
}

/** Badge HTML coloré correspondant au statut d'une réclamation. */
function claim_status_badge(string $status): string
{
    // statut => [couleur Bootstrap, icône Bootstrap Icons, libellé]
    $map = [
        'en_attente' => ['warning', 'hourglass-split', 'En attente'],
        'acceptee'   => ['primary', 'chat-dots-fill', 'Acceptée · en discussion'],
        'conclue'    => ['success', 'check-circle-fill', 'Objet rendu'],
        'refusee'    => ['secondary', 'x-circle', 'Non retenue'],
    ];
    // Statut inconnu : badge gris neutre
    [$color, $icon, $label] = $map[$status] ?? ['secondary', 'question', $status];
    return '<span class="badge rounded-pill text-bg-' . $color . '"><i class="bi bi-' . $icon . ' me-1"></i>' . $label . '</span>';
}

/** Titre honorifique selon les points gagnés. */
function hero_badge(int $points): array
{
    if ($points >= 50) {
        return ['label' => 'Légende de Bizerte', 'icon' => 'bi-trophy-fill', 'class' => 'badge-legend'];
    }
    if ($points >= 30) {
        return ['label' => 'Héros de Bizerte', 'icon' => 'bi-shield-fill-check', 'class' => 'badge-hero'];
    }
    if ($points >= 10) {
        return ['label' => 'Bon samaritain', 'icon' => 'bi-star-fill', 'class' => 'badge-samaritan'];
    }
    return ['label' => 'Nouveau membre', 'icon' => 'bi-person', 'class' => 'badge-newbie'];
}

/** Classe "active" pour le lien de la page courante : nav_active('index.php', 'posts/details.php'). */
function nav_active(string ...$pages): string
{
    return in_array(CURRENT_PAGE, $pages, true) ? 'active' : '';
}

/** Encode des données PHP en JSON sûr pour une balise <script>. */
function js_json($data): string
{
    return json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}
