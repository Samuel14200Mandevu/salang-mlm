@php
    /** @var \App\Models\Transaction $transaction */
    $iconOnly = $iconOnly ?? true;
    $canDismiss = $transaction->canBeDismissedByMember()
        || ($transaction->type === 'deposit' && $transaction->isWithdrawalFundReturn() && ! $transaction->isHiddenByMember());
    $label = $transaction->type_label;
@endphp
@if($canDismiss)
    <form
        method="POST"
        action="{{ route('wallet.refunds.dismiss', $transaction) }}"
        class="js-member-trash-confirm {{ $iconOnly ? 'member-wallet-cancel-form shrink-0' : 'mt-3 w-full' }}"
        data-confirm-title="Retirer de l’historique ?"
        data-confirm-message="{{ $label }} disparaîtra de votre historique. Votre solde ne change pas."
        data-confirm-action="Supprimer"
        data-confirm-type="danger"
    >
        @csrf
        @if($iconOnly)
            <button
                type="submit"
                class="member-wallet-cancel-icon inline-flex h-9 w-9 items-center justify-center rounded-full border border-red-300 bg-red-50 text-red-600 shadow-sm hover:bg-red-100 dark:border-red-700 dark:bg-red-950/40 dark:text-red-300"
                title="Supprimer {{ strtolower($label) }}"
                aria-label="Supprimer {{ strtolower($label) }}"
            >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 6V4.5A1.5 1.5 0 019.5 3h5A1.5 1.5 0 0116 4.5V6"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 6l-1 14.5A2 2 0 0116 22.5H8a2 2 0 01-2-2L5 6"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 11v6M14 11v6"/>
                </svg>
            </button>
        @else
            <button type="submit" class="btn btn-outline w-full text-red-700 border-red-300 hover:bg-red-50">
                Supprimer de l’historique
            </button>
        @endif
    </form>
@endif
