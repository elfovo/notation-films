# Plateforme de notation de films — base de données MySQL

Devoir ECF TP DWWM, CCP2 n°1 — Eliott Foveau.

À partir du schéma conceptuel fourni (Internaute, Notation, Film) : schéma physique, base de tests
avec des données fictives, et deux comptes aux droits distincts (`admin` et `user`).

![Schéma physique](docs/schema-physique.png)

## Contenu

| Fichier | Rôle |
|---|---|
| `sql/01_schema.sql` | Base `notation_films` : tables, clés, contraintes, index, vue |
| `sql/02_donnees.sql` | Données fictives : 12 internautes, 15 films, 41 notes |
| `sql/03_utilisateurs.sql` | Rôles `r_notation_admin` et `r_notation_lecture`, comptes `admin` et `user` |
| `tests/tester.py` | 41 tests : contraintes du schéma, droits de chaque compte, sécurité des comptes |
| `docs/` | Schéma conceptuel fourni et schéma physique |

## Lancer la base de tests

Prérequis : Docker et Python 3. Les mots de passe ci-dessous sont ceux d'une base de **tests locale**,
jetable ; en production, ils seraient générés et rangés dans un gestionnaire de secrets.

```
docker run -d --name ecf-notation-mysql -e MYSQL_ROOT_PASSWORD=RootEcf-2026-local -p 33061:3306 mysql:8.4
# attendre une vingtaine de secondes que MySQL démarre, puis :
for f in 01_schema 02_donnees 03_utilisateurs; do
  docker exec -i ecf-notation-mysql mysql -uroot -pRootEcf-2026-local < sql/$f.sql
done
python3 tests/tester.py
```

Résultat attendu : `41 réussi(s), 0 échoué(s) sur 41`.
