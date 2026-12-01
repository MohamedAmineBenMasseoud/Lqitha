<?php
/**
 * Connexion d'un membre : vérification de l'e-mail et du mot de passe (password_verify).
 * Fonctionne en formulaire classique (POST puis redirection) ou en AJAX (réponse JSON).
 */

// Initialisation, puis page interdite aux membres déjà connectés
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/guest.php';

// Erreurs à afficher et e-mail saisi (réaffiché dans le formulaire en cas d'erreur)
$errors = [];
$email = '';
// Envoi en arrière-plan (fetch) : on répond en JSON pour animer la connexion côté client
$wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

// Traitement du formulaire envoyé
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Vérification du jeton CSRF
    csrf_check();

    // Données saisies (le mot de passe n'est pas nettoyé : il est comparé tel quel au hash)
    $email = test_input($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    // Anti force brute : 5 échecs maximum par adresse IP sur 5 minutes
    // Ménage : on oublie les tentatives de plus d'un jour
    $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = :ip AND attempted_at > (NOW() - INTERVAL 5 MINUTE)');
    $stmt->execute(['ip' => $ip]);
    $attempts = (int) $stmt->fetchColumn();

    if ($attempts >= MAX_LOGIN_ATTEMPTS) {
        $errors[] = 'Trop de tentatives échouées. Réessayez dans quelques minutes.';
    } elseif ($email === '' || $password === '') {
        $errors[] = 'Veuillez remplir tous les champs.';
    } else {
        // Recherche du compte par e-mail (requête préparée)
        $stmt = $pdo->prepare('SELECT id, prenom, password FROM users WHERE email = :email');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        // password_verify() compare le mot de passe saisi au hash stocké en base
        if ($user && password_verify($password, $user['password'])) {
            // Succès : on efface les échecs et on met à jour le hash si l'algorithme a évolué
            $pdo->prepare('DELETE FROM login_attempts WHERE ip = :ip')->execute(['ip' => $ip]);
            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                $pdo->prepare('UPDATE users SET password = :p WHERE id = :id')
                    ->execute(['p' => password_hash($password, PASSWORD_DEFAULT), 'id' => $user['id']]);
            }
            // Ouverture de la session

            login_user((int) $user['id']);

            // « Se souvenir de moi » coché : jeton de 7 jours glissants pour cet appareil
            if (!empty($_POST['remember'])) {
                remember_issue($pdo, (int) $user['id']);
            } else {
                remember_forget($pdo);
            }

            // Retour vers la page demandée avant la connexion (chemin local uniquement)
            $target = $_SESSION['redirect_after_login'] ?? 'index.php';
            unset($_SESSION['redirect_after_login']);
            // Refus des URL externes ("//site.com") : redirection ouverte impossible
            if (!is_string($target) || $target === '' || $target[0] !== '/' || str_starts_with($target, '//')) {
                $target = 'index.php';
            }
            // Mode AJAX : on renvoie l'adresse de destination au JavaScript
            if ($wantsJson) {
                // Même logique que redirect() : chemin absolu conservé, sinon préfixé par BASE_URL
                $url = preg_match('#^/#', $target) ? $target : BASE_URL . '/' . $target;
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true, 'redirect' => $url, 'prenom' => $user['prenom']]);
                exit;
            }
            redirect($target);
        }

        // Échec : on enregistre la tentative et on indique les essais restants
        $pdo->prepare('INSERT INTO login_attempts (ip, email) VALUES (:ip, :email)')
            ->execute(['ip' => $ip, 'email' => $email]);
        $left = MAX_LOGIN_ATTEMPTS - $attempts - 1;
        $errors[] = 'Email ou mot de passe incorrect.' . ($left > 0 && $left <= 2 ? " Encore $left essai(s)." : '');
    }
}

// Échec en mode AJAX : on renvoie les erreurs en JSON (pas de page HTML)
if ($wantsJson && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'errors' => $errors]);
    exit;
}

// Affichage du formulaire
$title = 'Connexion';
$template = 'auth/login.phtml';
include ROOT_DIR . '/views/layout.phtml';
