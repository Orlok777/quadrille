// Temps réel des salons et des parties, par interrogation régulière du serveur (api.php).
// Sans JavaScript, les pages fonctionnent quand même : chaque formulaire est un POST classique.
// Tout ce qui vient du serveur est inséré avec textContent : jamais interprété comme du HTML.
'use strict';

(function () {
    const jeu = document.getElementById('jeu');
    if (!jeu) {
        return;
    }
    const partie = jeu.dataset.partie;
    const etat = jeu.dataset.etat;
    const csrf = jeu.dataset.csrf;
    const PERIODE = 2000;   // ms entre deux actualisations

    // --- Envoi d'un formulaire à api.php ---------------------------------------

    async function envoyer(champs) {
        const corps = new FormData();
        corps.append('csrf', csrf);
        corps.append('partie', partie);
        for (const [nom, valeur] of Object.entries(champs)) {
            corps.append(nom, valeur);
        }
        const reponse = await fetch('api.php', { method: 'POST', body: corps, credentials: 'same-origin' });
        const donnees = await reponse.json();
        if (!reponse.ok) {
            throw new Error(donnees.erreur || 'Erreur inattendue.');
        }
        return donnees;
    }

    // --- Discussion ---------------------------------------------------------------

    const liste = document.getElementById('messages');
    let dernier = liste ? Number(liste.dataset.dernier) : 0;

    function ajouterMessage(m) {
        const li = document.createElement('li');
        const heure = document.createElement('span');
        heure.className = 'heure';
        heure.textContent = m.heure;
        const auteur = document.createElement('b');
        auteur.textContent = m.auteur;
        const texte = document.createElement('span');
        texte.className = 'texte';
        texte.textContent = m.texte;
        li.append(heure, ' ', auteur, ' ', texte);
        liste.append(li);
        liste.scrollTop = liste.scrollHeight;
        dernier = Math.max(dernier, m.id);
        const vide = document.querySelector('.vide-discussion');
        if (vide) {
            vide.remove();
        }
    }

    const formMessage = document.getElementById('form-message');
    if (formMessage) {
        formMessage.addEventListener('submit', async function (ev) {
            ev.preventDefault();
            const champ = formMessage.elements.texte;
            try {
                await envoyer({ action: 'message', texte: champ.value });
                champ.value = '';
                actualiser();
            } catch (e) {
                alert(e.message);
            }
        });
    }
    if (liste) {
        liste.scrollTop = liste.scrollHeight;
    }

    // --- Chronomètre --------------------------------------------------------------

    const chrono = document.getElementById('chrono');
    let fin = Date.now() + Number(jeu.dataset.restant || 0) * 1000;

    function afficherChrono() {
        const reste = Math.max(0, Math.round((fin - Date.now()) / 1000));
        chrono.textContent = String(Math.floor(reste / 60)).padStart(2, '0') + ':' + String(reste % 60).padStart(2, '0');
        chrono.classList.toggle('urgent', reste <= 10);
    }
    if (chrono) {
        afficherChrono();
        setInterval(afficherChrono, 250);
    }

    // --- Saisie des mots ----------------------------------------------------------

    const formMot = document.getElementById('form-mot');
    const retour = document.getElementById('retour-mot');
    const grille = document.getElementById('grille');

    if (grille && formMot) {
        // Toucher une case ajoute ses lettres (deux pour « QU ») au mot en cours.
        grille.addEventListener('click', function (ev) {
            const caseGrille = ev.target.closest('.case');
            if (caseGrille) {
                formMot.elements.mot.value += caseGrille.dataset.lettres;
                formMot.elements.mot.focus();
            }
        });
    }

    if (formMot) {
        formMot.addEventListener('submit', async function (ev) {
            ev.preventDefault();
            const champ = formMot.elements.mot;
            const mot = champ.value;
            champ.value = '';
            champ.focus();
            try {
                const r = await envoyer({ action: 'mot', mot: mot });
                retour.className = 'retour-mot ' + (r.raison === null ? 'accepte' : 'refuse');
                retour.textContent = r.raison === null ? r.mot + ' : +' + r.points + ' point(s)' : r.mot + ' refusé : ' + r.raison;
                if (r.raison === null) {
                    const li = document.createElement('li');
                    const points = document.createElement('span');
                    points.textContent = '+' + r.points;
                    li.append(r.mot + ' ', points);
                    document.getElementById('mes-mots').prepend(li);
                    document.getElementById('mon-score').textContent = r.score;
                }
            } catch (e) {
                retour.className = 'retour-mot refuse';
                retour.textContent = e.message;
            }
        });
    }

    // --- Actualisation régulière --------------------------------------------------

    function afficherJoueurs(joueurs) {
        const ul = document.getElementById('joueurs');
        if (!ul || etat !== 'en_cours') {
            return;
        }
        ul.replaceChildren(...joueurs.map(function (j) {
            const li = document.createElement('li');
            const nb = document.createElement('span');
            nb.className = 'petit';
            nb.textContent = j.nb_mots + ' mot(s)';
            li.append(j.pseudo + ' ', nb);
            return li;
        }));
    }

    let enCours = false;
    async function actualiser() {
        if (enCours || document.hidden) {
            return;
        }
        enCours = true;
        try {
            const reponse = await fetch('api.php?partie=' + encodeURIComponent(partie) + '&apres=' + dernier, { credentials: 'same-origin' });
            if (reponse.status === 401 || reponse.status === 404) {
                location.reload();   // session expirée ou salon fermé : la page affiche la bonne situation
                return;
            }
            const d = await reponse.json();
            (d.messages || []).forEach(function (m) {
                if (m.id > dernier) {
                    ajouterMessage(m);
                }
            });
            if (d.etat !== undefined) {
                if (d.etat !== etat) {
                    location.reload();   // salon lancé, ou partie terminée : on affiche le nouvel état
                    return;
                }
                if (etat === 'attente') {
                    const ul = document.getElementById('joueurs');
                    if (ul && ul.children.length !== d.joueurs.length) {
                        location.reload();   // quelqu'un est arrivé ou parti
                        return;
                    }
                }
                fin = Date.now() + d.restant * 1000;
                afficherJoueurs(d.joueurs);
                if (etat === 'en_cours' && d.restant === 0) {
                    setTimeout(function () { location.reload(); }, 1500);
                }
            }
        } catch (e) {
            // Réseau coupé ou serveur en veille : on réessaie à la prochaine période.
        } finally {
            enCours = false;
        }
    }
    setInterval(actualiser, PERIODE);
})();
