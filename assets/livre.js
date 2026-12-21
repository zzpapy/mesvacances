/*
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

function afficherEtat(texte, erreur) {
    const etat = document.querySelector('[data-livre-etat]');
    if (!etat) {
        return;
    }
    etat.textContent = texte;
    etat.classList.toggle('erreur', Boolean(erreur));
}

async function enregistrer(url, donnees) {
    afficherEtat('Enregistrement…', false);
    try {
        const reponse = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify(donnees),
        });
        if (!reponse.ok) {
            afficherEtat("L'enregistrement a échoué.", true);
            return;
        }
        afficherEtat('Enregistré.', false);
    } catch (e) {
        afficherEtat('Connexion perdue : texte non enregistré.', true);
    }
}

function lier(livre) {
    if (livre._bound) {
        return;
    }
    livre._bound = true;

    const urlTitre = livre.dataset.urlTitre;
    const urlJour = livre.dataset.urlJour;
    const titre = livre.querySelector('[data-livre-titre]');
    const sousTitre = livre.querySelector('[data-livre-sous-titre]');

    const enregistrerTitres = () => enregistrer(urlTitre, {
        titre: titre.value,
        sousTitre: sousTitre.value,
    });
    titre.addEventListener('change', enregistrerTitres);
    sousTitre.addEventListener('change', enregistrerTitres);

    livre.querySelectorAll('[data-texte-jour]').forEach((zone) => {
        // Collage en texte brut pour ne pas importer la mise en forme d'ailleurs.
        zone.addEventListener('paste', (e) => {
            e.preventDefault();
            const texte = (e.clipboardData || window.clipboardData).getData('text');
            document.execCommand('insertText', false, texte);
        });
        zone.addEventListener('blur', () => {
            enregistrer(urlJour, { jour: zone.dataset.texteJour, texte: zone.innerText });
        });
    });
}

// Résolution d'impression : une photo en dessous de 150 dpi sur la page imprimée sera floue.
const DPI_MINI = 150;

function verifierPhoto(image) {
    const cadre = image.closest('.photo-livre');
    const page = image.closest('.page-livre');
    if (!cadre || !page || !image.naturalWidth) {
        return;
    }
    const mmParPixel = 210 / page.getBoundingClientRect().width;
    const zone = cadre.getBoundingClientRect();
    // L'image est affichée en entier dans son cadre : l'échelle est celle du côté le plus contraint.
    const echelle = Math.min(zone.width / image.naturalWidth, zone.height / image.naturalHeight);
    const dpi = Math.round(25.4 / (echelle * mmParPixel));

    cadre.querySelectorAll('.photo-faible').forEach((badge) => badge.remove());
    if (dpi < DPI_MINI) {
        const badge = document.createElement('span');
        badge.className = 'photo-faible';
        badge.textContent = 'Photo trop petite pour une impression nette (' + dpi + ' dpi, 150 conseillés)';
        cadre.appendChild(badge);
    }
}

function chargee(image) {
    return new Promise((fin) => {
        if (image.complete) {
            fin();
        } else {
            image.addEventListener('load', fin, { once: true });
            image.addEventListener('error', fin, { once: true });
        }
    });
}

function surveillerPhotos() {
    document.querySelectorAll('.photos-page').forEach(async (zone) => {
        const images = Array.from(zone.querySelectorAll('.photo-livre img'));
        await Promise.all(images.map(chargee));

        // Deux photos verticales : côte à côte plutôt qu'empilées.
        const verticales = images.length === 2 && images.every((i) => i.naturalHeight > i.naturalWidth);
        zone.classList.toggle('photos-cote', verticales);

        images.forEach(verifierPhoto);
    });
}

function init() {
    document.querySelectorAll('[data-livre]').forEach(lier);
    surveillerPhotos();

    document.querySelectorAll('[data-imprimer]').forEach((bouton) => {
        if (bouton._bound) {
            return;
        }
        bouton._bound = true;
        bouton.addEventListener('click', () => window.print());
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
