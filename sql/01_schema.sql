-- =============================================================================
-- Plateforme de notation de films : schéma physique (MySQL 8.4)
-- ECF TP DWWM, CCP2 n°1 et n°2 — Eliott Foveau
--
-- Passage du schéma conceptuel au physique :
--   entité Internaute -> table internaute (identifiant : email) ; devoir n°2 : ajout du mot de
--                        passe haché et du rôle, pour que l'application sache qui agit
--   entité Film       -> table film       (identifiant : id)
--   entité Notation   -> table notation   (identifiant : id) ; ses deux liens (1,1)
--                        vers Internaute et Film deviennent deux clés étrangères NOT NULL.
-- =============================================================================

-- les scripts sont en UTF-8 : on l'annonce au serveur, quel que soit le client qui les exécute
SET NAMES utf8mb4;

DROP DATABASE IF EXISTS notation_films;

-- utf8mb4 : tout l'Unicode (accents, titres étrangers) ; collation insensible à la casse et aux accents
CREATE DATABASE notation_films
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;

USE notation_films;

-- -----------------------------------------------------------------------------
-- Internaute : identifié par son email, comme dans le schéma conceptuel
-- -----------------------------------------------------------------------------
CREATE TABLE internaute (
  email   VARCHAR(254) NOT NULL,   -- 254 caractères : longueur maximale d'une adresse (RFC 5321)
  nom     VARCHAR(100) NOT NULL,
  prenom  VARCHAR(100) NOT NULL,
  -- empreinte du mot de passe (password_hash de PHP, bcrypt) : jamais le mot de passe lui-même
  mot_de_passe  VARCHAR(255) NOT NULL,
  -- rôle dans l'application : un « admin » (modérateur) peut supprimer toute notation
  role    ENUM('internaute', 'admin') NOT NULL DEFAULT 'internaute',
  CONSTRAINT pk_internaute PRIMARY KEY (email),
  CONSTRAINT ck_internaute_email CHECK (email LIKE '_%@_%._%'),
  CONSTRAINT ck_internaute_nom CHECK (CHAR_LENGTH(TRIM(nom)) > 0),
  CONSTRAINT ck_internaute_prenom CHECK (CHAR_LENGTH(TRIM(prenom)) > 0)
) ENGINE = InnoDB;

-- -----------------------------------------------------------------------------
-- Film
-- -----------------------------------------------------------------------------
CREATE TABLE film (
  id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  titre   VARCHAR(200) NOT NULL,
  annee   SMALLINT UNSIGNED NOT NULL,  -- pas le type YEAR : il s'arrête à 1901, avant les premiers films
  genre   VARCHAR(30) NOT NULL,
  CONSTRAINT pk_film PRIMARY KEY (id),
  CONSTRAINT ck_film_titre CHECK (CHAR_LENGTH(TRIM(titre)) > 0),
  CONSTRAINT ck_film_annee CHECK (annee BETWEEN 1888 AND 2100),  -- 1888 : premier film connu
  CONSTRAINT uq_film_titre_annee UNIQUE (titre, annee)           -- pas deux fois le même film
) ENGINE = InnoDB;

-- Recherche et filtre des films par genre
CREATE INDEX ix_film_genre ON film (genre);

-- -----------------------------------------------------------------------------
-- Notation : la note d'un internaute pour un film
-- -----------------------------------------------------------------------------
CREATE TABLE notation (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  note              TINYINT UNSIGNED NOT NULL,
  email_internaute  VARCHAR(254) NOT NULL,   -- cardinalité 1,1 : toute notation a un auteur
  id_film           INT UNSIGNED NOT NULL,   -- cardinalité 1,1 : toute notation porte sur un film
  CONSTRAINT pk_notation PRIMARY KEY (id),
  CONSTRAINT ck_notation_note CHECK (note BETWEEN 0 AND 10),   -- échelle de 0 à 10 (cahier des charges)
  -- un internaute note un film une seule fois (il peut ensuite modifier sa note)
  CONSTRAINT uq_notation_internaute_film UNIQUE (email_internaute, id_film),
  -- toutes les notes d'un film (moyenne, classement) : index sur la clé étrangère id_film
  -- (les notes d'un internaute utilisent l'index de la contrainte unique, qui commence par email_internaute)
  INDEX ix_notation_film (id_film),
  -- suppression d'un internaute : ses notes disparaissent avec lui (droit à l'effacement, RGPD) ;
  -- changement d'email : il est reporté sur ses notes
  CONSTRAINT fk_notation_internaute FOREIGN KEY (email_internaute)
    REFERENCES internaute (email)
    ON UPDATE CASCADE
    ON DELETE CASCADE,
  -- suppression d'un film déjà noté : refusée, pour ne pas perdre de notes par erreur
  CONSTRAINT fk_notation_film FOREIGN KEY (id_film)
    REFERENCES film (id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE = InnoDB;

-- -----------------------------------------------------------------------------
-- Vue de consultation : moyenne et nombre de notes par film
-- SQL SECURITY INVOKER : la vue s'exécute avec les droits de celui qui la lit,
-- pas avec ceux de son créateur (root) ; elle ne peut donc pas servir à contourner un droit.
-- -----------------------------------------------------------------------------
CREATE SQL SECURITY INVOKER VIEW v_film_moyenne AS
SELECT f.id, f.titre, f.annee, f.genre,
       COUNT(n.id)          AS nb_notes,
       ROUND(AVG(n.note), 1) AS moyenne
FROM film f
LEFT JOIN notation n ON n.id_film = f.id
GROUP BY f.id, f.titre, f.annee, f.genre;
