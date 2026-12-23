# Sécurité du projet Quadrille

Site PHP 8.2 hébergé sur Render (HTTPS), base PostgreSQL chez Neon. Points de sécurité intégrés au projet.

## Comptes
- **Mots de passe** : Argon2id, 12 caractères minimum, refus des mots de passe courants ou ayant fuité (Have I Been Pwned : seuls 5 caractères de l'empreinte SHA-1 sont envoyés).
- **Inscription** : adresse confirmée par lien ; même réponse que l'adresse soit libre ou déjà prise.
- **Connexion** : même message et même temps de réponse que le compte existe ou non ; double authentification TOTP facultative (clé chiffrée, codes de secours hachés).
- **Mot de passe oublié** : jeton aléatoire de 256 bits, stocké haché, valable 30 min, à usage unique. Le changement ferme toutes les sessions et envoie une alerte.
- **Actions sensibles** (mot de passe, 2FA, export, suppression) : mot de passe redemandé.

## Attaques web
- **Force brute** : limitation de débit par IP et par compte, sans IP en clair.
- **Sessions** : cookie `HttpOnly`, `SameSite=Lax`, `Secure` ; identifiant régénéré à la connexion ; fin après 30 min d'inactivité ou 8 h.
- **CSRF** : jeton vérifié avec `hash_equals` sur tous les formulaires.
- **Injection SQL** : requêtes préparées uniquement.
- **XSS** : sorties échappées (`htmlspecialchars`, `textContent`) et CSP stricte, sans script en ligne ni externe.
- **Contrôle d'accès (IDOR)** : une partie n'est visible que par ses joueurs, vérifié en base à chaque requête.
- **Injection de commande** : mots filtrés par liste blanche ; moteur C et Java lancés par `proc_open` sans shell, avec durée limitée.
- **Triche** : mots, scores et chronomètre vérifiés par le serveur ; parties modifiées en transaction avec verrou.
- **Avatars** : type réel vérifié, 2 Mo au plus, image redessinée (métadonnées supprimées).
- **En-têtes** : HSTS, anti-clickjacking, `nosniff`, `no-referrer`, `no-store`.

## Serveur et données
- Seul `public/` est servi : code, configuration, SQL et moteur ne sont pas téléchargeables.
- Secrets dans des variables d'environnement, jamais dans le dépôt.
- Base protégée par mot de passe et jointe par une connexion chiffrée (`sslmode=require`).
- Erreurs détaillées dans les journaux uniquement, sans les arguments des fonctions (qui pouvaient contenir un mot de passe).
- Journal de sécurité sans e-mail ni IP en clair.
- E-mails envoyés par l'API relais de l'enseignant en ligne, par PHPMailer (SMTP chiffré) en local.
- **RGPD** : page de confidentialité, export et suppression du compte, purge automatique (détails dans `RGPD.md`).

## Reste à traiter
Sauvegardes de la base, restriction des IP autorisées à s'y connecter, modération de la discussion, alertes sur le journal de sécurité, changement d'e-mail et de pseudo.
