/*
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

// Éditeur de pages « canevas » : des rectangles (en % de la page) qui reçoivent chacun une photo,
// des zones de texte (déplaçables, orientables, avec police, taille et effets) et un arrière-plan.

import { appliquerFond, creerPanneauFond } from './fonds.js';

const VERSION = 'v16';
const MIN = 4; // taille minimale d'un rectangle, en % de la page
const TEXTE_LARGEUR_MIN = 5; // largeur minimale d'une zone de texte, en % de la page
const TEXTE_MODELE = { x: 20, y: 12, w: 60, h: 8, rot: 0, taille: 5, police: 'sans', gras: false, italique: false, couleur: '#1d2b2e', ombre: false, align: 'left', courbe: 0, texte: '' };
const MODELES = [
    { nom: '1 photo', r: [[5, 5, 90, 90]] },
    { nom: '2 côte à côte', r: [[5, 5, 43.5, 90], [51.5, 5, 43.5, 90]] },
    { nom: '2 l’une sous l’autre', r: [[5, 5, 90, 43.5], [5, 51.5, 90, 43.5]] },
    { nom: '1 grande + 2 petites', r: [[5, 5, 90, 55], [5, 63, 43.5, 32], [51.5, 63, 43.5, 32]] },
    { nom: '4 en grille', r: [[5, 5, 43.5, 43.5], [51.5, 5, 43.5, 43.5], [5, 51.5, 43.5, 43.5], [51.5, 51.5, 43.5, 43.5]] },
    { nom: '6 en grille', r: [[5, 5, 28, 43.5], [36, 5, 28, 43.5], [67, 5, 28, 43.5], [5, 51.5, 28, 43.5], [36, 51.5, 28, 43.5], [67, 51.5, 28, 43.5]] },
];

/** Affiche une erreur JavaScript en bandeau sur la page, pour qu'elle soit visible sans console. */
function signaler(erreur) {
    let bandeau = document.querySelector('[data-erreur-js]');
    if (!bandeau) {
        bandeau = document.createElement('div');
        bandeau.dataset.erreurJs = '1';
        Object.assign(bandeau.style, { position: 'fixed', top: '0', left: '0', right: '0', zIndex: '99', padding: '0.5rem 1rem', background: '#b3261e', color: '#fff', font: '14px sans-serif' });
        document.body.appendChild(bandeau);
    }
    const message = erreur && erreur.message ? erreur.message : String(erreur);
    const lieu = erreur && erreur.stack ? String(erreur.stack).split('\n')[1] || '' : '';
    bandeau.textContent = 'Erreur dans la page : ' + message + ' ' + lieu.trim();
}

window.addEventListener('error', (e) => signaler(e.error || e.message));
window.addEventListener('unhandledrejection', (e) => signaler(e.reason));

function etat(texte, erreur) {
    const zone = document.querySelector('[data-livre-etat]');
    if (zone) {
        zone.textContent = texte;
        zone.classList.toggle('erreur', Boolean(erreur));
    }
}

async function envoyer(url, donnees) {
    const reponse = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(donnees || {}),
    });
    if (!reponse.ok) {
        throw new Error('http ' + reponse.status);
    }

    return reponse.json();
}

function borner(valeur, min, max) {
    return Math.min(Math.max(valeur, min), max);
}

