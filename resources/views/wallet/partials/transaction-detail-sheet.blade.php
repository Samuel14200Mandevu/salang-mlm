{{-- Détail transaction inline (reste sur le portefeuille) --}}
<div
    id="walletTxDetailSheet"
    class="member-pay-result-overlay member-wallet-tx-sheet"
    hidden
    role="dialog"
    aria-modal="true"
    aria-labelledby="walletTxDetailTitle"
    data-wallet-tx-sheet
>
    <div class="member-pay-result member-pay-result--pending" data-wallet-tx-card>
        <button
            type="button"
            class="member-pay-result__close"
            data-wallet-tx-close
            aria-label="Fermer"
        >
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
            </svg>
        </button>

        <div class="member-pay-result__icon" aria-hidden="true" data-wallet-tx-icon>
            <svg data-icon="check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" hidden>
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
            </svg>
            <svg data-icon="x" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" hidden>
                <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
            </svg>
            <svg data-icon="clock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
        </div>

        <h2 id="walletTxDetailTitle" class="member-pay-result__title" data-wallet-tx-title>Détail</h2>
        <p class="member-pay-result__sub" data-wallet-tx-subtitle></p>

        <div class="member-pay-result__details">
            <h3 class="member-pay-result__details-title" data-wallet-tx-details-title>Détails de la transaction</h3>
            <dl class="member-pay-result__rows">
                <div class="member-pay-result__row">
                    <dt data-wallet-tx-amount-label>Montant</dt>
                    <dd data-wallet-tx-amount>—</dd>
                </div>
                <div class="member-pay-result__row">
                    <dt data-wallet-tx-type-label>Type</dt>
                    <dd data-wallet-tx-type>—</dd>
                </div>
                <div class="member-pay-result__row">
                    <dt>Date</dt>
                    <dd data-wallet-tx-date>—</dd>
                </div>
                <div class="member-pay-result__row">
                    <dt>Référence</dt>
                    <dd data-wallet-tx-reference>—</dd>
                </div>
                <div class="member-pay-result__row">
                    <dt data-wallet-tx-status-label>Statut</dt>
                    <dd data-wallet-tx-status>—</dd>
                </div>
            </dl>
        </div>

        <a
            href="#"
            class="member-pay-result__btn member-pay-result__btn--action"
            data-wallet-tx-action
            hidden
        >Ouvrir</a>
        <button type="button" class="member-pay-result__btn" data-wallet-tx-close>
            Fermer
        </button>
    </div>
</div>
