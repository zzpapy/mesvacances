/*
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

const CLE_PRENOM = 'mv_prenom';

function lireStockage(cle) {
    try {
        return window.localStorage.getItem(cle) || '';
    } catch (e) {
        return '';
    }
}

function ecrireStockage(cle, valeur) {
    try {
        window.localStorage.setItem(cle, valeur);
    } catch (e) {
        // Stockage indisponible : on continue sans mémoriser le prénom.
    }
}

// Date de la photo en heure locale, sans fuseau (« 2026-08-03T14:05:09 »).
function dateLocale(ms) {
    const d = new Date(ms);
    const p = (n) => String(n).padStart(2, '0');
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate())
        + 'T' + p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds());
}

function lireLieu() {
    return new Promise((resolve) => {
        if (!navigator.geolocation) {
            resolve(null);
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (pos) => resolve({ lat: pos.coords.latitude, lng: pos.coords.longitude }),
            () => resolve(null),
            { timeout: 8000, maximumAge: 600000 }
        );
    });
}

async function envoyerUne(url, fichier, auteur, lieu) {
    const donnees = new FormData();
    donnees.append('photo', fichier);
    donnees.append('auteur', auteur);
    donnees.append('date', dateLocale(fichier.lastModified));
    if (lieu) {
        donnees.append('lat', String(lieu.lat));
        donnees.append('lng', String(lieu.lng));
    }

    try {
        const reponse = await fetch(url, { method: 'POST', body: donnees, headers: { Accept: 'application/json' } });
        const json = await reponse.json().catch(() => null);
        if (reponse.ok && json && json.ok) {
            return { ok: true };
        }
        return { ok: false, message: (json && json.message) || "L'envoi a échoué (erreur " + reponse.status + ').' };
    } catch (e) {
        return { ok: false, message: 'Connexion perdue pendant l\'envoi.' };
    }
}

function lier(formulaire) {
    if (formulaire._bound) {
        return;
    }
    formulaire._bound = true;

    const champsFichiers = Array.from(formulaire.querySelectorAll('[data-fichiers]'));
    const champAuteur = formulaire.querySelector('[data-auteur]');
    const caseLieu = formulaire.querySelector('[data-lieu]');
    const barre = formulaire.querySelector('[data-barre]');
    const barreInterieur = formulaire.querySelector('[data-barre-interieur]');
    const etat = formulaire.querySelector('[data-etat]');
    const url = formulaire.dataset.url;

    champAuteur.value = lireStockage(CLE_PRENOM);

    formulaire.addEventListener('submit', (e) => e.preventDefault());

    champsFichiers.forEach((champFichiers) => champFichiers.addEventListener('change', async () => {
        // Le menu natif laisse choisir n'importe quel fichier : on ne garde que les images.
        const choisis = Array.from(champFichiers.files);
        const fichiers = choisis.filter((f) => f.type.indexOf('image/') === 0);
        if (choisis.length === 0) {
            return;
        }
        if (fichiers.length === 0) {
            champFichiers.value = '';
            etat.classList.add('erreur');
            etat.textContent = 'Choisis des photos (JPEG, PNG ou WebP).';
            return;
        }

        const auteur = champAuteur.value.trim();
        ecrireStockage(CLE_PRENOM, auteur);

        etat.classList.remove('erreur');
        etat.textContent = 'Préparation…';
        barre.hidden = false;
        barreInterieur.style.width = '0%';

        const lieu = caseLieu && caseLieu.checked ? await lireLieu() : null;

        let reussies = 0;
        const erreurs = [];

        for (let i = 0; i < fichiers.length; i++) {
            etat.textContent = 'Envoi ' + (i + 1) + ' / ' + fichiers.length + '…';
            const resultat = await envoyerUne(url, fichiers[i], auteur, lieu);
            if (resultat.ok) {
                reussies++;
            } else {
                erreurs.push(resultat.message);
            }
            barreInterieur.style.width = Math.round(((i + 1) / fichiers.length) * 100) + '%';
        }

        champFichiers.value = '';

        if (erreurs.length === 0) {
            etat.textContent = reussies + (reussies > 1 ? ' photos envoyées.' : ' photo envoyée.');
            window.setTimeout(() => window.location.reload(), 900);
            return;
        }

        etat.classList.add('erreur');
        etat.textContent = reussies + ' envoyée(s), ' + erreurs.length + ' en échec : ' + erreurs[0];
        if (reussies > 0) {
            window.setTimeout(() => window.location.reload(), 3500);
        }
    }));
}

function init() {
    document.querySelectorAll('[data-envoi]').forEach(lier);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
