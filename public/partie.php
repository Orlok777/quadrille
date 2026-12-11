<?php
declare(strict_types=1);

// Une partie, dans ses trois états : salon d'attente, partie en cours, résultats.
// Toutes les actions passent par des formulaires POST (fonctionnent sans JavaScript) ;
// jeu.js les envoie sans recharger la page et actualise l'affichage toutes les 2 secondes.

require __DIR__ . '/../src/bootstrap.php';

$utilisateur = utilisateur_courant();
if (!$utilisateur) {
    rediriger('index.php');
}
$uid = (int) $utilisateur['id'];
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$ici = 'partie.php?id=' . $id;
$erreur = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valide()) {
        http_response_code(400);
        $erreur = MSG_CSRF;
    } elseif (partie_pour($id, $uid) === null) {
        http_response_code(404);
    } else {
        try {
            switch (champ('action')) {
                case 'quitter':
                    quitter_salon($id, $utilisateur);
                    flash('Vous avez quitté le salon.');
                    rediriger('salons.php');
                case 'lancer':
                    lancer_partie($id, $utilisateur);
                    break;
                case 'mot':
                    $r = proposer_mot($id, $utilisateur, champ('mot'));
                    flash($r['raison'] === null ? "{$r['mot']} : +{$r['points']} point(s)" : "{$r['mot']} refusé : {$r['raison']}");
                    break;
                case 'message':
                    $erreur = poster_message($utilisateur, $id, champ('texte'));
                    break;
            }
            if ($erreur === null) {
                rediriger($ici);
            }
        } catch (ErreurJeu $e) {
            $erreur = $e->getMessage();
        } catch (RuntimeException $e) {
            error_log((string) $e);           // panne du moteur : détail au journal, message neutre à l'écran
            $erreur = 'Le moteur de jeu est momentanément indisponible. Réessayez.';
        }
    }
}

$partie = partie_pour($id, $uid);
if ($partie === null) {
    http_response_code(404);   // même réponse que la partie n'existe pas ou que l'utilisateur n'y joue pas
}
$info = flash();

page_debut($partie ? $partie['donnees']['nom'] : 'Partie introuvable', 'interieur');
barre($utilisateur, 'parties.php');

if ($partie === null): ?>
<main class="contenu">
    <p><a href="parties.php">← Mes parties</a></p>
    <h1>Partie introuvable</h1>
    <p class="mention">Cette partie n'existe pas, ou vous n'y participez pas. Pour rejoindre un salon, passez par la page <a href="salons.php">Salons</a>.</p>
</main>
<?php page_fin(); exit; endif;

