<?php
declare(strict_types=1);

// Image d'avatar stockée en base. Réservée aux membres connectés, et seulement pour
// un profil public (ou son propre profil).

require __DIR__ . '/../src/bootstrap.php';

$utilisateur = utilisateur_courant();
session_write_close();
$pseudo = isset($_GET['p']) && is_string($_GET['p']) ? $_GET['p'] : '';

$q = db()->prepare('SELECT id, profil_public, avatar, avatar_type FROM users WHERE lower(pseudo) = lower(?) AND avatar IS NOT NULL');
$q->execute([$pseudo]);
$ligne = $q->fetch();

if (!$utilisateur || !$ligne || (!$ligne['profil_public'] && (int) $ligne['id'] !== (int) $utilisateur['id'])) {
    http_response_code(404);
    exit;
}

$image = is_resource($ligne['avatar']) ? stream_get_contents($ligne['avatar']) : (string) $ligne['avatar'];
header('Content-Type: ' . $ligne['avatar_type']);   // type fixé par le serveur au ré-encodage, jamais par le client
header('Content-Length: ' . strlen($image));
header('Cache-Control: private, max-age=300');
header("Content-Security-Policy: default-src 'none'; sandbox");
echo $image;
