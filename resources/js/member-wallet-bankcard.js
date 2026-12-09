function initWalletBankcards() {
    document.querySelectorAll('[data-wallet-bankcard]').forEach(function (root) {
        if (root.dataset.walletBankcardInit === '1') {
            return;
        }
        root.dataset.walletBankcardInit = '1';

        const toggle = root.querySelector('[data-wallet-bankcard-toggle]');
        if (!toggle) {
            return;
        }

        toggle.addEventListener('click', function () {
            const flipped = root.classList.toggle('is-flipped');
            toggle.setAttribute('aria-pressed', flipped ? 'true' : 'false');
        });
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initWalletBankcards);
} else {
    initWalletBankcards();
}

export { initWalletBankcards };
