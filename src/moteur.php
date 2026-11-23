<?php
declare(strict_types=1);

// Appel des programmes externes : moteur de jeu en C (module L1) et dictionnaire Java (module L1 bis).
// Règles suivies (annexe 2 des consignes L3) : saisie validée par liste blanche avant tout appel,
// commande passée en tableau (aucun shell, donc pas d'injection), chemins absolus, durée limitée,
// chaque code de retour interprété, détail technique dans le journal et jamais à l'écran.

const MOT_MIN = 3;    // longueur minimale d'un mot (LONGUEUR_MIN du moteur)
const MOT_MAX = 25;

/**
 * Lance une commande et renvoie [code de retour, sortie standard].
 * Sous Linux, /usr/bin/timeout interrompt un programme bloqué (code 124).
 */
function executer(array $commande, int $delai = 5): array
{
    if (is_executable('/usr/bin/timeout')) {
        array_unshift($commande, '/usr/bin/timeout', (string) $delai);
    }
    $proc = proc_open(
        array_map('strval', $commande),
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $tubes,
        null,
        PHP_OS_FAMILY === 'Windows' ? null : ['LC_ALL' => 'C.UTF-8', 'PATH' => '/usr/bin:/bin']
    );
    if (!is_resource($proc)) {
        throw new RuntimeException('Impossible de lancer ' . $commande[0]);
    }
    $sortie = (string) stream_get_contents($tubes[1]);
    $erreurs = (string) stream_get_contents($tubes[2]);
    fclose($tubes[1]);
    fclose($tubes[2]);
    $code = proc_close($proc);
    if ($erreurs !== '') {
        error_log(basename((string) $commande[0]) . ' : ' . trim($erreurs));
    }
    return [$code, $sortie];
}

/** Chemin absolu d'un exécutable du moteur, compilé dans moteur/bin/ (hors du dossier public). */
function moteur(string $programme): string
{
    $chemin = RACINE . '/moteur/bin/' . $programme . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
    if (!is_file($chemin)) {
        throw new RuntimeException("Moteur non compilé : $chemin introuvable (lancer make dans moteur/).");
    }
    return $chemin;
}

/**
 * Lance un programme du moteur. Un code absent de $codesAttendus est une panne
 * (124 délai dépassé, 126 non exécutable, 127 introuvable, 254 fichier, 255 paramètres), pas une réponse.
 */
function lancer_moteur(string $programme, array $arguments, array $codesAttendus = [0]): array
{
    [$code, $sortie] = executer(array_merge([moteur($programme)], $arguments));
    if (!in_array($code, $codesAttendus, true)) {
        throw new RuntimeException("$programme a échoué (code $code).");
    }
    return [$code, $sortie];
}

/** Dictionnaire binaire du moteur, construit par dictionnary_build (voir le Dockerfile). */
function dico_lex(): string
{
    $chemin = conf('dico_lex') ?: RACINE . '/moteur/data/fr.lex';
    if (!is_file($chemin)) {
        throw new RuntimeException("Dictionnaire $chemin introuvable.");
    }
    return $chemin;
}

/** Grille tirée par le moteur C (grid_build), selon la fréquence des lettres en français. */
function tirer_grille(int $lignes, int $colonnes): array
{
    [, $sortie] = lancer_moteur('grid_build', [RACINE . '/moteur/data/frequences_fr.txt', $lignes, $colonnes]);
    $cases = preg_split('/\s+/', trim($sortie));
    if (count($cases) !== $lignes * $colonnes) {
        throw new RuntimeException('Grille inattendue renvoyée par le moteur.');
    }
    foreach ($cases as $c) {
        if (!preg_match('/^[A-Z]{1,4}$/D', $c)) {
            throw new RuntimeException('Case invalide renvoyée par le moteur.');
        }
    }
    return $cases;
}

/**
 * Saisie du joueur -> mot en majuscules sans accents, ou null s'il ne contient pas que des lettres.
 * C'est la liste blanche : rien d'autre que [A-Z] n'atteint jamais le moteur.
 */
