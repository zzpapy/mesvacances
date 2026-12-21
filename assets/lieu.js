/*
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

// Recherche de lieu pendant la frappe : Photon d'abord, Nominatim (OpenStreetMap) si Photon ne trouve rien.
const URL_PHOTON = 'https://photon.komoot.io/api/';
const URL_NOMINATIM = 'https://nominatim.openstreetmap.org/search';

function libelle(morceaux) {
    const propres = morceaux.filter(Boolean);
    return propres.filter((m, i) => propres.indexOf(m) === i).join(', ');
}

async function viaPhoton(texte) {
    const reponse = await fetch(URL_PHOTON + '?q=' + encodeURIComponent(texte) + '&limit=8');
    if (!reponse.ok) {
        throw new Error('photon ' + reponse.status);
    }
    const json = await reponse.json();

    return (json.features || [])
        .filter((f) => f.geometry && f.geometry.coordinates)
        .map((f) => ({
            nom: libelle([f.properties.name, f.properties.county, f.properties.state, f.properties.country]),
            lat: f.geometry.coordinates[1],
            lng: f.geometry.coordinates[0],
        }));
}

async function viaNominatim(texte) {
    const reponse = await fetch(URL_NOMINATIM + '?format=jsonv2&limit=8&accept-language=fr&q=' + encodeURIComponent(texte));
    if (!reponse.ok) {
        throw new Error('nominatim ' + reponse.status);
    }
    const json = await reponse.json();

    return json.map((r) => ({
        nom: r.display_name.split(', ').slice(0, 4).join(', '),
        lat: parseFloat(r.lat),
        lng: parseFloat(r.lon),
    }));
}

function lier(champ) {
    if (champ._bound) {
        return;
    }
    champ._bound = true;

    const formulaire = champ.closest('form');
    const liste = formulaire.querySelector('[data-lieu-suggestions]');
    const latitude = formulaire.querySelector('[data-lieu-lat]');
    const longitude = formulaire.querySelector('[data-lieu-lng]');
    let minuteur = null;
    let defile = false;

    // La liste se colle juste sous le champ (et non sous le texte d'aide), pour rester visible avec le clavier.
    champ.insertAdjacentElement('afterend', liste);

    // Sur téléphone, le clavier cache le bas de l'écran : on remonte le champ en haut pour voir les résultats.
    const montrer = () => {
        if (defile) {
            return;
        }
        defile = true;
        champ.scrollIntoView({ block: 'start', behavior: 'smooth' });
    };

    const vider = () => {
        liste.replaceChildren();
        liste.hidden = true;
        defile = false;
    };

    const message = (texte) => {
        liste.replaceChildren();
        const item = document.createElement('li');
        item.className = 'suggestion-vide';
        item.textContent = texte;
        liste.appendChild(item);
        liste.hidden = false;
        montrer();
    };

    const afficher = (resultats) => {
        liste.replaceChildren();
        const vus = new Set();
        resultats.forEach((resultat) => {
            if (!resultat.nom || vus.has(resultat.nom) || Number.isNaN(resultat.lat) || Number.isNaN(resultat.lng)) {
                return;
            }
            vus.add(resultat.nom);

            const item = document.createElement('li');
            const bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.textContent = resultat.nom;
            bouton.addEventListener('click', () => {
                champ.value = resultat.nom;
                latitude.value = String(resultat.lat);
                longitude.value = String(resultat.lng);
                vider();
            });
            item.appendChild(bouton);
            liste.appendChild(item);
        });
        liste.hidden = liste.children.length === 0;
        if (!liste.hidden) {
            montrer();
        }

        return !liste.hidden;
    };

    const encore = (texte) => champ.value.trim() === texte;

    const chercher = async (texte) => {
        let erreur = false;
        try {
            const resultats = await viaPhoton(texte);
            if (!encore(texte)) {
                return;
            }
            if (afficher(resultats)) {
                return;
            }
        } catch (e) {
            erreur = true;
        }

        // Rien trouvé (ou service indisponible) : deuxième source, après une pause pour ne pas la surcharger.
        message(erreur ? 'Recherche en cours…' : 'Recherche élargie…');
        await new Promise((fin) => window.setTimeout(fin, 900));
        if (!encore(texte)) {
            return;
        }
        try {
            const resultats = await viaNominatim(texte);
            if (!encore(texte)) {
                return;
            }
            if (!afficher(resultats)) {
                message('Aucun lieu trouvé. Essaie avec le nom de la commune ou de la ville proche.');
            }
        } catch (e) {
            if (encore(texte)) {
                message('Recherche indisponible pour le moment. Tu peux créer le voyage sans destination.');
            }
        }
    };

    champ.addEventListener('input', () => {
        // Dès qu'on retouche le texte, le lieu choisi n'est plus valable.
        latitude.value = '';
        longitude.value = '';
        window.clearTimeout(minuteur);

        const texte = champ.value.trim();
        if (texte.length < 3) {
            vider();
            return;
        }
        minuteur = window.setTimeout(() => chercher(texte), 300);
    });

    document.addEventListener('click', (e) => {
        if (!formulaire.contains(e.target)) {
            vider();
        }
    });
}

function init() {
    document.querySelectorAll('[data-lieu-recherche]').forEach(lier);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