function initCanevas(racine) {
    if (racine._bound) {
        return;
    }
    racine._bound = true;

    const photos = JSON.parse(racine.dataset.photos || '{}');
    const config = JSON.parse(racine.dataset.fonds || '{}');
    const polices = JSON.parse(racine.dataset.polices || '{}');
    let fondAlbum = null;
    try {
        fondAlbum = JSON.parse(racine.dataset.fondCourant || 'null');
    } catch (e) {
        fondAlbum = null;
    }
    const pages = [];
    let photoChoisie = null;
    const SEUIL_DEPLACEMENT_PX = 14;
    let departEcran = { x: 0, y: 0 };
    let enEcriture = null; // zone de texte en cours d'écriture (un texte courbé s'affiche alors à plat)
    let modeTexte = null; // page dont le bouton « + Texte » attend qu'on trace la zone de texte

    // ----- Plateau de photos -----
    const vignettes = Array.from(racine.querySelectorAll('[data-photo]'));

    const majUsage = () => {
        const compte = {};
        pages.forEach((p) => p.blocs.forEach((b) => {
            if (b.photo) {
                compte[b.photo] = (compte[b.photo] || 0) + 1;
            }
        }));
        vignettes.forEach((v) => {
            const n = compte[v.dataset.photo] || 0;
            v.classList.toggle('utilisee', n > 0);
            const pastille = v.querySelector('.canevas-vignette-compte');
            pastille.hidden = n === 0;
            pastille.textContent = n > 1 ? '×' + n : '✓';
        });
    };

    const poserLaMain = () => {
        photoChoisie = null;
        vignettes.forEach((autre) => autre.classList.remove('choisie'));
        racine.classList.remove('photo-en-main');
    };

    vignettes.forEach((v) => {
        v.addEventListener('click', () => {
            photoChoisie = photoChoisie === v.dataset.photo ? null : v.dataset.photo;
            vignettes.forEach((autre) => autre.classList.toggle('choisie', autre.dataset.photo === photoChoisie));
            racine.classList.toggle('photo-en-main', photoChoisie !== null);
        });
        v.addEventListener('dragstart', (e) => {
            e.dataTransfer.setData('text/plain', v.dataset.photo);
            e.dataTransfer.effectAllowed = 'copy';
        });
    });

    // ----- Pages -----
    racine.querySelectorAll('[data-canevas-page]').forEach((section) => {
        const page = {
            section,
            feuille: section.querySelector('[data-feuille]'),
            blocs: [],
            textes: [],
            fond: null,
            choix: -1,
            choixTexte: -1,
            minuteur: null,
        };
        try {
            const lus = JSON.parse(section.dataset.blocs || '[]');
            page.blocs = Array.isArray(lus) ? lus.map((b) => ({ x: +b.x, y: +b.y, w: +b.w, h: +b.h, photo: b.photo ? String(b.photo) : null })) : [];
        } catch (e) {
            page.blocs = [];
        }
        try {
            const lus = JSON.parse(section.dataset.textes || '[]');
            page.textes = Array.isArray(lus) ? lus.map((t) => ({ ...TEXTE_MODELE, ...t, texte: String(t.texte || '') })) : [];
        } catch (e) {
            page.textes = [];
        }
        try {
            page.fond = JSON.parse(section.dataset.fond || 'null');
        } catch (e) {
            page.fond = null;
        }
        pages.push(page);
        lierPage(page);
        dessiner(page);
    });
    majUsage();
    // Les polices embarquées arrivent après le premier dessin : les textes courbés sont mesurés à nouveau.
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(() => pages.forEach((p) => { if (enEcriture === null && p.textes.some((t) => Number(t.courbe) !== 0)) { dessiner(p); } }));
    }

    function enregistrer(page) {
        window.clearTimeout(page.minuteur);
        etat('Enregistrement…', false);
        page.minuteur = window.setTimeout(async () => {
            try {
                await envoyer(page.section.dataset.url, {
                    blocs: page.blocs.map((b) => ({ x: b.x, y: b.y, w: b.w, h: b.h, photo: b.photo ? Number(b.photo) : null })),
                    textes: page.textes.filter((t) => t.texte.trim() !== ''),
                    fond: page.fond,
                });
                etat('Enregistré.', false);
            } catch (e) {
                etat("L'enregistrement a échoué.", true);
            }
        }, 350);
    }

    function modifie(page) {
        dessiner(page);
        page.textes.forEach((t, i) => mesurer(page, i));
        majUsage();
        enregistrer(page);
    }

    function fondDePage(page) {
        return page.fond || fondAlbum;
    }

    function dessiner(page, ecriture = false) {
        // L'état « en écriture » ne survit qu'à un champ réellement en saisie : sinon le texte courbé resterait à plat.
        if (!ecriture && enEcriture && !(document.activeElement && document.activeElement.isContentEditable)) {
            enEcriture = null;
        }
        appliquerFond(page.feuille, fondDePage(page), config, photos);
        page.feuille.replaceChildren();
        page.blocs.forEach((bloc, index) => {
            const rect = document.createElement('div');
            rect.className = 'rect' + (index === page.choix ? ' selection' : '') + (bloc.photo ? ' avec-photo' : '');
            rect.dataset.index = String(index);
            rect.style.left = bloc.x + '%';
            rect.style.top = bloc.y + '%';
            rect.style.width = bloc.w + '%';
            rect.style.height = bloc.h + '%';

            if (bloc.photo && photos[bloc.photo]) {
                const image = document.createElement('img');
                image.src = photos[bloc.photo].m;
                image.alt = '';
                image.draggable = false;
                rect.appendChild(image);
            } else {
                const vide = document.createElement('span');
                vide.className = 'rect-vide';
                vide.textContent = 'Touche une photo, puis le cadre ici';
                rect.appendChild(vide);
            }

            if (index === page.choix) {
                ['nw', 'ne', 'sw', 'se'].forEach((coin) => {
                    const poignee = document.createElement('i');
                    poignee.className = 'poignee poignee-' + coin;
                    poignee.dataset.coin = coin;
                    rect.appendChild(poignee);
                });
                const outils = document.createElement('div');
                outils.className = 'rect-outils';
                if (bloc.photo) {
                    const retirer = document.createElement('button');
                    retirer.type = 'button';
                    retirer.dataset.rect = 'retirer-photo';
                    retirer.title = 'Retirer la photo';
                    retirer.textContent = '↺';
                    outils.appendChild(retirer);
                }
                const supprimer = document.createElement('button');
                supprimer.type = 'button';
                supprimer.dataset.rect = 'supprimer';
                supprimer.title = 'Supprimer le rectangle';
                supprimer.textContent = '×';
                outils.appendChild(supprimer);
                rect.appendChild(outils);
            }
            page.feuille.appendChild(rect);
        });

        page.textes.forEach((t, index) => {
            const zone = document.createElement('div');
            const courbe = Number(t.courbe) !== 0 && t !== enEcriture;
            zone.className = 'rect-texte' + (index === page.choixTexte ? ' selection' : '') + (courbe ? ' courbe' : '');
            zone.dataset.texte = String(index);
            const contenu = document.createElement('span');
            contenu.className = 'texte-contenu';
            contenu.textContent = t.texte;
            zone.appendChild(contenu);
            styleTexte(zone, t);
            page.feuille.appendChild(zone);
            if (courbe) {
                zone.appendChild(creerArc(page, zone, t));
            }

            if (index === page.choixTexte) {
                const croix = document.createElement('button');
                croix.type = 'button';
                croix.className = 'texte-croix';
                croix.dataset.texteAction = 'supprimer';
                croix.title = 'Supprimer cette zone de texte';
                croix.textContent = '×';
                zone.appendChild(croix);
                ['w', 'e'].forEach((cote) => {
                    const poignee = document.createElement('i');
                    poignee.className = 'poignee-texte poignee-texte-' + cote;
                    poignee.dataset.geste = cote;
                    zone.appendChild(poignee);
                });
                const rotation = document.createElement('i');
                rotation.className = 'poignee-texte poignee-texte-rot';
                rotation.dataset.geste = 'rot';
                rotation.title = 'Faire tourner';
                zone.appendChild(rotation);
                const courbure = document.createElement('i');
                courbure.className = 'poignee-texte poignee-texte-courbe';
                courbure.dataset.geste = 'courbe';
                courbure.title = 'Courber le texte : tire vers le haut ou vers le bas';
                courbure.textContent = '⌒';
                // Mis en forme ici pour que la poignée s'affiche correctement quelle que soit la version de la feuille de style.
                Object.assign(courbure.style, {
                    position: 'absolute', top: 'calc(100% + 6px)', left: 'calc(50% - 15px)', width: '30px', height: '30px',
                    boxSizing: 'border-box', border: '2px solid #fff', borderRadius: '50%', background: '#0e7c86', color: '#fff',
                    font: '22px/26px sans-serif', textAlign: 'center', cursor: 'ns-resize', zIndex: '2', fontStyle: 'normal',
                });
                zone.appendChild(courbure);
            }
        });
        majBarre(page);
    }

    /** Position, taille et mise en forme d'une zone de texte (la taille de police suit la largeur de la page). */
    function styleTexte(zone, t) {
        zone.style.left = t.x + '%';
        zone.style.top = t.y + '%';
        zone.style.width = t.w + '%';
        zone.style.transform = t.rot ? 'rotate(' + t.rot + 'deg)' : 'none';
        zone.style.fontSize = t.taille + 'cqw';
        zone.style.fontFamily = (polices[t.police] || polices.sans || {}).css || 'sans-serif';
        zone.style.fontWeight = t.gras ? '700' : '400';
        zone.style.fontStyle = t.italique ? 'italic' : 'normal';
        zone.style.color = t.couleur;
        zone.style.textAlign = t.align;
        zone.style.textShadow = t.ombre ? '0.06em 0.06em 0 rgba(0, 0, 0, 0.45)' : 'none';
    }

    /**
     * Texte en arc de cercle : une ligne, lettre par lettre le long d'un cercle dont l'arc, de la largeur de la zone,
     * couvre |courbe|/100 de demi-tour. Mêmes calculs que TextesCanevas::dessinerArc (PDF).
     * courbe > 0 : en cloche (les bords descendent) ; courbe < 0 : en creux (les bords montent).
     */
    function creerArc(page, zone, t) {
        const ns = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('class', 'texte-arc');
        const largeur = zone.offsetWidth || 1;
        const corps = (t.taille / 100) * page.feuille.clientWidth;
        const police = polices[t.police] || polices.sans || { asc: 0.9, desc: 0.2, css: 'sans-serif' };
        const hauteurLigne = 1.25 * corps;
        svg.setAttribute('width', String(largeur));
        svg.setAttribute('height', String(hauteurLigne));
        const base = (hauteurLigne - (police.asc + police.desc) * corps) / 2 + police.asc * corps;

        const texte = String(t.texte).replace(/\s+/g, ' ').slice(0, 300);
        const ctx = document.createElement('canvas').getContext('2d');
        ctx.font = (t.italique ? 'italic ' : '') + (t.gras ? '700 ' : '400 ') + corps + 'px ' + police.css;
        const caracteres = Array.from(texte);
        const prefixes = [0];
        let cumul = '';
        caracteres.forEach((c) => {
            cumul += c;
            prefixes.push(ctx.measureText(cumul).width);
        });
        const longueur = prefixes[prefixes.length - 1];

        const courbe = Number(t.courbe);
        const phi = (Math.abs(courbe) / 100) * Math.PI;
        const rayon = largeur / phi;
        const debut = t.align === 'center' ? -longueur / 2 : t.align === 'right' ? largeur / 2 - longueur : -largeur / 2;
        const decalage = Math.max(1, Math.round(0.06 * corps));

        const ajouter = (c, x, y, angle, classe) => {
            const el = document.createElementNS(ns, 'text');
            el.setAttribute('transform', 'translate(' + x.toFixed(2) + ',' + y.toFixed(2) + ') rotate(' + angle.toFixed(3) + ')');
            el.setAttribute('text-anchor', 'middle');
            if (classe) {
                el.setAttribute('class', classe);
            }
            el.textContent = c;
            svg.appendChild(el);
        };
        const glyphes = [];
        caracteres.forEach((c, i) => {
            if (c === ' ') {
                return;
            }
            const s = debut + (prefixes[i] + prefixes[i + 1]) / 2;
            const alpha = s / rayon;
            const x = largeur / 2 + rayon * Math.sin(alpha);
            const y = courbe > 0 ? base + rayon - rayon * Math.cos(alpha) : base - rayon + rayon * Math.cos(alpha);
            glyphes.push([c, x, y, ((courbe > 0 ? alpha : -alpha) * 180) / Math.PI]);
        });
        if (t.ombre) {
            glyphes.forEach(([c, x, y, angle]) => ajouter(c, x + decalage, y + decalage, angle, 'ombre'));
        }
        glyphes.forEach(([c, x, y, angle]) => ajouter(c, x, y, angle, ''));

        return svg;
    }

    /** Hauteur réelle de la zone (en % de la page), utile pour centrer la rotation comme dans le PDF. */
    function mesurer(page, index) {
        const zone = page.feuille.querySelector('.rect-texte[data-texte="' + index + '"]');
        if (zone && page.textes[index] && page.feuille.clientHeight > 0) {
            page.textes[index].h = Math.max(1, Math.round((zone.offsetHeight / page.feuille.clientHeight) * 10000) / 100);
        }
    }

    function selectionnerTexte(page, index) {
        page.choixTexte = index;
        page.choix = -1;
    }

    function placer(page, index, idPhoto) {
        if (!page.blocs[index]) {
            return;
        }
        page.blocs[index].photo = String(idPhoto);
        page.choix = index;
        modifie(page);
    }

    // ----- Zones de texte -----
    function normaliser(angle) {
        let a = angle;
        while (a > 180) {
            a -= 360;
        }
        while (a < -180) {
            a += 360;
        }

        return a;
    }

    function deplacerTexte(page, geste, px, py, dx, dy) {
        const t = page.textes[geste.index];
        const o = geste.origine;
        if (geste.type === 'texte-deplace') {
            // Comme pour les rectangles photo : la zone reste dans la page, en tenant compte de son inclinaison.
            const rad = (o.rot * Math.PI) / 180;
            const demiL = Math.min(50, (Math.abs(Math.cos(rad)) * o.w + Math.abs(Math.sin(rad)) * o.h) / 2);
            const demiH = Math.min(50, (Math.abs(Math.sin(rad)) * o.w + Math.abs(Math.cos(rad)) * o.h) / 2);
            const cx = borner(o.x + o.w / 2 + dx, demiL, 100 - demiL);
            const cy = borner(o.y + o.h / 2 + dy, demiH, 100 - demiH);
            t.x = cx - o.w / 2;
            t.y = cy - o.h / 2;
        } else if (geste.type === 'texte-courbe') {
            // Tirer la poignée vers le haut arrondit le texte en cloche, vers le bas en creux (le long de l'axe de la zone).
            const rad = (o.rot * Math.PI) / 180;
            const local = -dx * Math.sin(rad) + dy * Math.cos(rad);
            const c = borner(Math.round(((o.courbe || 0) - (local / o.w) * 300) / 5) * 5, -100, 100);
            t.courbe = Math.abs(c) < 8 ? 0 : c;
            enEcriture = null;
            dessiner(page);

            return;
        } else if (geste.type === 'texte-rotation') {
            const angle = Math.atan2(py - geste.centre.y, px - geste.centre.x);
            let r = normaliser(o.rot + ((angle - geste.angle0) * 180) / Math.PI);
            [0, 90, -90, 180, -180, 45, -45, 135, -135].forEach((cran) => {
                if (Math.abs(r - cran) < 3) {
                    r = cran;
                }
            });
            t.rot = Math.round(r * 10) / 10;
        } else {
            // Largeur : le bord tiré suit le pointeur le long de l'axe (tourné) de la zone, l'autre bord reste en place.
            const rad = (o.rot * Math.PI) / 180;
            const ux = Math.cos(rad);
            const uy = Math.sin(rad);
            const local = dx * ux + dy * uy;
            const w = borner(geste.cote === 'e' ? o.w + local : o.w - local, TEXTE_LARGEUR_MIN, 100);
            const decale = geste.cote === 'e' ? w - o.w : o.w - w;
            const cx = o.x + o.w / 2 + (decale / 2) * ux;
            const cy = o.y + o.h / 2 + (decale / 2) * uy;
            t.w = w;
            t.x = cx - w / 2;
            t.y = cy - o.h / 2;
        }
        const zone = page.feuille.querySelector('.rect-texte[data-texte="' + geste.index + '"]');
        if (zone) {
            styleTexte(zone, t);
        }
    }

    function editer(page, index) {
        selectionnerTexte(page, index);
        enEcriture = page.textes[index] || null; // un texte courbé s'écrit à plat, puis reprend sa courbe
        dessiner(page, true);
        const zone = page.feuille.querySelector('.rect-texte[data-texte="' + index + '"] .texte-contenu');
        const t = page.textes[index];
        if (!zone || !t) {
            return;
        }
        zone.contentEditable = 'plaintext-only';
        const brut = zone.contentEditable === 'plaintext-only';
        if (!brut) {
            zone.contentEditable = 'true';
        }
        zone.focus();
        const selection = window.getSelection();
        const plage = document.createRange();
        plage.selectNodeContents(zone);
        plage.collapse(false);
        selection.removeAllRanges();
        selection.addRange(plage);

        zone.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                zone.blur(); // on quitte l'écriture : la zone reste sélectionnée, Suppr la supprime
            } else if ((e.key === 'Delete' || e.key === 'Backspace') && zone.innerText.replace(/\n$/, '') === '') {
                e.preventDefault();
                const place = page.textes.indexOf(t);
                if (place >= 0) {
                    page.textes.splice(place, 1);
                }
                page.choixTexte = -1;
                page.dernierTexte = -1;
                modifie(page);
            }
        });
        zone.addEventListener('input', () => {
            t.texte = zone.innerText.replace(/\n$/, '');
            mesurer(page, index);
            enregistrer(page);
        });
        if (!brut) {
            zone.addEventListener('paste', (e) => {
                e.preventDefault();
                document.execCommand('insertText', false, (e.clipboardData || window.clipboardData).getData('text/plain'));
            });
        }
        zone.addEventListener('blur', () => {
            enEcriture = null;
            // Une zone encore vide reste sélectionnée (barre d'outils visible) ; elle est retirée quand on clique ailleurs.
            modifie(page);
        }, { once: true });
    }

    function majBarre(page) {
        if (page.barre) {
            page.barre.maj();
        }
    }

    function creerBarre(page) {
        const barre = document.createElement('div');
        barre.className = 'texte-barre';
        barre.hidden = true;

        // Le menu reste affiché tant que la page a des textes : il agit sur le texte sélectionné, sinon sur le dernier utilisé.
        const indexCourant = () => {
            if (page.choixTexte >= 0 && page.choixTexte < page.textes.length) {
                return page.choixTexte;
            }
            if (page.dernierTexte >= 0 && page.dernierTexte < page.textes.length) {
                return page.dernierTexte;
            }

            return page.textes.length > 0 ? page.textes.length - 1 : -1;
        };
        const courant = () => page.textes[indexCourant()] || null;
        const changer = (fn) => {
            const t = courant();
            if (t) {
                fn(t);
                modifie(page);
            }
        };
        const bouton = (libelle, titre, action) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'texte-bouton';
            b.textContent = libelle;
            b.title = titre;
            b.addEventListener('mousedown', (e) => e.preventDefault());
            b.addEventListener('click', action);
            barre.appendChild(b);

            return b;
        };
        const nombre = (titre, min, max, pas, auChangement) => {
            const champ = document.createElement('input');
            champ.type = 'number';
            champ.className = 'texte-nombre';
            champ.min = String(min);
            champ.max = String(max);
            champ.step = String(pas);
            champ.title = titre;
            champ.addEventListener('change', () => {
                const v = parseFloat(champ.value);
                if (!Number.isNaN(v)) {
                    changer((t) => auChangement(t, borner(v, min, max)));
                }
            });
            barre.appendChild(champ);

            return champ;
        };

        const choixPolice = document.createElement('select');
        choixPolice.className = 'texte-police';
        choixPolice.title = 'Police';
        Object.entries(polices).forEach(([cle, p]) => {
            const o = document.createElement('option');
            o.value = cle;
            o.textContent = p.libelle;
            choixPolice.appendChild(o);
        });
        choixPolice.addEventListener('change', () => changer((t) => { t.police = choixPolice.value; }));
        barre.appendChild(choixPolice);

        bouton('−', 'Plus petit', () => changer((t) => { t.taille = borner(Math.round((t.taille - 0.5) * 10) / 10, 1, 30); }));
        const taille = nombre('Taille du texte', 1, 30, 0.5, (t, v) => { t.taille = v; });
        bouton('+', 'Plus grand', () => changer((t) => { t.taille = borner(Math.round((t.taille + 0.5) * 10) / 10, 1, 30); }));

        const gras = bouton('G', 'Gras', () => changer((t) => { t.gras = !t.gras; }));
        gras.classList.add('texte-gras');
        const italique = bouton('I', 'Italique', () => changer((t) => { t.italique = !t.italique; }));
        italique.classList.add('texte-italique');
        const ombre = bouton('Ombre', 'Ombre portée', () => changer((t) => { t.ombre = !t.ombre; }));

        const couleur = document.createElement('input');
        couleur.type = 'color';
        couleur.className = 'texte-couleur';
        couleur.title = 'Couleur du texte';
        couleur.addEventListener('input', () => changer((t) => { t.couleur = couleur.value; }));
        barre.appendChild(couleur);

        const alignements = { left: bouton('Gauche', 'Aligné à gauche', () => changer((t) => { t.align = 'left'; })) };
        alignements.center = bouton('Centré', 'Centré', () => changer((t) => { t.align = 'center'; }));
        alignements.right = bouton('Droite', 'Aligné à droite', () => changer((t) => { t.align = 'right'; }));

        const etiquetteCourbe = document.createElement('label');
        etiquetteCourbe.className = 'texte-courbe';
        etiquetteCourbe.title = 'Courbure : à gauche en creux, au milieu droit, à droite en arc';
        etiquetteCourbe.append('Courbe ');
        const courbe = document.createElement('input');
        courbe.type = 'range';
        courbe.min = '-100';
        courbe.max = '100';
        courbe.step = '5';
        courbe.addEventListener('input', () => changer((t) => { enEcriture = null; t.courbe = Number(courbe.value); }));
        etiquetteCourbe.appendChild(courbe);
        barre.appendChild(etiquetteCourbe);
        bouton('Droit', 'Remettre le texte droit', () => changer((t) => { enEcriture = null; t.courbe = 0; }));

        bouton('↺ Incliner', 'Incliner vers la gauche (−5°)', () => changer((t) => { t.rot = normaliser(Math.round(t.rot) - 5); }));
        bouton('Incliner ↻', 'Incliner vers la droite (+5°)', () => changer((t) => { t.rot = normaliser(Math.round(t.rot) + 5); }));
        const rotation = nombre('Angle en degrés', -180, 180, 1, (t, v) => { t.rot = v; });
        bouton('Modifier le texte', 'Modifier le texte', () => {
            const i = indexCourant();
            if (i >= 0) {
                editer(page, i);
            }
        });
        bouton('Supprimer le texte', 'Supprimer cette zone de texte', () => {
            const i = indexCourant();
            if (i >= 0) {
                page.textes.splice(i, 1);
                page.choixTexte = -1;
                page.dernierTexte = -1;
                modifie(page);
            }
        });

        page.section.insertBefore(barre, page.feuille);
        page.barre = {
            element: barre,
            maj() {
                if (page.choixTexte >= 0) {
                    page.dernierTexte = page.choixTexte;
                }
                const t = courant();
                barre.hidden = !t;
                if (!t) {
                    return;
                }
                choixPolice.value = t.police;
                taille.value = String(t.taille);
                rotation.value = String(Math.round(t.rot));
                courbe.value = String(Number(t.courbe) || 0);
                couleur.value = t.couleur;
                gras.classList.toggle('actif', t.gras);
                italique.classList.toggle('actif', t.italique);
                ombre.classList.toggle('actif', t.ombre);
                Object.entries(alignements).forEach(([cle, b]) => b.classList.toggle('actif', t.align === cle));
            },
        };
    }

    /** « + Texte » : arme (ou désarme) le tracé d'une zone de texte sur la page. */
    function armerTexte(page, actif) {
        modeTexte = actif ? page : null;
        pages.forEach((p) => {
            const b = p.section.querySelector('[data-action="texte"]');
            if (b) {
                b.classList.toggle('actif', modeTexte === p);
                b.textContent = modeTexte === p ? 'Trace la zone sur la page…' : '+ Texte';
            }
        });
    }

    function lierPage(page) {
        const { feuille, section } = page;
        let geste = null;

        const titrePage = section.querySelector('header strong');
        if (titrePage) {
            titrePage.textContent += ' · éditeur ' + VERSION;
        }

        const pourcent = (e) => {
            const zone = feuille.getBoundingClientRect();

            return { px: ((e.clientX - zone.left) / zone.width) * 100, py: ((e.clientY - zone.top) / zone.height) * 100 };
        };

        feuille.addEventListener('pointerdown', (e) => {
            if (e.button !== 0) {
                return;
            }
            const croixTexte = e.target.closest('[data-texte-action="supprimer"]');
            if (croixTexte) {
                // Traité dès l'appui : le clic serait perdu, la zone étant redessinée quand l'écriture se termine.
                const zoneTexte = croixTexte.closest('.rect-texte');
                const index = zoneTexte ? Number(zoneTexte.dataset.texte) : -1;
                if (index >= 0 && page.textes[index]) {
                    page.textes.splice(index, 1);
                    page.choixTexte = -1;
                    page.dernierTexte = -1;
                    modifie(page);
                }
                e.preventDefault();

                return;
            }
            const bouton = e.target.closest('[data-rect]');
            if (bouton) {
                return; // géré au clic
            }
            if (e.target.closest('[contenteditable]')) {
                return; // le texte est en cours de saisie : on laisse le curseur faire son travail
            }
            const { px, py } = pourcent(e);
            const zoneTexte = e.target.closest('.rect-texte');
            const rect = e.target.closest('.rect');
            const poignee = e.target.closest('.poignee');
            if (!zoneTexte && page.textes.some((t) => t.texte.trim() === '')) {
                page.textes = page.textes.filter((t) => t.texte.trim() !== '');
                page.choixTexte = -1;
                dessiner(page);
            }

            feuille.setPointerCapture(e.pointerId);
            departEcran = { x: e.clientX, y: e.clientY };
            if (modeTexte === page && !zoneTexte) {
                // « + Texte » est armé : on trace la zone de texte comme un rectangle.
                geste = { type: 'trace', texte: true, depart: { px, py }, bouge: false, apercu: null };
                e.preventDefault();

                return;
            }
            if (zoneTexte) {
                const index = Number(zoneTexte.dataset.texte);
                const t = page.textes[index];
                const poigneeTexte = e.target.closest('.poignee-texte');
                if (page.choixTexte !== index || page.choix !== -1) {
                    selectionnerTexte(page, index);
                    dessiner(page);
                }
                const centre = { x: t.x + t.w / 2, y: t.y + t.h / 2 };
                geste = {
                    type: poigneeTexte ? ({ rot: 'texte-rotation', courbe: 'texte-courbe' }[poigneeTexte.dataset.geste] || 'texte-largeur') : 'texte-deplace',
                    cote: poigneeTexte ? poigneeTexte.dataset.geste : null,
                    index,
                    depart: { px, py },
                    origine: { ...t },
                    centre,
                    angle0: Math.atan2(py - centre.y, px - centre.x),
                    bouge: false,
                };
            } else if (rect) {
                const index = Number(rect.dataset.index);
                const bloc = page.blocs[index];
                if (page.choix !== index || page.choixTexte !== -1) {
                    page.choix = index;
                    page.choixTexte = -1;
                    dessiner(page);
                }
                geste = {
                    type: poignee ? 'taille' : 'deplace',
                    coin: poignee ? poignee.dataset.coin : null,
                    index,
                    depart: { px, py },
                    origine: { x: bloc.x, y: bloc.y, w: bloc.w, h: bloc.h },
                    bouge: false,
                };
            } else {
                if (page.choix !== -1 || page.choixTexte !== -1) {
                    page.choix = -1;
                    page.choixTexte = -1;
                    dessiner(page);
                }
                geste = { type: 'trace', depart: { px, py }, bouge: false, apercu: null };
            }
            e.preventDefault();
        });

        feuille.addEventListener('pointermove', (e) => {
            if (!geste) {
                return;
            }
            const { px, py } = pourcent(e);
            const dx = px - geste.depart.px;
            const dy = py - geste.depart.py;
            // Un simple toucher ou clic bouge toujours un peu : en dessous de quelques pixels, c'est un appui et non un déplacement.
            if (Math.hypot(e.clientX - departEcran.x, e.clientY - departEcran.y) > SEUIL_DEPLACEMENT_PX) {
                geste.bouge = true;
            }
            if (!geste.bouge) {
                return;
            }

            if (geste.type === 'trace') {
                const x1 = borner(Math.min(geste.depart.px, px), 0, 100);
                const y1 = borner(Math.min(geste.depart.py, py), 0, 100);
                const x2 = borner(Math.max(geste.depart.px, px), 0, 100);
                const y2 = borner(Math.max(geste.depart.py, py), 0, 100);
                if (!geste.apercu) {
                    geste.apercu = document.createElement('div');
                    geste.apercu.className = 'rect trace';
                    feuille.appendChild(geste.apercu);
                }
                geste.apercu.style.left = x1 + '%';
                geste.apercu.style.top = y1 + '%';
                geste.apercu.style.width = x2 - x1 + '%';
                geste.apercu.style.height = y2 - y1 + '%';
                geste.zone = { x: x1, y: y1, w: x2 - x1, h: y2 - y1 };

                return;
            }

            if (geste.type.startsWith('texte-')) {
                deplacerTexte(page, geste, px, py, dx, dy);

                return;
            }

            const bloc = page.blocs[geste.index];
            const o = geste.origine;
            if (geste.type === 'deplace') {
                bloc.x = borner(o.x + dx, 0, 100 - o.w);
                bloc.y = borner(o.y + dy, 0, 100 - o.h);
            } else {
                let x1 = o.x;
                let y1 = o.y;
                let x2 = o.x + o.w;
                let y2 = o.y + o.h;
                if (geste.coin.includes('w')) {
                    x1 = borner(o.x + dx, 0, x2 - MIN);
                } else {
                    x2 = borner(x2 + dx, x1 + MIN, 100);
                }
                if (geste.coin.includes('n')) {
                    y1 = borner(o.y + dy, 0, y2 - MIN);
                } else {
                    y2 = borner(y2 + dy, y1 + MIN, 100);
                }
                bloc.x = x1;
                bloc.y = y1;
                bloc.w = x2 - x1;
                bloc.h = y2 - y1;
            }
            const rect = feuille.querySelector('.rect[data-index="' + geste.index + '"]');
            if (rect) {
                rect.style.left = bloc.x + '%';
                rect.style.top = bloc.y + '%';
                rect.style.width = bloc.w + '%';
                rect.style.height = bloc.h + '%';
            }
        });

        const fin = () => {
            if (!geste) {
                return;
            }
            const courant = geste;
            geste = null;

            if (courant.type === 'trace' && courant.texte) {
                if (courant.apercu) {
                    courant.apercu.remove();
                }
                const z = courant.bouge && courant.zone && courant.zone.w >= TEXTE_LARGEUR_MIN && courant.zone.h >= 2 ? courant.zone : null;
                const nouveau = z
                    ? { ...TEXTE_MODELE, x: z.x, y: z.y, w: z.w, taille: borner(Math.round((z.h / 1.25) * 2) / 2, 2, 30) }
                    : { ...TEXTE_MODELE, x: borner(courant.depart.px - TEXTE_MODELE.w / 2, 0, 100 - TEXTE_MODELE.w), y: borner(courant.depart.py, 0, 95) };
                armerTexte(page, false);
                page.textes.push(nouveau);
                editer(page, page.textes.length - 1);

                return;
            }
            if (courant.type === 'trace') {
                if (courant.apercu) {
                    courant.apercu.remove();
                }
                if (courant.bouge && courant.zone && courant.zone.w >= MIN && courant.zone.h >= MIN) {
                    page.blocs.push({ ...courant.zone, photo: null });
                    page.choix = page.blocs.length - 1;
                    modifie(page);
                }

                return;
            }
            if (courant.type.startsWith('texte-')) {
                if (courant.bouge) {
                    const t = page.textes[courant.index];
                    for (const cle of ['x', 'y', 'w']) {
                        t[cle] = Math.round(t[cle] * 100) / 100;
                    }
                    modifie(page);
                } else if (courant.type === 'texte-deplace') {
                    editer(page, courant.index); // un simple clic sur la zone permet d'écrire
                }

                return;
            }
            if (courant.bouge) {
                for (const cle of ['x', 'y', 'w', 'h']) {
                    page.blocs[courant.index][cle] = Math.round(page.blocs[courant.index][cle] * 100) / 100;
                }
                modifie(page);
            } else if (photoChoisie) {
                // Simple touche sur un rectangle avec une photo « en main » : on la pose.
                placer(page, courant.index, photoChoisie);
                poserLaMain();
            }
        };
        feuille.addEventListener('pointerup', fin);
        feuille.addEventListener('pointercancel', fin);

        feuille.addEventListener('dblclick', (e) => {
            const zoneTexte = e.target.closest('.rect-texte');
            if (zoneTexte) {
                editer(page, Number(zoneTexte.dataset.texte));
            }
        });

        feuille.addEventListener('click', (e) => {
            const bouton = e.target.closest('[data-rect]');
            if (!bouton || page.choix < 0) {
                return;
            }
            if (bouton.dataset.rect === 'supprimer') {
                page.blocs.splice(page.choix, 1);
                page.choix = -1;
            } else {
                page.blocs[page.choix].photo = null;
            }
            modifie(page);
        });

        // Glisser-déposer d'une photo du plateau sur un rectangle.
        feuille.addEventListener('dragover', (e) => {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'copy';
        });
        feuille.addEventListener('drop', (e) => {
            e.preventDefault();
            const rect = e.target.closest('.rect');
            const id = e.dataTransfer.getData('text/plain');
            if (rect && id && photos[id]) {
                placer(page, Number(rect.dataset.index), id);
            }
        });

        // Outils de la page.
        const choixModele = section.querySelector('[data-action="modele"]');
        const entete = document.createElement('option');
        entete.value = '';
        entete.textContent = 'Modèle de page…';
        choixModele.appendChild(entete);
        MODELES.forEach((m, i) => {
            const option = document.createElement('option');
            option.value = String(i);
            option.textContent = m.nom;
            choixModele.appendChild(option);
        });
        choixModele.addEventListener('change', () => {
            const modele = MODELES[Number(choixModele.value)];
            choixModele.value = '';
            if (!modele) {
                return;
            }
            // Les photos déjà posées gardent leur ordre dans les nouveaux rectangles.
            const deja = page.blocs.map((b) => b.photo).filter(Boolean);
            page.blocs = modele.r.map(([x, y, w, h], i) => ({ x, y, w, h, photo: deja[i] || null }));
            page.choix = -1;
            modifie(page);
        });

        creerBarre(page);
        const zoneFond = section.querySelector('[data-fond-page]');
        if (zoneFond) {
            zoneFond.appendChild(creerPanneauFond({
                config,
                photos,
                herite: true,
                fond: page.fond,
                auChangement(valeur) {
                    page.fond = valeur;
                    appliquerFond(page.feuille, fondDePage(page), config, photos);
                    enregistrer(page);
                },
            }).element);
        }
        section.querySelector('[data-action="texte"]').addEventListener('click', () => {
            armerTexte(page, modeTexte !== page);
        });

        section.querySelector('[data-action="rectangle"]').addEventListener('click', () => {
            const decalage = (page.blocs.length % 5) * 4;
            page.blocs.push({ x: 20 + decalage, y: 20 + decalage, w: 40, h: 40, photo: null });
            page.choix = page.blocs.length - 1;
            page.choixTexte = -1;
            modifie(page);
        });

        const action = async (url, donnees, confirmation) => {
            if (confirmation && !window.confirm(confirmation)) {
                return;
            }
            try {
                await envoyer(url, donnees);
                window.location.reload();
            } catch (e) {
                etat("L'action a échoué.", true);
            }
        };
        const monter = section.querySelector('[data-action="monter"]');
        const descendre = section.querySelector('[data-action="descendre"]');
        if (monter) {
            monter.addEventListener('click', () => action(section.dataset.urlDeplacer, { sens: -1 }));
        }
        if (descendre) {
            descendre.addEventListener('click', () => action(section.dataset.urlDeplacer, { sens: 1 }));
        }
        section.querySelector('[data-action="supprimer"]').addEventListener('click', () => {
            action(section.dataset.urlSupprimer, {}, 'Supprimer cette page ?');
        });
    }

    racine.querySelector('[data-ajouter-page]').addEventListener('click', async () => {
        try {
            await envoyer(racine.dataset.urlAjouter, {});
            window.location.reload();
        } catch (e) {
            etat("La page n'a pas pu être ajoutée.", true);
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && modeTexte) {
            armerTexte(modeTexte, false);
        }
    });

    // Touche Suppr : supprime le rectangle sélectionné.
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Delete' && e.key !== 'Backspace') {
            return;
        }
        const cible = e.target;
        if (cible && (cible.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(cible.tagName))) {
            return;
        }
        const page = pages.find((p) => p.choix >= 0 || p.choixTexte >= 0);
        if (page) {
            e.preventDefault();
            if (page.choixTexte >= 0) {
                page.textes.splice(page.choixTexte, 1);
                page.choixTexte = -1;
            } else {
                page.blocs.splice(page.choix, 1);
                page.choix = -1;
            }
            modifie(page);
        }
    });

    // Arrière-plan de l'album modifié : les pages qui n'ont pas le leur le suivent.
    document.addEventListener('fond-album', (e) => {
        fondAlbum = e.detail;
        pages.forEach((p) => {
            if (!p.fond) {
                appliquerFond(p.feuille, fondAlbum, config, photos);
            }
        });
    });
}

// Plusieurs mises en page par voyage : changer, dupliquer, supprimer.
function initMaquettes(zone) {
    if (zone._bound) {
        return;
    }
    zone._bound = true;

    const choix = zone.querySelector('[data-maquette-choix]');
    choix.addEventListener('change', () => {
        window.location.href = zone.dataset.urlBase + '?m=' + encodeURIComponent(choix.value);
    });

    const action = async (url, confirmation) => {
        if (confirmation && !window.confirm(confirmation)) {
            return;
        }
        try {
            const json = await envoyer(url, {});
            window.location.href = json.url;
        } catch (e) {
            etat("L'action a échoué.", true);
        }
    };

    const supprimer = zone.querySelector('[data-maquette-supprimer]');
    if (supprimer) {
        supprimer.addEventListener('click', () => action(zone.dataset.urlSupprimer, 'Supprimer cet album et toutes ses pages ?'));
    }
}

function init() {
    document.querySelectorAll('[data-canevas]').forEach(initCanevas);
    document.querySelectorAll('[data-maquettes]').forEach(initMaquettes);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
