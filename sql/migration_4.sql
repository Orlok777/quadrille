-- Version 4 : profils, salons et discussion, cache des définitions. PostgreSQL uniquement.

-- Profil public : présentation, avatar et choix de visibilité. Le profil privé (adresse e-mail,
-- sécurité du compte) reste dans la table users et n'est jamais montré aux autres joueurs.
ALTER TABLE users ADD COLUMN bio           TEXT    NOT NULL DEFAULT '' CHECK (length(bio) <= 280);
ALTER TABLE users ADD COLUMN profil_public BOOLEAN NOT NULL DEFAULT true;
-- Image ré-encodée par le serveur (métadonnées EXIF supprimées), 200 Ko au plus.
ALTER TABLE users ADD COLUMN avatar        BYTEA   CHECK (octet_length(avatar) <= 204800);
ALTER TABLE users ADD COLUMN avatar_type   TEXT    CHECK (avatar_type IN ('image/png', 'image/jpeg', 'image/webp'));

-- Messages de discussion : salon général (partie_id NULL) ou salon d'une partie.
-- Supprimer un compte supprime ses messages : ils peuvent contenir des données personnelles.
CREATE TABLE messages (
    id        BIGINT      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    partie_id BIGINT      REFERENCES parties(id) ON DELETE CASCADE,
    auteur_id BIGINT      NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    texte     TEXT        NOT NULL CHECK (length(texte) BETWEEN 1 AND 300),
    cree_le   TIMESTAMPTZ NOT NULL DEFAULT now()
);
-- Lecture des nouveaux messages d'un salon : « partie = X et id > dernier vu ».
CREATE INDEX idx_messages_partie ON messages (partie_id, id);

-- Définitions déjà obtenues du dictionnaire Java : démarrer Java prend plusieurs secondes.
CREATE TABLE definitions (
    mot     TEXT        PRIMARY KEY CHECK (mot ~ '^[A-Z]{2,25}$'),
    contenu JSONB       NOT NULL,
    cree_le TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- Statistiques du profil public, calculées sur les parties terminées.
CREATE FUNCTION statistiques_joueur(p_user BIGINT)
RETURNS TABLE (parties BIGINT, victoires BIGINT, meilleur_score INT, total_mots BIGINT)
LANGUAGE sql STABLE AS $$
    SELECT count(*),
           count(*) FILTER (WHERE h.rang = 1 AND h.nb_joueurs > 1),
           coalesce(max(h.score), 0),
           coalesce(sum(jsonb_array_length(coalesce(moi -> 'mots', '[]'))), 0)
    FROM historique_joueur(p_user) AS h
    JOIN parties AS p ON p.id = h.partie
    CROSS JOIN LATERAL jsonb_path_query_first(
        p.donnees, '$.joueurs[*] ? (@.id == $u)', jsonb_build_object('u', p_user)
    ) AS moi
    WHERE h.etat = 'finie'
$$;
