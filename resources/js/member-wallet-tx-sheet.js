function decodeBase64Utf8(raw) {
    const binary = atob(raw);
    // atob → octets Latin-1 ; reconstruire l’UTF-8 (évite « rÃ©ussi »).
    if (typeof TextDecoder !== 'undefined') {
        const bytes = new Uint8Array(binary.length);
        for (let i = 0; i < binary.length; i += 1) {
            bytes[i] = binary.charCodeAt(i);
        }
        return new TextDecoder('utf-8').decode(bytes);
    }
    return decodeURIComponent(
        Array.prototype.map
            .call(binary, function (c) {
                return '%' + ('00' + c.charCodeAt(0).toString(16)).slice(-2);
            })
            .join('')
    );
}

function decodeWalletTxPayload(raw) {
    if (!raw) {
        return null;
    }

    try {
        // Prefer base64 (évite les soucis d’attributs HTML / apostrophes).
        if (/^[A-Za-z0-9+/=]+$/.test(raw) && raw.length % 4 === 0) {
            return JSON.parse(decodeBase64Utf8(raw));
        }
    } catch (e) {
        // fall through to JSON
    }

    try {
        return JSON.parse(raw);
    } catch (e) {
        return null;
    }
}

function initWalletTxSheet() {
    const sheet = document.querySelector('[data-wallet-tx-sheet]');
    if (!sheet || sheet.dataset.walletTxInit === '1') {
        return;
    }
    sheet.dataset.walletTxInit = '1';

    // Sortir du main (overflow-x: hidden) pour un vrai fixed plein écran.
    if (sheet.parentElement !== document.body) {
        document.body.appendChild(sheet);
    }

    const card = sheet.querySelector('[data-wallet-tx-card]');
    const titleEl = sheet.querySelector('[data-wallet-tx-title]');
    const subtitleEl = sheet.querySelector('[data-wallet-tx-subtitle]');
    const detailsTitleEl = sheet.querySelector('[data-wallet-tx-details-title]');
    const amountLabelEl = sheet.querySelector('[data-wallet-tx-amount-label]');
    const typeLabelEl = sheet.querySelector('[data-wallet-tx-type-label]');
    const statusLabelEl = sheet.querySelector('[data-wallet-tx-status-label]');
    const amountEl = sheet.querySelector('[data-wallet-tx-amount]');
    const typeEl = sheet.querySelector('[data-wallet-tx-type]');
    const dateEl = sheet.querySelector('[data-wallet-tx-date]');
    const referenceEl = sheet.querySelector('[data-wallet-tx-reference]');
    const statusEl = sheet.querySelector('[data-wallet-tx-status]');
    const iconRoot = sheet.querySelector('[data-wallet-tx-icon]');
    const actionEl = sheet.querySelector('[data-wallet-tx-action]');

    const variants = ['success', 'failed', 'cancelled', 'pending', 'approved', 'processing'];

    function setIcon(name) {
        if (!iconRoot) {
            return;
        }
        iconRoot.querySelectorAll('[data-icon]').forEach(function (svg) {
            const show = svg.getAttribute('data-icon') === name;
            svg.hidden = !show;
            if (show) {
                svg.removeAttribute('hidden');
            } else {
                svg.setAttribute('hidden', 'hidden');
            }
        });
    }

    function open(payload) {
        if (!payload || !card) {
            return false;
        }

        const variant = variants.indexOf(payload.variant) !== -1 ? payload.variant : 'pending';
        variants.forEach(function (v) {
            card.classList.remove('member-pay-result--' + v);
        });
        card.classList.add('member-pay-result--' + variant);

        if (titleEl) titleEl.textContent = payload.title || 'Détail';
        if (subtitleEl) subtitleEl.textContent = payload.subtitle || '';
        if (detailsTitleEl) {
            detailsTitleEl.textContent = payload.detailsTitle || 'Détails de la transaction';
        }
        if (amountLabelEl) amountLabelEl.textContent = payload.amountLabel || 'Montant';
        if (typeLabelEl) typeLabelEl.textContent = payload.typeLabel || 'Type';
        if (statusLabelEl) statusLabelEl.textContent = payload.statusLabel || 'Statut';
        if (amountEl) amountEl.textContent = payload.amount || '—';
        if (typeEl) typeEl.textContent = payload.type || '—';
        if (dateEl) dateEl.textContent = payload.date || '—';
        if (referenceEl) referenceEl.textContent = payload.reference || '—';
        if (statusEl) statusEl.textContent = payload.status || '—';
        setIcon(payload.icon || 'clock');

        if (actionEl) {
            const actionHref = payload.actionHref || payload.action_href || '';
            const actionLabel = payload.actionLabel || payload.action_label || 'Ouvrir';
            if (actionHref) {
                actionEl.href = actionHref;
                actionEl.textContent = actionLabel;
                actionEl.hidden = false;
                actionEl.removeAttribute('hidden');
            } else {
                actionEl.hidden = true;
                actionEl.setAttribute('hidden', 'hidden');
                actionEl.removeAttribute('href');
            }
        }

        sheet.hidden = false;
        sheet.classList.add('is-open');
        document.body.classList.add('overflow-hidden', 'member-wallet-tx-sheet-open');
        return true;
    }

    function close() {
        sheet.hidden = true;
        sheet.classList.remove('is-open');
        document.body.classList.remove('overflow-hidden', 'member-wallet-tx-sheet-open');
    }

    document.addEventListener('click', function (event) {
        const el = event.target.closest('[data-wallet-tx-open]');
        if (!el || !document.contains(el)) {
            return;
        }

        if (el.tagName === 'TR' && event.target.closest('form, button, a, input')) {
            return;
        }

        const payload = decodeWalletTxPayload(
            el.getAttribute('data-wallet-tx-open') || ''
        );

        if (payload && open(payload)) {
            event.preventDefault();
        }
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

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initWalletTxSheet);
} else {
    initWalletTxSheet();
}

export { initWalletTxSheet };
