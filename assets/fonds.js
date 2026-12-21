/*
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

// Arrière-plans des pages du livre : un fond est {type: 'couleur', valeur: '#rrggbb'}, {type: 'motif', valeur: clé}
// ou {type: 'photo', photo: id}. Les définitions des motifs viennent du serveur (App\Service\Fonds), qui dessine
// les mêmes fonds dans le PDF.

const NOMS_STYLE = ['backgroundColor', 'backgroundImage', 'backgroundSize', 'backgroundPosition', 'backgroundRepeat'];

/** Dessin d'un motif (points, rayures, carreaux) sans fond : couche CSS posée au-dessus d'un autre fond. */
function couche(m, miniature) {
    if (m.genre === 'points') {
        return { image: 'radial-gradient(circle closest-side at 50% 50%, ' + m.c2 + ' 35%, transparent 36%)', taille: miniature ? '10px 10px' : '4% 4%', repetition: 'repeat' };
    }
    if (m.genre === 'rayures') {
        return { image: 'linear-gradient(to bottom, transparent 50%, ' + m.c2 + ' 50%)', taille: miniature ? '100% 8px' : '100% 6%', repetition: 'repeat' };
    }
    if (m.genre === 'carreaux') {
        const trait = miniature ? '2px' : '4%';
        return {
            image: 'linear-gradient(to bottom, ' + m.c2 + ' ' + trait + ', transparent ' + trait + '), linear-gradient(to right, ' + m.c2 + ' ' + trait + ', transparent ' + trait + ')',
            taille: miniature ? '12px 12px' : '5% 5%',
            repetition: 'repeat',
        };
    }

    return null;
}

/** Clé du motif (points, rayures, carreaux) posé sur le fond, ou null. Les anciens fonds « motif » comptent aussi. */
export function motifDe(fond, config) {
    if (!fond) {
        return null;
    }
    const cle = fond.motif || (fond.type === 'motif' ? fond.valeur : null);
    const m = cle ? config.motifs[cle] : null;

    return m && m.genre !== 'degrade' ? cle : null;
}

/** Styles CSS d'un fond (null = blanc) : un fond de base (couleur, dégradé, photo) et, au-dessus, un motif facultatif. */
export function styleFond(fond, config, photos) {
    const couches = []; // de la plus haute à la plus basse
    let couleurFond = '#ffffff';
    if (fond) {
        const surimpression = fond.motif && config.motifs[fond.motif] ? couche(config.motifs[fond.motif], false) : null;
        if (surimpression) {
            couches.push(surimpression);
        }
        if (fond.type === 'couleur') {
            couleurFond = fond.valeur;
        } else if (fond.type === 'motif' && config.motifs[fond.valeur]) {
            const m = config.motifs[fond.valeur];
            couleurFond = m.c1;
            if (m.genre === 'degrade') {
                couches.push({ image: 'linear-gradient(180deg, ' + m.c1 + ', ' + m.c2 + ')', taille: '100% 100%', repetition: 'no-repeat' });
            } else {
                const c = couche(m, false);
                if (c) {
                    couches.push(c);
                }
            }
        } else if (fond.type === 'photo' && photos[fond.photo]) {
            const voile = 'rgba(255, 255, 255, ' + config.voile + ')';
            couches.push({ image: 'linear-gradient(' + voile + ', ' + voile + '), url("' + photos[fond.photo].m + '")', taille: 'cover', position: 'center', repetition: 'no-repeat' });
        }
    }

    return {
        backgroundColor: couleurFond,
        backgroundImage: couches.length ? couches.map((c) => c.image).join(', ') : 'none',
        backgroundSize: couches.length ? couches.map((c) => c.taille || 'auto').join(', ') : 'auto',
        backgroundPosition: couches.length ? couches.map((c) => c.position || '0 0').join(', ') : '0 0',
        backgroundRepeat: couches.length ? couches.map((c) => c.repetition || 'repeat').join(', ') : 'repeat',
    };
}

export function appliquerFond(element, fond, config, photos) {
    const style = styleFond(fond, config, photos);
    NOMS_STYLE.forEach((nom) => {
        element.style[nom] = style[nom];
    });
}

function egaux(a, b) {
    return JSON.stringify(a || null) === JSON.stringify(b || null);
}

/**
 * Panneau de choix d'un fond. options : {config, photos, herite, fond, auChangement(fond)}.
 * Avec herite, le premier choix est « Comme l'album » (fond null). Renvoie {element, definir(fond)}.
 */
