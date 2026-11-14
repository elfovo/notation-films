<?php

// CRÉER (C) : l'internaute connecté note un film.

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use Notation\Auth;
use Notation\DejaNoteException;
use Notation\FilmInconnuException;
use Notation\Validation;
use Notation\Vue;

Vue::exigerPost();
$utilisateur = Auth::exigerConnexion();
if (!Auth::verifierCsrf($_POST['csrf'] ?? null)) {
    Vue::erreur(403, 'Formulaire expiré ou envoyé depuis un autre site. Rechargez la page.');
}

$idFilm = Validation::identifiant($_POST['id_film'] ?? null);
$note = Validation::note($_POST['note'] ?? null);
if ($idFilm === null || $note === null) {
    Vue::erreur(400, 'La note doit être un nombre entier de 0 à 10.');
}

try {
    // l'auteur est l'internaute de la session, jamais une valeur envoyée par le formulaire
    depot()->creer($utilisateur['email'], $idFilm, $note);
    Vue::flash('Votre note de ' . $note . ' / 10 est enregistrée.');
} catch (DejaNoteException $e) {
    Vue::flash($e->getMessage() . ' Vous pouvez la modifier dans « Mes notations ».', 'erreur');
} catch (FilmInconnuException) {
    Vue::erreur(404, 'Ce film n\'existe pas.');
}
Vue::rediriger('film.php?id=' . $idFilm);
