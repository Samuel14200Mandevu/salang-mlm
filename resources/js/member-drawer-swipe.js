/**
 * Drawer membre mobile — ouvrir (swipe droite / hamburger), fermer (swipe gauche).
 */
(function () {
    const MQ = window.matchMedia('(max-width: 767px)');
    const EDGE_PX = 28;
    const OPEN_DX = 72;
    const CLOSE_DX = -72;
    const MAX_DY = 48;

    function isMemberShell() {
        return Boolean(document.body?.classList.contains('member-app'));
    }

    function isDrawerOpen(sidebar) {
        return sidebar.classList.contains('translate-x-0');
    }

    function openDrawer() {
        window.dispatchEvent(new CustomEvent('shell-open-drawer'));
    }

    function closeDrawer() {
        window.dispatchEvent(new CustomEvent('shell-close-drawer'));
    }

    function initMemberDrawerSwipe() {
        if (!isMemberShell()) {
            return;
        }

        const sidebar = document.getElementById('sidebar');
        if (!sidebar || sidebar.dataset.memberDrawerSwipe === '1') {
            return;
        }
        sidebar.dataset.memberDrawerSwipe = '1';

        let startX = 0;
        let startY = 0;
        let mode = null; // 'open' | 'close'
        let tracking = false;

        document.addEventListener(
            'touchstart',
            (e) => {
                if (!MQ.matches || !e.touches?.[0]) {
                    return;
                }
                const x = e.touches[0].clientX;
                const y = e.touches[0].clientY;
                const open = isDrawerOpen(sidebar);

                if (open) {
                    if (!sidebar.contains(e.target)) {
                        return;
                    }
                    mode = 'close';
                } else if (x <= EDGE_PX && !e.target.closest?.('.network-genealogy-scroll')) {
                    mode = 'open';
                } else {
                    mode = null;
                    return;
                }

                startX = x;
                startY = y;
                tracking = true;
            },
            { passive: true }
        );

        document.addEventListener(
            'touchmove',
            (e) => {
                if (!tracking || !MQ.matches || !e.touches?.[0]) {
                    return;
                }
                const dx = e.touches[0].clientX - startX;
                const dy = Math.abs(e.touches[0].clientY - startY);
                if (mode === 'close' && dx < -12 && dy < MAX_DY) {
                    sidebar.classList.add('member-sidebar-drawer-dragging');
                }
            },
            { passive: true }
        );

        document.addEventListener(
            'touchend',
            (e) => {
                if (!tracking || !MQ.matches || !e.changedTouches?.[0]) {
                    return;
                }
                tracking = false;
                sidebar.classList.remove('member-sidebar-drawer-dragging');

                const dx = e.changedTouches[0].clientX - startX;
                const dy = Math.abs(e.changedTouches[0].clientY - startY);
                if (dy >= MAX_DY) {
                    mode = null;
                    return;
                }

                if (mode === 'open' && dx >= OPEN_DX && !isDrawerOpen(sidebar)) {
                    openDrawer();
                } else if (mode === 'close' && dx <= CLOSE_DX && isDrawerOpen(sidebar)) {
                    closeDrawer();
                }
                mode = null;
            },
            { passive: true }
        );
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initMemberDrawerSwipe);
    } else {
        initMemberDrawerSwipe();
    }
})();
