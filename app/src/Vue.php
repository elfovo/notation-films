<?php

declare(strict_types=1);

namespace Notation;

/**
 * Affichage : gabarit commun, échappement et messages.
 */
final class Vue
{
    /**
     * Échappe une valeur avant de l'écrire dans le HTML (protection contre le XSS).
     * Toute donnée affichée passe par cette fonction, y compris celles qui viennent de la base.
     */
    public static function e(mixed $valeur): string
    {
        return htmlspecialchars((string) $valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function entete(string $titre): void
    {
        $utilisateur = Auth::utilisateur();
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        ?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= self::e($titre) ?> — Notation de films</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <header class="entete">
    <a class="logo" href="index.php">Notation de films</a>
    <nav aria-label="Menu principal">
      <a href="index.php">Films</a>
        <?php if ($utilisateur !== null) : ?>
        <a href="mes-notations.php">Mes notations</a>
            <?php if (Auth::estAdmin()) : ?>
        <a href="internaute.php">Modération</a>
            <?php endif; ?>
        <form method="post" action="deconnexion.php" class="en-ligne">
          <input type="hidden" name="csrf" value="<?= self::e(Auth::jetonCsrf()) ?>">
          <button type="submit" class="lien">Se déconnecter (<?= self::e($utilisateur['prenom']) ?>)</button>
        </form>
        <?php else : ?>
        <a href="connexion.php">Se connecter</a>
        <?php endif; ?>
    </nav>
  </header>
  <main>
        <?php if (is_array($flash)) : ?>
      <p class="message <?= self::e($flash['type']) ?>" role="status"><?= self::e($flash['texte']) ?></p>
        <?php endif; ?>
        <?php
    }

    public static function pied(): void
    {
        ?>
  </main>
</body>
</html>
        <?php
    }

    /** Champ caché du jeton anti-CSRF, à mettre dans chaque formulaire POST. */
    public static function champCsrf(): string
    {
        return '<input type="hidden" name="csrf" value="' . self::e(Auth::jetonCsrf()) . '">';
    }

    /** Message affiché une fois, sur la page suivante. */
    public static function flash(string $texte, string $type = 'succes'): void
    {
        $_SESSION['flash'] = ['texte' => $texte, 'type' => $type];
    }

    /** Redirection après un envoi de formulaire (motif POST / redirection / GET). */
    public static function rediriger(string $page): never
    {
        header('Location: ' . $page, true, 303);
        exit;
    }

    /** Page d'erreur avec le bon code HTTP, sans aucun détail technique. */
    public static function erreur(int $code, string $message): never
    {
        http_response_code($code);
        self::entete('Erreur ' . $code);
        echo '<h1>Erreur ' . $code . '</h1><p>' . self::e($message) . '</p><p><a href="index.php">Retour aux films</a></p>';
        self::pied();
        exit;
    }

    /** Les actions qui modifient des données n'acceptent que POST. */
    public static function exigerPost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Allow: POST');
            self::erreur(405, 'Cette action ne s\'utilise que depuis un formulaire.');
        }
    }

    /** Affichage d'une personne sans exposer son email : « Léa M. » */
    public static function auteur(string $prenom, string $nom): string
    {
        return $prenom . ' ' . mb_substr($nom, 0, 1) . '.';
    }

    /** @return list<int> */
    public static function notesPossibles(): array
    {
        return range(Validation::NOTE_MIN, Validation::NOTE_MAX);
    }
}
