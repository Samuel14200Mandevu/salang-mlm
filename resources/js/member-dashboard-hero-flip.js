/**
 * Accueil — flip 3D au clic partout sur la carte (comme portefeuille).
 * Recto et verso partagent la même taille de carte.
 */
const SWIPE_MIN_PX = 40;

/**
 * Verso en deux pages : un glissement horizontal (dans un sens ou l’autre)
 * ou un appui sur un onglet bascule entre bonus évolutifs et bonus fixes.
 */
function initBonusPages(root, toggle) {
    const face = root.querySelector('.member-dashboard-hero__face--back');
    const pages = Array.from(root.querySelectorAll('[data-bonus-page]'));
    const tabs = Array.from(root.querySelectorAll('[data-bonus-tab]'));
    if (!face || pages.length < 2) {
        return null;
    }

    let current = 0;
    let start = null;
    let suppressClickUntil = 0;

    function show(index, direction) {
        const previous = pages[current];
        const next = pages[index];
        if (previous !== next) {
            // La nouvelle page entre du côté opposé au mouvement du doigt.
            previous.style.setProperty('--bonus-page-shift', direction * 30 + '%');
            next.style.transition = 'none';
            next.style.setProperty('--bonus-page-shift', -direction * 30 + '%');
            void next.offsetWidth;
            next.style.transition = '';
        }
        current = index;
        pages.forEach(function (page, i) {
            const active = i === index;
            page.classList.toggle('is-active', active);
            page.setAttribute('aria-hidden', active ? 'false' : 'true');
            page.querySelectorAll('a').forEach(function (link) {
                if (active) {
                    link.removeAttribute('tabindex');
                } else {
                    link.setAttribute('tabindex', '-1');
                }
            });
        });
        tabs.forEach(function (tab, i) {
            tab.classList.toggle('is-active', i === index);
            tab.setAttribute('aria-pressed', i === index ? 'true' : 'false');
        });
    }

    function switchPage(direction) {
        show(current === 0 ? 1 : 0, direction || (current === 0 ? -1 : 1));
    }

    tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function (e) {
            e.stopPropagation();
            if (i !== current) {
                switchPage();
            }
        });
    });

    face.addEventListener('pointerdown', function (e) {
        if (!e.isPrimary) {
            return;
        }
        suppressClickUntil = 0;
        start = { x: e.clientX, y: e.clientY };
    });

    face.addEventListener('pointerup', function (e) {
        if (!start) {
            return;
        }
        const dx = e.clientX - start.x;
        const dy = e.clientY - start.y;
        start = null;
        if (Math.abs(dx) < SWIPE_MIN_PX || Math.abs(dx) < Math.abs(dy) * 1.2) {
            return;
        }
        suppressClickUntil = Date.now() + 400;
        switchPage(dx > 0 ? 1 : -1);
    });

    face.addEventListener('pointercancel', function () {
        start = null;
    });

    // Un glissement ne doit ni ouvrir un lien ni retourner la carte.
    toggle.addEventListener('click', function (e) {
        if (Date.now() < suppressClickUntil) {
            suppressClickUntil = 0;
            e.preventDefault();
            e.stopPropagation();
        }
    }, true);

    // Le glissement sur le verso ne doit pas ouvrir le menu latéral.
    face.addEventListener('touchstart', function (e) {
        e.stopPropagation();
    }, { passive: true });

    toggle.addEventListener('keydown', function (e) {
        if (!root.classList.contains('is-flipped')) {
            return;
        }
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
            e.preventDefault();
            switchPage(e.key === 'ArrowRight' ? -1 : 1);
            if (e.target !== toggle) {
                if (tabs[current]) {
                    tabs[current].focus();
                }
            }
        }
    });

    return {
        reset: function () {
            show(0, 1);
        },
    };
}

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

        const bonusPages = initBonusPages(root, toggle);

        function flip() {
            // Le verso s’ouvre toujours sur la première page.
            if (bonusPages && !root.classList.contains('is-flipped')) {
                bonusPages.reset();
            }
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
