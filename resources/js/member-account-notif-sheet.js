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

/** Map tone Compte → variant chrome finances (member-pay-result--*). */
function toneToVariant(tone) {
    switch (tone) {
        case 'danger':
            return 'failed';
        case 'warning':
            return 'pending';
        case 'success':
            return 'success';
        default:
            return 'approved';
    }
}

function initAccountNotifSheet() {
    const sheet = document.querySelector('[data-account-notif-sheet]');
    if (!sheet || sheet.dataset.accountNotifInit === '1') {
        return;
    }
    sheet.dataset.accountNotifInit = '1';

    // Sortir du main (overflow-x: hidden) — même fix que la feuille finances.
    if (sheet.parentElement !== document.body) {
        document.body.appendChild(sheet);
    }

    const card = sheet.querySelector('[data-account-notif-card]');
    const titleEl = sheet.querySelector('[data-account-notif-title]');
    const messageEl = sheet.querySelector('[data-account-notif-message]');
    const rowsWrap = sheet.querySelector('[data-account-notif-rows-wrap]');
    const rowsEl = sheet.querySelector('[data-account-notif-rows]');
    const ctaEl = sheet.querySelector('[data-account-notif-cta]');
    const dismissBtn = sheet.querySelector('[data-account-notif-dismiss]');
    const iconRoot = sheet.querySelector('[data-account-notif-icon]');

    const variants = ['success', 'failed', 'cancelled', 'pending', 'approved', 'processing'];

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

        const variant = toneToVariant(payload.tone);
        variants.forEach(function (v) {
            card.classList.remove('member-pay-result--' + v);
        });
        card.classList.add('member-pay-result--' + variant);

        if (titleEl) titleEl.textContent = payload.title || 'Notification';
        if (messageEl) {
            const bits = [];
            if (payload.category) bits.push(payload.category);
            if (payload.date) bits.push(payload.date);
            const meta = bits.length ? bits.join(' · ') + '\n' : '';
            messageEl.textContent = meta + (payload.message || '');
        }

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
                            '<div class="member-pay-result__row">' +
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
                if (dismissBtn) {
                    dismissBtn.hidden = true;
                }
            } else {
                ctaEl.hidden = true;
                ctaEl.removeAttribute('href');
                if (dismissBtn) {
                    dismissBtn.hidden = false;
                }
            }
        } else if (dismissBtn) {
            dismissBtn.hidden = false;
        }

        setIcon(payload.icon || 'user');

        sheet.hidden = false;
        sheet.classList.add('is-open');
        document.body.classList.add(
            'overflow-hidden',
            'member-wallet-tx-sheet-open',
            'account-notif-sheet-open'
        );
        return true;
    }

    function close() {
        sheet.hidden = true;
        sheet.classList.remove('is-open');
        document.body.classList.remove(
            'overflow-hidden',
            'member-wallet-tx-sheet-open',
            'account-notif-sheet-open'
        );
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
