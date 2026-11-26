# Plateforme de notation de films — PHP et MySQL

Devoirs ECF TP DWWM, CCP2 — Eliott Foveau. Chaque devoir correspond à un commit et à une étiquette :

| Devoir | Étiquette | Contenu |
|---|---|---|
| CCP2 n°1 — Base de données | `ccp2-devoir-1` | Schéma physique, données de test, comptes `admin` et `user` |
| CCP2 n°2 — Application PHP | `ccp2-devoir-2` | CRUD des notations en PHP (PDO), connexion des internautes, sécurité, tests |
| CCP2 n°3 — Déploiement | `ccp2-devoir-3` | Script de mise en production sur Ubuntu 24.04, contrôles automatiques, sécurité |

![Schéma physique](docs/schema-physique.png)

## Lancer l'application

Prérequis : Docker. Une seule commande démarre la base MySQL 8.4 (les scripts `sql/` sont exécutés au
premier démarrage) et l'application PHP 8.3 :

```
docker compose up -d --build
```

Puis ouvrir http://localhost:8080. Comptes de démonstration (base de **tests** locale uniquement) :

| Email | Mot de passe | Rôle dans l'application |
|---|---|---|
| lea.martin@example.org | Lea-Demo-2026 | internaute |
| theo.nguyen@example.org | Demo-Notation-2026 | internaute (aucune note au départ) |
| moderation@example.org | Moderation-Demo-2026 | admin (peut supprimer toute notation) |

## Déployer en production (Ubuntu Server 24.04 LTS)

Sur un serveur neuf, en root :

```
curl -fsSLO https://raw.githubusercontent.com/elfovo/notation-films/main/deploiement/deployer.sh
chmod 750 deployer.sh
sudo ./deployer.sh --version ccp2-devoir-3 --domaine notation.exemple.fr --https admin@exemple.fr
```

Le script installe Apache, PHP-FPM et MySQL, clone le dépôt, installe les dépendances, génère les mots de
passe MySQL (rangés dans `/etc/notation-films/secrets.env`, lisible par root seul, jamais affichés), crée la
base et les comptes, configure le serveur, bascule sur la nouvelle version et lance
`deploiement/verifier.sh` (27 contrôles) ; en cas d'échec, il revient à la version précédente.
Options : `--donnees-test` (serveur de recette), `--retour-arriere`.

## Lancer les tests

```
docker compose exec web composer install      # outils de test (PHPUnit, PHPStan, PHP_CodeSniffer)
docker compose exec web vendor/bin/phpunit     # 49 tests : validation, base de données, parcours HTTP
docker compose exec web vendor/bin/phpstan analyse
docker compose exec web vendor/bin/phpcs       # norme PSR-12
python3 tests/tester.py                        # 44 tests des contraintes et des droits MySQL
```

Pour repartir d'une base neuve : `docker compose down -v` puis `docker compose up -d`.

## Organisation

| Dossier | Contenu |
|---|---|
| `sql/` | `01_schema.sql` (tables, contraintes), `02_donnees.sql` (données fictives), `03_utilisateurs.sql` (rôles et comptes MySQL) |
| `app/public/` | Pages : `index.php` (films), `film.php` (lire par film + créer), `mes-notations.php` (lire par internaute + modifier + supprimer), `noter.php`, `modifier.php`, `supprimer.php`, `internaute.php` (modération), `connexion.php`, `deconnexion.php` |
| `app/src/` | `NotationRepository.php` (toutes les requêtes SQL, préparées), `Validation.php`, `Auth.php` (session, connexion, CSRF), `Vue.php` (échappement, gabarit), `Database.php` (connexions PDO) |
| `app/tests/` | Tests PHPUnit |
| `docker/` | Image PHP 8.3 + Apache, configuration de sécurité |

## Comptes MySQL et droits

| Compte | Utilisé par | Droits |
|---|---|---|
| `admin@localhost` | administrateur (personne) | lecture, ajout, modification, suppression sur toute la base ; gestion des comptes |
| `user@localhost` | utilisateur classique (personne) | lecture seule (sans les empreintes de mot de passe) |
| `app_lecture@172.28.0.%` | application, pages d'affichage | lecture seule (sans les empreintes de mot de passe) |
| `app_ecriture@172.28.0.%` | application, CRUD des notations | lecture ; sur `notation` seulement : ajout, modification de la note, suppression |

## Sécurité en bref

Requêtes préparées partout (PDO, `ATTR_EMULATE_PREPARES` désactivé) ; validation de chaque entrée
(`filter_var`) ; échappement de tout affichage (`htmlspecialchars`) ; mots de passe hachés
(`password_hash`) ; jeton anti-CSRF sur chaque formulaire ; modification et suppression limitées à
l'auteur dans la requête SQL elle-même ; session régénérée à la connexion, cookie `HttpOnly` et
`SameSite=Strict` ; blocage après 5 échecs de connexion ; en-têtes CSP, `nosniff`, `X-Frame-Options` ;
aucune erreur technique affichée au visiteur.
