<?php
declare(strict_types=1);

// Envoi des e-mails. Trois modes, choisis par mail_mode :
//  - 'log'  : développement sans réseau, le message est écrit dans data/mails.log ;
//  - 'smtp' : développement en local, PHPMailer et le serveur SMTP du compte étudiant ;
//  - 'api'  : production, relais d'envoi fourni par l'enseignant (obligatoire en ligne,
//             car Render bloque les ports SMTP 25, 465 et 587).
// Un échec n'est jamais montré au visiteur (cela révélerait si un compte existe) : il va au journal.
//
// Le relais n'accepte pas de texte libre : il envoie un gabarit choisi par $type
// (password_reset, email_verification, password_changed…) avec ses paramètres ($parametres).
// $sujet et $corps servent aux modes 'log' et 'smtp'. Un message sans gabarit n'est pas envoyé en ligne.

const RELAIS_URL = 'https://tfressin.fr/elearning/api/v1/send';

function envoyer_mail(string $destinataire, string $sujet, string $corps, string $type = '', array $parametres = []): void
{
    match (conf('mail_mode')) {
        'smtp'  => envoyer_mail_smtp($destinataire, $sujet, $corps),
        'api'   => envoyer_mail_relais($destinataire, $type, $parametres),
        default => envoyer_mail_journal($destinataire, $sujet, $corps),
    };
}

/** Seules ces adresses peuvent recevoir les e-mails du relais (contrainte de l'API de l'université). */
function adresse_universitaire(string $email): bool
{
    return (bool) preg_match('/@(edu\.)?univ-eiffel\.fr$/iD', $email);
}

/** Développement uniquement : le message, lien compris, est écrit dans un fichier non servi. */
function envoyer_mail_journal(string $destinataire, string $sujet, string $corps): void
{
    $ligne = sprintf("[%s] À: %s | %s\n%s\n\n", date('c'), $destinataire, $sujet, $corps);
    file_put_contents(RACINE . '/data/mails.log', $ligne, FILE_APPEND | LOCK_EX);
}

/** PHPMailer (installé par Composer). Identifiants lus dans SMTP_USER et SMTP_PASS, jamais dans le code. */
function envoyer_mail_smtp(string $destinataire, string $sujet, string $corps): void
{
    $autoload = RACINE . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        error_log('PHPMailer absent : lancer « composer install » à la racine du projet.');
        return;
    }
    require_once $autoload;

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);   // true : les erreurs lèvent des exceptions
    try {
        $mail->isSMTP();
        $mail->Host       = conf('smtp_host') ?: 'partage.univ-eiffel.fr';
        $mail->Port       = (int) (conf('smtp_port') ?: 465);
        $mail->SMTPAuth   = true;
        $mail->Username   = conf('smtp_user');
        $mail->Password   = conf('smtp_pass');
        $mail->SMTPSecure = $mail->Port === 465
            ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS        // SSL/TLS dès la connexion
            : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;    // port 587
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 10;
        $mail->setFrom(conf('mail_from') ?: conf('smtp_user'), conf('app_name'));
        $mail->addAddress($destinataire);
        $mail->Subject = $sujet;
        $mail->Body    = $corps;
        $mail->send();
    } catch (PHPMailer\PHPMailer\Exception $e) {
        error_log('Échec envoi e-mail SMTP : ' . $mail->ErrorInfo);
    }
}

/**
 * Relais d'envoi de l'enseignant : POST JSON {"type", "to", paramètres du gabarit},
 * clé dans l'en-tête Authorization (variable d'environnement MAIL_API_KEY, jamais dans le dépôt).
 * Réponse attendue : 202. Tout autre code est journalisé (sans l'adresse ni le lien), jamais affiché.
 */
function envoyer_mail_relais(string $destinataire, string $type, array $parametres): void
{
    if ($type === '') {
        return;                       // aucun gabarit du relais pour ce message (ex. alerte 2FA)
    }
    if (conf('mail_api_key') === '') {
        error_log('Relais : variable MAIL_API_KEY absente.');
        return;
    }
    if (!adresse_universitaire($destinataire)) {
        return;                       // refusée par le relais : inutile de l'appeler
    }
    $contexte = stream_context_create(['http' => [
        'method'        => 'POST',
        'timeout'       => 10,        // un relais lent ne doit pas bloquer le site
        'ignore_errors' => true,      // lire le code de réponse même en cas d'erreur
        'header'        => implode("\r\n", [
            'Authorization: Bearer ' . conf('mail_api_key'),
            'Content-Type: application/json',
        ]),
        'content'       => json_encode(['type' => $type, 'to' => $destinataire] + $parametres,
                                       JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
    ]]);
    $reponse = @file_get_contents(conf('mail_api_url') ?: RELAIS_URL, false, $contexte);
    $statut = $http_response_header[0] ?? 'aucune réponse';
    if ($reponse === false || !str_contains($statut, ' 202')) {
        // Le corps ne contient que le code d'erreur du relais (ex. quota_personnel, no_site_url).
        $erreur = json_decode((string) $reponse, true)['error'] ?? '';
        error_log("Relais ($type) : $statut $erreur");
    }
}
