<?php
/**
 * Classement des « héros » : les membres qui ont aidé à rendre le plus d'objets.
 */

// Initialisation et accès réservé aux membres
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/auth.php';

// Classement des héros : points, puis nombre d'objets rendus grâce à eux
$heroes = $pdo->query(
    "SELECT u.id, u.prenom, u.nom, u.avatar, u.points,
            COUNT(DISTINCT p.id) AS nb_posts,
            (SELECT COUNT(*) FROM claims c JOIN posts pp ON pp.id = c.post_id
             WHERE c.status = 'conclue'
               AND ((pp.type = 'trouve' AND pp.user_id = u.id) OR (pp.type = 'perdu' AND c.claimer_id = u.id))
            ) AS nb_rendus
     FROM users u
     LEFT JOIN posts p ON p.user_id = u.id
     GROUP BY u.id, u.prenom, u.nom, u.avatar, u.points
     ORDER BY u.points DESC, nb_rendus DESC, nb_posts DESC, u.created_at ASC
     LIMIT 20"
)->fetchAll();

// Mon rang : nombre de membres qui ont plus de points que moi, + 1
$stmt = $pdo->prepare('SELECT COUNT(*) + 1 FROM users WHERE points > :points');
$stmt->execute(['points' => $currentUser['points']]);
$myRank = (int) $stmt->fetchColumn();

// Nombre total d'objets rendus sur le site
$totalRendus = (int) $pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'rendu'")->fetchColumn();

// Les 3 premiers sur le podium, les suivants dans le tableau
$podium = array_slice($heroes, 0, 3);
$others = array_slice($heroes, 3);

// Variables transmises à la vue
$title = 'Héros de Bizerte';
$template = 'users/leaderboard.phtml';
include ROOT_DIR . '/views/layout.phtml';
