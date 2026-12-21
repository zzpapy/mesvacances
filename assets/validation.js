/*
 * Copyright (c) Pace Gregory. Tous droits réservés.
 *
 * Messages d'erreur personnalisés (sous le champ) à la place des bulles du navigateur,
 * pour les formulaires marqués data-validation (connexion, inscription).
 */

function message(champ) {
    const valeur = champ.value;

    if (valeur.trim() === '') {
        if (champ.type === 'email') {
            return 'Indique ton e-mail.';
        }
        if (champ.id.endsWith('_second')) {
            return 'Confirme ton mot de passe.';
        }
        if (champ.id.endsWith('_first')) {
            return 'Choisis un mot de passe.';
        }
        return 'Indique ton mot de passe.';
    }

    if (champ.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(valeur.trim())) {
        return 'Cet e-mail ne semble pas valide.';
    }

    if (champ.id.endsWith('_first') && valeur.length < 8) {
        return 'Le mot de passe doit faire au moins 8 caractères.';
    }

    if (champ.id.endsWith('_second')) {
        const premier = champ.form.querySelector('input[id$="_first"]');
        if (premier && premier.value !== valeur) {
            return 'Les deux mots de passe ne sont pas identiques.';
        }
    }

    return '';
}

function ancre(champ) {
    return champ.closest('.champ-mdp') || champ;
}

function effacer(champ) {
    const suivant = ancre(champ).nextElementSibling;
    if (suivant && suivant.classList.contains('champ-erreur')) {
        suivant.remove();
    }
    champ.classList.remove('invalide');
    champ.removeAttribute('aria-invalid');
}

function afficher(champ, texte) {
    effacer(champ);
    const erreur = document.createElement('p');
    erreur.className = 'champ-erreur';
    erreur.setAttribute('role', 'alert');
    erreur.textContent = texte;
    ancre(champ).insertAdjacentElement('afterend', erreur);
    champ.classList.add('invalide');
    champ.setAttribute('aria-invalid', 'true');
}

function preparer(formulaire) {
    formulaire.setAttribute('novalidate', 'novalidate');
    const champs = () => formulaire.querySelectorAll('input[type="email"], input[type="password"], input[type="text"]');

    formulaire.addEventListener('submit', (evenement) => {
        let premier = null;
        champs().forEach((champ) => {
            const texte = message(champ);
            if (texte) {
                afficher(champ, texte);
                premier = premier || champ;
            } else {
                effacer(champ);
            }
        });
        if (premier) {
            evenement.preventDefault();
            premier.focus();
        }
    });

    formulaire.addEventListener('input', (evenement) => {
        const champ = evenement.target;

        // 1er mot de passe de l'inscription : pas de message pendant la saisie.
        if (champ.id && champ.id.endsWith('_first')) {
            effacer(champ);
            // Si la confirmation est déjà commencée, on la revérifie avec le nouveau mot de passe.
            const confirmation = formulaire.querySelector('input[id$="_second"]');
            if (confirmation && confirmation.value !== '') {
                const erreur = message(confirmation);
                if (erreur) {
                    afficher(confirmation, erreur);
                } else {
                    effacer(confirmation);
                }
            }
            return;
        }

        // Confirmation : le message est visible dès qu'on tape, tant que les deux mots de passe diffèrent.
        if (champ.id && champ.id.endsWith('_second')) {
            const texte = champ.value === '' ? '' : message(champ);
            if (texte) {
                afficher(champ, texte);
            } else {
                effacer(champ);
            }
            return;
        }

        if (champ.classList && champ.classList.contains('invalide')) {
            effacer(champ);
        }
    });
}

function init() {
    document.querySelectorAll('form[data-validation]').forEach(preparer);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
