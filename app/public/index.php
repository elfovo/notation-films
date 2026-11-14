<?php

// Liste des films, avec le nombre de notes et la moyenne (lecture seule, accessible à tous)

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use Notation\Vue;

$films = depot()->films();

Vue::entete('Films');
?>
<h1>Films</h1>
<table>
  <caption>Moyenne des notes de chaque film, sur 10</caption>
  <thead><tr><th scope="col">Film</th><th scope="col">Année</th><th scope="col">Genre</th><th scope="col">Notes</th><th scope="col">Moyenne</th></tr></thead>
  <tbody>
  <?php foreach ($films as $film) : ?>
    <tr>
      <td><a href="film.php?id=<?= (int) $film['id'] ?>"><?= Vue::e($film['titre']) ?></a></td>
      <td><?= Vue::e($film['annee']) ?></td>
      <td><?= Vue::e($film['genre']) ?></td>
      <td><?= (int) $film['nb_notes'] ?></td>
      <td><?= $film['moyenne'] === null ? '—' : Vue::e($film['moyenne']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php
Vue::pied();
