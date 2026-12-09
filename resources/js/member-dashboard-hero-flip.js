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

        function flip(e) {
            if (e.target.closest('[data-dashboard-hero-noflip]')) {
                return;
            }
            const flipped = root.classList.toggle('is-flipped');
            toggle.setAttribute('aria-pressed', flipped ? 'true' : 'false');
        }

        toggle.addEventListener('click', flip);
        toggle.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                flip(e);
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
