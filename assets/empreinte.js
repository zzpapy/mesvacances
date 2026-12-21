/*
 * Copyright (c) Pace Gregory. Tous droits réservés.
 *
 * Verrou par empreinte : une fois activé sur un appareil, l'appli demande l'empreinte
 * (ou le déverrouillage de l'appareil) à chaque ouverture, pour les organisateurs comme pour les invités.
 * Le verrou reste sur l'appareil : il n'y a pas de compte, donc rien n'est envoyé au serveur.
 */

const CLE = 'mv_empreinte';
const CLE_SESSION = 'mv_deverrouille';

function lire(stockage, cle) {
    try {
        return stockage.getItem(cle);
    } catch (e) {
        return null;
    }
}

function ecrire(stockage, cle, valeur) {
    try {
        if (null === valeur) {
            stockage.removeItem(cle);
        } else {
            stockage.setItem(cle, valeur);
        }
    } catch (e) {
        // Stockage indisponible : la protection ne pourra pas être mémorisée.
    }
}

function versBase64(octets) {
    let texte = '';
    new Uint8Array(octets).forEach((o) => {
        texte += String.fromCharCode(o);
    });

    return window.btoa(texte).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

function depuisBase64(texte) {
    const normal = texte.replace(/-/g, '+').replace(/_/g, '/');
    const brut = window.atob(normal + '='.repeat((4 - (normal.length % 4)) % 4));

    return Uint8Array.from(brut, (c) => c.charCodeAt(0));
}

function aleatoire(taille) {
    return window.crypto.getRandomValues(new Uint8Array(taille));
}

async function disponible() {
    if (!window.PublicKeyCredential || !window.isSecureContext || !navigator.credentials) {
        return false;
    }
    try {
        return await window.PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable();
    } catch (e) {
        return false;
    }
}

async function enregistrer() {
    const identifiant = await navigator.credentials.create({
        publicKey: {
            challenge: aleatoire(32),
            rp: { name: 'MesVacances' },
            user: { id: aleatoire(16), name: 'appareil', displayName: 'Cet appareil' },
            pubKeyCredParams: [
                { type: 'public-key', alg: -7 },
                { type: 'public-key', alg: -257 },
            ],
            authenticatorSelection: {
                authenticatorAttachment: 'platform',
                userVerification: 'required',
                residentKey: 'discouraged',
            },
            timeout: 60000,
        },
    });
    if (!identifiant) {
        throw new Error('annule');
    }
    ecrire(window.localStorage, CLE, versBase64(identifiant.rawId));
}

async function verifier() {
    const id = lire(window.localStorage, CLE);
    if (!id) {
        return true;
    }
    const preuve = await navigator.credentials.get({
        publicKey: {
            challenge: aleatoire(32),
            allowCredentials: [{ type: 'public-key', id: depuisBase64(id), transports: ['internal'] }],
            userVerification: 'required',
            timeout: 60000,
        },
    });

    return !!preuve;
}

function deverrouiller() {
    ecrire(window.sessionStorage, CLE_SESSION, '1');
    document.documentElement.classList.remove('verrouille');
}

function initVerrou() {
    const ecran = document.getElementById('verrou');
    if (!ecran || !document.documentElement.classList.contains('verrouille')) {
        return;
    }
    const bouton = ecran.querySelector('[data-verrou-ouvrir]');
    const message = ecran.querySelector('[data-verrou-message]');
    const retirer = ecran.querySelector('[data-verrou-retirer]');
    let enCours = false;

    const demander = async () => {
        if (enCours) {
            return;
        }
        enCours = true;
        message.textContent = '';
        try {
            if (await verifier()) {
                deverrouiller();
            }
        } catch (e) {
            message.textContent = "L'empreinte n'a pas été reconnue. Réessaie.";
            retirer.hidden = false;
        } finally {
            enCours = false;
        }
    };

    bouton.addEventListener('click', demander);
    retirer.addEventListener('click', () => {
        ecrire(window.localStorage, CLE, null);
        deverrouiller();
        window.location.reload();
    });
    demander();
}

async function initReglage() {
    const zone = document.querySelector('[data-empreinte]');
    if (!zone) {
        return;
    }
    const activer = zone.querySelector('[data-empreinte-activer]');
    const retirer = zone.querySelector('[data-empreinte-retirer]');
    const etat = zone.querySelector('[data-empreinte-etat]');
    const telephone = /Android|iPhone|iPad|iPod/i.test(window.navigator.userAgent);

    if (!(await disponible())) {
        // Sur téléphone, on dit pourquoi le bouton manque ; sur ordinateur, on ne montre rien.
        if (telephone) {
            etat.textContent = window.isSecureContext
                ? "Empreinte indisponible : active un verrouillage d'écran (empreinte, code) sur ce téléphone."
                : "Empreinte indisponible : la page n'est pas en HTTPS.";
            activer.hidden = true;
            retirer.hidden = true;
            zone.hidden = false;
        }
        return;
    }
    zone.hidden = false;

    const afficher = () => {
        const actif = null !== lire(window.localStorage, CLE);
        activer.hidden = actif;
        retirer.hidden = !actif;
        etat.textContent = actif ? "Empreinte activée : demandée à chaque ouverture de l'appli." : "Ouvrir l'appli avec ton empreinte";
    };
    afficher();

    activer.addEventListener('click', async () => {
        try {
            await enregistrer();
            ecrire(window.sessionStorage, CLE_SESSION, '1');
        } catch (e) {
            etat.textContent = "L'empreinte n'a pas pu être enregistrée. Réessaie.";
            return;
        }
        afficher();
    });

    retirer.addEventListener('click', () => {
        ecrire(window.localStorage, CLE, null);
        afficher();
    });
}

function init() {
    initVerrou();
    initReglage();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
