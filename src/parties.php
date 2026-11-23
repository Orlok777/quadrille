<?php
declare(strict_types=1);

// Salons et parties de Boggle. Une partie est stockée dans la table parties (module L2) :
// état, créateur et date en colonnes, tout le reste dans le document JSONB « donnees ».
// Cycle de vie : 'attente' (salon ouvert) -> 'en_cours' (grille visible, saisie des mots) -> 'finie'.

const TAILLES_GRILLE = [4, 5];
const DUREES_PARTIE  = [60, 120, 180];    // secondes
const DUREE_DEFAUT   = 180;
const JOUEURS_MAX    = 6;
const DELAI_GRACE    = 2;                 // secondes tolérées pour un mot envoyé juste avant la fin
const LIBELLES_ETAT  = ['attente' => 'Salon ouvert', 'en_cours' => 'En cours', 'finie' => 'Terminée'];

/** Condition @> « l'utilisateur fait partie des joueurs » : elle utilise l'index GIN idx_parties_donnees. */
const SQL_EST_JOUEUR = "donnees @> jsonb_build_object('joueurs', jsonb_build_array(jsonb_build_object('id', ?::bigint)))";

/** Refus d'une action de jeu : le message est destiné au joueur (contrairement aux pannes techniques). */
final class ErreurJeu extends DomainException
{
}

// --- Lecture ------------------------------------------------------------------

/** Historique du joueur, calculé par la fonction stockée historique_joueur(). */
function parties_du_joueur(int $uid): array
{
    $q = db()->prepare('SELECT * FROM historique_joueur(?)');
    $q->execute([$uid]);
    return $q->fetchAll();
}

/** Salons ouverts depuis moins d'une journée et pas encore complets. */
function salons_ouverts(): array
{
    return db()->query(
        "SELECT p.id, p.donnees ->> 'nom' AS nom, (p.donnees -> 'grille' ->> 'lignes')::int AS taille,
                (p.donnees ->> 'duree')::int AS duree, jsonb_array_length(p.donnees -> 'joueurs') AS nb_joueurs,
                u.pseudo AS createur, p.cree_le
           FROM parties AS p LEFT JOIN users AS u ON u.id = p.createur_id
          WHERE p.etat = 'attente' AND p.cree_le > now() - interval '1 day'
            AND jsonb_array_length(p.donnees -> 'joueurs') < " . JOUEURS_MAX . '
          ORDER BY p.cree_le DESC LIMIT 50'
    )->fetchAll();
}

/** Partie complète (colonnes + document décodé), ou null. $verrou : SELECT … FOR UPDATE. */
function charger_partie(int $id, bool $verrou = false): ?array
{
    $q = db()->prepare('SELECT id, etat, createur_id, cree_le, donnees FROM parties WHERE id = ?' . ($verrou ? ' FOR UPDATE' : ''));
    $q->execute([$id]);
    $p = $q->fetch();
    if (!$p) {
        return null;
    }
    $p['donnees'] = json_decode($p['donnees'], true, 32, JSON_THROW_ON_ERROR);
    return $p;
}

/** Position du joueur dans donnees.joueurs, ou null s'il ne participe pas. */
function index_joueur(array $p, int $uid): ?int
{
    foreach ($p['donnees']['joueurs'] as $i => $j) {
        if ((int) ($j['id'] ?? 0) === $uid) {
            return $i;
        }
    }
    return null;
}

/**
 * Partie vue par un utilisateur : null si elle n'existe pas OU s'il n'y joue pas.
 * Les deux cas donnent la même réponse : on ne peut pas sonder les parties des autres (IDOR).
 */
function partie_pour(int $id, int $uid): ?array
{
    terminer_si_echue($id);
    $p = charger_partie($id);
    return $p !== null && index_joueur($p, $uid) !== null ? $p : null;
}

/** Secondes restantes d'une partie en cours. */
function temps_restant(array $p): int
{
    if ($p['etat'] !== 'en_cours') {
        return 0;
    }
    return max(0, strtotime($p['donnees']['debut']) + (int) $p['donnees']['duree'] - time());
}

