<?php

/**
 * Chargé en tête de chaque page : classes, en-têtes de sécurité, gestion des erreurs, session.
 */

declare(strict_types=1);

use Notation\Auth;
use Notation\Database;
use Notation\NotationRepository;
use Notation\Vue;

// Chargement automatique des classes Notation\Xxx depuis src/Xxx.php (aucune dépendance externe)
spl_autoload_register(static function (string $classe): void {
    $prefixe = 'Notation\\';
    if (str_starts_with($classe, $prefixe)) {
        require __DIR__ . '/src/' . substr($classe, strlen($prefixe)) . '.php';
    }
});

// En-têtes de sécurité envoyés avec chaque page
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');      // le navigateur ne devine pas le type d'un fichier
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');                // pas d'affichage dans une page piégée (clickjacking)

// Toute erreur imprévue : détail dans le journal du serveur, message neutre pour le visiteur
set_exception_handler(static function (Throwable $e): void {
    error_log('[notation] ' . $e::class . ' : ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')');
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo '<!doctype html><html lang="fr"><meta charset="utf-8"><title>Erreur</title>'
        . '<p>Une erreur est survenue. Réessayez dans un instant.</p></html>';
});

Auth::demarrerSession();

function depot(): NotationRepository
{
    static $depot = null;
    return $depot ??= new NotationRepository(Database::lecture(), Database::ecriture());
}
