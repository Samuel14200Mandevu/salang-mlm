function decodeBase64Utf8(raw) {
    const binary = atob(raw);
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

function decodeAccountNotifPayload(raw) {
    if (!raw) {
        return null;
    }

    try {
        if (/^[A-Za-z0-9+/=]+$/.test(raw) && raw.length % 4 === 0) {
            return JSON.parse(decodeBase64Utf8(raw));
        }
    } catch (e) {
        // fall through
    }

    try {
        return JSON.parse(raw);
    } catch (e) {
        return null;
    }
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = String(str ?? '');
    return div.innerHTML;
}

function initAccountNotifSheet() {
    const sheet = document.querySelector('[data-account-notif-sheet]');
    if (!sheet || sheet.dataset.accountNotifInit === '1') {
        return;
    }
    sheet.dataset.accountNotifInit = '1';

    if (sheet.parentElement !== document.body) {
        document.body.appendChild(sheet);
    }

    const card = sheet.querySelector('[data-account-notif-card]');
    const titleEl = sheet.querySelector('[data-account-notif-title]');
    const messageEl = sheet.querySelector('[data-account-notif-message]');
    const categoryEl = sheet.querySelector('[data-account-notif-category]');
    const dateEl = sheet.querySelector('[data-account-notif-date]');
    const rowsWrap = sheet.querySelector('[data-account-notif-rows-wrap]');
    const rowsEl = sheet.querySelector('[data-account-notif-rows]');
    const ctaEl = sheet.querySelector('[data-account-notif-cta]');
    const iconRoot = sheet.querySelector('[data-account-notif-icon]');

    const tones = ['info', 'success', 'warning', 'danger'];

    function setIcon(name) {
        if (!iconRoot) {
            return;
        }
        iconRoot.querySelectorAll('[data-icon]').forEach(function (svg) {
            const show = svg.getAttribute('data-icon') === name;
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

        const tone = tones.indexOf(payload.tone) !== -1 ? payload.tone : 'info';
        tones.forEach(function (t) {
            card.classList.remove('account-notif-sheet__card--' + t);
        });
        card.classList.add('account-notif-sheet__card--' + tone);

        if (titleEl) titleEl.textContent = payload.title || 'Notification';
        if (messageEl) messageEl.textContent = payload.message || '';
        if (categoryEl) categoryEl.textContent = payload.category || 'Compte';
        if (dateEl) dateEl.textContent = payload.date || '';

        const rows = Array.isArray(payload.rows) ? payload.rows : [];
        if (rowsWrap && rowsEl) {
            if (rows.length === 0) {
                rowsWrap.hidden = true;
                rowsEl.innerHTML = '';
            } else {
                rowsWrap.hidden = false;
                rowsEl.innerHTML = rows
                    .map(function (row) {
                        return (
                            '<div class="account-notif-sheet__row">' +
                            '<dt>' +
                            escapeHtml(row.label || '') +
                            '</dt>' +
                            '<dd>' +
                            escapeHtml(row.value || '—') +
                            '</dd>' +
                            '</div>'
                        );
                    })
                    .join('');
            }
        }

        if (ctaEl) {
            if (payload.actionUrl) {
                ctaEl.hidden = false;
                ctaEl.href = payload.actionUrl;
                ctaEl.textContent = payload.actionLabel || 'Ouvrir';
            } else {
                ctaEl.hidden = true;
                ctaEl.removeAttribute('href');
            }
        }

        setIcon(payload.icon || 'user');

        sheet.hidden = false;
        sheet.classList.add('is-open');
        document.body.classList.add('overflow-hidden', 'account-notif-sheet-open');
        return true;
    }

    function close() {
        sheet.hidden = true;
        sheet.classList.remove('is-open');
        document.body.classList.remove('overflow-hidden', 'account-notif-sheet-open');
    }

    document.addEventListener('click', function (event) {
        const el = event.target.closest('[data-account-notif-open]');
        if (!el || !document.contains(el)) {
            return;
        }

        const payload = decodeAccountNotifPayload(
            el.getAttribute('data-account-notif-open') || ''
        );

        if (payload && open(payload)) {
            event.preventDefault();
        }
    });

    sheet.querySelectorAll('[data-account-notif-close]').forEach(function (btn) {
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
    document.addEventListener('DOMContentLoaded', initAccountNotifSheet);
} else {
    initAccountNotifSheet();
}

export { initAccountNotifSheet };
