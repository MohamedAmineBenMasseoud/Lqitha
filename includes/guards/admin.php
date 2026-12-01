<?php
/**
 * Garde administrateur : réservé aux comptes ayant le rôle "admin".
 */

// On vérifie d'abord que le visiteur est connecté (charge aussi $currentUser)
require __DIR__ . '/auth.php';

// Membre connecté mais non administrateur : accès refusé (403)
if (!is_admin()) {
    http_response_code(403);
    flash('danger', 'Accès réservé aux administrateurs.');
    redirect('index.php');
}
