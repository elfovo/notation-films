<?php

// LIRE (R) : toutes les notations d'un film. Formulaire CRÉER (C) pour l'internaute connecté.

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use Notation\Auth;
use Notation\Validation;
use Notation\Vue;

$idFilm = Validation::identifiant($_GET['id'] ?? null);
if ($idFilm === null) {
    Vue::erreur(400, 'Identifiant de film invalide.');
}
$film = depot()->film($idFilm);
if ($film === null) {
    Vue::erreur(404, 'Ce film n\'existe pas.');
}
$notations = depot()->parFilm($idFilm);
$utilisateur = Auth::utilisateur();
$maNote = $utilisateur === null ? null : depot()->noteDe($utilisateur['email'], $idFilm);

Vue::entete($film['titre']);
?>
<p><a href="index.php">← Tous les films</a></p>
<h1><?= Vue::e($film['titre']) ?> <span class="annee">(<?= Vue::e($film['annee']) ?>)</span></h1>
<p><?= Vue::e($film['genre']) ?> · <?= (int) $film['nb_notes'] ?> note(s) · moyenne
  <?= $film['moyenne'] === null ? '—' : Vue::e($film['moyenne']) . ' / 10' ?></p>

<?php if ($utilisateur === null) : ?>
  <p><a href="connexion.php">Connectez-vous</a> pour noter ce film.</p>
<?php elseif ($maNote !== null) : ?>
  <p>Vous avez donné <?= $maNote ?> / 10 à ce film. <a href="mes-notations.php">Modifier ou supprimer ma note</a></p>
<?php else : ?>
  <form method="post" action="noter.php" class="carte">
    <?= Vue::champCsrf() ?>
    <input type="hidden" name="id_film" value="<?= $idFilm ?>">
    <label for="note">Ma note</label>
    <select id="note" name="note" required>
      <?php foreach (Vue::notesPossibles() as $n) : ?><option value="<?= $n ?>"><?= $n ?> / 10</option><?php endforeach; ?>
    </select>
    <button type="submit">Noter ce film</button>
  </form>
<?php endif; ?>

<h2>Notations</h2>
<?php if ($notations === []) : ?>
  <p>Ce film n'a pas encore été noté.</p>
<?php else : ?>
  <table>
    <thead><tr><th scope="col">Internaute</th><th scope="col">Note</th><?php if (Auth::estAdmin()) : ?><th scope="col">Modération</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($notations as $n) : ?>
      <tr>
        <td><?= Vue::e(Vue::auteur($n['prenom'], $n['nom'])) ?></td>
        <td><?= (int) $n['note'] ?> / 10</td>
        <?php if (Auth::estAdmin()) : ?>
          <td>
            <form method="post" action="supprimer.php" class="en-ligne">
              <?= Vue::champCsrf() ?>
              <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
              <input type="hidden" name="retour" value="film">
              <input type="hidden" name="id_film" value="<?= $idFilm ?>">
              <button type="submit" class="danger">Supprimer</button>
            </form>
          </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
<?php
Vue::pied();
