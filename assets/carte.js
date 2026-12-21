/*
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

async function lier(element) {
    if (element._bound) {
        return;
    }
    element._bound = true;

    let points = [];
    try {
        points = JSON.parse(element.dataset.points || '[]');
    } catch (e) {
        points = [];
    }
    if (points.length === 0) {
        return;
    }

    // Leaflet n'est chargé que sur les pages qui ont une carte.
    await import('leaflet/dist/leaflet.css');
    const module = await import('leaflet');
    const L = module.default || module;

    const carte = L.map(element, { scrollWheelZoom: false });
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        attribution: '&copy; contributeurs <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    }).addTo(carte);

    const trace = points.map((p) => [p.lat, p.lng]);
    if (trace.length > 1) {
        L.polyline(trace, { color: '#ff7a59', weight: 4, opacity: 0.85 }).addTo(carte);
    }

    points.forEach((p, i) => {
        const icone = L.divIcon({
            className: 'repere',
            html: '<span>' + (i + 1) + '</span>',
            iconSize: [28, 28],
            iconAnchor: [14, 14],
        });
        const texte = document.createElement('div');
        texte.textContent = (p.numero ? 'Jour ' + p.numero + ' · ' : '') + p.libelle
            + ' — ' + p.nb + (p.nb > 1 ? ' photos' : ' photo');
        L.marker([p.lat, p.lng], { icon: icone }).addTo(carte).bindPopup(texte);
    });

    if (trace.length === 1) {
        carte.setView(trace[0], 12);
    } else {
        carte.fitBounds(trace, { padding: [30, 30] });
    }

    // La taille de la carte change à l'impression : on la recalcule sans toucher à la vue choisie.
    window.addEventListener('beforeprint', () => carte.invalidateSize());
    window.addEventListener('afterprint', () => carte.invalidateSize());
}

function init() {
    document.querySelectorAll('[data-carte]').forEach(lier);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
