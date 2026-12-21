/*
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

function copierTexte(champ, bouton) {
    const texte = champ.value;
    const fini = () => {
        const ancien = bouton.dataset.libelle || bouton.textContent;
        bouton.dataset.libelle = ancien;
        bouton.textContent = 'Copié !';
        window.setTimeout(() => {
            bouton.textContent = ancien;
        }, 1500);
    };

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(texte).then(fini, () => {
            champ.select();
            document.execCommand('copy');
            fini();
        });
        return;
    }

    champ.select();
    champ.setSelectionRange(0, texte.length);
    document.execCommand('copy');
    fini();
}

function lierCopie(bouton) {
    if (bouton._bound) {
        return;
    }
    bouton._bound = true;
    bouton.addEventListener('click', () => {
        const champ = document.querySelector('[data-copie-source="' + bouton.dataset.copier + '"]');
        if (champ) {
            copierTexte(champ, bouton);
        }
    });
}

function lierConfirmation(formulaire) {
    if (formulaire._bound) {
        return;
    }
    formulaire._bound = true;
    formulaire.addEventListener('submit', (e) => {
        if (!window.confirm(formulaire.dataset.confirmer)) {
            e.preventDefault();
        }
    });
}

function init() {
    document.querySelectorAll('[data-copier]').forEach(lierCopie);
    document.querySelectorAll('form[data-confirmer]').forEach(lierConfirmation);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
