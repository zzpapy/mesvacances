/*
 * Copyright (c) Pace Gregory. Tous droits réservés.
 *
 * Petit œil sur les champs de mot de passe : un clic affiche ou masque ce qui est saisi.
 */

const OEIL = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>';
const OEIL_BARRE = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a19.77 19.77 0 0 1 5.06-5.94"/><path d="M9.9 4.24A10.94 10.94 0 0 1 12 4c7 0 11 7 11 7a19.86 19.86 0 0 1-3.17 4.19"/><path d="M14.12 14.12A3 3 0 1 1 9.88 9.88"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';

function ajouterOeil(champ) {
    if (champ.dataset.oeil === '1') {
        return;
    }
    champ.dataset.oeil = '1';

    const enveloppe = document.createElement('div');
    enveloppe.className = 'champ-mdp';
    champ.parentNode.insertBefore(enveloppe, champ);
    enveloppe.appendChild(champ);

    const bouton = document.createElement('button');
    bouton.type = 'button';
    bouton.className = 'champ-mdp-oeil';
    bouton.setAttribute('aria-label', 'Afficher le mot de passe');
    bouton.innerHTML = OEIL;
    enveloppe.appendChild(bouton);

    bouton.addEventListener('click', () => {
        const visible = champ.type === 'text';
        champ.type = visible ? 'password' : 'text';
        bouton.innerHTML = visible ? OEIL : OEIL_BARRE;
        bouton.setAttribute('aria-label', visible ? 'Afficher le mot de passe' : 'Masquer le mot de passe');
    });
}

function init() {
    document.querySelectorAll('input[type="password"]').forEach(ajouterOeil);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
