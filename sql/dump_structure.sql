--
-- PostgreSQL database dump
--


-- Dumped from database version 14.25
-- Dumped by pg_dump version 14.25

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: afficher_partie(bigint); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.afficher_partie(p_id bigint) RETURNS TABLE(partie bigint, nom text, etat text, creee_le timestamp with time zone, grille text, rang bigint, joueur text, score integer, nb_mots integer, mots text)
    LANGUAGE sql STABLE
    AS $$
    SELECT p.id,
           p.donnees ->> 'nom',
           p.etat,
           p.cree_le,
           grille_texte(p.donnees -> 'grille'),
           rank() OVER (ORDER BY (j ->> 'score')::int DESC NULLS LAST),
           j ->> 'pseudo',
           (j ->> 'score')::int,
           jsonb_array_length(coalesce(j -> 'mots', '[]')),
           (SELECT string_agg(m ->> 'mot', ', ' ORDER BY m ->> 'mot')
              FROM jsonb_array_elements(j -> 'mots') AS m)
    FROM parties AS p
    LEFT JOIN LATERAL jsonb_array_elements(p.donnees -> 'joueurs') AS j ON true
    WHERE p.id = p_id
    ORDER BY 6, 7
$$;


--
-- Name: anonymiser_joueur(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.anonymiser_joueur() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
    UPDATE parties
       SET donnees = jsonb_set(donnees, '{joueurs}', (
               SELECT jsonb_agg(
                          CASE WHEN (j ->> 'id')::bigint = OLD.id
                               THEN (j - 'id') || '{"pseudo": "Joueur supprimé"}'
                               ELSE j END
                          ORDER BY n)
                 FROM jsonb_array_elements(donnees -> 'joueurs') WITH ORDINALITY AS t(j, n)))
     WHERE donnees @> jsonb_build_object('joueurs', jsonb_build_array(jsonb_build_object('id', OLD.id)));
    RETURN OLD;
END
$$;


--
-- Name: grille_texte(jsonb); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.grille_texte(g jsonb) RETURNS text
    LANGUAGE sql IMMUTABLE
    AS $$
    SELECT string_agg(rangee, ' / ' ORDER BY r)
    FROM (
        SELECT (i - 1) / (g ->> 'colonnes')::int AS r,
               string_agg(c, ' ' ORDER BY i)     AS rangee
        FROM jsonb_array_elements_text(g -> 'cases') WITH ORDINALITY AS t(c, i)
        GROUP BY 1
    ) AS rangees
$$;


--
-- Name: historique_joueur(bigint); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.historique_joueur(p_user bigint) RETURNS TABLE(partie bigint, nom text, etat text, creee_le timestamp with time zone, dimensions text, nb_joueurs integer, score integer, rang bigint)
    LANGUAGE sql STABLE
    AS $_$
    SELECT p.id,
           p.donnees ->> 'nom',
           p.etat,
           p.cree_le,
           (p.donnees -> 'grille' ->> 'lignes') || ' × ' || (p.donnees -> 'grille' ->> 'colonnes'),
           jsonb_array_length(p.donnees -> 'joueurs'),
           (moi ->> 'score')::int,
           1 + (SELECT count(*)
                  FROM jsonb_array_elements(p.donnees -> 'joueurs') AS autre
                 WHERE (autre ->> 'score')::int > (moi ->> 'score')::int)
    FROM parties AS p
    CROSS JOIN LATERAL jsonb_path_query_first(
        p.donnees, '$.joueurs[*] ? (@.id == $u)', jsonb_build_object('u', p_user)
    ) AS moi
    WHERE p.donnees @> jsonb_build_object('joueurs', jsonb_build_array(jsonb_build_object('id', p_user)))
    ORDER BY p.cree_le DESC, p.id DESC
$_$;


--
-- Name: statistiques_joueur(bigint); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.statistiques_joueur(p_user bigint) RETURNS TABLE(parties bigint, victoires bigint, meilleur_score integer, total_mots bigint)
    LANGUAGE sql STABLE
    AS $_$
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
$_$;


SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: attempts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.attempts (
    bucket text NOT NULL,
    created_at bigint NOT NULL
);


--
-- Name: definitions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.definitions (
    mot text NOT NULL,
    contenu jsonb NOT NULL,
    cree_le timestamp with time zone DEFAULT now() NOT NULL,
    CONSTRAINT definitions_mot_check CHECK ((mot ~ '^[A-Z]{2,25}$'::text))
);


--
-- Name: email_verifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.email_verifications (
    token_hash text NOT NULL,
    user_id bigint NOT NULL,
    expires_at bigint NOT NULL
);


--
-- Name: messages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.messages (
    id bigint NOT NULL,
    partie_id bigint,
    auteur_id bigint NOT NULL,
    texte text NOT NULL,
    cree_le timestamp with time zone DEFAULT now() NOT NULL,
    CONSTRAINT messages_texte_check CHECK (((length(texte) >= 1) AND (length(texte) <= 300)))
);


--
-- Name: messages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.messages ALTER COLUMN id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: parties; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.parties (
    id bigint NOT NULL,
    createur_id bigint,
    etat text DEFAULT 'attente'::text NOT NULL,
    cree_le timestamp with time zone DEFAULT now() NOT NULL,
    donnees jsonb NOT NULL,
    CONSTRAINT donnees_grille CHECK (((jsonb_typeof(((donnees -> 'grille'::text) -> 'cases'::text)) = 'array'::text) AND (jsonb_array_length(((donnees -> 'grille'::text) -> 'cases'::text)) = ((((donnees -> 'grille'::text) ->> 'lignes'::text))::integer * (((donnees -> 'grille'::text) ->> 'colonnes'::text))::integer)))),
    CONSTRAINT donnees_joueurs CHECK ((jsonb_typeof((donnees -> 'joueurs'::text)) = 'array'::text)),
    CONSTRAINT parties_etat_check CHECK ((etat = ANY (ARRAY['attente'::text, 'en_cours'::text, 'finie'::text])))
);


--
-- Name: parties_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.parties ALTER COLUMN id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.parties_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: password_resets; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.password_resets (
    token_hash text NOT NULL,
    user_id bigint NOT NULL,
    expires_at bigint NOT NULL
);


--
-- Name: recovery_codes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.recovery_codes (
    user_id bigint NOT NULL,
    code_hash text NOT NULL
);


--
-- Name: schema_version; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.schema_version (
    version integer NOT NULL
);


--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    pseudo text NOT NULL,
    email text NOT NULL,
    password_hash text NOT NULL,
    session_epoch bigint DEFAULT 0 NOT NULL,
    created_at bigint NOT NULL,
    verified_at bigint,
    last_login_at bigint,
    totp_secret text,
    totp_last_step bigint,
    bio text DEFAULT ''::text NOT NULL,
    profil_public boolean DEFAULT true NOT NULL,
    avatar bytea,
    avatar_type text,
    CONSTRAINT users_avatar_check CHECK ((octet_length(avatar) <= 204800)),
    CONSTRAINT users_avatar_type_check CHECK ((avatar_type = ANY (ARRAY['image/png'::text, 'image/jpeg'::text, 'image/webp'::text]))),
    CONSTRAINT users_bio_check CHECK ((length(bio) <= 280))
);


