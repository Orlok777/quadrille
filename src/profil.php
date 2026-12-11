<?php
declare(strict_types=1);

// Profils. Public : pseudo, avatar, présentation et statistiques, visibles des autres joueurs si
// le joueur l'accepte. Privé : adresse e-mail et sécurité du compte (page Mon compte), jamais montrés.

const BIO_MAX         = 280;
const AVATAR_OCTETS   = 2_000_000;   // taille maximale du fichier envoyé
const AVATAR_COTE     = 256;         // l'image est redimensionnée à 256 × 256 pixels au plus
const AVATAR_TYPES    = [IMAGETYPE_PNG => 'image/png', IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_WEBP => 'image/webp'];

/** Profil public d'un joueur, par pseudo (sans tenir compte de la casse), ou null. */
function profil_par_pseudo(string $pseudo): ?array
{
    $q = db()->prepare(
        'SELECT id, pseudo, bio, profil_public, avatar IS NOT NULL AS a_avatar, created_at
           FROM users WHERE lower(pseudo) = lower(?) AND verified_at IS NOT NULL'
    );
    $q->execute([$pseudo]);
    return $q->fetch() ?: null;
}

function statistiques(int $uid): array
{
    $q = db()->prepare('SELECT * FROM statistiques_joueur(?)');
    $q->execute([$uid]);
    return $q->fetch();
}

function modifier_profil(array $u, mixed $bio, bool $public): ?string
{
    if (!is_string($bio) || !mb_check_encoding($bio, 'UTF-8')) {
        return 'Présentation invalide.';
    }
    $bio = trim(preg_replace('/[^\P{C}\n]/u', '', $bio));
    if (mb_strlen($bio, 'UTF-8') > BIO_MAX) {
        return 'La présentation dépasse ' . BIO_MAX . ' caractères.';
    }
    db()->prepare('UPDATE users SET bio = ?, profil_public = ? WHERE id = ?')
        ->execute([$bio, $public ? 'true' : 'false', $u['id']]);
    return null;
}

/**
 * Nouvel avatar. Le fichier n'est jamais gardé tel quel : on vérifie que c'est une vraie image
 * (getimagesize, pas l'extension ni le type annoncé par le navigateur), puis GD la redessine.
 * Le ré-encodage retire les métadonnées (EXIF, dont la position GPS) et tout contenu caché.
 */
function changer_avatar(array $u, mixed $fichier): ?string
{
    if (!is_array($fichier) || !isset($fichier['error'], $fichier['tmp_name'], $fichier['size'])
        || $fichier['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($fichier['tmp_name'])) {
        return 'Aucune image reçue.';
    }
    if ($fichier['size'] > AVATAR_OCTETS) {
        return 'Image trop lourde (2 Mo au plus).';
    }
    $infos = @getimagesize($fichier['tmp_name']);
    if ($infos === false || !isset(AVATAR_TYPES[$infos[2]]) || $infos[0] > 6000 || $infos[1] > 6000) {
        return 'Formats acceptés : PNG, JPEG ou WebP.';
    }
    if (!function_exists('imagecreatefromstring')) {
        error_log('Extension GD absente : avatars désactivés.');
        return 'L\'envoi d\'images n\'est pas disponible sur ce serveur.';
    }
    $source = @imagecreatefromstring((string) file_get_contents($fichier['tmp_name']));
    if ($source === false) {
        return 'Image illisible.';
    }
    $echelle = min(1, AVATAR_COTE / max($infos[0], $infos[1]));
    $l = max(1, (int) round($infos[0] * $echelle));
    $h = max(1, (int) round($infos[1] * $echelle));
    $image = imagecreatetruecolor($l, $h);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagecopyresampled($image, $source, 0, 0, 0, 0, $l, $h, $infos[0], $infos[1]);
    ob_start();
    imagewebp($image, null, 85);
    $donnees = (string) ob_get_clean();

    $q = db()->prepare('UPDATE users SET avatar = ?, avatar_type = ? WHERE id = ?');
    $q->bindValue(1, $donnees, PDO::PARAM_LOB);
    $q->bindValue(2, 'image/webp');
    $q->bindValue(3, (int) $u['id'], PDO::PARAM_INT);
    $q->execute();
    return null;
}

function supprimer_avatar(array $u): void
{
    db()->prepare('UPDATE users SET avatar = NULL, avatar_type = NULL WHERE id = ?')->execute([$u['id']]);
}
