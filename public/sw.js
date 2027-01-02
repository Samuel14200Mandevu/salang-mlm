"use strict";

/* Bump à chaque fix chrome iOS pour invalider les vieux CSS en cache. */
const CACHE_NAME = "offline-cache-v4-fast-launch";
const LAUNCH_CACHE = "salang-launch-v1";
const OFFLINE_URL = "/offline.html";
const LAUNCH_URL = "/";
const SPLASH_LOGO = "/images/salang_logo_splash.webp";
const FONT_CSS = "https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap";
const MAX_ASSETS = 30;

const filesToCache = [OFFLINE_URL];

function isMobileDevice() {
    return /Android|iPhone|iPod|Mobile/i.test(self.navigator.userAgent || "");
}

/* Lancement depuis l'icône : "/" sans paramètre ni page d'origine. */
function isLaunchRequest(req, url) {
    return req.method === "GET"
        && url.origin === self.location.origin
        && url.pathname === LAUNCH_URL
        && url.search === ""
        && (!req.referrer || req.referrer === "about:client")
        && isMobileDevice();
}

function buildAssets(html) {
    const found = html.match(/(?:https?:\/\/[^"'\s]+)?\/build\/assets\/[^"'\s?]+\.(?:css|js)/g) || [];
    return Array.from(new Set(found.map((a) => new URL(a, self.location.origin).href)));
}

async function cacheOnce(cache, url, init) {
    if (await cache.match(url, { ignoreVary: true })) {
        return;
    }
    const res = await fetch(url, init);
    if (!res.ok) {
        throw new Error("Asset indisponible : " + url);
    }
    await cache.put(url, res);
}

async function trimAssets(cache, keep) {
    const keys = (await cache.keys()).filter((k) => k.url.includes("/build/assets/"));
    const extra = keys.length - MAX_ASSETS;
    if (extra > 0) {
        await Promise.all(keys.filter((k) => !keep.includes(k.url)).slice(0, extra).map((k) => cache.delete(k)));
    }
}

/* Version visiteur uniquement : aucune donnée de membre n'est stockée. */
async function refreshLaunchPage() {
    const res = await fetch(LAUNCH_URL, { credentials: "omit", cache: "no-store" });
    if (!res.ok || res.redirected) {
        return;
    }
    const html = await res.text();
    const assets = buildAssets(html);
    if (!html.includes('id="publicMobileSplash"') || assets.length === 0) {
        return;
    }
    const cache = await caches.open(LAUNCH_CACHE);
    // La page n'est remplacée qu'une fois ses CSS/JS en cache.
    await Promise.all(assets.map((a) => cacheOnce(cache, a)));
    await Promise.all([
        cacheOnce(cache, SPLASH_LOGO).catch(() => {}),
        cacheOnce(cache, FONT_CSS, { mode: "cors", credentials: "omit" }).catch(() => {}),
    ]);
    await cache.put(LAUNCH_URL, new Response(html, { headers: { "Content-Type": "text/html; charset=utf-8" } }));
    await trimAssets(cache, assets);
}

function networkOrOffline(req) {
    return fetch(req).catch(() => caches.match(OFFLINE_URL));
}

async function cacheFirst(req) {
    const cache = await caches.open(LAUNCH_CACHE);
    const hit = await cache.match(req, { ignoreVary: true });
    if (hit) {
        return hit;
    }
    const res = await fetch(req);
    if (res.status === 200) {
        cache.put(req, res.clone()).catch(() => {});
    }
    return res;
}

self.addEventListener("install", (event) => {
    self.skipWaiting();
    event.waitUntil(caches.open(CACHE_NAME).then((cache) => cache.addAll(filesToCache)));
});

self.addEventListener("activate", (event) => {
    event.waitUntil(
        caches.keys().then((cacheNames) =>
            Promise.all(
                cacheNames.map((cacheName) => {
                    if (cacheName !== CACHE_NAME && cacheName !== LAUNCH_CACHE) {
                        return caches.delete(cacheName);
                    }
                })
            )
        ).then(() => self.clients.claim())
    );
});

self.addEventListener("message", (event) => {
    if (event.data === "salang:prime-launch" && isMobileDevice()) {
        event.waitUntil(
            caches.open(LAUNCH_CACHE)
                .then((cache) => cache.match(LAUNCH_URL))
                .then((hit) => (hit ? null : refreshLaunchPage()))
                .catch(() => {})
        );
    }
});

self.addEventListener("fetch", (event) => {
    const req = event.request;
    const url = new URL(req.url);

    if (req.mode === "navigate") {
        if (isLaunchRequest(req, url)) {
            const lookup = caches.open(LAUNCH_CACHE)
                .then((cache) => cache.match(LAUNCH_URL))
                .catch(() => null);
            event.respondWith(lookup.then((hit) => hit || networkOrOffline(req)));
            // Mise à jour en arrière-plan pour le prochain lancement.
            event.waitUntil(lookup.then((hit) => (hit ? refreshLaunchPage() : null)).catch(() => {}));
            return;
        }
        event.respondWith(networkOrOffline(req));
        return;
    }

    if (req.method === "GET") {
        const sameOrigin = url.origin === self.location.origin;
        // Fichiers Vite versionnés par empreinte : immuables.
        if (sameOrigin && (url.pathname.startsWith("/build/assets/") || url.pathname === SPLASH_LOGO)) {
            event.respondWith(cacheFirst(req));
            return;
        }
        if (url.hostname === "fonts.googleapis.com" || url.hostname === "fonts.gstatic.com") {
            event.respondWith(cacheFirst(req));
            return;
        }
    }

    // CSS / JS / fonts : toujours réseau d’abord (évite vieux splash/auth après deploy).
    const dest = req.destination;
    if (dest === "style" || dest === "script" || dest === "worker" || dest === "font") {
        event.respondWith(
            fetch(req)
                .then((res) => {
                    const copy = res.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(req, copy)).catch(() => {});
                    return res;
                })
                .catch(() => caches.match(req))
        );
        return;
    }

    event.respondWith(
        fetch(req)
            .then((res) => res)
            .catch(() => caches.match(req))
    );
});
