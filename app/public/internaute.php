<?php

// LIRE (R) : notations d'un internaute précis. Page de modération, réservée aux administrateurs :
// les emails des internautes ne sont jamais affichés au public.

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use Notation\Auth;
use Notation\Validation;
use Notation\Vue;

Auth::exigerConnexion();
if (!Auth::estAdmin()) {
    Vue::erreur(403, 'Page réservée aux administrateurs.');
}

$email = null;
if (isset($_GET['email'])) {
    $email = Validation::email($_GET['email']);
    if ($email === null) {
        Vue::erreur(400, 'Adresse email invalide.');
    }
}

if ($email === null) {
    $internautes = depot()->internautes();
    Vue::entete('Modération');
    ?>
<h1>Modération : internautes</h1>
<table>
  <thead><tr><th scope="col">Internaute</th><th scope="col">Email</th><th scope="col">Rôle</th><th scope="col">Notes</th></tr></thead>
  <tbody>
  <?php foreach ($internautes as $i) : ?>
    <tr>
      <td><a href="internaute.php?email=<?= Vue::e(rawurlencode($i['email'])) ?>"><?= Vue::e($i['prenom'] . ' ' . $i['nom']) ?></a></td>
      <td><?= Vue::e($i['email']) ?></td>
      <td><?= Vue::e($i['role']) ?></td>
      <td><?= (int) $i['nb_notes'] ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
    <?php
    Vue::pied();
    exit;
}

$internaute = depot()->internaute($email);
if ($internaute === null) {
    Vue::erreur(404, 'Cet internaute n\'existe pas.');
}
$notations = depot()->parInternaute($email);
Vue::entete('Notations de ' . $internaute['prenom']);
?>
<p><a href="internaute.php">← Tous les internautes</a></p>
<h1>Notations de <?= Vue::e($internaute['prenom'] . ' ' . $internaute['nom']) ?></h1>
<?php if ($notations === []) : ?>
  <p>Aucune notation.</p>
<?php else : ?>
  <table>
    <thead><tr><th scope="col">Film</th><th scope="col">Note</th><th scope="col">Modération</th></tr></thead>
    <tbody>
    <?php foreach ($notations as $n) : ?>
      <tr>
        <td><a href="film.php?id=<?= (int) $n['id_film'] ?>"><?= Vue::e($n['titre']) ?></a></td>
        <td><?= (int) $n['note'] ?> / 10</td>
        <td>
          <form method="post" action="supprimer.php" class="en-ligne">
            <?= Vue::champCsrf() ?>
            <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
            <input type="hidden" name="retour" value="internaute">
            <input type="hidden" name="email" value="<?= Vue::e($email) ?>">
            <button type="submit" class="danger">Supprimer</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
<?php
Vue::pied();
