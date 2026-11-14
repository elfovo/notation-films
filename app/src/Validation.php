<?php

declare(strict_types=1);

namespace Notation;

/**
 * Validation des entrées. Toute donnée qui vient du navigateur (formulaire, URL) passe par ici
 * avant d'être utilisée : on ne garde que des valeurs du bon type et dans la bonne plage.
 * Chaque fonction renvoie la valeur propre, ou null si l'entrée est refusée.
 */
final class Validation
{
    public const NOTE_MIN = 0;
    public const NOTE_MAX = 10;
    private const ID_MAX = 4294967295;   // INT UNSIGNED de MySQL
    private const EMAIL_MAX = 254;
    private const MOT_DE_PASSE_MAX = 200;

    /** Note entière de 0 à 10. Refuse « 5.5 », « 11 », « 5 OR 1=1 », un tableau… */
    public static function note(mixed $valeur): ?int
    {
        return self::entier($valeur, self::NOTE_MIN, self::NOTE_MAX);
    }

    /** Identifiant de film ou de notation : entier strictement positif. */
    public static function identifiant(mixed $valeur): ?int
    {
        return self::entier($valeur, 1, self::ID_MAX);
    }

    public static function email(mixed $valeur): ?string
    {
        if (!is_string($valeur)) {
            return null;
        }
        $valeur = trim($valeur);
        if ($valeur === '' || strlen($valeur) > self::EMAIL_MAX) {
            return null;
        }
        $email = filter_var($valeur, FILTER_VALIDATE_EMAIL);
        return $email === false ? null : $email;
    }

    /** Mot de passe saisi à la connexion : une chaîne non vide de taille raisonnable. */
    public static function motDePasse(mixed $valeur): ?string
    {
        if (!is_string($valeur) || $valeur === '' || strlen($valeur) > self::MOT_DE_PASSE_MAX) {
            return null;
        }
        return $valeur;
    }

    private static function entier(mixed $valeur, int $min, int $max): ?int
    {
        if (!is_string($valeur) && !is_int($valeur)) {
            return null;
        }
        $entier = filter_var($valeur, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        return $entier === false ? null : $entier;
    }
}
