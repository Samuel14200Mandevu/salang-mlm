@php
    /** @var \App\Models\Withdrawal $withdrawal */
    $compact = $compact ?? false;
    $iconOnly = $iconOnly ?? false;
    $canDismiss = $withdrawal->canBeDismissedByMember();
    $isPending = $withdrawal->status === 'pending';
    $confirmTitle = $isPending ? 'Annuler ce retrait ?' : 'Retirer de l’historique ?';
    $confirmMessage = $isPending
        ? 'Le montant sera remis sur votre solde disponible. Cette demande ne sera plus traitée.'
        : (in_array($withdrawal->status, ['completed', 'approved'], true)
            ? 'Le retrait disparaîtra de votre historique. Votre solde ne change pas.'
            : 'Cette opération disparaîtra de votre historique.');
    $confirmAction = $isPending ? 'Annuler le retrait' : 'Supprimer';
    $label = $isPending ? 'Annuler le retrait' : 'Supprimer de l’historique';
@endphp
@if($canDismiss)
    <form
        method="POST"
        action="{{ route('withdrawal.cancel', $withdrawal->id) }}"
        class="js-member-trash-confirm {{ $iconOnly ? 'member-wallet-cancel-form shrink-0' : ($compact ? 'inline' : 'mt-3 w-full') }}"
        data-confirm-title="{{ $confirmTitle }}"
        data-confirm-message="{{ $confirmMessage }}"
        data-confirm-action="{{ $confirmAction }}"
        data-confirm-type="{{ $isPending ? 'warning' : 'danger' }}"
    >
        @csrf
        @if($iconOnly)
            <button
                type="submit"
                class="member-wallet-cancel-icon inline-flex h-9 w-9 items-center justify-center rounded-full border border-red-300 bg-red-50 text-red-600 shadow-sm hover:bg-red-100 dark:border-red-700 dark:bg-red-950/40 dark:text-red-300"
                title="{{ $label }}"
                aria-label="{{ $label }}"
            >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 6V4.5A1.5 1.5 0 019.5 3h5A1.5 1.5 0 0116 4.5V6"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 6l-1 14.5A2 2 0 0116 22.5H8a2 2 0 01-2-2L5 6"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 11v6M14 11v6"/>
                </svg>
            </button>
        @else
            <button
                type="submit"
                class="{{ $compact
                    ? 'btn btn-outline btn-sm text-amber-800 border-amber-300 hover:bg-amber-100'
                    : 'btn btn-outline w-full text-amber-800 border-amber-300 hover:bg-amber-50 dark:text-amber-200 dark:border-amber-700' }}"
            >
                {{ $label }}
            </button>
        @endif
    </form>
@endif
