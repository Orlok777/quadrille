<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$utilisateur = utilisateur_courant();
if (!$utilisateur) {
    rediriger('index.php');
}

$parties = parties_du_joueur((int) $utilisateur['id']);
// Une partie dont le temps est écoulé passe à « Terminée » même si personne n'a rouvert sa page.
$enCours = array_filter($parties, fn ($p) => $p['etat'] === 'en_cours');
if ($enCours) {
    foreach ($enCours as $p) {
        terminer_si_echue((int) $p['partie']);
    }
    $parties = parties_du_joueur((int) $utilisateur['id']);
}

page_debut('Mes parties', 'interieur');
?>
<?php barre($utilisateur, 'parties.php'); ?>

<main class="contenu">
    <div class="titre-ligne">
        <h1>Mes parties</h1>
        <form method="post" action="salons.php" class="nouvelle-partie">
            <?php champ_csrf(); ?>
            <input type="hidden" name="action" value="creer">
            <input type="hidden" name="duree" value="<?= DUREE_DEFAUT ?>">
            <label for="taille">Grille</label>
            <select id="taille" name="taille">
                <?php foreach (TAILLES_GRILLE as $t): ?>
                    <option value="<?= $t ?>"><?= $t ?> × <?= $t ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Nouvelle partie</button>
        </form>
    </div>


    <?php if (!$parties): ?>
        <p class="mention">Aucune partie pour l'instant. Créez-en une, ou rejoignez un <a href="salons.php">salon ouvert</a>.</p>
    <?php else: ?>
        <ul class="parties">
            <?php foreach ($parties as $p): ?>
                <li>
                    <a class="partie-nom" href="partie.php?id=<?= (int) $p['partie'] ?>"><?= e($p['nom']) ?></a>
                    <span class="partie-info">Grille <?= e($p['dimensions']) ?></span>
                    <span class="partie-info"><?= (int) $p['nb_joueurs'] ?> joueur<?= $p['nb_joueurs'] > 1 ? 's' : '' ?></span>
                    <span class="partie-score"><?= (int) $p['score'] ?> pts</span>
                    <span class="etat etat-<?= e(str_replace('_', '-', $p['etat'])) ?>">
                        <?= e(LIBELLES_ETAT[$p['etat']] ?? $p['etat']) ?><?= $p['etat'] === 'finie' ? ' · ' . (int) $p['rang'] . ($p['rang'] == 1 ? 'er' : 'e') : '' ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</main>
<?php
page_fin();
