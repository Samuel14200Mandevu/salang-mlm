import axios from 'axios';
import './pwa-fast-launch';

window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
if (csrf) {
    window.axios.defaults.headers.common['X-CSRF-TOKEN'] = csrf;
}

// Anciens navigateurs : compatibilité CSS chargée à la demande, espace connecté uniquement.
if (document.body && document.body.matches('.member-app, .admin-app, .cashier-app')) {
    const supports = (a, b) => Boolean(window.CSS && CSS.supports && (b ? CSS.supports(a, b) : CSS.supports(a)));

    if (/Chrome\//.test(navigator.userAgent) && !supports('aspect-ratio', '1 / 1')) {
        const notice = document.createElement('div');
        notice.setAttribute('role', 'alert');
        notice.style.cssText = 'position:fixed;left:0;right:0;bottom:0;z-index:99999;padding:12px 16px;background:#1e5dad;color:#fff;font:14px/1.4 sans-serif;text-align:center';
        notice.textContent = 'Votre navigateur est trop ancien. Mettez à jour Chrome et Android System WebView pour bien afficher l’application. (Toucher pour fermer)';
        notice.onclick = () => notice.parentNode && notice.parentNode.removeChild(notice);
        document.body.appendChild(notice);
    }

    if (window.CSS && CSS.supports && !supports('color', 'color-mix(in srgb, red, blue)')) {
        import('./legacy-css').then((m) => m.start()).catch(() => {});
    }
}

export default {};
