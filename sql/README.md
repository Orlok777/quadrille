# Base de données de Quadrille (module L2, R3.07)

Auteur : Joseph Malet. Base PostgreSQL du site de Boggle en ligne Quadrille : utilisateurs, parties et messages.

| Fichier | Contenu |
|---|---|
| `dump_structure.sql` | Dump texte de la structure (`pg_dump --schema-only`) : tables, index, fonctions, déclencheur |
| `mcd_mld.pdf` | MCD et MLD |
| `demo_bdd.sql` | Démonstration, annulée à la fin : la base n'est pas modifiée |
| `schema.pgsql.sql`, `migration_2.sql` à `migration_4.sql` | Scripts d'origine commentés, appliqués par le site |

## Installation

Testé avec PostgreSQL 14 et 19.

```sh
createdb quadrille
psql -d quadrille -f dump_structure.sql
psql -d quadrille -f demo_bdd.sql
```

L'erreur affichée à l'étape 5 de la démonstration est voulue : la base refuse une grille incohérente.

## Réponse aux consignes

- **Utilisateurs** : table `users`.
- **Parties** : table `parties`. La grille, les joueurs, les scores et les mots sont dans la colonne `donnees`, en JSONB.
- **Opérateurs JSON** : `->`, `->>`, `@>`, `jsonb_array_elements`, `jsonb_path_query_first`.
- **Index JSON** : `idx_parties_donnees` (GIN, `jsonb_path_ops`) pour les recherches avec `@>`, et
  `idx_parties_langue` (B-tree) sur `donnees ->> 'langue'`.
- **Affichage d'une partie** : `SELECT * FROM afficher_partie(1);`. C'est une fonction, car une `PROCEDURE`
  PostgreSQL s'appelle avec `CALL` et pas dans un `SELECT`.
- **Autres fonctions** : `historique_joueur(id)` et `statistiques_joueur(id)`.

## Usage de l'IA

L'essentiel du SQL et de cette documentation a été écrit avec Claude (Anthropic).
