<?php
/**
 * Inscription d'un nouveau membre (photo de profil obligatoire).
 * Le mot de passe est enregistré haché avec password_hash().
 */

// Initialisation, puis page interdite aux membres déjà connectés
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/guest.php';

// Erreurs par champ et valeurs saisies (réaffichées en cas d'erreur)
$errors = [];
$old = ['nom' => '', 'prenom' => '', 'email' => '', 'telephone' => ''];

// Traitement du formulaire envoyé
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Nettoyage des données (e-mail en minuscules, téléphone sans espaces)
    $old = [
        'nom'       => test_input($_POST['nom'] ?? ''),
        'prenom'    => test_input($_POST['prenom'] ?? ''),
        'email'     => strtolower(test_input($_POST['email'] ?? '')),
        'telephone' => preg_replace('/\s+/', '', test_input($_POST['telephone'] ?? '')),
    ];
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['password_confirm'] ?? '';

    // Validation des champs
    if (str_len($old['nom']) < 2 || str_len($old['nom']) > 60) {
        $errors['nom'] = 'Le nom doit contenir entre 2 et 60 caractères.';
    }
    if (str_len($old['prenom']) < 2 || str_len($old['prenom']) > 60) {
        $errors['prenom'] = 'Le prénom doit contenir entre 2 et 60 caractères.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Adresse e-mail invalide.';
    } else {
        // L'adresse e-mail doit être unique
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :email');
        $stmt->execute(['email' => $old['email']]);
        if ($stmt->fetchColumn() > 0) {
            $errors['email'] = 'Cette adresse e-mail est déjà utilisée.';
        }
    }
    // Téléphone facultatif : 8 chiffres, éventuellement précédés de +216
    if ($old['telephone'] !== '' && !preg_match('/^(\+216)?[2-9]\d{7}$/', $old['telephone'])) {
        $errors['telephone'] = 'Numéro tunisien invalide (8 chiffres).';
    }
    // Mot de passe : 8 caractères minimum, au moins une lettre et un chiffre
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $errors['password'] = 'Au moins 8 caractères, avec des lettres et des chiffres.';
    } elseif ($password !== $confirm) {
        $errors['password_confirm'] = 'Les deux mots de passe ne correspondent pas.';
    }

    // Photo de profil OBLIGATOIRE (envoyée seulement si le reste est valide)
    $avatar = null;
    if (!$errors) {
        $avatar = upload_image($_FILES['avatar'] ?? null, 'avatars', $uploadError);
        if ($uploadError) {
            $errors['avatar'] = $uploadError;
        } elseif (!$avatar) {
            $errors['avatar'] = 'La photo de profil est obligatoire.';
        }
    } elseif (($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $errors['avatar'] = 'La photo de profil est obligatoire.';
    }

    // Aucune erreur : création du compte avec une requête préparée
    if (!$errors) {
        $stmt = $pdo->prepare(
            'INSERT INTO users (nom, prenom, email, telephone, password, avatar)
             VALUES (:nom, :prenom, :email, :telephone, :password, :avatar)'
        );
        $stmt->execute([
            'nom'       => $old['nom'],
            'prenom'    => $old['prenom'],
            'email'     => $old['email'],
            'telephone' => $old['telephone'] !== '' ? $old['telephone'] : null,
            'password'  => password_hash($password, PASSWORD_DEFAULT),
            'avatar'    => $avatar,
        ]);

        // Le nouveau membre est connecté directement
        login_user((int) $pdo->lastInsertId());
        flash('success', 'Bienvenue sur Lqitha, ' . $old['prenom'] . ' ! Votre compte est créé 🎉');
        redirect('index.php');
    }
}

// Affichage du formulaire
$title = 'Inscription';
$template = 'auth/register.phtml';
include ROOT_DIR . '/views/layout.phtml';
