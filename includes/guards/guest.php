<?php
/**
 * Garde "visiteur" : si une session est déjà ouverte,
 * pas d'accès aux pages de connexion / inscription.
 */

// Déjà connecté : retour à la liste des annonces
if (is_logged_in()) {
    redirect('index.php');
}
