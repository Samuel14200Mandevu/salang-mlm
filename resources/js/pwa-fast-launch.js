/**
 * Prépare le cache de la page de lancement (public/sw.js) sur mobile,
 * pour que le splash s'affiche sans attendre le réseau.
 */
(function pwaFastLaunch() {
    if (!('serviceWorker' in navigator) || !window.matchMedia('(max-width: 767px)').matches) {
        return;
    }

    if (document.body && document.body.matches('.member-app, .admin-app, .cashier-app')) {
        try {
            localStorage.setItem('salang_onboarding_seen', '1');
        } catch (e) {}
    }

    const prime = () => {
        navigator.serviceWorker
            .register('/sw.js')
            .then(() => navigator.serviceWorker.ready)
            .then((registration) => registration.active && registration.active.postMessage('salang:prime-launch'))
            .catch(() => {});
    };

    // Sans attendre « load » : le splash redirige souvent avant.
    prime();
})();
