<?php
declare(strict_types=1);

function page_debut(string $titre, string $classe): void
{
    ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($titre) ?> · <?= e(conf('app_name')) ?></title>
<meta name="description" content="Jeu de lettres en ligne : tracez des mots sur une grille et affrontez vos amis.">
<link rel="stylesheet" href="style.css">
<link rel="icon" href="favicon.svg" type="image/svg+xml">
</head>
<body class="<?= e($classe) ?>">
    <?php
}

function page_fin(): void
{
    echo '<footer class="pied"><a href="confidentialite.php">Confidentialité et données personnelles</a></footer>';
    echo "\n</body>\n</html>\n";
}

/** Bandeau des pages réservées aux membres. */
function barre(array $utilisateur, string $active): void
{
    $liens = ['salons.php' => 'Salons', 'parties.php' => 'Mes parties', 'profil.php' => 'Mon profil', 'compte.php' => 'Mon compte'];
    ?>
<header class="barre">
    <?php logo(); ?>
    <nav class="barre-liens" aria-label="Navigation principale">
        <?php foreach ($liens as $url => $libelle): ?>
            <a href="<?= $url ?>"<?= $active === $url ? ' aria-current="page"' : '' ?>><?= $libelle ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="barre-compte">
        <a class="moi" href="profil.php"><?php avatar($utilisateur['pseudo'], (bool) $utilisateur['a_avatar'], 30); ?><b><?= e($utilisateur['pseudo']) ?></b></a>
        <form method="post" action="deconnexion.php">
            <?php champ_csrf(); ?>
            <button type="submit" class="discret">Se déconnecter</button>
        </form>
    </div>
</header>
    <?php
}

function logo(): void
{
    ?>
    <span class="logo">
        <img src="favicon.svg" alt="" width="34" height="34">
        <span><?= e(conf('app_name')) ?></span>
    </span>
    <?php
}

function champ_csrf(): void
{
    echo '<input type="hidden" name="csrf" value="' . e(jeton_csrf()) . '">';
}

function alerte(?string $erreur, ?string $info = null): void
{
    if ($erreur !== null) {
        echo '<p class="alerte alerte-erreur" role="alert">' . e($erreur) . '</p>';
    }
    if ($info !== null) {
        echo '<p class="alerte alerte-info" role="status">' . e($info) . '</p>';
    }
}

/** Grille de démonstration : le nom du jeu y est tracé case après case. */
function grille_vitrine(): void
{
    $lettres = ['Q','U','A','D', 'S','O','I','R', 'M','T','L','L', 'E','N','E','S'];
    // Ordre de passage du tracé pour chaque case (0 = hors du tracé).
    $ordre   = [ 1,  2,  3,  4,   0,  0,  6,  5,   0,  0,  8,  7,   0,  0,  9,  0];
    ?>
    <div class="grille" aria-hidden="true">
        <?php foreach ($lettres as $i => $lettre): ?>
            <span class="case<?= $ordre[$i] ? ' trace t' . $ordre[$i] : '' ?>"><b><?= $lettre ?></b></span>
        <?php endforeach; ?>
        <svg class="fil" viewBox="0 0 400 400">
            <polyline pathLength="1" points="50,50 150,50 250,50 350,50 350,150 250,150 350,250 250,250 250,350"/>
        </svg>
    </div>
    <?php
}

/** Avatar du joueur, ou ses initiales sur une pastille si aucune image n'est envoyée ou visible. */
function avatar(string $pseudo, bool $image, int $taille = 40): void
{
    if ($image) {
        echo '<img class="avatar" src="avatar.php?p=' . e(rawurlencode($pseudo)) . '" alt="" width="' . $taille . '" height="' . $taille . '">';
        return;
    }
    $teinte = hexdec(substr(md5(strtolower($pseudo)), 0, 2)) % 6;   // couleur stable pour un même pseudo
    echo '<span class="avatar avatar-' . $teinte . ' avatar-' . $taille . '" aria-hidden="true">'
        . e(mb_strtoupper(mb_substr($pseudo, 0, 1, 'UTF-8'), 'UTF-8')) . '</span>';
}

function lien_profil(string $pseudo): string
{
    return '<a href="profil.php?p=' . e(rawurlencode($pseudo)) . '">' . e($pseudo) . '</a>';
}

/**
 * Bloc de discussion. Fonctionne sans JavaScript (formulaire classique) ; jeu.js l'actualise
 * toutes les 2 secondes et envoie les messages sans recharger la page.
 */
function bloc_discussion(?int $partie, string $retour): void
{
    $liste = messages($partie);
    ?>
    <section class="discussion" aria-labelledby="titre-discussion">
        <h2 id="titre-discussion"><?= $partie === null ? 'Discussion générale' : 'Discussion du salon' ?></h2>
        <ol class="messages" id="messages" aria-live="polite" data-dernier="<?= $liste ? end($liste)['id'] : 0 ?>">
            <?php foreach ($liste as $m): ?>
                <li><span class="heure"><?= e($m['heure']) ?></span> <b><?= e($m['auteur']) ?></b> <span class="texte"><?= e($m['texte']) ?></span></li>
            <?php endforeach; ?>
        </ol>
        <?php if (!$liste): ?><p class="mention vide-discussion">Aucun message pour l'instant.</p><?php endif; ?>
        <form method="post" action="<?= e($retour) ?>" class="form-message" id="form-message">
            <?php champ_csrf(); ?>
            <input type="hidden" name="action" value="message">
            <label for="texte-message" class="visuellement-cache">Votre message</label>
            <input id="texte-message" name="texte" type="text" maxlength="<?= MESSAGE_MAX ?>" required autocomplete="off" placeholder="Écrire un message…">
            <button type="submit">Envoyer</button>
        </form>
    </section>
    <?php
}

/** Une grille de jeu ; $cliquable : chaque case ajoute ses lettres au mot en cours de saisie (jeu.js). */
function grille_jeu(array $g, bool $cliquable = false): void
{
    ?>
    <div class="grille grille-jeu grille-<?= (int) $g['colonnes'] ?><?= $cliquable ? ' grille-cliquable' : '' ?>" id="grille"
         role="img" aria-label="Grille <?= (int) $g['lignes'] ?> × <?= (int) $g['colonnes'] ?> : <?= e(implode(' ', $g['cases'])) ?>">
        <?php foreach ($g['cases'] as $i => $lettre): ?>
            <span class="case" data-i="<?= (int) $i ?>" data-lettres="<?= e($lettre) ?>"><b><?= e(ucfirst(strtolower($lettre))) ?></b></span>
        <?php endforeach; ?>
    </div>
    <?php
}
