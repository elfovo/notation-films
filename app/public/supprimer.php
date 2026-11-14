<?php

// SUPPRIMER (D) : l'auteur supprime sa notation ; un administrateur peut supprimer toute notation.

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use Notation\Auth;
use Notation\Validation;
use Notation\Vue;

Vue::exigerPost();
$utilisateur = Auth::exigerConnexion();
if (!Auth::verifierCsrf($_POST['csrf'] ?? null)) {
    Vue::erreur(403, 'Formulaire expiré ou envoyé depuis un autre site. Rechargez la page.');
}

$id = Validation::identifiant($_POST['id'] ?? null);
if ($id === null) {
    Vue::erreur(400, 'Identifiant de notation invalide.');
}

if (!depot()->supprimer($id, $utilisateur['email'], Auth::estAdmin())) {
    depot()->auteur($id) === null
        ? Vue::erreur(404, 'Cette notation n\'existe pas.')
        : Vue::erreur(403, 'Vous ne pouvez supprimer que vos propres notations.');
}
Vue::flash('La notation a été supprimée.');

// Page de retour choisie dans une liste fixe : jamais une adresse fournie par le formulaire
$retour = match ($_POST['retour'] ?? '') {
    'film' => 'film.php?id=' . (Validation::identifiant($_POST['id_film'] ?? null) ?? 0),
    'internaute' => 'internaute.php?email=' . rawurlencode(Validation::email($_POST['email'] ?? null) ?? ''),
    default => 'mes-notations.php',
};
Vue::rediriger($retour);
