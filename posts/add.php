<?php
/**
 * Publication d'une annonce (objet perdu ou trouvé) — le « C » du CRUD.
 * Le formulaire est partagé avec la modification : views/posts/form.phtml.
 */

// Initialisation, accès réservé aux membres, fonctions des annonces
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';
require ROOT_DIR . '/includes/posts.php';

// Erreurs de validation par champ
$errors = [];
// Valeurs par défaut du formulaire (centre de Bizerte)
$post = [
    'type'            => in_array($_GET['type'] ?? '', ['perdu', 'trouve'], true) ? $_GET['type'] : 'perdu',
    'category_id'     => 0,
    'titre'           => '',
    'description'     => '',
    'lieu'            => '',
    'lat'             => '',
    'lng'             => '',
    'date_event'      => date('Y-m-d'),
    'secret_question' => '',
    'photo'           => null,
];

// Traitement du formulaire envoyé
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // Validation commune à l'ajout et à la modification (includes/posts.php)
    [$data, $errors] = validate_post_input($pdo, $_POST);
    $post = array_merge($post, $data);

    // Photo obligatoire pour un objet trouvé, facultative pour un objet perdu
    if ($data['type'] === 'trouve' && !photo_was_sent()) {
        $errors['photo'] = PHOTO_REQUIRED_FOUND;
    }

    // Envoi de la photo seulement si le formulaire est valide (pas de fichier orphelin)
    $photo = null;
    if (!$errors) {
        $photo = upload_image($_FILES['photo'] ?? null, 'posts', $uploadError);
        if ($uploadError) {
            $errors['photo'] = $uploadError;
        }
    }

    // Aucune erreur : insertion avec une requête préparée
    if (!$errors) {
        $stmt = $pdo->prepare(
            'INSERT INTO posts (user_id, category_id, type, titre, description, photo, lieu, lat, lng, date_event, secret_question)
             VALUES (:user_id, :category_id, :type, :titre, :description, :photo, :lieu, :lat, :lng, :date_event, :secret_question)'
        );
        $stmt->execute([
            'user_id'         => $currentUser['id'],
            'category_id'     => $data['category_id'],
            'type'            => $data['type'],
            'titre'           => $data['titre'],
            'description'     => $data['description'],
            'photo'           => $photo,
            'lieu'            => $data['lieu'],
            'lat'             => $data['lat'],
            'lng'             => $data['lng'],
            'date_event'      => $data['date_event'],
            'secret_question' => $data['secret_question'],
        ]);
        // Identifiant de l'annonce qui vient d'être créée
        $newId = (int) $pdo->lastInsertId();

        // On lance tout de suite la recherche de correspondances
        $matches = find_matches($pdo, find_post($pdo, $newId));
        if ($matches) {
            $n = count($matches);
            flash('success', $data['type'] === 'perdu'
                ? "🎯 Annonce publiée ! $n objet(s) trouvé(s) à proximité pourrai(en)t être le vôtre."
                : "🎯 Annonce publiée ! $n personne(s) ont signalé un objet similaire perdu à proximité.");
            redirect("posts/details.php?id=$newId#matches");
        }
        // Aucune correspondance pour l'instant
        flash('success', 'Annonce publiée ! Nous vous préviendrons dès qu\'une correspondance apparaît.');
        redirect("posts/details.php?id=$newId");
    }
}

// Affichage du formulaire ($mode indique à la vue qu'il s'agit d'un ajout ; $useMap charge Leaflet)
$categories = get_categories($pdo);
$mode = 'add';
$title = 'Publier une annonce';
$template = 'posts/form.phtml';
$useMap = true;
include ROOT_DIR . '/views/layout.phtml';
