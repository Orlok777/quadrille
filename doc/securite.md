# Sécurité du projet Quadrille

Site PHP 8.2 sans framework, base PostgreSQL, hébergé sur Render (HTTPS). Moteur de jeu en C et dictionnaire Java exécutés par le serveur. Un seul fichier JavaScript (`jeu.js`), servi par le site.

## Comptes et authentification
- **Mots de passe** : hachage Argon2id (`password_hash`), 12 caractères minimum, refus des mots de passe courants et de ceux qui ont fuité (Have I Been Pwned par k-anonymat : seuls 5 caractères de l'empreinte SHA-1 quittent le serveur).
- **Inscription** : adresse e-mail confirmée avant la première connexion. Même réponse que l'adresse soit libre ou déjà prise : impossible de savoir qui est inscrit.
- **Connexion** : message et temps de réponse identiques que le compte existe ou non (hachage factice). Double authentification TOTP facultative, avec clé chiffrée en AES-256-GCM, anti-rejeu et 8 codes de secours hachés à usage unique.
- **Mot de passe oublié** : jeton aléatoire de 256 bits, stocké haché (SHA-256), valable 30 min, à usage unique. Le changement ferme toutes les sessions et déclenche un e-mail d'alerte.
- **Actions sensibles** (changer le mot de passe, gérer la 2FA, exporter ou supprimer le compte) : le mot de passe est redemandé.

## Attaques web
- **Force brute** : limitation de débit par IP, par compte et par couple IP/compte. Les compteurs sont des HMAC, sans IP ni identifiant en clair. L'IP réelle est lue depuis la fin de `X-Forwarded-For` (proxys de confiance comptés).
- **Sessions** : cookie `HttpOnly`, `SameSite=Lax`, `Secure` en HTTPS. Identifiant régénéré à la connexion, mode strict, expiration après 30 min d'inactivité et 8 h au maximum. Toutes les sessions sont invalidées au changement de mot de passe.
- **CSRF** : jeton de session vérifié avec `hash_equals` sur tous les formulaires POST, déconnexion comprise.
- **Injection SQL** : uniquement des requêtes préparées, y compris pour les données JSON (`?::jsonb`).
- **XSS** : toutes les sorties échappées (`htmlspecialchars`) ; côté JavaScript, les données du serveur sont insérées avec `textContent`, jamais `innerHTML`. CSP stricte `default-src 'none'; script-src 'self'` : aucun script en ligne ni externe, aucune ressource tierce.
- **Contrôle d'accès (IDOR)** : une partie n'est visible que par ses joueurs, et la vérification est faite en base à chaque requête. Une partie inexistante et une partie d'un autre joueur donnent la même 404.
- **Injection de commande** : le mot saisi passe d'abord une liste blanche (`^[A-Z]{3,25}$` après retrait des accents). Le moteur C et Java sont lancés par `proc_open` avec un tableau d'arguments (aucun shell), par chemins absolus, hors de la racine web, avec une durée limitée (`/usr/bin/timeout`). Chaque code de retour est interprété : un code inattendu (124, 126, 127, 254, 255) est une panne journalisée, pas une réponse « mot absent ». La sortie est validée avant d'être stockée ou affichée.
- **En-têtes** : HSTS, `X-Frame-Options: DENY` et `frame-ancestors 'none'` (anti-clickjacking), `nosniff`, `Referrer-Policy: no-referrer` (le jeton de réinitialisation ne fuit pas), `Cache-Control: no-store`. Versions de PHP et d'Apache masquées.
- **Jeu** : tout est vérifié côté serveur, jamais par le navigateur : appartenance à la partie, état, chronomètre (heure du serveur, 2 s de tolérance), mot dans la grille (`grid_path`) et dans le dictionnaire (`dictionnary_lookup`), score (`score`). Les modifications d'une partie se font en transaction avec verrou de ligne (`SELECT … FOR UPDATE`) : deux mots envoyés au même instant ne s'écrasent pas. Pendant la partie, les autres joueurs ne voient que le nombre de mots trouvés. La grille reste cachée jusqu'au lancement.
- **Limites de débit** : 20 salons par heure, 40 mots par 20 s (chaque mot lance trois programmes), 8 messages par 30 s, par compte.
- **Discussion** : 300 caractères au plus, caractères invisibles retirés (dont les inversions de sens d'écriture), texte stocké brut et échappé à l'affichage. Un salon n'est lisible que par ses joueurs.
- **Avatars** : type réel vérifié (`getimagesize`, pas l'extension), 2 Mo et 6000 × 6000 px au plus, image redessinée par GD en WebP 256 px : métadonnées EXIF (position GPS) et contenu caché supprimés. Stockées en base, servies avec un type fixé par le serveur, `nosniff` et une CSP `sandbox`. Un profil privé ne montre ni avatar ni statistiques, et répond comme un profil inexistant.

## Serveur et données
- Seul `public/` est servi. Le code, la configuration, le SQL, le moteur et les outils sont hors de la racine web.
- Les secrets (clé de l'application, base de données, API d'e-mail) sont dans des variables d'environnement, jamais dans le dépôt (`config.php` est ignoré par git).
- La base PostgreSQL n'est joignable que depuis les services Render. Le schéma vérifie lui-même la structure des parties (contraintes `CHECK` sur le JSON).
- Les erreurs détaillées vont dans le journal du serveur. L'utilisateur ne voit qu'un message générique.
- **Journal de sécurité** : une ligne JSON par événement (connexion, échec, CSRF refusé, limite atteinte…), sans e-mail ni IP en clair.

## RGPD
Page de confidentialité, export des données en JSON (profil, parties et messages compris), suppression immédiate du compte (ses messages sont supprimés, il quitte ses salons). Un trigger anonymise le joueur supprimé dans les parties des autres. Purge automatique des comptes non confirmés (24 h) ou inactifs (3 ans). Détails dans `RGPD.md`.

## E-mails
En ligne, envoi par le relais de l'enseignant (HTTPS, délai de 10 s, clé dans une variable d'environnement de Render, jamais dans le dépôt). Le relais impose des gabarits : aucun texte libre, liens obligatoirement sur l'adresse du site, destinataires universitaires uniquement. Seul le code de réponse est journalisé, jamais l'adresse ni le lien ; en local, PHPMailer en SMTP chiffré (SSL/TLS) avec identifiants dans les variables d'environnement. Un échec d'envoi va au journal, jamais à l'écran (cela révélerait si un compte existe).

## Reste à traiter
Signalement et modération de la discussion, sauvegardes de la base, alertes automatiques sur le journal de sécurité, changement d'adresse e-mail et de pseudo.
