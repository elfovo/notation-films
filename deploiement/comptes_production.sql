-- =============================================================================
-- Comptes MySQL de PRODUCTION (exécuté par deploiement/deployer.sh, en root via le socket local)
--
-- Différences avec sql/03_utilisateurs.sql (base de tests Docker) :
--  * aucun mot de passe écrit ici : deployer.sh les génère, les range dans un fichier lisible par
--    root seul, puis les transmet à MySQL par l'entrée standard dans les variables @mdp_… ;
--  * tous les comptes sont limités à localhost : la base n'écoute que sur 127.0.0.1 ;
--  * les comptes des personnes (admin, user) doivent changer leur mot de passe à la première connexion.
--
-- Rejouable : les comptes existants sont conservés, seuls leurs droits et mots de passe sont réappliqués.
-- =============================================================================

SET NAMES utf8mb4;

-- ---------- Rôles (mêmes droits que la base de tests) ----------
CREATE ROLE IF NOT EXISTS 'r_notation_admin', 'r_notation_lecture', 'r_notation_application';

GRANT SELECT ON notation_films.film TO 'r_notation_lecture';
GRANT SELECT ON notation_films.notation TO 'r_notation_lecture';
GRANT SELECT ON notation_films.v_film_moyenne TO 'r_notation_lecture';
GRANT SELECT (email, nom, prenom, role) ON notation_films.internaute TO 'r_notation_lecture';

GRANT SELECT, INSERT, UPDATE, DELETE ON notation_films.* TO 'r_notation_admin' WITH GRANT OPTION;
GRANT CREATE USER ON *.* TO 'r_notation_admin';

GRANT SELECT ON notation_films.* TO 'r_notation_application';
GRANT INSERT, DELETE ON notation_films.notation TO 'r_notation_application';
GRANT UPDATE (note) ON notation_films.notation TO 'r_notation_application';

-- ---------- Création ou mise à jour d'un compte ----------
-- Le mot de passe est passé par une variable et inséré avec QUOTE() : jamais concaténé tel quel.
DROP PROCEDURE IF EXISTS notation_films.creer_compte;
DELIMITER //
CREATE PROCEDURE notation_films.creer_compte(IN nom VARCHAR(32), IN mdp VARCHAR(128), IN commentaire VARCHAR(100),
                                             IN expirer BOOLEAN)
BEGIN
  SET @sql = CONCAT('CREATE USER IF NOT EXISTS ', QUOTE(nom), '@''localhost'' IDENTIFIED WITH caching_sha2_password BY ',
                    QUOTE(mdp), ' FAILED_LOGIN_ATTEMPTS 5 PASSWORD_LOCK_TIME 1 COMMENT ', QUOTE(commentaire));
  PREPARE requete FROM @sql; EXECUTE requete; DEALLOCATE PREPARE requete;
  SET @sql = CONCAT('ALTER USER ', QUOTE(nom), '@''localhost'' IDENTIFIED WITH caching_sha2_password BY ', QUOTE(mdp),
                    IF(expirer, ' PASSWORD EXPIRE', ''));
  PREPARE requete FROM @sql; EXECUTE requete; DEALLOCATE PREPARE requete;
  SET @sql = NULL;
END //
DELIMITER ;

CALL notation_films.creer_compte('admin', @mdp_admin, 'Administrateur de la base notation_films', TRUE);
CALL notation_films.creer_compte('user', @mdp_user, 'Utilisateur classique : lecture seule', TRUE);
CALL notation_films.creer_compte('app_lecture', @mdp_app_lecture, 'Application PHP : affichage', FALSE);
CALL notation_films.creer_compte('app_ecriture', @mdp_app_ecriture, 'Application PHP : notations', FALSE);

-- la procédure ne sert qu'au déploiement : on ne la laisse pas dans la base
DROP PROCEDURE notation_films.creer_compte;

SET @mdp_admin = NULL, @mdp_user = NULL, @mdp_app_lecture = NULL, @mdp_app_ecriture = NULL;

-- ---------- Attribution des rôles ----------
GRANT 'r_notation_lecture' TO 'user'@'localhost';
SET DEFAULT ROLE 'r_notation_lecture' TO 'user'@'localhost';
GRANT 'r_notation_admin', 'r_notation_lecture', 'r_notation_application' TO 'admin'@'localhost' WITH ADMIN OPTION;
SET DEFAULT ROLE 'r_notation_admin' TO 'admin'@'localhost';
GRANT 'r_notation_lecture' TO 'app_lecture'@'localhost';
SET DEFAULT ROLE 'r_notation_lecture' TO 'app_lecture'@'localhost';
GRANT 'r_notation_application' TO 'app_ecriture'@'localhost';
SET DEFAULT ROLE 'r_notation_application' TO 'app_ecriture'@'localhost';
