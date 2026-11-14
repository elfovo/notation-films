<?php

declare(strict_types=1);

namespace Notation;

use PDO;

/**
 * Session, connexion des internautes et protection contre la falsification de requête (CSRF).
 */
final class Auth
{
    /** Empreinte d'un mot de passe inconnu : sert à vérifier un compte qui n'existe pas en un temps identique. */
    private const EMPREINTE_LEURRE = '$2y$10$.NmiPcXtFm5q3BT.mU1/P.M.LGIoOvkewieCldmzzA0K9vuzbrnpu';
    private const ESSAIS_MAX = 5;
    private const BLOCAGE_SECONDES = 60;

    public static function demarrerSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('notation_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => self::https(),   // cookie envoyé seulement en HTTPS quand le site l'est
            'httponly' => true,          // illisible par JavaScript : un script injecté ne peut pas le voler
            'samesite' => 'Strict',      // jamais envoyé depuis un autre site
        ]);
        session_start();
    }

    /** @return array{email: string, prenom: string, nom: string, role: string}|null */
    public static function utilisateur(): ?array
    {
        $u = $_SESSION['utilisateur'] ?? null;
        return is_array($u) ? $u : null;
    }

    public static function estAdmin(): bool
    {
        return (self::utilisateur()['role'] ?? '') === 'admin';
    }

    /**
     * Page réservée aux internautes connectés : renvoie l'utilisateur, ou redirige vers la connexion.
     *
     * @return array{email: string, prenom: string, nom: string, role: string}
     */
    public static function exigerConnexion(): array
    {
        $utilisateur = self::utilisateur();
        if ($utilisateur === null) {
            Vue::flash('Connectez-vous pour continuer.', 'info');
            Vue::rediriger('connexion.php');
        }
        return $utilisateur;
    }

    /**
     * Vérifie l'email et le mot de passe. Même message et même temps de réponse que le compte
     * existe ou non : on ne révèle pas quelles adresses sont inscrites.
     *
     * @return array{email: string, prenom: string, nom: string, role: string}|null
     */
    public static function verifier(PDO $pdo, string $email, string $motDePasse): ?array
    {
        $requete = $pdo->prepare('SELECT email, prenom, nom, role, mot_de_passe FROM internaute WHERE email = :email');
        $requete->execute(['email' => $email]);
        $ligne = $requete->fetch();
        $empreinte = is_array($ligne) ? (string) $ligne['mot_de_passe'] : self::EMPREINTE_LEURRE;
        $correct = password_verify($motDePasse, $empreinte);
        if (!is_array($ligne) || !$correct) {
            return null;
        }
        return [
            'email' => (string) $ligne['email'],
            'prenom' => (string) $ligne['prenom'],
            'nom' => (string) $ligne['nom'],
            'role' => (string) $ligne['role'],
        ];
    }

    /** @param array{email: string, prenom: string, nom: string, role: string} $utilisateur */
    public static function ouvrirSession(array $utilisateur): void
    {
        session_regenerate_id(true);      // nouvel identifiant de session à la connexion (fixation de session)
        $_SESSION['utilisateur'] = $utilisateur;
        unset($_SESSION['csrf'], $_SESSION['echecs'], $_SESSION['bloque_jusqua']);
    }

    public static function fermerSession(): void
    {
        $_SESSION = [];
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'],
            'httponly' => true, 'samesite' => 'Strict',
        ]);
        session_destroy();
    }

    /* ---------- Limitation des essais de connexion (force brute) ---------- */

    public static function secondesDeBlocage(): int
    {
        $jusqua = (int) ($_SESSION['bloque_jusqua'] ?? 0);
        return max(0, $jusqua - time());
    }

    public static function noterEchec(): void
    {
        $_SESSION['echecs'] = (int) ($_SESSION['echecs'] ?? 0) + 1;
        if ($_SESSION['echecs'] >= self::ESSAIS_MAX) {
            $_SESSION['bloque_jusqua'] = time() + self::BLOCAGE_SECONDES;
            $_SESSION['echecs'] = 0;
        }
    }

    /* ---------- Jeton anti-CSRF ---------- */

    /** Jeton aléatoire propre à la session, placé dans un champ caché de chaque formulaire. */
    public static function jetonCsrf(): string
    {
        if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    /** Un formulaire envoyé depuis un autre site n'a pas le jeton : la requête est refusée. */
    public static function verifierCsrf(mixed $jeton): bool
    {
        $attendu = $_SESSION['csrf'] ?? null;
        return is_string($attendu) && is_string($jeton) && hash_equals($attendu, $jeton);
    }

    private static function https(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    }
}
