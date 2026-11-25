<?php
declare(strict_types=1);

// Profil public d'un joueur (profil.php?p=pseudo) ; sans paramètre, son propre profil, modifiable.
// Les informations privées (adresse e-mail, sécurité) restent sur la page Mon compte.

require __DIR__ . '/../src/bootstrap.php';

$utilisateur = utilisateur_courant();
if (!$utilisateur) {
    rediriger('index.php');
}

$erreur = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valide()) {
        http_response_code(400);
        $erreur = MSG_CSRF;
    } else {
        switch (champ('action')) {
            case 'profil':
                $erreur = modifier_profil($utilisateur, champ('bio'), champ('public') === '1');
                break;
            case 'avatar':
                $erreur = changer_avatar($utilisateur, $_FILES['avatar'] ?? null);
                break;
            case 'sans-avatar':
                supprimer_avatar($utilisateur);
                break;
        }
        if ($erreur === null) {
            flash('Profil mis à jour.');
            rediriger('profil.php');
        }
    }
}

$demande = isset($_GET['p']) && is_string($_GET['p']) ? $_GET['p'] : $utilisateur['pseudo'];
$profil = profil_par_pseudo($demande);
$estMoi = $profil !== null && (int) $profil['id'] === (int) $utilisateur['id'];
// Un profil privé se présente comme un profil inexistant : on ne révèle rien du joueur.
$visible = $profil !== null && ($estMoi || $profil['profil_public']);
if (!$visible) {
    http_response_code(404);
}
$info = flash();

page_debut($visible ? 'Profil de ' . $profil['pseudo'] : 'Profil introuvable', 'interieur');
barre($utilisateur, $estMoi ? 'profil.php' : '');
?>
<main class="contenu etroit">
<?php if (!$visible): ?>
    <h1>Profil introuvable</h1>
    <p class="mention">Ce joueur n'existe pas, ou il a choisi de garder son profil privé.</p>
<?php else: ?>
    <?php $stats = statistiques((int) $profil['id']); ?>
    <div class="entete-profil">
        <?php avatar($profil['pseudo'], (bool) $profil['a_avatar'], 96); ?>
        <div>
            <h1><?= e($profil['pseudo']) ?></h1>
            <p class="petit">Membre depuis <?= e(date('m/Y', (int) $profil['created_at'])) ?><?= $estMoi && !$profil['profil_public'] ? ' · profil privé (vous seul le voyez)' : '' ?></p>
        </div>
    </div>
    <?php alerte($erreur, $info); ?>
    <?php if ($profil['bio'] !== ''): ?>
        <p class="bio"><?= nl2br(e($profil['bio'])) ?></p>
    <?php endif; ?>

    <dl class="stats">
        <div><dt>Parties terminées</dt><dd><?= (int) $stats['parties'] ?></dd></div>
        <div><dt>Victoires</dt><dd><?= (int) $stats['victoires'] ?></dd></div>
        <div><dt>Meilleur score</dt><dd><?= (int) $stats['meilleur_score'] ?></dd></div>
        <div><dt>Mots trouvés</dt><dd><?= (int) $stats['total_mots'] ?></dd></div>
    </dl>

    <?php if ($estMoi): ?>
        <section class="bloc">
            <h2>Modifier mon profil public</h2>
            <form method="post" action="profil.php">
                <?php champ_csrf(); ?>
                <input type="hidden" name="action" value="profil">
                <label for="bio">Présentation</label>
                <textarea id="bio" name="bio" maxlength="<?= BIO_MAX ?>" rows="3"><?= e($profil['bio']) ?></textarea>
                <small><?= BIO_MAX ?> caractères au plus. N'y mettez pas d'informations personnelles (adresse, téléphone…).</small>
                <label class="case-a-cocher"><input type="checkbox" name="public" value="1"<?= $profil['profil_public'] ? ' checked' : '' ?>>
                    Les autres joueurs peuvent voir mon profil (avatar, présentation, statistiques)</label>
                <button type="submit">Enregistrer</button>
            </form>
        </section>
        <section class="bloc">
            <h2>Avatar</h2>
            <form method="post" action="profil.php" enctype="multipart/form-data">
                <?php champ_csrf(); ?>
                <input type="hidden" name="action" value="avatar">
                <input type="hidden" name="MAX_FILE_SIZE" value="<?= AVATAR_OCTETS ?>">
                <label for="avatar">Image PNG, JPEG ou WebP, 2 Mo au plus</label>
                <input id="avatar" name="avatar" type="file" accept="image/png,image/jpeg,image/webp" required>
                <small>L'image est redimensionnée et ses métadonnées (position GPS, appareil…) sont supprimées.</small>
                <button type="submit">Envoyer</button>
            </form>
            <?php if ($profil['a_avatar']): ?>
                <form method="post" action="profil.php">
                    <?php champ_csrf(); ?>
                    <input type="hidden" name="action" value="sans-avatar">
                    <button type="submit" class="lien">Retirer mon avatar</button>
                </form>
            <?php endif; ?>
        </section>
        <p class="mention">Adresse e-mail, mot de passe, double authentification et données personnelles : <a href="compte.php">Mon compte</a> (privé).</p>
    <?php endif; ?>
<?php endif; ?>
</main>
<?php
page_fin();
