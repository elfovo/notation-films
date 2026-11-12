-- =============================================================================
-- Utilisateurs et droits (MySQL 8.4), à exécuter avec le compte root
--
-- Principe du moindre privilège : les droits sont regroupés dans deux RÔLES,
-- puis chaque compte reçoit le rôle qui correspond à sa fonction.
--   r_notation_admin   : lire, ajouter, modifier, supprimer + transmettre ces droits
--   r_notation_lecture : lire uniquement
-- Les droits portent sur la seule base notation_films, jamais sur tout le serveur
-- (sauf CREATE USER, qui est un droit global par nature).
--
-- Les mots de passe ci-dessous sont ceux de la base de TESTS : en production, ils
-- seraient générés et rangés dans un coffre (gestionnaire de secrets), jamais dans un script.
-- =============================================================================

DROP USER IF EXISTS 'admin'@'localhost', 'user'@'localhost';
DROP ROLE IF EXISTS 'r_notation_admin', 'r_notation_lecture';

-- ---------- Rôles ----------
CREATE ROLE 'r_notation_admin', 'r_notation_lecture';

-- Lecture seule : SELECT sur toutes les tables et vues de la base
GRANT SELECT ON notation_films.* TO 'r_notation_lecture';

-- Administration : lecture, ajout, modification, suppression d'enregistrements.
-- WITH GRANT OPTION : il peut transmettre ces droits (et eux seuls) aux comptes qu'il crée.
-- Pas de DROP, ALTER ni CREATE TABLE : l'administrateur gère les données et les comptes, pas la structure.
GRANT SELECT, INSERT, UPDATE, DELETE ON notation_films.* TO 'r_notation_admin' WITH GRANT OPTION;

-- Gestion des utilisateurs : CREATE USER (droit global) permet CREATE USER, ALTER USER,
-- RENAME USER et DROP USER. Les comptes système (root) portent le droit SYSTEM_USER :
-- l'administrateur, qui ne l'a pas, ne peut ni les modifier ni les supprimer.
GRANT CREATE USER ON *.* TO 'r_notation_admin';

-- ---------- Comptes ----------
-- localhost : connexion depuis le serveur lui-même (l'application tourne sur la même machine)
-- caching_sha2_password : mot de passe stocké haché (méthode par défaut de MySQL 8)
-- FAILED_LOGIN_ATTEMPTS / PASSWORD_LOCK_TIME : compte bloqué 1 jour après 5 mots de passe faux (force brute)
CREATE USER 'admin'@'localhost'
  IDENTIFIED WITH caching_sha2_password BY 'Adm!n-Notation-2026-tests'
  FAILED_LOGIN_ATTEMPTS 5 PASSWORD_LOCK_TIME 1
  COMMENT 'Administrateur de la base notation_films';

CREATE USER 'user'@'localhost'
  IDENTIFIED WITH caching_sha2_password BY 'Lecture-Notation-2026-tests'
  FAILED_LOGIN_ATTEMPTS 5 PASSWORD_LOCK_TIME 1
  COMMENT 'Utilisateur classique : lecture seule';

GRANT 'r_notation_lecture' TO 'user'@'localhost';
SET DEFAULT ROLE 'r_notation_lecture' TO 'user'@'localhost';

-- WITH ADMIN OPTION : l'administrateur peut attribuer ou retirer ces deux rôles aux comptes qu'il gère
GRANT 'r_notation_admin', 'r_notation_lecture' TO 'admin'@'localhost' WITH ADMIN OPTION;
SET DEFAULT ROLE 'r_notation_admin' TO 'admin'@'localhost';

-- Contrôle : droits effectifs de chaque compte
SHOW GRANTS FOR 'admin'@'localhost' USING 'r_notation_admin';
SHOW GRANTS FOR 'user'@'localhost' USING 'r_notation_lecture';
