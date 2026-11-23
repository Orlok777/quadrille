<?php
declare(strict_types=1);

// Point d'accès JSON utilisé par jeu.js (même origine, même session, même jeton CSRF).
//   GET  api.php?partie=ID&apres=N          état de la partie et nouveaux messages (partie=0 : discussion générale)
//   POST api.php  action=mot|message        proposer un mot, envoyer un message
// Mêmes contrôles que les pages : session, appartenance à la partie, CSRF pour les écritures.

require __DIR__ . '/../src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

function repondre(int $statut, array $donnees): never
{
    http_response_code($statut);
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE);
    exit;
}

$utilisateur = utilisateur_courant();
if (!$utilisateur) {
    repondre(401, ['erreur' => 'Session expirée : reconnectez-vous.']);
}
$uid = (int) $utilisateur['id'];
session_write_close();   // les requêtes de jeu.js ne bloquent pas les autres onglets de la session

$source = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$id = filter_var($source['partie'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
if ($id === false) {
    repondre(400, ['erreur' => 'Requête invalide.']);
}
$partie = $id === 0 ? null : partie_pour($id, $uid);
if ($id !== 0 && $partie === null) {
    repondre(404, ['erreur' => 'Partie introuvable.']);
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!csrf_valide()) {
            repondre(400, ['erreur' => MSG_CSRF]);
        }
        if (champ('action') === 'mot' && $partie !== null) {
            $r = proposer_mot($id, $utilisateur, champ('mot'));
            $p = charger_partie($id);
            repondre(200, $r + ['score' => (int) $p['donnees']['joueurs'][index_joueur($p, $uid)]['score']]);
        }
        if (champ('action') === 'message') {
            $erreur = poster_message($utilisateur, $partie === null ? null : $id, champ('texte'));
            repondre($erreur === null ? 200 : 422, $erreur === null ? ['ok' => true] : ['erreur' => $erreur]);
        }
        repondre(400, ['erreur' => 'Action inconnue.']);
    }

    $apres = filter_var($_GET['apres'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) ?: 0;
    $reponse = ['messages' => messages($partie === null ? null : $id, $apres)];
    if ($partie !== null) {
        $reponse += [
            'etat'    => $partie['etat'],
            'restant' => temps_restant($partie),
            // Pendant la partie, les autres joueurs ne voient que le nombre de mots, pas les mots eux-mêmes.
            'joueurs' => array_map(fn (array $j): array => [
                'pseudo'  => $j['pseudo'],
                'nb_mots' => count($j['mots']),
            ], $partie['donnees']['joueurs']),
        ];
    }
    repondre(200, $reponse);
} catch (ErreurJeu $e) {
    repondre(422, ['erreur' => $e->getMessage()]);
} catch (RuntimeException $e) {
    error_log((string) $e);
    repondre(503, ['erreur' => 'Le moteur de jeu est momentanément indisponible. Réessayez.']);
}
