"""Tests de la base notation_films : contraintes du schéma et droits des deux comptes.

Chaque test se connecte avec un compte (admin, user ou root), exécute une requête et compare
le résultat à l'attendu : « accepté » (avec éventuellement une valeur lue) ou « refusé »
(avec le code d'erreur MySQL attendu). Les modifications sont faites dans une transaction
annulée (ROLLBACK) : la base de tests reste dans son état initial.

Prérequis : « docker compose up -d » lancé (les scripts sql/01 à 03 sont exécutés au premier démarrage).
Les comptes de l'application (app_lecture, app_ecriture) sont testés par PHPUnit, depuis le conteneur web.
Lancer : python3 tests/tester.py [resultats.json]
"""
import json
import subprocess
import sys

CONTENEUR = 'notation-films-db-1'   # conteneur créé par docker-compose.yml
COMPTES = {
    'root': 'RootEcf-2026-local',
    'admin': 'Adm!n-Notation-2026-tests',
    'user': 'Lecture-Notation-2026-tests',
}


def executer(compte, sql, mot_de_passe=None):
    """Exécute du SQL avec un compte ; renvoie (réussi, sortie, message d'erreur)."""
    mdp = mot_de_passe if mot_de_passe is not None else COMPTES[compte]
    r = subprocess.run(
        ['docker', 'exec', '-i', CONTENEUR, 'mysql', '-u', compte, f'-p{mdp}', '-N', '-B', 'notation_films', '-e', sql],
        capture_output=True, text=True)
    erreur = '\n'.join(l for l in r.stderr.splitlines() if 'Using a password' not in l).strip()
    return r.returncode == 0, r.stdout.strip(), erreur


TRANSAC = 'START TRANSACTION; {} ROLLBACK;'

