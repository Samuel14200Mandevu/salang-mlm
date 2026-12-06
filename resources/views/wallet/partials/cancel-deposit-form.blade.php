@php
    /** @var \App\Models\Transaction $deposit */
    $compact = $compact ?? false;
@endphp
@if($deposit->type === 'deposit' && $deposit->status === 'pending')
    <form
        method="POST"
        action="{{ route('wallet.deposits.cancel', $deposit) }}"
        class="{{ $compact ? 'inline' : 'mt-3 w-full' }}"
        onsubmit="return confirm('Annuler ce dépôt en attente ? Aucun montant ne sera débité ni crédité.');"
    >
        @csrf
        <button
            type="submit"
            class="{{ $compact
                ? 'btn btn-outline btn-sm text-amber-800 border-amber-300 hover:bg-amber-100'
                : 'btn btn-outline w-full text-amber-800 border-amber-300 hover:bg-amber-50 dark:text-amber-200 dark:border-amber-700' }}"
        >
            Annuler le dépôt
        </button>
    </form>
@endif