function normaliser_mot(mixed $saisie): ?string
{
    if (!is_string($saisie) || strlen($saisie) > 100) {
        return null;
    }
    $accents = ['À' => 'A', 'Â' => 'A', 'Ä' => 'A', 'Ç' => 'C', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
                'Î' => 'I', 'Ï' => 'I', 'Ô' => 'O', 'Ö' => 'O', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ÿ' => 'Y',
                'Œ' => 'OE', 'Æ' => 'AE'];
    $mot = strtr(mb_strtoupper(trim($saisie), 'UTF-8'), $accents);
    return preg_match('/^[A-Z]{' . MOT_MIN . ',' . MOT_MAX . '}$/D', $mot) ? $mot : null;
}

/** Arguments « LIGNES COLONNES case… » attendus par grid_path et solve. */
function arguments_grille(array $grille): array
{
    return array_merge([(int) $grille['lignes'], (int) $grille['colonnes']], $grille['cases']);
}

/**
 * Vérifie un mot normalisé : présent dans la grille (grid_path), puis dans le dictionnaire
 * (dictionnary_lookup). Renvoie [points, null] s'il est valide, [0, raison] sinon.
 */
function verifier_mot(array $grille, string $mot): array
{
    [$code] = lancer_moteur('grid_path', array_merge([$mot], arguments_grille($grille)), [0, 1]);
    if ($code === 1) {
        return [0, 'absent de la grille'];
    }
    [$code] = lancer_moteur('dictionnary_lookup', [dico_lex(), $mot], [0, 1, 2]);
    if ($code !== 0) {          // 1 : seulement un début de mot ; 2 : inconnu
        return [0, 'absent du dictionnaire'];
    }
    [, $sortie] = lancer_moteur('score', [$mot]);
    return [max(0, (int) trim($sortie)), null];
}

/** Tous les mots de la grille (solve), affichés en fin de partie. */
function solutions(array $grille): array
{
    [, $sortie] = lancer_moteur('solve', array_merge([dico_lex(), MOT_MIN], arguments_grille($grille)));
    $mots = array_values(array_filter(preg_split('/\s+/', trim($sortie)), fn ($m) => preg_match('/^[A-Z]+$/D', $m)));
    usort($mots, fn ($a, $b) => strlen($b) <=> strlen($a) ?: strcmp($a, $b));
    return $mots;
}

// --- Dictionnaire des définitions (Java) ---------------------------------------

/** Vrai si le jar et les fichiers de définitions sont installés sur ce serveur. */
function definitions_disponibles(): bool
{
    $base = preg_replace('/^[a-z]+:/', '', conf('jdict_definitions'));   // préfixe éventuel « compressed: »
    return $base !== '' && is_file(conf('jdict_jar')) && is_file($base . '.index') && is_file('/usr/bin/java');
}

/**
 * Définitions d'un mot (toutes ses formes : PECHE donne pêche, péché, pêché), gardées en base :
 * démarrer Java prend plusieurs secondes. Renvoie null si le dictionnaire est indisponible.
 */
function definitions_mot(string $mot): ?array
{
    $q = db()->prepare('SELECT contenu FROM definitions WHERE mot = ?');
    $q->execute([$mot]);
    $cache = $q->fetchColumn();
    if ($cache !== false) {
        return json_decode($cache, true);
    }
    if (!definitions_disponibles()) {
        return null;
    }
    [$code, $sortie] = executer([
        '/usr/bin/java', '-Xmx64m', '-Dfile.encoding=UTF-8', '-Dstdout.encoding=UTF-8',
        '-cp', conf('jdict_jar'), 'fr.univ_eiffel.jdict.DictionarySearcher', conf('jdict_definitions'), $mot,
    ], 15);
    if ($code !== 0 && $code !== 1) {
        error_log("DictionarySearcher : code $code");
        return null;
    }
    $entrees = [];
    foreach (explode("\n", $sortie) as $ligne) {
        $d = json_decode($ligne, true);
        if (is_array($d) && isset($d['title'])) {
            $entrees[] = $d;
        }
    }
    db()->prepare('INSERT INTO definitions (mot, contenu) VALUES (?, ?::jsonb) ON CONFLICT (mot) DO NOTHING')
        ->execute([$mot, json_encode($entrees, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
    return $entrees;
}
