@extends('layouts.app')

@section('title', 'Dépôt')

@section('content')
@php
    $statusLabels = [
        'pending' => 'En attente',
        'completed' => 'Terminé',
        'failed' => 'Échec',
        'cancelled' => 'Annulé',
    ];
@endphp

<div class="member-deposit member-deposit--fintech"
     @if(!empty($autoRefreshPending))
         data-wallet-auto-refresh="1"
         data-refresh-interval="10000"
     @endif
>
    @if(!empty($autoRefreshPending))
        <div class="mx-3 sm:mx-0 mb-3 rounded-xl border border-amber-200 bg-amber-50 dark:bg-amber-950/30 dark:border-amber-800 px-3 py-2 text-sm text-amber-800 dark:text-amber-200">
            Dépôt(s) en attente de confirmation. Actualisation automatique toutes les 10&nbsp;secondes.
        </div>
    @endif
    <div class="member-fintech-shell">
        @include('wallet.partials.fintech-deposit-hero')

        <div class="member-fintech-panel member-withdraw-form-panel member-fintech-animate member-fintech-animate--d3">
            @include('wallet.partials.deposit-form', [
                'formId' => 'depositFormMobile',
                'variant' => 'fintech',
            ])
        </div>

        @include('wallet.partials.fintech-deposit-history')
    </div>

    <div class="member-deposit-classic space-y-4 sm:space-y-6">
        <div class="member-page-intro animate-fadeInUp">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-xl sm:text-2xl md:text-3xl font-bold text-[var(--text-primary)]">Faire un dépôt</h1>
                    <p class="text-sm sm:text-base text-[var(--text-secondary)] mt-0.5 sm:mt-1">Alimentez votre portefeuille USD</p>
                </div>
                <a href="{{ route('wallet.index') }}" class="btn btn-outline text-sm">← Portefeuille</a>
            </div>
        </div>

        <div class="card-stats animate-fadeInUp delay-1 border-l-4 border-green-500 p-3 sm:p-4">
            <p class="text-[10px] sm:text-sm text-[var(--text-secondary)]">Solde disponible</p>
            <p class="text-2xl sm:text-3xl font-bold text-green-600">${{ number_format($balance ?? 0, 2) }}</p>
            <p class="text-[10px] sm:text-xs text-[var(--text-secondary)] mt-0.5 sm:mt-1">Frais de dépôt : 0 %</p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6">
            <div class="card animate-fadeInLeft delay-2 p-4 md:p-6 member-withdraw-form-panel">
                @include('wallet.partials.deposit-form', [
                    'formId' => 'depositFormDesktop',
                    'variant' => 'classic',
                ])
            </div>

            <div class="card animate-fadeInRight delay-3 p-4 md:p-6">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-semibold text-[var(--text-primary)]">Historique des dépôts</h3>
                    <span class="badge badge-neutral text-xs">{{ ($deposits ?? collect())->count() }} dépôts</span>
                </div>

                <div class="space-y-2 sm:space-y-3 max-h-[400px] overflow-y-auto custom-scrollbar">
                    @forelse($deposits ?? [] as $deposit)
                        <div class="member-wallet-history-row flex flex-wrap items-center justify-between p-3 bg-[var(--bg-secondary)] rounded-lg gap-2">
                            <button
                                type="button"
                                class="min-w-0 flex-1 text-left bg-transparent border-0 p-0 cursor-pointer font-inherit"
                                data-wallet-tx-open="{{ base64_encode(json_encode($deposit->memberDetailPayload())) }}"
                            >
                                <p class="font-semibold text-green-600 text-sm">+${{ number_format($deposit->amount, 2) }}</p>
                                <p class="text-xs text-[var(--text-secondary)]">
                                    {{ $deposit->created_at->format('d/m/Y H:i') }}
                                    @if($deposit->reference)
                                        · {{ $deposit->reference }}
                                    @endif
                                </p>
                            </button>
                            <div class="flex items-center gap-2">
                                @php
                                    $depositBadge = match ($deposit->status) {
                                        'completed' => 'badge-success',
                                        'failed' => 'badge-danger',
                                        'cancelled' => 'badge-secondary',
                                        default => 'badge-warning',
                                    };
                                @endphp
                                <span class="badge {{ $depositBadge }} text-xs">
                                    {{ $statusLabels[$deposit->status] ?? ucfirst($deposit->status) }}
                                </span>
                                @include('wallet.partials.cancel-deposit-form', ['deposit' => $deposit, 'iconOnly' => true])
                            </div>
                        </div>
                    @empty
                        <p class="text-center text-[var(--text-secondary)] py-8 text-sm">Aucun dépôt effectué</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>

@include('wallet.partials.transaction-detail-sheet')
@endsection

@if(!empty($autoRefreshPending))
@push('scripts')
<script>
(function () {
    var el = document.querySelector('[data-wallet-auto-refresh="1"]');
    if (!el) return;
    var ms = parseInt(el.getAttribute('data-refresh-interval') || '10000', 10) || 10000;
    setTimeout(function () { window.location.reload(); }, ms);
})();
</script>
@endpush
@endif

