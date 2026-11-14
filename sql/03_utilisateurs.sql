-- =============================================================================
-- Utilisateurs et droits (MySQL 8.4), à exécuter avec le compte root
--
-- Principe du moindre privilège : les droits sont regroupés dans des RÔLES,
-- puis chaque compte reçoit le rôle qui correspond à sa fonction.
--
--   Comptes demandés par le cahier des charges (personnes) :
--     admin  : lire, ajouter, modifier, supprimer, gérer les comptes
--     user   : lecture seule
--   Comptes de l'application PHP (jamais utilisés par une personne) :
--     app_lecture  : lecture seule, pour afficher les pages
--     app_ecriture : seulement ce que demandent les fonctionnalités CRUD des notations
--
-- Les mots de passe ci-dessous sont ceux de la base de TESTS : en production, ils
-- seraient générés et rangés dans un coffre (gestionnaire de secrets), jamais dans un script.
-- =============================================================================

DROP USER IF EXISTS 'admin'@'localhost', 'user'@'localhost',
                    'app_lecture'@'172.28.0.%', 'app_ecriture'@'172.28.0.%';
DROP ROLE IF EXISTS 'r_notation_admin', 'r_notation_lecture', 'r_notation_application';

CREATE ROLE 'r_notation_admin', 'r_notation_lecture', 'r_notation_application';

-- ---------- Lecture seule ----------
-- Toutes les tables, sauf l'empreinte du mot de passe des internautes : un compte de lecture
-- n'en a aucun besoin (droit par colonne sur la table internaute).
GRANT SELECT ON notation_films.film TO 'r_notation_lecture';
GRANT SELECT ON notation_films.notation TO 'r_notation_lecture';
GRANT SELECT ON notation_films.v_film_moyenne TO 'r_notation_lecture';
GRANT SELECT (email, nom, prenom, role) ON notation_films.internaute TO 'r_notation_lecture';

-- ---------- Administration ----------
-- Lecture, ajout, modification, suppression d'enregistrements sur toute la base,
-- avec le droit de transmettre ces droits (et eux seuls) aux comptes qu'il crée.
GRANT SELECT, INSERT, UPDATE, DELETE ON notation_films.* TO 'r_notation_admin' WITH GRANT OPTION;
-- Gestion des utilisateurs : CREATE USER permet CREATE, ALTER, RENAME et DROP USER.
-- Les comptes système (root) portent SYSTEM_USER : l'administrateur ne peut pas y toucher.
GRANT CREATE USER ON *.* TO 'r_notation_admin';

-- ---------- Application PHP ----------
-- Lire (y compris l'empreinte du mot de passe, pour vérifier une connexion) ;
-- sur les notations : créer, modifier LA NOTE seulement, supprimer. Rien d'autre :
-- l'application ne peut ni créer d'internaute, ni toucher aux films, ni changer l'auteur d'une note.
GRANT SELECT ON notation_films.* TO 'r_notation_application';
GRANT INSERT, DELETE ON notation_films.notation TO 'r_notation_application';
GRANT UPDATE (note) ON notation_films.notation TO 'r_notation_application';

-- ---------- Comptes des personnes ----------
-- localhost : connexion depuis le serveur de base de données lui-même
-- caching_sha2_password : mot de passe stocké haché ; blocage d'un jour après 5 échecs (force brute)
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
GRANT 'r_notation_admin', 'r_notation_lecture', 'r_notation_application' TO 'admin'@'localhost' WITH ADMIN OPTION;
SET DEFAULT ROLE 'r_notation_admin' TO 'admin'@'localhost';

-- ---------- Comptes de l'application ----------
-- 172.28.0.% : seulement depuis le réseau Docker privé de l'application (docker-compose.yml),
-- jamais depuis l'extérieur.
CREATE USER 'app_lecture'@'172.28.0.%'
  IDENTIFIED WITH caching_sha2_password BY 'AppLecture-Notation-2026-tests'
  COMMENT 'Application PHP : affichage';
CREATE USER 'app_ecriture'@'172.28.0.%'
  IDENTIFIED WITH caching_sha2_password BY 'AppEcriture-Notation-2026-tests'
  COMMENT 'Application PHP : notations';

GRANT 'r_notation_lecture' TO 'app_lecture'@'172.28.0.%';
SET DEFAULT ROLE 'r_notation_lecture' TO 'app_lecture'@'172.28.0.%';
GRANT 'r_notation_application' TO 'app_ecriture'@'172.28.0.%';
SET DEFAULT ROLE 'r_notation_application' TO 'app_ecriture'@'172.28.0.%';

-- Contrôle : droits effectifs de chaque compte
SHOW GRANTS FOR 'admin'@'localhost' USING 'r_notation_admin';
SHOW GRANTS FOR 'user'@'localhost' USING 'r_notation_lecture';
SHOW GRANTS FOR 'app_lecture'@'172.28.0.%' USING 'r_notation_lecture';
SHOW GRANTS FOR 'app_ecriture'@'172.28.0.%' USING 'r_notation_application';
