/**
 * Flip carte accueil — même mécanique 3D que la carte portefeuille.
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

        function flipFromEvent(e) {
            // Ne pas retourner si clic sur lien / bouton (œil, mois, outils, stats)
            if (e.target.closest('a, button, [data-dashboard-hero-noflip]')) {
                return;
            }
            const flipped = root.classList.toggle('is-flipped');
            toggle.setAttribute('aria-pressed', flipped ? 'true' : 'false');
        }

        toggle.addEventListener('click', flipFromEvent);
        toggle.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                flipFromEvent(e);
            }
        });
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initDashboardHeroFlip);
} else {
    initDashboardHeroFlip();
}

export { initDashboardHeroFlip };