--
-- Name: users_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.users ALTER COLUMN id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: definitions definitions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.definitions
    ADD CONSTRAINT definitions_pkey PRIMARY KEY (mot);


--
-- Name: email_verifications email_verifications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.email_verifications
    ADD CONSTRAINT email_verifications_pkey PRIMARY KEY (token_hash);


--
-- Name: messages messages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.messages
    ADD CONSTRAINT messages_pkey PRIMARY KEY (id);


--
-- Name: parties parties_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.parties
    ADD CONSTRAINT parties_pkey PRIMARY KEY (id);


--
-- Name: password_resets password_resets_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_resets
    ADD CONSTRAINT password_resets_pkey PRIMARY KEY (token_hash);


--
-- Name: recovery_codes recovery_codes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recovery_codes
    ADD CONSTRAINT recovery_codes_pkey PRIMARY KEY (user_id, code_hash);


--
-- Name: users users_email_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_key UNIQUE (email);


--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);


--
-- Name: idx_attempts; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_attempts ON public.attempts USING btree (bucket, created_at);


--
-- Name: idx_messages_partie; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_messages_partie ON public.messages USING btree (partie_id, id);


--
-- Name: idx_parties_donnees; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_parties_donnees ON public.parties USING gin (donnees jsonb_path_ops);


--
-- Name: idx_parties_etat; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_parties_etat ON public.parties USING btree (etat, cree_le DESC);


--
-- Name: idx_parties_langue; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_parties_langue ON public.parties USING btree (((donnees ->> 'langue'::text)));


--
-- Name: idx_users_pseudo; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX idx_users_pseudo ON public.users USING btree (lower(pseudo));


--
-- Name: users trg_anonymiser_joueur; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_anonymiser_joueur BEFORE DELETE ON public.users FOR EACH ROW EXECUTE FUNCTION public.anonymiser_joueur();


--
-- Name: email_verifications email_verifications_user_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.email_verifications
    ADD CONSTRAINT email_verifications_user_id_fkey FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: messages messages_auteur_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.messages
    ADD CONSTRAINT messages_auteur_id_fkey FOREIGN KEY (auteur_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: messages messages_partie_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.messages
    ADD CONSTRAINT messages_partie_id_fkey FOREIGN KEY (partie_id) REFERENCES public.parties(id) ON DELETE CASCADE;


--
-- Name: parties parties_createur_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.parties
    ADD CONSTRAINT parties_createur_id_fkey FOREIGN KEY (createur_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: password_resets password_resets_user_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_resets
    ADD CONSTRAINT password_resets_user_id_fkey FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: recovery_codes recovery_codes_user_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recovery_codes
    ADD CONSTRAINT recovery_codes_user_id_fkey FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- PostgreSQL database dump complete
--


