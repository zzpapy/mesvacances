/*
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

const CLE_MASQUE = 'mv_pwa_masque';
let invite = null;

function dejaInstallee() {
    return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
}

function estMasque() {
    try {
        return window.localStorage.getItem(CLE_MASQUE) === '1';
    } catch (e) {
        return false;
    }
}

function memoriserMasque() {
    try {
        window.localStorage.setItem(CLE_MASQUE, '1');
    } catch (e) {
        // Stockage indisponible : le bandeau reviendra à la prochaine visite.
    }
}

function consigne() {
    const ua = window.navigator.userAgent;
    if (/iPhone|iPad|iPod/i.test(ua)) {
        return "Sur iPhone : touche le bouton Partager de Safari, puis « Sur l'écran d'accueil ».";
    }
    if (/Android/i.test(ua)) {
        return "Sur Android : touche le menu ⋮ de Chrome, puis « Installer l'application » (ou « Ajouter à l'écran d'accueil »).";
    }
    return "Dans ton navigateur, ouvre le menu et choisis « Installer MesVacances ».";
}

function initBandeau() {
    const bandeau = document.getElementById('bandeau-pwa');
    if (!bandeau || bandeau._bound) {
        return;
    }
    bandeau._bound = true;

    if (dejaInstallee() || estMasque()) {
        return;
    }

    const aide = bandeau.querySelector('[data-pwa-aide]');
    const boutonInstaller = bandeau.querySelector('[data-pwa-installer]');
    const boutonFermer = bandeau.querySelector('[data-pwa-fermer]');

    const afficher = () => {
        bandeau.hidden = false;
    };

    // Sur téléphone, le bandeau s'affiche dès l'ouverture, sans attendre le feu vert du navigateur.
    if (/Android|iPhone|iPad|iPod/i.test(window.navigator.userAgent)) {
        afficher();
    }

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        invite = e;
        afficher();
    });

    window.addEventListener('appinstalled', () => {
        invite = null;
        bandeau.hidden = true;
    });

    boutonInstaller.addEventListener('click', async () => {
        if (invite) {
            invite.prompt();
            try {
                await invite.userChoice;
            } catch (e) {
                // Choix non lisible : on masque quand même l'invite utilisée.
            }
            invite = null;
            bandeau.hidden = true;
            return;
        }
        aide.textContent = consigne();
        aide.hidden = false;
    });

    boutonFermer.addEventListener('click', () => {
        bandeau.hidden = true;
        memoriserMasque();
    });
}

function initServiceWorker() {
    if (!('serviceWorker' in navigator)) {
        return;
    }
    const url = document.documentElement.dataset.sw;
    if (!url) {
        return;
    }
    navigator.serviceWorker.register(url).catch(() => {
        // Pas de service worker (page non sécurisée, par exemple) : l'appli fonctionne quand même.
    });
}

/*
 * Retient le dernier voyage ouvert sur cet appareil : à l'ouverture de l'appli installée,
 * on y revient directement (voir le script en tête de base.html.twig).
 */
function memoriserVoyage() {
    const chemin = window.location.pathname;
    try {
        if (/^\/gestion\/[a-f0-9]{24}\/?$/.test(chemin)) {
            window.localStorage.setItem('mv_dernier_voyage', chemin);
        } else if (/^\/v\/[a-f0-9]{16}\/?$/.test(chemin)) {
            window.localStorage.setItem('mv_dernier_invite', chemin);
        }
    } catch (e) {
        // Stockage indisponible : l'appli s'ouvrira simplement sur l'accueil.
    }
}

function init() {
    memoriserVoyage();
    initBandeau();
    initServiceWorker();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