$d = $partie['donnees'];
$etat = $partie['etat'];
$moi = $d['joueurs'][index_joueur($partie, $uid)];
$suisCreateur = (int) $partie['createur_id'] === $uid;
?>
<main class="contenu large" id="jeu" data-partie="<?= $id ?>" data-etat="<?= e($etat) ?>"
      data-restant="<?= temps_restant($partie) ?>" data-csrf="<?= e(jeton_csrf()) ?>">
    <p><a href="<?= $etat === 'attente' ? 'salons.php' : 'parties.php' ?>">← <?= $etat === 'attente' ? 'Salons' : 'Mes parties' ?></a></p>
    <div class="titre-ligne">
        <h1><?= e($d['nom']) ?></h1>
        <span class="etat etat-<?= e(str_replace('_', '-', $etat)) ?>"><?= e(LIBELLES_ETAT[$etat]) ?></span>
    </div>
    <?php alerte($erreur, $info); ?>

    <div class="jeu-colonnes">
        <div class="jeu-principal">
        <?php if ($etat === 'attente'): ?>
            <section class="bloc">
                <h2>Salon d'attente</h2>
                <p>Grille <?= (int) $d['grille']['lignes'] ?> × <?= (int) $d['grille']['colonnes'] ?>, <?= intdiv((int) $d['duree'], 60) ?> min.
                   <?= count($d['joueurs']) ?> / <?= JOUEURS_MAX ?> joueurs.</p>
                <ul class="joueurs" id="joueurs">
                    <?php foreach ($d['joueurs'] as $j): ?>
                        <li><?php avatar($j['pseudo'], false, 30); ?> <?= lien_profil($j['pseudo']) ?><?= (int) ($j['id'] ?? 0) === (int) $partie['createur_id'] ? ' <span class="petit">(créateur)</span>' : '' ?></li>
                    <?php endforeach; ?>
                </ul>
                <p class="mention">La grille reste cachée jusqu'au lancement. Invitez vos amis : ils trouvent ce salon dans la page Salons.</p>
                <div class="actions">
                    <?php if ($suisCreateur): ?>
                        <form method="post" action="<?= e($ici) ?>">
                            <?php champ_csrf(); ?>
                            <input type="hidden" name="action" value="lancer">
                            <button type="submit">Lancer la partie</button>
                        </form>
                    <?php else: ?>
                        <p class="mention" id="attente-lancement">En attente du lancement par le créateur…</p>
                    <?php endif; ?>
                    <form method="post" action="<?= e($ici) ?>">
                        <?php champ_csrf(); ?>
                        <input type="hidden" name="action" value="quitter">
                        <button type="submit" class="secondaire">Quitter le salon</button>
                    </form>
                </div>
            </section>

        <?php elseif ($etat === 'en_cours'): ?>
            <div class="chrono" role="timer" aria-live="off">Temps restant : <b id="chrono"><?= gmdate('i:s', temps_restant($partie)) ?></b></div>
            <?php grille_jeu($d['grille'], true); ?>
            <form method="post" action="<?= e($ici) ?>" class="form-mot" id="form-mot">
                <?php champ_csrf(); ?>
                <input type="hidden" name="action" value="mot">
                <label for="mot">Votre mot</label>
                <div class="ligne-saisie">
                    <input id="mot" name="mot" type="text" required minlength="<?= MOT_MIN ?>" maxlength="<?= MOT_MAX ?>"
                           autocomplete="off" autocapitalize="characters" spellcheck="false" autofocus>
                    <button type="submit">Valider</button>
                </div>
                <small>Lettres voisines (y compris en diagonale), chaque case une seule fois, <?= MOT_MIN ?> lettres au moins. Touchez les cases ou tapez le mot.</small>
            </form>
            <p class="retour-mot" id="retour-mot" role="status"></p>
            <section class="bloc">
                <h2>Mes mots · <span id="mon-score"><?= (int) $moi['score'] ?></span> pts</h2>
                <ul class="mots" id="mes-mots">
                    <?php foreach ($moi['mots'] as $m): ?>
                        <li><?= e($m['mot']) ?> <span>+<?= (int) $m['points'] ?></span></li>
                    <?php endforeach; ?>
                </ul>
            </section>

        <?php else: ?>
            <?php grille_jeu($d['grille']); ?>
            <table class="classement">
                <thead><tr><th>Rang</th><th>Joueur</th><th>Score</th><th>Mots trouvés</th></tr></thead>
                <tbody>
                    <?php foreach (classement($id) as $j): ?>
                        <tr>
                            <td><?= (int) $j['rang'] ?></td>
                            <td><?= $j['joueur'] === 'Joueur supprimé' ? e($j['joueur']) : lien_profil((string) $j['joueur']) ?></td>
                            <td><?= (int) $j['score'] ?></td>
                            <td><?= (int) $j['nb_mots'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php foreach ($d['joueurs'] as $j): ?>
                <section class="bloc">
                    <h2><?= e($j['pseudo']) ?> · <?= (int) $j['score'] ?> pts</h2>
                    <?php if ($j['mots']): ?>
                        <ul class="mots">
                            <?php foreach ($j['mots'] as $m): ?>
                                <li><a href="definition.php?mot=<?= e($m['mot']) ?>"><?= e($m['mot']) ?></a> <span>+<?= (int) $m['points'] ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="mention">Aucun mot trouvé.</p>
                    <?php endif; ?>
                    <?php if (!empty($j['refuses'])): ?>
                        <p class="petit">Refusés :
                            <?= e(implode(', ', array_map(fn ($r) => is_array($r) ? "{$r['mot']} ({$r['raison']})" : (string) $r, $j['refuses']))) ?></p>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>

            <?php if (isset($d['solutions'])): ?>
                <section class="bloc">
                    <?php $trouves = array_merge(...array_map(fn ($j) => array_column($j['mots'], 'mot'), $d['joueurs'])); ?>
                    <h2>Tous les mots de la grille (<?= count($d['solutions']) ?>)</h2>
                    <p class="petit">Trouvés par le solveur du moteur de jeu. En gras : les mots trouvés pendant la partie.</p>
                    <ul class="mots mots-solutions">
                        <?php foreach ($d['solutions'] as $s): ?>
                            <li<?= in_array($s, $trouves, true) ? ' class="trouve"' : '' ?>><a href="definition.php?mot=<?= e($s) ?>"><?= e($s) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <p class="mention">Partie créée le <?= e(date('d/m/Y à H:i', strtotime($partie['cree_le']))) ?>.</p>
        <?php endif; ?>
        </div>

        <aside class="jeu-cote">
            <?php if ($etat === 'en_cours'): ?>
                <section class="bloc">
                    <h2>Joueurs</h2>
                    <ul class="joueurs" id="joueurs">
                        <?php foreach ($d['joueurs'] as $j): ?>
                            <li><?= e($j['pseudo']) ?> <span class="petit"><?= count($j['mots']) ?> mot(s)</span></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <?php bloc_discussion($id, $ici); ?>
        </aside>
    </div>
</main>
<script src="jeu.js" defer></script>
<?php
page_fin();
