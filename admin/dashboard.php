<?php
/**
 * Administration : tableau de bord (indicateurs, graphiques Chart.js, dernières annonces).
 */

// Initialisation, accès réservé aux administrateurs
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/admin.php';

// Indicateurs clés
$kpi = $pdo->query(
    "SELECT (SELECT COUNT(*) FROM users) AS users,
            (SELECT COUNT(*) FROM posts) AS posts,
            (SELECT COUNT(*) FROM posts WHERE status = 'ouvert') AS ouverts,
            (SELECT COUNT(*) FROM posts WHERE status = 'rendu')  AS rendus,
            (SELECT COUNT(*) FROM claims WHERE status = 'en_attente') AS claims_pending,
            (SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL 30 DAY) AS new_users"
)->fetch();
// Taux de résolution : pourcentage d'annonces rendues
$kpi['taux'] = $kpi['posts'] > 0 ? round($kpi['rendus'] / $kpi['posts'] * 100) : 0;

// Annonces par catégorie (perdus / trouvés)
$byCategory = $pdo->query(
    "SELECT c.nom,
            COALESCE(SUM(p.type = 'perdu'), 0)  AS perdus,
            COALESCE(SUM(p.type = 'trouve'), 0) AS trouves
     FROM categories c
     LEFT JOIN posts p ON p.category_id = c.id
     GROUP BY c.id, c.nom
     ORDER BY (COALESCE(SUM(p.type = 'perdu'), 0) + COALESCE(SUM(p.type = 'trouve'), 0)) DESC, c.nom"
)->fetchAll();

// Évolution sur les 6 derniers mois
// On prépare les 6 mois à 0 (un mois sans annonce doit quand même apparaître sur le graphique)
$months = [];
for ($i = 5; $i >= 0; $i--) {
    $d = date_create('first day of this month')->modify("-$i month");
    $months[$d->format('Y-m')] = ['label' => fr_month_short($d), 'perdu' => 0, 'trouve' => 0, 'rendu' => 0];
}
// Nombre d'annonces par mois, type et statut
$rows = $pdo->query(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, type, status, COUNT(*) AS n
     FROM posts
     WHERE created_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
     GROUP BY ym, type, status"
)->fetchAll();
// On remplit le tableau des mois avec les résultats de la requête
foreach ($rows as $r) {
    if (isset($months[$r['ym']])) {
        $months[$r['ym']][$r['type']] += (int) $r['n'];
        if ($r['status'] === 'rendu') {
            $months[$r['ym']]['rendu'] += (int) $r['n'];
        }
    }
}

// Lieux les plus fréquents
$hotspots = $pdo->query(
    'SELECT lieu, COUNT(*) AS n FROM posts WHERE lieu IS NOT NULL GROUP BY lieu ORDER BY n DESC, lieu LIMIT 5'
)->fetchAll();

// Dernières annonces (modération)
$recent = $pdo->query(
    'SELECT p.id, p.titre, p.type, p.status, p.created_at, u.prenom, u.nom, u.avatar, c.nom AS categorie
     FROM posts p
     JOIN users u ON u.id = p.user_id
     JOIN categories c ON c.id = p.category_id
     ORDER BY p.created_at DESC LIMIT 8'
)->fetchAll();

// Données envoyées aux graphiques (assets/js/dashboard.js) en JSON
$chartData = [
    'categories' => [
        'labels'  => array_column($byCategory, 'nom'),
        'perdus'  => array_map('intval', array_column($byCategory, 'perdus')),
        'trouves' => array_map('intval', array_column($byCategory, 'trouves')),
    ],
    'months' => [
        'labels' => array_column($months, 'label'),
        'perdu'  => array_column($months, 'perdu'),
        'trouve' => array_column($months, 'trouve'),
        'rendu'  => array_column($months, 'rendu'),
    ],
    'status' => [(int) $kpi['ouverts'], (int) $kpi['rendus']],
];

// Variables transmises à la vue ; $useCharts charge Chart.js
$title = 'Tableau de bord';
$template = 'admin/dashboard.phtml';
$useCharts = true;
$pageScripts = ['assets/js/dashboard.js'];
include ROOT_DIR . '/views/layout.phtml';
