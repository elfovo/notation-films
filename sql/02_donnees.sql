-- =============================================================================
-- Jeu de données fictives pour les tests
-- Internautes inventés (domaine example.org, réservé aux exemples : aucune vraie adresse)
-- =============================================================================
USE notation_films;

START TRANSACTION;

INSERT INTO internaute (email, nom, prenom) VALUES
  ('lea.martin@example.org',      'Martin',     'Léa'),
  ('marc.dubois@example.org',     'Dubois',     'Marc'),
  ('ines.bernard@example.org',    'Bernard',    'Inès'),
  ('hugo.petit@example.org',      'Petit',      'Hugo'),
  ('chloe.durand@example.org',    'Durand',     'Chloé'),
  ('yanis.leroy@example.org',     'Leroy',      'Yanis'),
  ('manon.moreau@example.org',    'Moreau',     'Manon'),
  ('noah.simon@example.org',      'Simon',      'Noah'),
  ('jeanne.laurent@example.org',  'Laurent',    'Jeanne'),
  ('karim.haddad@example.org',    'Haddad',     'Karim'),
  ('anne-sophie.roux@example.org','Roux',       'Anne-Sophie'),
  ('theo.nguyen@example.org',     'Nguyen',     'Théo');   -- inscrit, n'a encore rien noté

INSERT INTO film (titre, annee, genre) VALUES
  ('L''Arrivée d''un train en gare de La Ciotat', 1896, 'Documentaire'),
  ('Les Temps modernes',                         1936, 'Comédie'),
  ('Casablanca',                                  1942, 'Drame'),
  ('Les Quatre Cents Coups',                      1959, 'Drame'),
  ('2001 : l''Odyssée de l''espace',              1968, 'Science-fiction'),
  ('Le Voyage de Chihiro',                        2001, 'Animation'),
  ('Le Fabuleux Destin d''Amélie Poulain',        2001, 'Comédie'),
  ('Intouchables',                                2011, 'Comédie'),
  ('Interstellar',                                2014, 'Science-fiction'),
  ('Parasite',                                    2019, 'Thriller'),
  ('Portrait de la jeune fille en feu',           2019, 'Drame'),
  ('Dune',                                        2021, 'Science-fiction'),
  ('Anatomie d''une chute',                       2023, 'Thriller'),
  ('Le Règne animal',                             2023, 'Fantastique'),
  ('Le Comte de Monte-Cristo',                    2024, 'Aventure');   -- encore jamais noté

-- Notes de 1 à 10 ; les identifiants de films suivent l'ordre d'insertion ci-dessus
INSERT INTO notation (note, email_internaute, id_film) VALUES
  (9,  'lea.martin@example.org', 6),  (8,  'lea.martin@example.org', 7),  (7,  'lea.martin@example.org', 9),
  (10, 'lea.martin@example.org', 10), (6,  'lea.martin@example.org', 12),
  (8,  'marc.dubois@example.org', 3), (9,  'marc.dubois@example.org', 5), (10, 'marc.dubois@example.org', 9),
  (7,  'marc.dubois@example.org', 12),
  (10, 'ines.bernard@example.org', 4), (9, 'ines.bernard@example.org', 11), (8, 'ines.bernard@example.org', 13),
  (4,  'ines.bernard@example.org', 8),
  (6,  'hugo.petit@example.org', 1),  (8,  'hugo.petit@example.org', 2),  (9,  'hugo.petit@example.org', 5),
  (9,  'chloe.durand@example.org', 6), (9, 'chloe.durand@example.org', 7), (7, 'chloe.durand@example.org', 8),
  (8,  'chloe.durand@example.org', 11),
  (5,  'yanis.leroy@example.org', 9), (9,  'yanis.leroy@example.org', 10), (8,  'yanis.leroy@example.org', 12),
  (7,  'yanis.leroy@example.org', 14),
  (9,  'manon.moreau@example.org', 3), (8, 'manon.moreau@example.org', 4), (10, 'manon.moreau@example.org', 11),
  (3,  'noah.simon@example.org', 2),  (8,  'noah.simon@example.org', 8),  (9,  'noah.simon@example.org', 9),
  (6,  'noah.simon@example.org', 14),
  (7,  'jeanne.laurent@example.org', 1), (10, 'jeanne.laurent@example.org', 6), (9, 'jeanne.laurent@example.org', 13),
  (8,  'karim.haddad@example.org', 10), (7, 'karim.haddad@example.org', 12), (9, 'karim.haddad@example.org', 13),
  (5,  'karim.haddad@example.org', 7),
  (10, 'anne-sophie.roux@example.org', 4), (8, 'anne-sophie.roux@example.org', 11), (1, 'anne-sophie.roux@example.org', 14);

COMMIT;