# (groupe, description, compte, requête, attendu, code d'erreur ou valeur attendue)
TESTS = [
    # ---------- Contraintes du schéma physique ----------
    ('Contraintes', 'Note de 11 (au-dessus de 10)', 'admin',
     "INSERT INTO notation (note, email_internaute, id_film) VALUES (11, 'theo.nguyen@example.org', 1);", 'refus', '3819'),
    ('Contraintes', 'Note négative (-1)', 'admin',
     "INSERT INTO notation (note, email_internaute, id_film) VALUES (-1, 'theo.nguyen@example.org', 1);", 'refus', '1264'),
    ('Contraintes', 'Note de 0 (bas de l\'échelle) acceptée', 'admin',
     TRANSAC.format("INSERT INTO notation (note, email_internaute, id_film) VALUES (0, 'theo.nguyen@example.org', 1); "
                    "SELECT note FROM notation WHERE email_internaute = 'theo.nguyen@example.org';"), 'ok', '0'),
    ('Contraintes', 'Note absente (NULL)', 'admin',
     "INSERT INTO notation (note, email_internaute, id_film) VALUES (NULL, 'theo.nguyen@example.org', 1);", 'refus', '1048'),
    ('Contraintes', 'Note pour un internaute inexistant', 'admin',
     "INSERT INTO notation (note, email_internaute, id_film) VALUES (5, 'inconnu@example.org', 1);", 'refus', '1452'),
    ('Contraintes', 'Note pour un film inexistant', 'admin',
     "INSERT INTO notation (note, email_internaute, id_film) VALUES (5, 'theo.nguyen@example.org', 999);", 'refus', '1452'),
    ('Contraintes', 'Deuxième note du même internaute pour le même film', 'admin',
     "INSERT INTO notation (note, email_internaute, id_film) VALUES (3, 'lea.martin@example.org', 6);", 'refus', '1062'),
    ('Contraintes', 'Internaute avec un email déjà inscrit', 'admin',
     "INSERT INTO internaute (email, nom, prenom, mot_de_passe) VALUES ('lea.martin@example.org', 'Autre', 'Léa', 'x');", 'refus', '1062'),
    ('Contraintes', 'Internaute avec un email sans @', 'admin',
     "INSERT INTO internaute (email, nom, prenom, mot_de_passe) VALUES ('lea.martin.example.org', 'Martin', 'Léa', 'x');", 'refus', '3819'),
    ('Contraintes', 'Internaute sans nom (chaîne vide)', 'admin',
     "INSERT INTO internaute (email, nom, prenom, mot_de_passe) VALUES ('vide@example.org', '  ', 'Paul', 'x');", 'refus', '3819'),
    ('Contraintes', 'Internaute avec un rôle inconnu', 'admin',
     "INSERT INTO internaute (email, nom, prenom, mot_de_passe, role) VALUES ('role@example.org', 'R', 'R', 'x', 'superadmin');", 'refus', '1265'),
    ('Contraintes', 'Film daté de 1850 (avant le cinéma)', 'admin',
     "INSERT INTO film (titre, annee, genre) VALUES ('Film impossible', 1850, 'Drame');", 'refus', '3819'),
    ('Contraintes', 'Même film (titre et année) saisi deux fois', 'admin',
     "INSERT INTO film (titre, annee, genre) VALUES ('Casablanca', 1942, 'Drame');", 'refus', '1062'),
    ('Contraintes', 'Supprimer un film qui a des notes', 'admin',
     "DELETE FROM film WHERE id = 6;", 'refus', '1451'),
    ('Contraintes', 'Supprimer un internaute supprime ses notes (droit à l\'effacement)', 'admin',
     TRANSAC.format("DELETE FROM internaute WHERE email = 'lea.martin@example.org'; "
                    "SELECT COUNT(*) FROM notation WHERE email_internaute = 'lea.martin@example.org';"), 'ok', '0'),
    ('Contraintes', 'Changer l\'email d\'un internaute le reporte sur ses notes', 'admin',
     TRANSAC.format("UPDATE internaute SET email = 'lea.m@example.org' WHERE email = 'lea.martin@example.org'; "
                    "SELECT COUNT(*) FROM notation WHERE email_internaute = 'lea.m@example.org';"), 'ok', '5'),
    ('Contraintes', 'Note valide (8) d\'un internaute pour un film qu\'il n\'a pas noté', 'admin',
     TRANSAC.format("INSERT INTO notation (note, email_internaute, id_film) VALUES (8, 'theo.nguyen@example.org', 15); "
                    "SELECT note FROM notation WHERE email_internaute = 'theo.nguyen@example.org';"), 'ok', '8'),

    # ---------- Utilisateur classique : lecture seule ----------
    ('Droits de user', 'Lire les internautes (nom, prénom, email, rôle)', 'user', "SELECT COUNT(email) FROM internaute;", 'ok', '14'),
    ('Droits de user', 'Lire les empreintes de mot de passe', 'user', "SELECT mot_de_passe FROM internaute;", 'refus', '1143'),
    ('Droits de user', 'Lire les films', 'user', "SELECT COUNT(*) FROM film;", 'ok', '15'),
    ('Droits de user', 'Lire les notations', 'user', "SELECT COUNT(*) FROM notation;", 'ok', '42'),
    ('Droits de user', 'Lire la vue des moyennes', 'user',
     "SELECT moyenne FROM v_film_moyenne WHERE titre = 'Casablanca';", 'ok', '5.7'),
    ('Droits de user', 'Ajouter un film', 'user',
     "INSERT INTO film (titre, annee, genre) VALUES ('Essai', 2020, 'Drame');", 'refus', '1142'),
    ('Droits de user', 'Modifier une note', 'user', "UPDATE notation SET note = 1 WHERE id = 1;", 'refus', '1142'),
    ('Droits de user', 'Supprimer une note', 'user', "DELETE FROM notation WHERE id = 1;", 'refus', '1142'),
    ('Droits de user', 'Vider une table (TRUNCATE)', 'user', "TRUNCATE TABLE notation;", 'refus', '1142'),
    ('Droits de user', 'Supprimer une table', 'user', "DROP TABLE notation;", 'refus', '1142'),
    ('Droits de user', 'Créer un compte', 'user', "CREATE USER 'pirate'@'localhost' IDENTIFIED BY 'Pirate-2026-x';", 'refus', '1227'),
    ('Droits de user', 'Se donner des droits d\'écriture', 'user',
     "GRANT INSERT ON notation_films.* TO 'user'@'localhost';", 'refus', '1044'),
    ('Droits de user', 'Lire la table système des comptes (mysql.user)', 'user',
     "SELECT user FROM mysql.user;", 'refus', '1142'),

    # ---------- Administrateur ----------
    ('Droits de admin', 'Lire toutes les tables', 'admin',
     "SELECT (SELECT COUNT(*) FROM internaute) + (SELECT COUNT(*) FROM film) + (SELECT COUNT(*) FROM notation);", 'ok', '71'),
    ('Droits de admin', 'Ajouter un film', 'admin',
     TRANSAC.format("INSERT INTO film (titre, annee, genre) VALUES ('Essai', 2020, 'Drame'); SELECT COUNT(*) FROM film;"), 'ok', '16'),
    ('Droits de admin', 'Modifier une note', 'admin',
     TRANSAC.format("UPDATE notation SET note = 2 WHERE id = 1; SELECT note FROM notation WHERE id = 1;"), 'ok', '2'),
    ('Droits de admin', 'Supprimer une note', 'admin',
     TRANSAC.format("DELETE FROM notation WHERE id = 1; SELECT COUNT(*) FROM notation;"), 'ok', '41'),
    ('Droits de admin', 'Créer, modifier, renommer puis supprimer un compte', 'admin',
     "CREATE USER 'moderateur'@'localhost' IDENTIFIED BY 'Moderateur-2026-tests'; "
     "ALTER USER 'moderateur'@'localhost' IDENTIFIED BY 'Moderateur-2026-change'; "
     "RENAME USER 'moderateur'@'localhost' TO 'moderatrice'@'localhost'; "
     "DROP USER 'moderatrice'@'localhost'; SELECT 'fait';", 'ok', 'fait'),
    ('Droits de admin', 'Donner un rôle et des droits à un nouveau compte', 'admin',
     "CREATE USER 'lecteur2'@'localhost' IDENTIFIED BY 'Lecteur2-2026-tests'; "
     "GRANT 'r_notation_lecture' TO 'lecteur2'@'localhost'; "
     "GRANT INSERT ON notation_films.notation TO 'lecteur2'@'localhost'; "
     "DROP USER 'lecteur2'@'localhost'; SELECT 'fait';", 'ok', 'fait'),
    ('Droits de admin', 'Donner un droit qu\'il n\'a pas lui-même (DROP)', 'admin',
     "CREATE USER 'lecteur3'@'localhost' IDENTIFIED BY 'Lecteur3-2026-tests'; "
     "GRANT DROP ON notation_films.* TO 'lecteur3'@'localhost';", 'refus', '1044'),
    ('Droits de admin', 'Supprimer un compte système (droit SYSTEM_USER, comme root)', 'admin',
     "DROP USER 'compte_systeme'@'localhost';", 'refus', '1227'),
    ('Droits de admin', 'Changer le mot de passe d\'un compte système', 'admin',
     "ALTER USER 'compte_systeme'@'localhost' IDENTIFIED BY 'Prise-de-controle-2026';", 'refus', '1227'),
    ('Droits de admin', 'Supprimer une table', 'admin', "DROP TABLE notation;", 'refus', '1142'),
    ('Droits de admin', 'Modifier la structure d\'une table', 'admin',
     "ALTER TABLE film ADD COLUMN duree INT;", 'refus', '1142'),
    ('Droits de admin', 'Lire une autre base du serveur (mysql)', 'admin', "SELECT user FROM mysql.user;", 'refus', '1142'),
]


