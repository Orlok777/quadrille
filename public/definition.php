<?php
declare(strict_types=1);

// Définitions d'un mot, fournies par le dictionnaire Java (module L1 bis) et gardées en base.

require __DIR__ . '/../src/bootstrap.php';

$utilisateur = utilisateur_courant();
if (!$utilisateur) {
    rediriger('index.php');
}

$mot = normaliser_mot($_GET['mot'] ?? '');
$entrees = null;
if ($mot !== null) {
    try {
        $entrees = definitions_mot($mot);
    } catch (RuntimeException $e) {
        error_log((string) $e);
    }
}

page_debut($mot ?? 'Définition', 'interieur');
barre($utilisateur, '');
?>
<main class="contenu etroit">
    <p><a href="parties.php">← Mes parties</a></p>
    <?php if ($mot === null): ?>
        <h1>Mot invalide</h1>
    <?php else: ?>
        <h1><?= e($mot) ?></h1>
        <?php if ($entrees === null): ?>
            <p class="mention">Le dictionnaire des définitions n'est pas disponible sur ce serveur pour l'instant.</p>
        <?php elseif ($entrees === []): ?>
            <p class="mention">Aucune définition trouvée pour ce mot.</p>
        <?php else: ?>
            <?php foreach ($entrees as $entree): ?>
                <section class="bloc">
                    <h2><?= e((string) $entree['title']) ?></h2>
                    <?php foreach (($entree['definitions'] ?? []) as $nature => $liste): ?>
                        <h3 class="nature"><?= e((string) $nature) ?></h3>
                        <ol>
                            <?php foreach ((array) $liste as $definition): ?>
                                <li><?= e(is_string($definition) ? $definition : json_encode($definition, JSON_UNESCAPED_UNICODE)) ?></li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endforeach; ?>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
        <p class="petit">Source : Wiktionnaire, via le module dictionnaire du projet.</p>
    <?php endif; ?>
</main>
<?php
page_fin();