/** Classement final, calculé par la fonction stockée afficher_partie() (module L2). */
function classement(int $id): array
{
    $q = db()->prepare('SELECT * FROM afficher_partie(?)');
    $q->execute([$id]);
    return $q->fetchAll();
}

// --- Écriture -----------------------------------------------------------------

/**
 * Modifie une partie dans une transaction, ligne verrouillée (FOR UPDATE) : deux joueurs qui
 * envoient un mot au même instant ne peuvent pas écraser la modification l'un de l'autre.
 * $modification reçoit la partie et renvoie la partie modifiée, ou null pour la supprimer.
 */
function modifier_partie(int $id, callable $modification): mixed
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $p = charger_partie($id, true);
        if ($p === null) {
            throw new ErreurJeu('Cette partie n\'existe plus.');
        }
        $resultat = null;
        $nouvelle = $modification($p, $resultat);
        if ($nouvelle === null) {
            $pdo->prepare('DELETE FROM parties WHERE id = ?')->execute([$id]);
        } else {
            $pdo->prepare('UPDATE parties SET etat = ?, createur_id = ?, donnees = ?::jsonb WHERE id = ?')->execute([
                $nouvelle['etat'], $nouvelle['createur_id'],
                json_encode($nouvelle['donnees'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $id,
            ]);
        }
        $pdo->commit();
        return $resultat;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function nouveau_joueur(array $u): array
{
    return ['id' => (int) $u['id'], 'pseudo' => $u['pseudo'], 'score' => 0, 'mots' => [], 'refuses' => []];
}

/** Ouvre un salon dont l'utilisateur est le premier joueur. La grille, tirée tout de suite, reste cachée jusqu'au lancement. */
function creer_salon(array $u, int $taille, int $duree): int
{
    if (!in_array($taille, TAILLES_GRILLE, true) || !in_array($duree, DUREES_PARTIE, true)) {
        throw new ErreurJeu('Réglages de partie invalides.');
    }
    $donnees = [
        'nom'     => 'Partie de ' . $u['pseudo'],
        'langue'  => 'fr',
        'duree'   => $duree,
        'grille'  => ['lignes' => $taille, 'colonnes' => $taille, 'cases' => tirer_grille($taille, $taille)],
        'joueurs' => [nouveau_joueur($u)],
    ];
    $q = db()->prepare('INSERT INTO parties (createur_id, donnees) VALUES (?, ?::jsonb) RETURNING id');
    $q->execute([$u['id'], json_encode($donnees, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
    return (int) $q->fetchColumn();
}

function rejoindre_salon(int $id, array $u): void
{
    modifier_partie($id, function (array $p) use ($u): array {
        if ($p['etat'] !== 'attente') {
            throw new ErreurJeu('Ce salon n\'accepte plus de joueurs : la partie a commencé.');
        }
        if (index_joueur($p, (int) $u['id']) !== null) {
            return $p;                        // déjà dans le salon : rien à faire
        }
        if (count($p['donnees']['joueurs']) >= JOUEURS_MAX) {
            throw new ErreurJeu('Ce salon est complet.');
        }
        $p['donnees']['joueurs'][] = nouveau_joueur($u);
        return $p;
    });
}

/** Quitter un salon avant le lancement. Le dernier à partir le ferme ; si le créateur part, le suivant le remplace. */
function quitter_salon(int $id, array $u): void
{
    modifier_partie($id, function (array $p) use ($u): ?array {
        $i = index_joueur($p, (int) $u['id']);
        if ($i === null || $p['etat'] !== 'attente') {
            throw new ErreurJeu('Impossible de quitter une partie déjà lancée.');
        }
        array_splice($p['donnees']['joueurs'], $i, 1);
        if ($p['donnees']['joueurs'] === []) {
            return null;
        }
        if ((int) $p['createur_id'] === (int) $u['id']) {
            $p['createur_id'] = $p['donnees']['joueurs'][0]['id'];
            $p['donnees']['nom'] = 'Partie de ' . $p['donnees']['joueurs'][0]['pseudo'];
        }
        return $p;
    });
}

/** Seul le créateur du salon lance la partie : le chronomètre part de l'heure du serveur. */
function lancer_partie(int $id, array $u): void
{
    modifier_partie($id, function (array $p) use ($u): array {
        if ((int) $p['createur_id'] !== (int) $u['id']) {
            throw new ErreurJeu('Seul le créateur du salon peut lancer la partie.');
        }
        if ($p['etat'] !== 'attente') {
            throw new ErreurJeu('La partie est déjà lancée.');
        }
        $p['etat'] = 'en_cours';
        $p['donnees']['debut'] = gmdate('Y-m-d\TH:i:s\Z');
        return $p;
    });
}

/**
 * Mot proposé par un joueur. Renvoie ['mot' => …, 'points' => …, 'raison' => null|texte].
 * Un mot refusé est gardé pour être montré en fin de partie, mais ne coûte rien.
 */
function proposer_mot(int $id, array $u, mixed $saisie): array
{
    $mot = normaliser_mot($saisie);
    if ($mot === null) {
        throw new ErreurJeu('Un mot de ' . MOT_MIN . ' à ' . MOT_MAX . ' lettres, sans chiffre ni signe.');
    }
    // Chaque mot lance trois programmes : on borne le rythme pour qu'un joueur ne sature pas le serveur.
    $regles = [['mot:' . $u['id'], 40, 20]];
    if (limite_atteinte($regles)) {
        throw new ErreurJeu('Trop de mots envoyés d\'un coup. Ralentissez un peu.');
    }
    compter_essai($regles);
    return modifier_partie($id, function (array $p, &$resultat) use ($u, $mot): array {
        $i = index_joueur($p, (int) $u['id']);
        if ($i === null || $p['etat'] !== 'en_cours'
            || time() > strtotime($p['donnees']['debut']) + (int) $p['donnees']['duree'] + DELAI_GRACE) {
            throw new ErreurJeu('La partie n\'est pas en cours.');
        }
        $joueur = &$p['donnees']['joueurs'][$i];
        if (in_array($mot, array_column($joueur['mots'], 'mot'), true)
            || in_array($mot, array_column($joueur['refuses'], 'mot'), true)) {
            throw new ErreurJeu("Vous avez déjà proposé $mot.");
        }
        [$points, $raison] = verifier_mot($p['donnees']['grille'], $mot);
        if ($raison === null) {
            $joueur['mots'][] = ['mot' => $mot, 'points' => $points];
            $joueur['score'] += $points;
        } else {
            $joueur['refuses'][] = ['mot' => $mot, 'raison' => $raison];
        }
        $resultat = ['mot' => $mot, 'points' => $points, 'raison' => $raison];
        return $p;
    });
}

/** Termine une partie dont le temps est écoulé et y ajoute toutes les solutions de la grille (solveur C). */
function terminer_si_echue(int $id): void
{
    $p = charger_partie($id);
    if ($p === null || $p['etat'] !== 'en_cours' || temps_restant($p) > 0) {
        return;
    }
    modifier_partie($id, function (array $p): array {
        if ($p['etat'] !== 'en_cours') {
            return $p;                        // une autre requête l'a terminée entre-temps
        }
        $p['etat'] = 'finie';
        $p['donnees']['fin'] = gmdate('Y-m-d\TH:i:s\Z', strtotime($p['donnees']['debut']) + (int) $p['donnees']['duree']);
        try {
            $p['donnees']['solutions'] = solutions($p['donnees']['grille']);
        } catch (RuntimeException $e) {
            error_log((string) $e);           // la partie se termine quand même, sans la liste
        }
        return $p;
    });
}

// --- RGPD -----------------------------------------------------------------------

/** Données de parties du joueur pour l'export RGPD : uniquement sa propre entrée, pas celles des autres. */
function parties_export(int $uid): array
{
    $q = db()->prepare(
        "SELECT id, cree_le, etat, donnees ->> 'nom' AS nom,
                jsonb_path_query_first(donnees, '$.joueurs[*] ? (@.id == \$u)', jsonb_build_object('u', ?::bigint)) AS moi
           FROM parties WHERE " . SQL_EST_JOUEUR . ' ORDER BY cree_le'
    );
    $q->execute([$uid, $uid]);
    return array_map(function (array $p): array {
        $p['moi'] = json_decode($p['moi'], true);
        return $p;
    }, $q->fetchAll());
}
