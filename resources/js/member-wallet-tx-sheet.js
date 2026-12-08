function initWalletTxSheet() {
    const sheet = document.querySelector('[data-wallet-tx-sheet]');
    if (!sheet || sheet.dataset.walletTxInit === '1') {
        return;
    }
    sheet.dataset.walletTxInit = '1';

    const card = sheet.querySelector('[data-wallet-tx-card]');
    const titleEl = sheet.querySelector('[data-wallet-tx-title]');
    const subtitleEl = sheet.querySelector('[data-wallet-tx-subtitle]');
    const amountEl = sheet.querySelector('[data-wallet-tx-amount]');
    const typeEl = sheet.querySelector('[data-wallet-tx-type]');
    const dateEl = sheet.querySelector('[data-wallet-tx-date]');
    const referenceEl = sheet.querySelector('[data-wallet-tx-reference]');
    const statusEl = sheet.querySelector('[data-wallet-tx-status]');
    const iconRoot = sheet.querySelector('[data-wallet-tx-icon]');

    const variants = ['success', 'failed', 'cancelled', 'pending', 'approved', 'processing'];

    function setIcon(name) {
        if (!iconRoot) {
            return;
        }
        iconRoot.querySelectorAll('[data-icon]').forEach(function (svg) {
            svg.hidden = svg.getAttribute('data-icon') !== name;
        });
    }

    function open(payload) {
        if (!payload || !card) {
            return;
        }

        const variant = variants.indexOf(payload.variant) !== -1 ? payload.variant : 'pending';
        variants.forEach(function (v) {
            card.classList.remove('member-pay-result--' + v);
        });
        card.classList.add('member-pay-result--' + variant);

        if (titleEl) titleEl.textContent = payload.title || 'Détail';
        if (subtitleEl) subtitleEl.textContent = payload.subtitle || '';
        if (amountEl) amountEl.textContent = payload.amount || '—';
        if (typeEl) typeEl.textContent = payload.type || '—';
        if (dateEl) dateEl.textContent = payload.date || '—';
        if (referenceEl) referenceEl.textContent = payload.reference || '—';
        if (statusEl) statusEl.textContent = payload.status || '—';
        setIcon(payload.icon || 'clock');

        sheet.hidden = false;
        document.body.classList.add('overflow-hidden');
    }

    function close() {
        sheet.hidden = true;
        document.body.classList.remove('overflow-hidden');
    }

    document.querySelectorAll('[data-wallet-tx-open]').forEach(function (el) {
        el.addEventListener('click', function (event) {
            if (el.tagName === 'TR' && event.target.closest('form, button, a, input')) {
                return;
            }

            let payload = null;
            try {
                payload = JSON.parse(el.getAttribute('data-wallet-tx-open') || '{}');
            } catch (e) {
                payload = null;
            }
            open(payload);
        });
    });

    sheet.querySelectorAll('[data-wallet-tx-close]').forEach(function (btn) {
        btn.addEventListener('click', close);
    });

    sheet.addEventListener('click', function (event) {
        if (event.target === sheet) {
            close();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !sheet.hidden) {
            close();
        }
    });
}

document.addEventListener('DOMContentLoaded', initWalletTxSheet);

export { initWalletTxSheet };