def lancer():
    resultats = []
    # nettoyage d'un compte qu'un test précédent aurait pu laisser
    executer('root', "DROP USER IF EXISTS 'lecteur3'@'localhost', 'moderateur'@'localhost', 'moderatrice'@'localhost', 'lecteur2'@'localhost', 'essai_mdp'@'localhost', 'compte_systeme'@'localhost';")
    # compte leurre protégé comme root (droit SYSTEM_USER) : les tests visent lui, jamais le vrai root
    executer('root', "CREATE USER 'compte_systeme'@'localhost' IDENTIFIED BY 'Systeme-2026-tests' ACCOUNT LOCK; "
                     "GRANT SYSTEM_USER ON *.* TO 'compte_systeme'@'localhost';")
    for groupe, description, compte, sql, attendu, valeur in TESTS:
        reussi, sortie, erreur = executer(compte, sql)
        if attendu == 'ok':
            ok = reussi and sortie.splitlines()[-1].strip() == valeur if sortie else False
            obtenu = f'accepté, résultat {sortie.splitlines()[-1] if sortie else "(vide)"}' if reussi else f'refusé : {erreur}'
        else:
            ok = (not reussi) and f'ERROR {valeur}' in erreur
            obtenu = f'refusé : {erreur}' if not reussi else 'accepté'
        resultats.append({'groupe': groupe, 'test': description, 'compte': compte, 'attendu': attendu,
                          'code': valeur, 'obtenu': obtenu, 'ok': ok})
        print(('  ✔ ' if ok else '  ✘ ') + f'[{compte}] {description}' + ('' if ok else f'\n      {obtenu}'))

    # Force brute : 5 mots de passe faux bloquent le compte, même le bon mot de passe est alors refusé
    executer('root', "CREATE USER 'essai_mdp'@'localhost' IDENTIFIED BY 'Essai-Mdp-2026-tests' "
                     "FAILED_LOGIN_ATTEMPTS 5 PASSWORD_LOCK_TIME 1; GRANT 'r_notation_lecture' TO 'essai_mdp'@'localhost'; "
                     "SET DEFAULT ROLE 'r_notation_lecture' TO 'essai_mdp'@'localhost';")
    COMPTES['essai_mdp'] = 'Essai-Mdp-2026-tests'
    for _ in range(5):
        executer('essai_mdp', 'SELECT 1;', mot_de_passe='mauvais-mot-de-passe')
    reussi, _, erreur = executer('essai_mdp', 'SELECT 1;')
    ok = (not reussi) and '3955' in erreur
    resultats.append({'groupe': 'Sécurité des comptes', 'test': 'Après 5 mots de passe faux, le compte est bloqué (même avec le bon)',
                      'compte': 'essai_mdp', 'attendu': 'refus', 'code': '3955',
                      'obtenu': f'refusé : {erreur}' if not reussi else 'accepté', 'ok': ok})
    print(('  ✔ ' if ok else '  ✘ ') + '[essai_mdp] compte bloqué après 5 échecs')
    executer('root', "DROP USER IF EXISTS 'essai_mdp'@'localhost', 'lecteur3'@'localhost', 'compte_systeme'@'localhost';")

    # Les mots de passe sont stockés hachés, jamais en clair
    reussi, sortie, _ = executer('root', "SELECT CONCAT(user, ' ', plugin, ' ', LEFT(authentication_string, 3)) FROM mysql.user "
                                         "WHERE user IN ('admin', 'user') ORDER BY user;")
    ok = reussi and all('caching_sha2_password $A$' in l for l in sortie.splitlines()) and len(sortie.splitlines()) == 2
    resultats.append({'groupe': 'Sécurité des comptes', 'test': 'Les mots de passe de admin et user sont stockés hachés (SHA-256 salé)',
                      'compte': 'root', 'attendu': 'ok', 'code': '', 'obtenu': sortie.replace('\n', ' ; '), 'ok': ok})
    print(('  ✔ ' if ok else '  ✘ ') + '[root] mots de passe hachés')

    echecs = sum(1 for r in resultats if not r['ok'])
    print(f'\n{len(resultats) - echecs} réussi(s), {echecs} échoué(s) sur {len(resultats)}')
    if len(sys.argv) > 1:
        json.dump(resultats, open(sys.argv[1], 'w'), ensure_ascii=False, indent=1)
    return echecs


if __name__ == '__main__':
    sys.exit(1 if lancer() else 0)
