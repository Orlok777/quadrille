# Quadrille

Plate-forme de Boggle en ligne (SAE S3). Serveur web PHP 8.2 (module L3), base PostgreSQL (L2),
moteur de jeu en C ([moteur/](moteur/README.md), L1) et dictionnaire des définitions en Java (L1 bis).

## Fonctions du site

| Fonction | Pages | Code |
|---|---|---|
| Comptes : inscription, connexion, mot de passe oublié, 2FA, RGPD | `index.php`, `compte.php` | `src/auth.php`, `src/compte.php` |
| Profils public et privé (présentation, avatar, statistiques) | `profil.php`, `avatar.php` | `src/profil.php` |
| Salons d'attente : créer, rejoindre, quitter, lancer | `salons.php`, `partie.php` | `src/parties.php` |
| Partie : grille, saisie et validation des mots par le moteur C, score, chrono, solutions | `partie.php`, `api.php`, `jeu.js` | `src/parties.php`, `src/moteur.php` |
| Historique des parties | `parties.php` | fonction SQL `historique_joueur` |
| Discussion (générale et par salon) | `salons.php`, `partie.php` | `src/discussion.php` |
| Définitions des mots (dictionnaire Java) | `definition.php` | `definitions_mot()` dans `src/moteur.php` |

Le temps réel passe par une interrogation toutes les 2 secondes (`jeu.js` → `api.php`) : simple, compatible
avec l'hébergement gratuit, et chaque page reste utilisable sans JavaScript (formulaires classiques).

- Dictionnaire Wiktionary en Java (module L1 bis) : [jdict/](jdict/README.md)
- Sécurité du site : [doc/securite.md](doc/securite.md)
- Base de données (module L2) : [sql/migration_3.sql](sql/migration_3.sql), démonstration dans [sql/demo_bdd.sql](sql/demo_bdd.sql)

## Lancer en local

Prérequis : PHP 8.2 avec `pdo_pgsql` (et `gd` pour les avatars), un serveur PostgreSQL, gcc et make.

```bash
cp config.example.php config.php   # puis renseigner "secret" et "database_url"
make -C moteur                     # compile le moteur de jeu
moteur/bin/dictionnary_build liste_de_mots.txt moteur/data/fr.lex   # dictionnaire du jeu
composer install                   # PHPMailer, pour tester l'envoi d'e-mails en local (mail_mode 'smtp')
php -S localhost:8000 -t public
php outils/demo.php                # facultatif : compte « demo » et parties d'exemple
```

Le schéma est créé et mis à jour automatiquement à la première requête (`src/schema.php`).

E-mails en local : `mail_mode` = `log` les écrit dans `data/mails.log` ; `smtp` les envoie avec PHPMailer
et le serveur SMTP du compte étudiant (identifiants dans les variables d'environnement `SMTP_USER` et
`SMTP_PASS`, jamais dans le code).

Liste de mots : sous Debian/Ubuntu, `apt install wfrench` fournit `/usr/share/dict/french` (c'est ce
qu'utilise le Dockerfile) ; sinon `words.txt` produit par `NormalizedExtractor` (module Java).

## Mettre en ligne

Sur Render : New > Blueprint, puis choisir ce dépôt. `render.yaml` crée le site.
La base PostgreSQL est chez Neon : coller son adresse de connexion (avec `?sslmode=require`) dans `DATABASE_URL`.
Le Dockerfile compile le moteur C, construit le dictionnaire `fr.lex` et le jar Java.

E-mails en ligne : **relais d'envoi de l'enseignant** (`https://tfressin.fr/elearning/api/v1/send`, obligatoire,
Render bloquant les ports SMTP). Déclarer l'adresse `https://` du site sur la page API relais, générer la clé
depuis le profil, puis la saisir dans Render sous `MAIL_API_KEY` (jamais dans le dépôt). Le relais n'accepte pas
de texte libre : le site lui transmet un gabarit (`email_verification`, `password_reset`, `password_changed`) et
le lien. Conséquences en ligne : seules les adresses `@edu.univ-eiffel.fr` et `@univ-eiffel.fr` peuvent créer un
compte, et les alertes sans gabarit (2FA activée, compte supprimé) ne sont envoyées qu'en local.

Définitions des mots : facultatives. Produire `definitions.dict` et `definitions.index` à partir du dump du
Wiktionnaire (voir [jdict/README.md](jdict/README.md)) et les placer dans `data/` (`JDICT_DEFINITIONS`).

`XFF_HOPS` indique combien d'adresses lire depuis la fin de `X-Forwarded-For` pour trouver l'IP réelle du client. Une mauvaise valeur rend la limitation de débit inefficace. Sur Render, la chaîne est « IP réelle, Cloudflare, proxy interne » : la valeur est donc 3.

## Sécurité en place

**Comptes**
- Mots de passe : Argon2id, 12 caractères minimum, refus des mots de passe courants et de ceux qui ont fuité (Have I Been Pwned, k-anonymat : seuls 5 caractères de l'empreinte SHA-1 sont envoyés).
- Adresse e-mail confirmée avant la première connexion. L'inscription répond de la même façon que l'adresse soit libre ou déjà prise : seul le propriétaire de l'adresse est prévenu.
- Double authentification TOTP facultative, avec clé chiffrée (AES-256-GCM), anti-rejeu et 8 codes de secours à usage unique.
- Réinitialisation : jeton de 256 bits stocké haché, valable 30 min, à usage unique. Le changement ferme toutes les sessions et déclenche un e-mail d'alerte.
- Page « Mon compte » : changement de mot de passe, déconnexion des autres sessions, 2FA. Chaque action sensible redemande le mot de passe.

**Attaques**
- Message et temps de réponse identiques que le compte existe ou non. Les e-mails partent après la réponse.
- Limitation de débit par IP, par compte et par couple IP/compte (connexion, inscription, oubli, 2FA, ré-authentification).
- Sessions : cookie HttpOnly, SameSite=Lax, Secure en HTTPS, identifiant régénéré à la connexion, expiration après 30 min d'inactivité et 8 h au maximum.
- CSRF sur tous les formulaires, requêtes préparées, échappement des sorties.
- En-têtes : CSP stricte (scripts du site uniquement, aucun script en ligne ni externe), HSTS, anti-framing, `no-store`, `no-referrer`.
- Journal de sécurité (une ligne JSON par événement, sans e-mail ni IP en clair) dans les journaux du serveur.

**RGPD** (détails dans [RGPD.md](RGPD.md))
- Page de confidentialité, export des données en JSON, suppression immédiate du compte.
- Purge automatique : comptes non confirmés après 24 h, comptes inactifs après 3 ans, jetons et compteurs expirés.

## Tests

```bash
make -C moteur test                      # moteur C : 28 tests
sh jdict/tests/test.sh                   # dictionnaire Java : 14 tests
```

## Reste à faire

- Héberger les fichiers de définitions du Wiktionnaire (plusieurs centaines de Mo) pour activer les définitions en ligne.
- Discussion : signalement et modération des messages.
- Changement d'adresse e-mail et de pseudo (rectification).
- Alertes automatiques sur le journal de sécurité, et sauvegardes de la base.
