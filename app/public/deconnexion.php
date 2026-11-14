<?php

// Déconnexion : en POST avec jeton, pour qu'un lien piégé ne puisse pas déconnecter l'internaute.

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use Notation\Auth;
use Notation\Vue;

Vue::exigerPost();
if (!Auth::verifierCsrf($_POST['csrf'] ?? null)) {
    Vue::erreur(403, 'Formulaire expiré. Rechargez la page.');
}
Auth::fermerSession();
Auth::demarrerSession();
Vue::flash('Vous êtes déconnecté.', 'info');
Vue::rediriger('index.php');
