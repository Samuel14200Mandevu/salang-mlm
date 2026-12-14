/**
 * Accueil — flip 3D au clic partout sur la carte (comme portefeuille).
 * Recto et verso partagent la même taille de carte.
 */
function initDashboardHeroFlip() {
    document.querySelectorAll('[data-dashboard-hero-card]').forEach(function (root) {
        if (root.dataset.dashboardHeroFlipInit === '1') {
            return;
        }
        root.dataset.dashboardHeroFlipInit = '1';

        const toggle = root.querySelector('[data-dashboard-hero-toggle]');
        const inner = root.querySelector('[data-dashboard-hero-inner]');
        if (!toggle) {
            return;
        }

        // Au cas où une hauteur JS restante d’un précédent deploy.
        if (inner) {
            inner.style.minHeight = '';
            inner.style.height = '';
        }

        function flip() {
            const flipped = root.classList.toggle('is-flipped');
            toggle.setAttribute('aria-pressed', flipped ? 'true' : 'false');
        }

        toggle.addEventListener('click', function (e) {
            // Liens / œil / mois : pas de flip
            if (
                e.target.closest(
                    'a[href], [data-bonus-privacy-toggle], [data-bonus-month-trigger], [data-bonus-month-picker]'
                )
            ) {
                return;
            }
            flip();
        });

        toggle.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' && e.key !== ' ') {
                return;
            }
            if (e.target !== toggle) {
                return;
            }
            e.preventDefault();
            flip();
        });
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initDashboardHeroFlip);
} else {
    initDashboardHeroFlip();
}

export { initDashboardHeroFlip };
