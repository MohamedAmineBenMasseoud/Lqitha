<?php
/**
 * Requêtes liées aux annonces (toutes en requêtes préparées PDO).
 */

/** Liste de toutes les catégories (id, nom, icône). */
function get_categories(PDO $pdo): array
{
    // Ordre alphabétique, avec "Autre" toujours en dernier
    return $pdo->query("SELECT id, nom, icone FROM categories ORDER BY nom = 'Autre', nom")->fetchAll();
}

/**
 * Lit et nettoie les filtres de recherche reçus en GET.
 * Les annonces "rendu" ne sont listées que pour les administrateurs ($canSeeReturned).
 */
function parse_filters(array $src, bool $canSeeReturned = false): array
{
    // Mot-clé nettoyé ; le statut n'est modifiable que par l'administrateur
    $q = test_input($src['q'] ?? '');
    $type = $src['type'] ?? '';
    $status = $canSeeReturned ? ($src['status'] ?? 'ouvert') : 'ouvert';

    return [
        'q'        => function_exists('mb_substr') ? mb_substr($q, 0, 100, 'UTF-8') : substr($q, 0, 100),
        // Par défaut on affiche les objets perdus (le cas le plus fréquent : "quelqu'un a-t-il trouvé mon objet ?")
        'type'     => in_array($type, ['perdu', 'trouve', 'tous'], true) ? $type : 'perdu',
        'category' => max(0, (int) ($src['category'] ?? 0)),
        'status'   => in_array($status, ['ouvert', 'rendu', 'tous'], true) ? $status : 'ouvert',
    ];
}

/** URL de la liste avec les filtres actuels (pour la pagination). */
function filters_url(array $filters, int $page = 1): string
{
    // On retire les filtres vides
    $params = array_filter($filters, fn ($v) => $v !== '' && $v !== 0);
    // Valeurs par défaut, inutiles dans l'URL
    if (($params['status'] ?? '') === 'ouvert') {
        unset($params['status']);
    }
    if (($params['type'] ?? '') === 'perdu') {
        unset($params['type']);
    }
    if ($page > 1) {
        $params['page'] = $page;
    }
    return 'index.php' . ($params ? '?' . http_build_query($params) : '');
}

/**
 * Recherche paginée des annonces.
 * Retourne ['posts' => [...], 'total' => n, 'page' => p, 'pages' => n].
 */
