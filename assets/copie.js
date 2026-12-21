/*
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

// Bouton « Enregistrer une copie » : crée une copie modifiable de l'album en cours.
function etat(texte, erreur) {
    const zone = document.querySelector('[data-livre-etat]');
    if (zone) {
        zone.textContent = texte;
        zone.classList.toggle('erreur', Boolean(erreur));
    }
}

function lier(bouton) {
    if (bouton._bound) {
        return;
    }
    bouton._bound = true;

    bouton.addEventListener('click', async () => {
        const libelle = bouton.textContent;
        bouton.disabled = true;
        bouton.textContent = 'Copie en cours…';
        etat('Copie de l\'album…', false);
        try {
            const reponse = await fetch(bouton.dataset.url, { method: 'POST', headers: { Accept: 'application/json' } });
            const json = await reponse.json().catch(() => ({}));
            if (!reponse.ok || !json.ok) {
                etat(json.message || "La copie n'a pas pu être enregistrée.", true);
            } else {
                etat('Copie « ' + json.nom + ' » créée. Tu la retrouves dans « Mes albums ».', false);
            }
        } catch (e) {
            etat("La copie n'a pas pu être enregistrée.", true);
        } finally {
            bouton.disabled = false;
            bouton.textContent = libelle;
        }
    });
}

function init() {
    document.querySelectorAll('[data-copie]').forEach(lier);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
