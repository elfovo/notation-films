<?php

// METTRE À JOUR (U) : l'auteur modifie la note de sa notation.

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
$note = Validation::note($_POST['note'] ?? null);
if ($id === null || $note === null) {
    Vue::erreur(400, 'La note doit être un nombre entier de 0 à 10.');
}

if (!depot()->modifier($id, $utilisateur['email'], $note)) {
    // rien n'a été modifié : la notation n'existe pas, ou elle appartient à quelqu'un d'autre
    depot()->auteur($id) === null
        ? Vue::erreur(404, 'Cette notation n\'existe pas.')
        : Vue::erreur(403, 'Vous ne pouvez modifier que vos propres notations.');
}
Vue::flash('Votre note a été modifiée : ' . $note . ' / 10.');
Vue::rediriger('mes-notations.php');
