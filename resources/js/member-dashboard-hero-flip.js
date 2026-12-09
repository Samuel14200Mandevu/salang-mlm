/**
 * Accueil — flip 3D au clic partout sur la carte (comme portefeuille).
 */
function initDashboardHeroFlip() {
    document.querySelectorAll('[data-dashboard-hero-card]').forEach(function (root) {
        if (root.dataset.dashboardHeroFlipInit === '1') {
            return;
        }
        root.dataset.dashboardHeroFlipInit = '1';

        const toggle = root.querySelector('[data-dashboard-hero-toggle]');
        if (!toggle) {
            return;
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
