<?php

// Connexion d'un internaute : email + mot de passe.

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use Notation\Auth;
use Notation\Database;
use Notation\Validation;
use Notation\Vue;

if (Auth::utilisateur() !== null) {
    Vue::rediriger('mes-notations.php');
}

$erreur = null;
$emailSaisi = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!Auth::verifierCsrf($_POST['csrf'] ?? null)) {
        Vue::erreur(403, 'Formulaire expiré ou envoyé depuis un autre site. Rechargez la page.');
    }
    $emailSaisi = is_string($_POST['email'] ?? null) ? mb_substr($_POST['email'], 0, 254) : '';
    $attente = Auth::secondesDeBlocage();
    if ($attente > 0) {
        http_response_code(429);
        $erreur = "Trop d'essais. Réessayez dans $attente secondes.";
    } else {
        $email = Validation::email($_POST['email'] ?? null);
        $motDePasse = Validation::motDePasse($_POST['mot_de_passe'] ?? null);
        $utilisateur = ($email !== null && $motDePasse !== null)
            ? Auth::verifier(Database::ecriture(), $email, $motDePasse)
            : null;
        if ($utilisateur !== null) {
            Auth::ouvrirSession($utilisateur);
            Vue::flash('Bonjour ' . $utilisateur['prenom'] . ', vous êtes connecté.');
            Vue::rediriger('mes-notations.php');
        }
        Auth::noterEchec();
        http_response_code(401);
        // même message que l'email existe ou non : on ne révèle pas qui est inscrit
        $erreur = 'Email ou mot de passe incorrect.';
    }
}

Vue::entete('Connexion');
?>
<h1>Connexion</h1>
<?php if ($erreur !== null) : ?><p class="message erreur" role="alert"><?= Vue::e($erreur) ?></p><?php endif; ?>
<form method="post" action="connexion.php" class="carte">
  <?= Vue::champCsrf() ?>
  <label for="email">Email</label>
  <input id="email" name="email" type="email" autocomplete="username" maxlength="254" required value="<?= Vue::e($emailSaisi) ?>">
  <label for="mot_de_passe">Mot de passe</label>
  <input id="mot_de_passe" name="mot_de_passe" type="password" autocomplete="current-password" maxlength="200" required>
  <button type="submit">Se connecter</button>
</form>
<?php
Vue::pied();
