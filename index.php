<?php
/**
 * Page d'accueil : liste des annonces avec recherche, filtres et pagination.
 * Contrôleur (logique PHP) ; l'affichage est dans views/index.phtml.
 */

// Initialisation (session, PDO, fonctions) puis accès réservé aux membres connectés
require __DIR__ . '/includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';
require ROOT_DIR . '/includes/posts.php';

// Filtres + pagination (fonctionne aussi sans JavaScript)
$filters = parse_filters($_GET, is_admin());   // annonces "rendu" : admin uniquement
$page = max(1, (int) ($_GET['page'] ?? 1));
$result = search_posts($pdo, $filters, $page);
$categories = get_categories($pdo);

// Chiffres clés pour le bandeau d'accueil
$stats = $pdo->query(
    "SELECT SUM(type = 'perdu' AND status = 'ouvert')  AS perdus,
            SUM(type = 'trouve' AND status = 'ouvert') AS trouves,
            SUM(status = 'rendu')                      AS rendus
     FROM posts"
)->fetch();

// Correspondances pour MES annonces ouvertes ("Peut-être le vôtre ?")
// Pour chacune, on compte les annonces opposées qui pourraient correspondre
$stmt = $pdo->prepare("SELECT * FROM posts WHERE user_id = :id AND status = 'ouvert' ORDER BY created_at DESC");
$stmt->execute(['id' => $currentUser['id']]);
$myMatches = [];
foreach ($stmt->fetchAll() as $myPost) {
    $count = count(find_matches($pdo, $myPost));
    if ($count > 0) {
        $myMatches[] = ['post' => $myPost, 'count' => $count];
    }
}

// Variables transmises à la vue, puis affichage par le layout commun
$title = 'Annonces';
$template = 'index.phtml';
include ROOT_DIR . '/views/layout.phtml';