function search_posts(PDO $pdo, array $f, int $page = 1, int $perPage = PER_PAGE): array
{
    $where = [];
    $params = [];

    // Recherche par mot-clé dans le titre, la description et le lieu ;
    // addcslashes() échappe % et _ pour qu'ils soient cherchés comme de simples caractères
    if ($f['q'] !== '') {
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        $where[] = '(p.titre LIKE :q1 OR p.description LIKE :q2 OR p.lieu LIKE :q3)';
        $params['q1'] = $params['q2'] = $params['q3'] = $like;
    }
    // Filtre par type (perdu / trouvé), sauf « tous »
    if ($f['type'] !== 'tous') {
        $where[] = 'p.type = :type';
        $params['type'] = $f['type'];
    }
    // Filtre par catégorie (0 = toutes)
    if ($f['category'] > 0) {
        $where[] = 'p.category_id = :category';
        $params['category'] = $f['category'];
    }
    // Filtre par statut (ouvert / rendu), sauf « tous »
    if ($f['status'] !== 'tous') {
        $where[] = 'p.status = :status';
        $params['status'] = $f['status'];
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    // Nombre total de résultats
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM posts p $whereSql");
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    // Nombre de pages, et page demandée ramenée entre 1 et $pages
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);

    // Annonces de la page demandée, avec catégorie, auteur et nombre de réclamations
    $sql = "SELECT p.*, c.nom AS categorie, c.icone,
                   u.prenom, u.nom AS user_nom, u.avatar,
                   (SELECT COUNT(*) FROM claims cl WHERE cl.post_id = p.id) AS nb_claims
            FROM posts p
            JOIN categories c ON c.id = p.category_id
            JOIN users u ON u.id = p.user_id
            $whereSql
            ORDER BY p.created_at DESC
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    // Liaison des paramètres de recherche (:q1, :type, :category...)
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    // LIMIT / OFFSET doivent être liés comme entiers
    $stmt->bindValue('limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue('offset', ($page - 1) * $perPage, PDO::PARAM_INT);
    $stmt->execute();

    return ['posts' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
}

/**
 * Une annonce "rendu" n'est visible que par les personnes concernées :
 * l'administrateur, l'auteur de l'annonce et les membres qui l'ont réclamée
 * (ils doivent garder l'accès aux coordonnées partagées après acceptation).
 */
function can_view_post(PDO $pdo, array $post, array $user): bool
{
    // Annonce ouverte, administrateur ou auteur : accès autorisé
    if ($post['status'] !== 'rendu' || $user['role'] === 'admin' || (int) $post['user_id'] === (int) $user['id']) {
        return true;
    }
    // Sinon, seuls les membres ayant réclamé l'objet gardent l'accès
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM claims WHERE post_id = :post AND claimer_id = :user');
    $stmt->execute(['post' => $post['id'], 'user' => $user['id']]);
    return $stmt->fetchColumn() > 0;
}

/** Une annonce avec son auteur et sa catégorie (ou false). */
function find_post(PDO $pdo, int $id)
{
    $stmt = $pdo->prepare(
        'SELECT p.*, c.nom AS categorie, c.icone,
                u.prenom, u.nom AS user_nom, u.avatar, u.points AS user_points,
                u.email AS user_email, u.telephone AS user_telephone, u.created_at AS user_since
         FROM posts p
         JOIN categories c ON c.id = p.category_id
         JOIN users u ON u.id = p.user_id
         WHERE p.id = :id'
    );
    $stmt->execute(['id' => $id]);
    return $stmt->fetch();
}

/**
 * ⭐ Correspondances intelligentes ⭐
 * Pour une annonce "perdu", cherche les annonces "trouvé" (et inversement) :
 *   - de la même catégorie, encore ouvertes, publiées par quelqu'un d'autre ;
 *   - cohérentes dans le temps (on ne trouve pas un objet AVANT qu'il soit perdu) ;
 *   - à moins de MATCH_RADIUS_KM km, distance calculée en SQL avec la formule de Haversine.
 * Si l'une des deux annonces n'a pas de repère sur la carte (objet perdu à un endroit inconnu),
 * la distance est inconnue : on se contente de la catégorie et d'un écart de dates de 30 jours max.
 * Chaque résultat reçoit un score de 0 à 100 %.
 */
function find_matches(PDO $pdo, array $post, float $radiusKm = MATCH_RADIUS_KM, int $limit = 6): array
{
    // On compare au type opposé : un objet perdu avec les objets trouvés, et inversement
    $opposite = $post['type'] === 'perdu' ? 'trouve' : 'perdu';
    $dateCondition = $post['type'] === 'perdu'
        ? 'p.date_event >= DATE_SUB(:date_event, INTERVAL 1 DAY)'   // trouvé après la perte
        : 'p.date_event <= DATE_ADD(:date_event, INTERVAL 1 DAY)';  // perdu avant la découverte

    // Paramètres nommés de la requête (un nom ne peut servir qu'une fois avec PDO, d'où date_event2)
    $params = [
        'date_event'  => $post['date_event'],
        'date_event2' => $post['date_event'],
        'opposite'    => $opposite,
        'category'    => $post['category_id'],
        'id'          => $post['id'],
        'owner'       => $post['user_id'],
        'radius'      => $radiusKm,
    ];

    $hasCoords = $post['lat'] !== null && $post['lng'] !== null;
    if ($hasCoords) {
        // Formule de Haversine (rayon de la Terre : 6371 km) ; NULL si l'autre annonce n'a pas de repère
        $distanceSql = "CASE WHEN p.lat IS NULL OR p.lng IS NULL THEN NULL ELSE
                           6371 * ACOS(LEAST(1, GREATEST(-1,
                               COS(RADIANS(:lat1)) * COS(RADIANS(p.lat)) * COS(RADIANS(p.lng) - RADIANS(:lng))
                               + SIN(RADIANS(:lat2)) * SIN(RADIANS(p.lat))
                           ))) END";
        $params += ['lat1' => $post['lat'], 'lat2' => $post['lat'], 'lng' => $post['lng']];
    } else {
        $distanceSql = 'NULL';
    }

    // Sous-requête : on calcule la distance et l'écart en jours, puis on filtre sur ces colonnes
    $sql = "SELECT * FROM (
                SELECT p.id, p.titre, p.type, p.photo, p.lieu, p.date_event, p.created_at,
                       p.status, c.nom AS categorie, c.icone, u.prenom,
                       $distanceSql AS distance_km,
                       ABS(DATEDIFF(p.date_event, :date_event2)) AS ecart_jours
                FROM posts p
                JOIN categories c ON c.id = p.category_id
                JOIN users u ON u.id = p.user_id
                WHERE p.type = :opposite
                  AND p.category_id = :category
                  AND p.status = 'ouvert'
                  AND p.id <> :id
                  AND p.user_id <> :owner
                  AND $dateCondition
            ) AS m
            WHERE m.distance_km <= :radius
               OR (m.distance_km IS NULL AND m.ecart_jours <= 30)
            ORDER BY m.distance_km IS NULL, m.distance_km ASC, m.ecart_jours ASC
            LIMIT " . (int) $limit;

    // Exécution de la requête préparée
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $matches = $stmt->fetchAll();

    // Score de chaque correspondance (& : on modifie directement l'élément du tableau)
    foreach ($matches as &$m) {
        if ($m['distance_km'] === null) {
            // Lieu inconnu : correspondance moins sûre (pénalité de 30 points)
            $score = 70 - ($m['ecart_jours'] * 4);
            $m['distance_label'] = 'lieu inconnu';
        } else {
            // Plus c'est proche (dans l'espace et dans le temps), plus le score est élevé
            $score = 100 - ($m['distance_km'] * 12) - ($m['ecart_jours'] * 4);
            $m['distance_label'] = $m['distance_km'] < 1
                ? round($m['distance_km'] * 1000 / 10) * 10 . ' m'
                : number_format($m['distance_km'], 1, ',', ' ') . ' km';
        }
        $m['score'] = (int) max(15, min(99, round($score)));
    }
    // On supprime la référence laissée par foreach (évite des effets de bord)
    unset($m);

    return $matches;
}

/**
 * Valide les champs du formulaire d'annonce.
 * Retourne [$data, $errors].
 */
function validate_post_input(PDO $pdo, array $in): array
{
    $errors = [];
    // Données nettoyées avec test_input()
    $data = [
        'type'            => $in['type'] ?? '',
        'category_id'     => (int) ($in['category_id'] ?? 0),
        'titre'           => test_input($in['titre'] ?? ''),
        'description'     => test_input($in['description'] ?? ''),
        'lieu'            => test_input($in['lieu'] ?? ''),
        'lat'             => $in['lat'] ?? '',
        'lng'             => $in['lng'] ?? '',
        'date_event'      => test_input($in['date_event'] ?? ''),
        'secret_question' => test_input($in['secret_question'] ?? ''),
    ];

    // Type : uniquement « perdu » ou « trouve »
    if (!in_array($data['type'], ['perdu', 'trouve'], true)) {
        $errors['type'] = "Indiquez s'il s'agit d'un objet perdu ou trouvé.";
    }

    // La catégorie choisie doit exister dans la base
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE id = :id');
    $stmt->execute(['id' => $data['category_id']]);
    if (!$stmt->fetchColumn()) {
        $errors['category_id'] = 'Choisissez une catégorie.';
    }

    // Longueur du titre et de la description
    if (str_len($data['titre']) < 5 || str_len($data['titre']) > 120) {
        $errors['titre'] = 'Le titre doit contenir entre 5 et 120 caractères.';
    }
    if (str_len($data['description']) < 15 || str_len($data['description']) > 2000) {
        $errors['description'] = 'La description doit contenir entre 15 et 2000 caractères.';
    }
    // Le lieu est obligatoire pour un objet trouvé, facultatif pour un objet perdu
    // (on ne sait pas toujours où on a perdu quelque chose).
    $locationRequired = $data['type'] !== 'perdu';

    if ($data['lieu'] === '' && !$locationRequired) {
        $data['lieu'] = null;
    } elseif (str_len($data['lieu']) < 3 || str_len($data['lieu']) > 150) {
        $errors['lieu'] = 'Précisez le lieu (3 à 150 caractères).';
    }

    // Coordonnées GPS : la Tunisie est entre 30° et 38° N, 7° et 12° E
    $noPin = $data['lat'] === '' && $data['lng'] === '';
    if ($noPin && !$locationRequired) {
        $data['lat'] = $data['lng'] = null;
    } elseif (!is_numeric($data['lat']) || !is_numeric($data['lng'])
        || $data['lat'] < 30 || $data['lat'] > 38 || $data['lng'] < 7 || $data['lng'] > 12) {
        $errors['map'] = 'Placez le repère sur la carte (en Tunisie).';
    } else {
        $data['lat'] = round((float) $data['lat'], 6);
        $data['lng'] = round((float) $data['lng'], 6);
    }

    // Date de l'événement : format AAAA-MM-JJ, ni dans le futur ni plus vieille d'un an
    $date = date_create_from_format('!Y-m-d', $data['date_event']);
    if (!$date || $date->format('Y-m-d') !== $data['date_event']) {
        $errors['date_event'] = 'Date invalide.';
    } elseif ($date > date_create('today')) {
        $errors['date_event'] = 'La date ne peut pas être dans le futur.';
    } elseif ($date < date_create('-1 year')) {
        $errors['date_event'] = 'La date ne peut pas remonter à plus d\'un an.';
    }

    // Question secrète : facultative, et seulement pour les objets trouvés
    if ($data['type'] === 'trouve' && $data['secret_question'] !== '') {
        if (str_len($data['secret_question']) < 8 || str_len($data['secret_question']) > 255) {
            $errors['secret_question'] = 'La question doit contenir entre 8 et 255 caractères (ou laissez le champ vide).';
        }
    } else {
        $data['secret_question'] = null;
    }

    return [$data, $errors];
}

/** Un fichier a-t-il été choisi dans le champ photo ? */
function photo_was_sent(): bool
{
    return ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}

/** Message d'erreur : la photo est obligatoire pour un objet trouvé. */
const PHOTO_REQUIRED_FOUND = 'La photo est obligatoire pour un objet trouvé : elle aide son propriétaire à le reconnaître.';
