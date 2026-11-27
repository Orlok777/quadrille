<?php
// Copier ce fichier en config.php (jamais versionné) puis adapter les valeurs.
return [
    'app_name'  => 'Quadrille',

    // URL publique, sans slash final. Sert à construire les liens envoyés par e-mail :
    // on ne se fie jamais à l'en-tête Host, falsifiable par le client.
    // Si elle commence par https://, le cookie de session passe en Secure et HSTS est activé.
    'app_url'   => 'http://localhost:8000',

    // Base PostgreSQL (obligatoire). En ligne, elle est fournie par la variable DATABASE_URL.
    'database_url' => 'postgresql://quadrille:quadrille@localhost:5432/quadrille',

    // 'log'  : écrit le message dans data/mails.log (développement sans réseau).
    // 'smtp' : PHPMailer (composer install) et le SMTP du compte étudiant, pour tester en local.
    //          Identifiants dans les variables d'environnement SMTP_USER et SMTP_PASS, jamais ici.
    // 'api'  : API relais d'envoi de l'enseignant (obligatoire en ligne) : variable MAIL_API_KEY (la clé).
    'mail_mode' => 'log',
    'mail_from' => '',
    'smtp_host' => 'partage.univ-eiffel.fr',
    'smtp_port' => '465',

    // Dictionnaire du moteur : moteur/bin/dictionnary_build liste.txt moteur/data/fr.lex
    'dico_lex'  => '',

    // Adresse affichée sur la page de confidentialité pour exercer ses droits (facultatif).
    'contact_email' => '',

    // Générer avec : php -r "echo bin2hex(random_bytes(32));"
    'secret'    => 'A_REMPLACER',
];