export function creerPanneauFond({ config, photos, herite, fond, auChangement }) {
    const racine = document.createElement('div');
    racine.className = 'fond-panneau';
    let courant = fond || null;
    const choix = []; // [bouton, valeur, motif]

    const ligne = (titre) => {
        const bloc = document.createElement('div');
        bloc.className = 'fond-ligne';
        if (titre) {
            const t = document.createElement('span');
            t.className = 'fond-titre';
            t.textContent = titre;
            bloc.appendChild(t);
        }
        racine.appendChild(bloc);

        return bloc;
    };

    // Fond de base d'un fond, sans son motif (un ancien fond « motif » uni devient une couleur).
    const base = (f) => {
        if (!f) {
            return null;
        }
        const { motif, ...reste } = f;
        const m = reste.type === 'motif' ? config.motifs[reste.valeur] : null;

        return m && m.genre !== 'degrade' ? { type: 'couleur', valeur: m.c1 } : reste;
    };
    const avecMotif = (f, cle) => {
        const b = base(f) || { type: 'couleur', valeur: '#ffffff' };

        return cle ? { ...b, motif: cle } : b;
    };

    const ajouter = (bloc, valeur, libelle, classe, motif) => {
        const bouton = document.createElement('button');
        bouton.type = 'button';
        bouton.className = 'fond-choix' + (classe ? ' ' + classe : '');
        bouton.title = libelle;
        bouton.setAttribute('aria-label', libelle);
        if (valeur) {
            appliquerFond(bouton, valeur, config, photos);
        }
        bouton.addEventListener('click', () => {
            if (motif) {
                // Un motif se pose par-dessus le fond ; un second clic le retire.
                const nouveau = motifDe(courant, config) === motif ? null : motif;
                courant = avecMotif(courant, nouveau);
                if (!nouveau && courant && courant.type === 'couleur' && courant.valeur === '#ffffff' && herite) {
                    courant = null;
                }
            } else {
                const gardeMotif = valeur ? motifDe(courant, config) : null;
                courant = valeur ? (gardeMotif ? { ...valeur, motif: gardeMotif } : valeur) : null;
            }
            marquer();
            auChangement(courant);
        });
        bloc.appendChild(bouton);
        choix.push([bouton, valeur, motif || null]);

        return bouton;
    };

    const marquer = () => {
        choix.forEach(([bouton, valeur, motif]) => {
            const actif = motif ? motifDe(courant, config) === motif : egaux(valeur, base(courant));
            bouton.classList.toggle('actif', actif);
        });
        champCouleur.value = courant && courant.type === 'couleur' ? courant.valeur : champCouleur.value;
    };

    if (herite) {
        const premiere = ligne('');
        const bouton = ajouter(premiere, null, "Comme l'album", 'fond-herite');
        bouton.textContent = "Comme l'album";
    }

    const couleurs = ligne('Couleurs');
    Object.entries(config.couleurs).forEach(([hex, nom]) => ajouter(couleurs, { type: 'couleur', valeur: hex }, nom));
    const champCouleur = document.createElement('input');
    champCouleur.type = 'color';
    champCouleur.className = 'fond-couleur-libre';
    champCouleur.value = '#ffffff';
    champCouleur.title = 'Autre couleur';
    champCouleur.addEventListener('input', () => {
        const garde = motifDe(courant, config);
        courant = { type: 'couleur', valeur: champCouleur.value };
        if (garde) {
            courant.motif = garde;
        }
        marquer();
        auChangement(courant);
    });
    couleurs.appendChild(champCouleur);

    // Les dégradés sont de simples couleurs : ils ont leur propre ligne, « Motifs » ne garde que les vrais dessins.
    const degrades = ligne('Dégradés');
    const motifs = ligne('Motifs (par-dessus le fond)');
    // Un dégradé est un fond de base ; un motif se pose par-dessus (miniature : motif agrandi sur fond clair).
    Object.entries(config.motifs).forEach(([cle, m]) => {
        if (m.genre === 'degrade') {
            ajouter(degrades, { type: 'motif', valeur: cle }, m.libelle);

            return;
        }
        const bouton = ajouter(motifs, null, m.libelle + ' (par-dessus le fond)', '', cle);
        const c = couche(m, true);
        bouton.style.backgroundColor = '#ffffff';
        if (c) {
            bouton.style.backgroundImage = c.image;
            bouton.style.backgroundSize = c.taille;
        }
    });

    const lignePhotos = ligne('Une de tes photos');
    const identifiants = Object.keys(photos);
    if (identifiants.length === 0) {
        const vide = document.createElement('span');
        vide.className = 'fond-vide';
        vide.textContent = 'Ajoute d’abord des photos au voyage.';
        lignePhotos.appendChild(vide);
    }
    identifiants.forEach((id) => {
        const bouton = ajouter(lignePhotos, { type: 'photo', photo: Number(id) }, 'Cette photo en arrière-plan', 'fond-photo');
        bouton.textContent = '';
    });

    marquer();

    return {
        element: racine,
        definir(valeur) {
            courant = valeur || null;
            marquer();
        },
    };
}

function initAlbum(zone) {
    if (zone._bound) {
        return;
    }
    zone._bound = true;

    const config = JSON.parse(zone.dataset.config || '{}');
    const photos = JSON.parse(zone.dataset.photos || '{}');
    let fond = null;
    try {
        fond = JSON.parse(zone.dataset.fond || 'null');
    } catch (e) {
        fond = null;
    }
    const cibles = zone.dataset.cible ? () => Array.from(document.querySelectorAll(zone.dataset.cible)) : () => [];
    const etat = zone.querySelector('[data-fond-etat]');

    const appliquer = () => cibles().forEach((c) => appliquerFond(c, fond, config, photos));
    appliquer();

    const panneau = creerPanneauFond({
        config,
        photos,
        herite: false,
        fond,
        async auChangement(valeur) {
            fond = valeur;
            appliquer();
            document.dispatchEvent(new CustomEvent('fond-album', { detail: fond }));
            if (etat) {
                etat.textContent = 'Enregistrement…';
            }
            try {
                const reponse = await fetch(zone.dataset.url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                    body: JSON.stringify({ fond }),
                });
                if (!reponse.ok) {
                    throw new Error('http ' + reponse.status);
                }
                if (etat) {
                    etat.textContent = 'Enregistré.';
                }
            } catch (e) {
                if (etat) {
                    etat.textContent = "L'enregistrement a échoué.";
                }
            }
        },
    });
    zone.querySelector('[data-fond-contenu]').appendChild(panneau.element);
}

function init() {
    document.querySelectorAll('[data-fond-album]').forEach(initAlbum);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
