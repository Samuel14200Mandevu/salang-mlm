/**
 * Accueil — flip 3D au clic partout sur la carte (comme portefeuille).
 * Au verso, la hauteur suit la grille pour éviter la bande vide / le débordement.
 */
function initDashboardHeroFlip() {
    document.querySelectorAll('[data-dashboard-hero-card]').forEach(function (root) {
        if (root.dataset.dashboardHeroFlipInit === '1') {
            return;
        }
        root.dataset.dashboardHeroFlipInit = '1';

        const toggle = root.querySelector('[data-dashboard-hero-toggle]');
        const inner = root.querySelector('[data-dashboard-hero-inner]');
        const back = root.querySelector('.member-dashboard-hero__face--back');
        const grid = root.querySelector('.member-dashboard-hero__back-grid');
        if (!toggle || !inner) {
            return;
        }

        function syncBackHeight() {
            if (!back || !grid) {
                return;
            }

            if (!root.classList.contains('is-flipped')) {
                inner.style.minHeight = '';
                inner.style.height = '';
                return;
            }

            const styles = window.getComputedStyle(back);
            const padY =
                (parseFloat(styles.paddingTop) || 0) + (parseFloat(styles.paddingBottom) || 0);
            const gridH = grid.getBoundingClientRect().height;
            const h = Math.max(1, Math.ceil(gridH + padY));
            inner.style.minHeight = h + 'px';
            inner.style.height = h + 'px';
        }

        function flip() {
            const flipped = root.classList.toggle('is-flipped');
            toggle.setAttribute('aria-pressed', flipped ? 'true' : 'false');
            // Après le toggle : mesurer le verso une fois visible pour le layout.
            requestAnimationFrame(function () {
                syncBackHeight();
                requestAnimationFrame(syncBackHeight);
            });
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

        window.addEventListener('resize', function () {
            if (root.classList.contains('is-flipped')) {
                syncBackHeight();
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
