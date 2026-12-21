/*
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */
const VERSION = 'mesvacances-v1';

self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const noms = await caches.keys();
        await Promise.all(noms.filter((nom) => nom !== VERSION).map((nom) => caches.delete(nom)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const requete = event.request;
    if (requete.method !== 'GET') {
        return;
    }

    const url = new URL(requete.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    // Les photos et le QR code ne passent jamais par le cache du service worker.
    if (url.pathname.includes('/photo/') || url.pathname.endsWith('/qr.svg')) {
        return;
    }

    // Pages : toujours le réseau, avec un message simple si la connexion est coupée.
    if (requete.mode === 'navigate') {
        event.respondWith(
            fetch(requete).catch(() => new Response(
                '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>MesVacances</title></head>'
                + '<body style="font-family:system-ui,sans-serif;padding:2rem;text-align:center"><h1>Pas de connexion</h1><p>MesVacances a besoin d\'internet. Reviens quand tu es connecté.</p></body></html>',
                { headers: { 'Content-Type': 'text/html; charset=utf-8' } }
            ))
        );
        return;
    }

    // Fichiers de l'appli (CSS, JS) : cache d'abord, puis réseau.
    if (url.pathname.includes('/assets/')) {
        event.respondWith((async () => {
            const cache = await caches.open(VERSION);
            const enCache = await cache.match(requete);
            if (enCache) {
                return enCache;
            }
            const reponse = await fetch(requete);
            if (reponse.ok) {
                cache.put(requete, reponse.clone());
            }
            return reponse;
        })());
    }
});
