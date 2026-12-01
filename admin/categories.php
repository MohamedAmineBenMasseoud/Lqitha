<?php
/**
 * Administration : gestion des catégories (ajout, modification, suppression).
 */

// Initialisation, accès réservé aux administrateurs
require __DIR__ . '/../includes/bootstrap.php';
require ROOT_DIR . '/includes/guards/admin.php';

// Erreurs de validation et catégorie à modifier (?edit=<id>)
$errors = [];
$editId = (int) ($_GET['edit'] ?? 0);

/* ---------------------- Actions (POST) : ajout / modification / suppression ---------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    // Nom nettoyé ; icône Bootstrap Icons par défaut si le champ est vide
    $nom = test_input($_POST['nom'] ?? '');
    $icone = test_input($_POST['icone'] ?? '') ?: 'bi-box-seam';

    // Enregistrement : modification si un id est envoyé, ajout sinon
    if ($action === 'save') {
        // Validation : longueur du nom, et nom de classe d'icône du type « bi-xxx »
        if (str_len($nom) < 2 || str_len($nom) > 60) {
            $errors['nom'] = 'Le nom doit contenir entre 2 et 60 caractères.';
        }
        if (!preg_match('/^bi-[a-z0-9-]+$/', $icone)) {
            $errors['icone'] = 'Classe d\'icône invalide (ex. : bi-phone).';
        }

        if (!$errors) {
            try {
                if ($id > 0) {
                    $pdo->prepare('UPDATE categories SET nom = :nom, icone = :icone WHERE id = :id')
                        ->execute(['nom' => $nom, 'icone' => $icone, 'id' => $id]);
                    flash('success', 'Catégorie modifiée.');
                } else {
                    $pdo->prepare('INSERT INTO categories (nom, icone) VALUES (:nom, :icone)')
                        ->execute(['nom' => $nom, 'icone' => $icone]);
                    flash('success', 'Catégorie ajoutée.');
                }
                redirect('admin/categories.php');
            } catch (PDOException $e) {
                // Code 23000 = violation de contrainte : le nom est déjà pris (UNIQUE)
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
                $errors['nom'] = 'Cette catégorie existe déjà.';
            }
        }
        // En cas d'erreur, le formulaire reste en mode modification
        $editId = $id;
    // Suppression d'une catégorie
    } elseif ($action === 'delete') {
        try {
            $pdo->prepare('DELETE FROM categories WHERE id = :id')->execute(['id' => $id]);
            flash('success', 'Catégorie supprimée.');
        } catch (PDOException $e) {
            // Clé étrangère ON DELETE RESTRICT : la catégorie est utilisée par des annonces
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            flash('danger', 'Impossible de supprimer : des annonces utilisent cette catégorie.');
        }
        redirect('admin/categories.php');
    }
}

// Liste des catégories avec le nombre d'annonces de chacune
$categories = $pdo->query(
    'SELECT c.id, c.nom, c.icone, COUNT(p.id) AS nb_posts
     FROM categories c LEFT JOIN posts p ON p.category_id = c.id
     GROUP BY c.id, c.nom, c.icone
     ORDER BY c.nom = \'Autre\', c.nom'
)->fetchAll();

// Catégorie en cours de modification
$editing = ['id' => 0, 'nom' => $_POST['nom'] ?? '', 'icone' => $_POST['icone'] ?? 'bi-box-seam'];
foreach ($categories as $cat) {
    if ((int) $cat['id'] === $editId && !$errors) {
        $editing = $cat;
    }
}
if ($errors) {
    $editing['id'] = $editId;
}

// Variables transmises à la vue
$title = 'Catégories';
$template = 'admin/categories.phtml';
include ROOT_DIR . '/views/layout.phtml';
