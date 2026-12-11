<?php
declare(strict_types=1);

// Discussion entre joueurs : salon général (partie null) ou salon d'une partie.
// Le texte est stocké tel quel et échappé à l'affichage (htmlspecialchars côté PHP,
// textContent côté JavaScript) : aucun HTML d'un joueur n'est jamais interprété.

const MESSAGE_MAX = 300;

/** Nettoie un message : caractères de contrôle et espaces superflus retirés. Null s'il est vide ou trop long. */
function nettoyer_message(mixed $texte): ?string
{
    if (!is_string($texte) || !mb_check_encoding($texte, 'UTF-8')) {
        return null;
    }
    // \p{C} : caractères invisibles (contrôle, format), dont les inversions de sens d'écriture.
    $texte = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\P{C}\n\t]/u', '', $texte)));
    $longueur = mb_strlen($texte, 'UTF-8');
    return $longueur >= 1 && $longueur <= MESSAGE_MAX ? $texte : null;
}

/** Enregistre un message. Limite : 8 messages par tranche de 30 secondes et par compte (anti-flood). */
function poster_message(array $u, ?int $partie, mixed $texte): ?string
{
    $texte = nettoyer_message($texte);
    if ($texte === null) {
        return 'Message vide ou trop long (' . MESSAGE_MAX . ' caractères au plus).';
    }
    $regles = [['message:' . $u['id'], 8, 30]];
    if (limite_atteinte($regles)) {
        return 'Vous envoyez trop de messages. Patientez quelques secondes.';
    }
    compter_essai($regles);
    db()->prepare('INSERT INTO messages (partie_id, auteur_id, texte) VALUES (?, ?, ?)')
        ->execute([$partie, $u['id'], $texte]);
    return null;
}

/** Messages postérieurs à $apres (0 : les 50 derniers), du plus ancien au plus récent. */
function messages(?int $partie, int $apres = 0): array
{
    $q = db()->prepare(
        'SELECT * FROM (
             SELECT m.id, u.pseudo AS auteur, m.texte, m.cree_le
               FROM messages AS m JOIN users AS u ON u.id = m.auteur_id
              WHERE m.partie_id IS NOT DISTINCT FROM ? AND m.id > ?
              ORDER BY m.id DESC LIMIT 50
         ) AS derniers ORDER BY id'
    );
    $q->execute([$partie, $apres]);
    return array_map(fn (array $m): array => [
        'id'     => (int) $m['id'],
        'auteur' => $m['auteur'],
        'texte'  => $m['texte'],
        'heure'  => date('H:i', strtotime($m['cree_le'])),
    ], $q->fetchAll());
}

/** Export RGPD : les messages écrits par le joueur. */
function messages_export(int $uid): array
{
    $q = db()->prepare('SELECT partie_id AS partie, texte, cree_le FROM messages WHERE auteur_id = ? ORDER BY id');
    $q->execute([$uid]);
    return $q->fetchAll();
}
