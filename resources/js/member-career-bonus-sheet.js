function initCareerBonusSheet() {
    const sheet = document.querySelector('[data-career-bonus-sheet]');
    if (!sheet || sheet.dataset.careerBonusInit === '1') {
        return;
    }
    sheet.dataset.careerBonusInit = '1';

    if (sheet.parentElement !== document.body) {
        document.body.appendChild(sheet);
    }

    function open() {
        sheet.hidden = false;
        sheet.classList.add('is-open');
        document.body.classList.add('overflow-hidden', 'member-wallet-tx-sheet-open');
    }

    function close() {
        sheet.hidden = true;
        sheet.classList.remove('is-open');
        document.body.classList.remove('overflow-hidden', 'member-wallet-tx-sheet-open');
    }

    document.addEventListener('click', function (event) {
        const el = event.target.closest('[data-career-bonus-open]');
        if (!el || !document.contains(el)) {
            return;
        }
        event.preventDefault();
        open();
    });

    sheet.querySelectorAll('[data-career-bonus-close]').forEach(function (btn) {
        btn.addEventListener('click', close);
    });

    sheet.addEventListener('click', function (event) {
        if (event.target === sheet) {
            close();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && sheet.classList.contains('is-open')) {
            close();
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initCareerBonusSheet);
} else {
    initCareerBonusSheet();
}
