{{-- Détail notification Compte (≠ feuille transaction finances) --}}
<div
    id="accountNotifDetailSheet"
    class="account-notif-sheet"
    hidden
    role="dialog"
    aria-modal="true"
    aria-labelledby="accountNotifDetailTitle"
    data-account-notif-sheet
>
    <div class="account-notif-sheet__card account-notif-sheet__card--info" data-account-notif-card>
        <button
            type="button"
            class="account-notif-sheet__close"
            data-account-notif-close
            aria-label="Fermer"
        >
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
            </svg>
        </button>

        <div class="account-notif-sheet__top">
            <span class="account-notif-sheet__badge" data-account-notif-category>Compte</span>
            <time class="account-notif-sheet__date" data-account-notif-date></time>
        </div>

        <div class="account-notif-sheet__icon" aria-hidden="true" data-account-notif-icon>
            <svg data-icon="check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" hidden>
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
            </svg>
            <svg data-icon="x" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" hidden>
                <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
            </svg>
            <svg data-icon="clock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" hidden>
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <svg data-icon="user" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" hidden>
                <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
            </svg>
            <svg data-icon="shield" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" hidden>
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7 3v5c0 4.5-2.8 7.8-7 9-4.2-1.2-7-4.5-7-9V6l7-3z"/>
            </svg>
            <svg data-icon="lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" hidden>
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
            </svg>
            <svg data-icon="spark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v3m0 12v3M3 12h3m12 0h3M6.3 6.3l2.1 2.1m7.2 7.2l2.1 2.1m0-11.4l-2.1 2.1M8.4 15.6l-2.1 2.1"/>
            </svg>
        </div>

        <h2 id="accountNotifDetailTitle" class="account-notif-sheet__title" data-account-notif-title>Détail</h2>
        <p class="account-notif-sheet__message" data-account-notif-message></p>

        <div class="account-notif-sheet__rows" data-account-notif-rows-wrap hidden>
            <h3 class="account-notif-sheet__rows-title">Informations</h3>
            <dl class="account-notif-sheet__dl" data-account-notif-rows></dl>
        </div>

        <a href="#"
           class="account-notif-sheet__cta"
           data-account-notif-cta
           hidden>
            Ouvrir
        </a>

        <button type="button" class="account-notif-sheet__btn" data-account-notif-close>
            Fermer
        </button>
    </div>
</div>
