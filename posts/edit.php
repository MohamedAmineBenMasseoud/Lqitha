<?php
/**
 * Modification d'une annonce — le « U » du CRUD (auteur ou administrateur).
 * Même formulaire que l'ajout : views/posts/form.phtml avec $mode = 'edit'.
 */

// Initialisation, accès réservé aux membres, fonctions des annonces
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';
require ROOT_DIR . '/includes/posts.php';

// Annonce à modifier (identifiant reçu dans l'URL)
$id = (int) ($_GET['id'] ?? 0);
$original = find_post($pdo, $id);

if (!$original) {
    flash('warning', 'Cette annonce n\'existe pas ou a été supprimée.');
    redirect('index.php');
}
// Seul l'auteur (ou un administrateur) peut modifier l'annonce
if ((int) $original['user_id'] !== (int) $currentUser['id'] && !is_admin()) {
    http_response_code(403);
    flash('danger', 'Vous ne pouvez modifier que vos propres annonces.');
    redirect("posts/details.php?id=$id");
}

// Erreurs de validation ; le formulaire est pré-rempli avec l'annonce actuelle
$errors = [];
$post = $original;

// Traitement du formulaire envoyé
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // Même validation que pour l'ajout
    [$data, $errors] = validate_post_input($pdo, $_POST);
    $post = array_merge($original, $data);

    // Un objet trouvé doit garder une photo (actuelle ou nouvelle)
    $keepsPhoto = $original['photo'] && empty($_POST['remove_photo']);
    if ($data['type'] === 'trouve' && !photo_was_sent() && !$keepsPhoto) {
        $errors['photo'] = PHOTO_REQUIRED_FOUND;
    }

    // Photo : nouvelle photo envoyée, photo supprimée, ou photo actuelle conservée
    $photo = $original['photo'];
    $newPhoto = null;
    if (!$errors) {
        $newPhoto = upload_image($_FILES['photo'] ?? null, 'posts', $uploadError);
        if ($uploadError) {
            $errors['photo'] = $uploadError;
        } elseif ($newPhoto) {
            $photo = $newPhoto;
        } elseif (!empty($_POST['remove_photo'])) {
            $photo = null;
        }
    }

    // Aucune erreur : mise à jour avec une requête préparée
    if (!$errors) {
        $stmt = $pdo->prepare(
            'UPDATE posts SET category_id = :category_id, type = :type, titre = :titre, description = :description,
                    photo = :photo, lieu = :lieu, lat = :lat, lng = :lng, date_event = :date_event,
                    secret_question = :secret_question
             WHERE id = :id'
        );
        $stmt->execute([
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
            'id'              => $id,
        ]);

        // L'ancienne photo n'est plus utilisée : on supprime le fichier
        if ($photo !== $original['photo']) {
            delete_upload('posts', $original['photo']);
        }

        flash('success', 'Annonce mise à jour.');
        redirect("posts/details.php?id=$id");
    }
}

// Affichage du formulaire en mode modification
$categories = get_categories($pdo);
$mode = 'edit';
$title = 'Modifier l\'annonce';
$template = 'posts/form.phtml';
$useMap = true;
include ROOT_DIR . '/views/layout.phtml';
