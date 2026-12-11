<?php
declare(strict_types=1);

// Salons d'attente : créer un salon, rejoindre un salon ouvert, discussion générale.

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
        try {
            switch (champ('action')) {
                case 'creer':
                    $regles = [['partie:' . $utilisateur['id'], 20, 3600]];   // 20 salons par heure et par compte
                    if (limite_atteinte($regles)) {
                        http_response_code(429);
                        throw new ErreurJeu('Trop de salons créés. Réessayez plus tard.');
                    }
                    compter_essai($regles);
                    rediriger('partie.php?id=' . creer_salon($utilisateur, (int) champ('taille'), (int) champ('duree')));
                case 'rejoindre':
                    $id = filter_var(champ('partie'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if ($id === false) {
                        throw new ErreurJeu('Salon introuvable.');
                    }
                    rejoindre_salon($id, $utilisateur);
                    rediriger('partie.php?id=' . $id);
                case 'message':
                    $erreur = poster_message($utilisateur, null, champ('texte'));
                    if ($erreur === null) {
                        rediriger('salons.php');
                    }
                    break;
            }
        } catch (ErreurJeu $e) {
            $erreur = $e->getMessage();
        } catch (RuntimeException $e) {
            error_log((string) $e);
            $erreur = 'Le moteur de jeu est indisponible : impossible de créer la partie.';
        }
    }
}

$salons = salons_ouverts();
$info = flash();

page_debut('Salons', 'interieur');
barre($utilisateur, 'salons.php');
?>
<main class="contenu large" id="jeu" data-partie="0" data-etat="salons" data-csrf="<?= e(jeton_csrf()) ?>">
    <div class="titre-ligne">
        <h1>Salons</h1>
        <form method="post" class="nouvelle-partie">
            <?php champ_csrf(); ?>
            <input type="hidden" name="action" value="creer">
            <label for="taille">Grille</label>
            <select id="taille" name="taille">
                <?php foreach (TAILLES_GRILLE as $t): ?>
                    <option value="<?= $t ?>"><?= $t ?> × <?= $t ?></option>
                <?php endforeach; ?>
            </select>
            <label for="duree">Durée</label>
            <select id="duree" name="duree">
                <?php foreach (DUREES_PARTIE as $s): ?>
                    <option value="<?= $s ?>"<?= $s === DUREE_DEFAUT ? ' selected' : '' ?>><?= intdiv($s, 60) ?> min</option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Nouvelle partie</button>
        </form>
    </div>
    <?php alerte($erreur, $info); ?>

    <div class="jeu-colonnes">
        <div class="jeu-principal">
            <?php if (!$salons): ?>
                <p class="mention">Aucun salon ouvert. Créez-en un : les autres joueurs le verront ici.</p>
            <?php else: ?>
                <ul class="parties">
                    <?php foreach ($salons as $s): ?>
                        <li>
                            <span class="partie-nom"><?= e($s['nom']) ?></span>
                            <span class="partie-info">Grille <?= (int) $s['taille'] ?> × <?= (int) $s['taille'] ?> · <?= intdiv((int) $s['duree'], 60) ?> min</span>
                            <span class="partie-info"><?= (int) $s['nb_joueurs'] ?> / <?= JOUEURS_MAX ?> joueurs</span>
                            <form method="post">
                                <?php champ_csrf(); ?>
                                <input type="hidden" name="action" value="rejoindre">
                                <input type="hidden" name="partie" value="<?= (int) $s['id'] ?>">
                                <button type="submit" class="secondaire">Rejoindre</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <p class="mention">Un salon se lance quand son créateur le décide ; ceux qui ne sont jamais lancés ferment au bout d'une journée.</p>
        </div>
        <aside class="jeu-cote">
            <?php bloc_discussion(null, 'salons.php'); ?>
        </aside>
    </div>
</main>
<script src="jeu.js" defer></script>
<?php
page_fin();
