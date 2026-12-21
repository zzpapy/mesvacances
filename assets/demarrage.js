/*
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */
// Script classique chargé dans le <head> : il s'exécute avant l'affichage de la page.
// Si l'empreinte est activée et que l'appli n'est pas déverrouillée, on masque la page.
(function () {
    try {
        if (localStorage.getItem('mv_empreinte') && !sessionStorage.getItem('mv_deverrouille')) {
            document.documentElement.classList.add('verrouille');
        }
    } catch (e) {
        // Stockage indisponible : l'appli s'ouvre normalement.
    }
})();
