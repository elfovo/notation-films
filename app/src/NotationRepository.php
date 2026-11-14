<?php

declare(strict_types=1);

namespace Notation;

use PDO;
use PDOException;

/**
 * Accès aux données des notations : toutes les requêtes SQL de l'application sont ici.
 *
 * Chaque requête est PRÉPARÉE : le texte SQL est fixe, les valeurs sont transmises à part
 * (paramètres nommés :xxx). Une saisie comme « 1 OR 1=1 » reste une simple valeur, jamais du SQL.
 *
 * Les règles d'autorisation sont dans les requêtes elles-mêmes : la modification et la
 * suppression portent sur « cette notation ET cet auteur », la base ne touche rien d'autre.
 */
final class NotationRepository
{
    public function __construct(
        private readonly PDO $lecture,
        private readonly PDO $ecriture,
    ) {
    }

    /**
     * Tous les films avec leur nombre de notes et leur moyenne.
     *
     * @return list<array<string, mixed>>
     */
    public function films(): array
    {
        return $this->lecture
            ->query('SELECT id, titre, annee, genre, nb_notes, moyenne FROM v_film_moyenne ORDER BY titre')
            ->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function film(int $idFilm): ?array
    {
        $requete = $this->lecture->prepare(
            'SELECT id, titre, annee, genre, nb_notes, moyenne FROM v_film_moyenne WHERE id = :id'
        );
        $requete->execute(['id' => $idFilm]);
        return $requete->fetch() ?: null;
    }

    /**
     * LIRE (R) : toutes les notations d'un film, avec le prénom et le nom de leur auteur.
     *
     * @return list<array<string, mixed>>
     */
    public function parFilm(int $idFilm): array
    {
        $requete = $this->lecture->prepare(
            'SELECT n.id, n.note, n.email_internaute, i.prenom, i.nom
               FROM notation n
               JOIN internaute i ON i.email = n.email_internaute
              WHERE n.id_film = :film
              ORDER BY n.id'
        );
        $requete->execute(['film' => $idFilm]);
        return $requete->fetchAll();
    }

    /**
     * LIRE (R) : toutes les notations d'un internaute, avec le titre du film.
     *
     * @return list<array<string, mixed>>
     */
    public function parInternaute(string $email): array
    {
        $requete = $this->lecture->prepare(
            'SELECT n.id, n.note, f.id AS id_film, f.titre, f.annee
               FROM notation n
               JOIN film f ON f.id = n.id_film
              WHERE n.email_internaute = :email
              ORDER BY f.titre'
        );
        $requete->execute(['email' => $email]);
        return $requete->fetchAll();
    }

    /**
     * Internautes et nombre de notes (page de modération).
     *
     * @return list<array<string, mixed>>
     */
    public function internautes(): array
    {
        return $this->lecture->query(
            'SELECT i.email, i.prenom, i.nom, i.role, COUNT(n.id) AS nb_notes
               FROM internaute i
               LEFT JOIN notation n ON n.email_internaute = i.email
              GROUP BY i.email, i.prenom, i.nom, i.role
              ORDER BY i.nom, i.prenom'
        )->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function internaute(string $email): ?array
    {
        $requete = $this->lecture->prepare('SELECT email, prenom, nom, role FROM internaute WHERE email = :email');
        $requete->execute(['email' => $email]);
        return $requete->fetch() ?: null;
    }

    /** La notation qu'un internaute a déjà donnée à un film, s'il y en a une. */
    public function noteDe(string $email, int $idFilm): ?int
    {
        $requete = $this->lecture->prepare(
            'SELECT note FROM notation WHERE email_internaute = :email AND id_film = :film'
        );
        $requete->execute(['email' => $email, 'film' => $idFilm]);
        $note = $requete->fetchColumn();
        return $note === false ? null : (int) $note;
    }

    /** Auteur d'une notation (null si elle n'existe pas) : distingue « interdit » de « introuvable ». */
    public function auteur(int $idNotation): ?string
    {
        $requete = $this->lecture->prepare('SELECT email_internaute FROM notation WHERE id = :id');
        $requete->execute(['id' => $idNotation]);
        $email = $requete->fetchColumn();
        return $email === false ? null : (string) $email;
    }

    /**
     * CRÉER (C) : l'internaute connecté note un film.
     *
     * @throws DejaNoteException si l'internaute a déjà noté ce film (contrainte UNIQUE de la base)
     * @throws FilmInconnuException si le film n'existe pas (clé étrangère)
     * @return int identifiant de la nouvelle notation
     */
    public function creer(string $email, int $idFilm, int $note): int
    {
        $requete = $this->ecriture->prepare(
            'INSERT INTO notation (note, email_internaute, id_film) VALUES (:note, :email, :film)'
        );
        try {
            $requete->execute(['note' => $note, 'email' => $email, 'film' => $idFilm]);
        } catch (PDOException $e) {
            $codeMysql = (int) ($e->errorInfo[1] ?? 0);
            if ($codeMysql === 1062) {
                throw new DejaNoteException('Vous avez déjà noté ce film.', 0, $e);
            }
            if ($codeMysql === 1452) {
                throw new FilmInconnuException('Ce film n\'existe pas.', 0, $e);
            }
            throw $e;
        }
        return (int) $this->ecriture->lastInsertId();
    }

    /**
     * METTRE À JOUR (U) : l'auteur modifie la note de SA notation.
     * La condition « AND email_internaute = :email » empêche de modifier la notation d'un autre.
     *
     * @return bool false si la notation n'existe pas ou n'appartient pas à cet internaute
     */
    public function modifier(int $idNotation, string $email, int $note): bool
    {
        $requete = $this->ecriture->prepare(
            'UPDATE notation SET note = :note WHERE id = :id AND email_internaute = :email'
        );
        $requete->execute(['note' => $note, 'id' => $idNotation, 'email' => $email]);
        return $requete->rowCount() === 1;
    }

    /**
     * SUPPRIMER (D) : l'auteur supprime SA notation ; un administrateur (modérateur) peut
     * supprimer n'importe quelle notation.
     *
     * @return bool false si la notation n'existe pas ou si l'internaute n'a pas le droit
     */
    public function supprimer(int $idNotation, string $email, bool $estAdmin): bool
    {
        if ($estAdmin) {
            $requete = $this->ecriture->prepare('DELETE FROM notation WHERE id = :id');
            $requete->execute(['id' => $idNotation]);
        } else {
            $requete = $this->ecriture->prepare('DELETE FROM notation WHERE id = :id AND email_internaute = :email');
            $requete->execute(['id' => $idNotation, 'email' => $email]);
        }
        return $requete->rowCount() === 1;
    }
}
