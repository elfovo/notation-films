<?php

// LIRE (R) : les notations de l'internaute connecté, avec MODIFIER (U) et SUPPRIMER (D).

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use Notation\Auth;
use Notation\Vue;

$utilisateur = Auth::exigerConnexion();
$notations = depot()->parInternaute($utilisateur['email']);

Vue::entete('Mes notations');
?>
<h1>Mes notations</h1>
<?php if ($notations === []) : ?>
  <p>Vous n'avez encore noté aucun film. <a href="index.php">Voir les films</a></p>
<?php else : ?>
  <table>
    <thead><tr><th scope="col">Film</th><th scope="col">Ma note</th><th scope="col">Supprimer</th></tr></thead>
    <tbody>
    <?php foreach ($notations as $n) : ?>
      <tr>
        <td><a href="film.php?id=<?= (int) $n['id_film'] ?>"><?= Vue::e($n['titre']) ?></a> (<?= Vue::e($n['annee']) ?>)</td>
        <td>
          <form method="post" action="modifier.php" class="en-ligne">
            <?= Vue::champCsrf() ?>
            <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
            <label for="note-<?= (int) $n['id'] ?>" class="sr-only">Note pour <?= Vue::e($n['titre']) ?></label>
            <select id="note-<?= (int) $n['id'] ?>" name="note">
              <?php foreach (Vue::notesPossibles() as $v) : ?>
                <option value="<?= $v ?>"<?= $v === (int) $n['note'] ? ' selected' : '' ?>><?= $v ?> / 10</option>
              <?php endforeach; ?>
            </select>
            <button type="submit">Modifier</button>
          </form>
        </td>
        <td>
          <form method="post" action="supprimer.php" class="en-ligne">
            <?= Vue::champCsrf() ?>
            <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
            <input type="hidden" name="retour" value="mes-notations">
            <button type="submit" class="danger">Supprimer<span class="sr-only"> ma note pour <?= Vue::e($n['titre']) ?></span></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
<?php
Vue::pied();
