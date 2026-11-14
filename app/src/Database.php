<?php

declare(strict_types=1);

namespace Notation;

use PDO;
use RuntimeException;

/**
 * Connexions PDO à MySQL.
 *
 * L'application utilise deux comptes MySQL, chacun avec le minimum de droits :
 *  - lecture()  : compte app_lecture, SELECT seulement (et pas l'empreinte des mots de passe) ;
 *  - ecriture() : compte app_ecriture, qui peut créer une notation, modifier sa note ou la supprimer.
 * Une faille dans une page d'affichage ne donne donc jamais le droit d'écrire.
 */
final class Database
{
    /** @var array<string, PDO> */
    private static array $connexions = [];

    public static function lecture(): PDO
    {
        return self::connexion('LECTURE');
    }

    public static function ecriture(): PDO
    {
        return self::connexion('ECRITURE');
    }

    private static function connexion(string $compte): PDO
    {
        if (!isset(self::$connexions[$compte])) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                self::env('DB_HOST'),
                self::env('DB_PORT', '3306'),
                self::env('DB_NAME')
            );
            self::$connexions[$compte] = new PDO($dsn, self::env("DB_{$compte}_USER"), self::env("DB_{$compte}_PASSWORD"), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,       // une erreur SQL lève une exception, jamais silencieuse
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,               // vraies requêtes préparées : la valeur ne touche jamais le texte SQL
                PDO::MYSQL_ATTR_FOUND_ROWS => true,                // rowCount() compte les lignes trouvées, même si la note ne change pas
            ]);
        }
        return self::$connexions[$compte];
    }

    /**
     * Les identifiants viennent de l'environnement (docker-compose.yml), jamais du code.
     */
    private static function env(string $nom, ?string $defaut = null): string
    {
        $valeur = getenv($nom);
        if ($valeur === false || $valeur === '') {
            if ($defaut !== null) {
                return $defaut;
            }
            throw new RuntimeException("Variable d'environnement manquante : $nom");
        }
        return $valeur;
    }
}
