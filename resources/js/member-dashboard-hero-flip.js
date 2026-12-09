/**
 * Accueil — verso détail bonus au clic sur l’insigne.
 */
function initDashboardHeroFlip() {
    document.querySelectorAll('[data-dashboard-hero-card]').forEach(function (root) {
        if (root.dataset.dashboardHeroFlipInit === '1') {
            return;
        }
        root.dataset.dashboardHeroFlipInit = '1';

        const front = root.querySelector('[data-dashboard-hero-front]');
        const back = root.querySelector('[data-dashboard-hero-back]');
        if (!front || !back) {
            return;
        }

        function showBack() {
            root.classList.add('is-flipped');
            front.hidden = true;
            back.hidden = false;
        }

        function showFront() {
            root.classList.remove('is-flipped');
            back.hidden = true;
            front.hidden = false;
        }

        root.querySelectorAll('[data-dashboard-hero-open]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                showBack();
            });
        });

        root.querySelectorAll('[data-dashboard-hero-close]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                showFront();
            });
        });
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initDashboardHeroFlip);
} else {
    initDashboardHeroFlip();
}

export { initDashboardHeroFlip };
