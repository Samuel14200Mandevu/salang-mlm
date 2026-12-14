{{-- resources/views/wallet/index.blade.php --}}
@extends('layouts.app')

@section('title', 'Portefeuille')

@section('content')
<div class="member-wallet member-wallet--fintech space-y-4 sm:space-y-6"
     @if(!empty($autoRefreshPending))
         data-wallet-auto-refresh="1"
         data-refresh-interval="10000"
         data-pending-count="{{ (int) ($pendingDepositCount ?? 0) }"
     @endif
>
    @if(!empty($autoRefreshPending))
        <div class="rounded-xl border border-amber-200 bg-amber-50 dark:bg-amber-950/30 dark:border-amber-800 px-3 py-2 text-sm text-amber-800 dark:text-amber-200 space-y-2">
            <p>
                {{ (int) ($pendingDepositCount ?? 0) }} dépôt(s) en attente de confirmation réseau.
                Cette page se rafraîchit automatiquement toutes les 10&nbsp;secondes.
            </p>
            @if(($pendingDeposits ?? collect())->isNotEmpty())
                <ul class="space-y-1.5">
                    @foreach($pendingDeposits as $pendingDeposit)
                        <li class="flex items-center justify-between gap-2 rounded-lg bg-white/70 dark:bg-black/20 px-2.5 py-1.5">
                            <div class="min-w-0">
                                <p class="text-xs font-semibold truncate">
                                    +${{ number_format((float) $pendingDeposit->amount, 2) }}
                                    <span class="font-normal opacity-80">· {{ $pendingDeposit->reference ?: ('#'.$pendingDeposit->id) }}</span>
                                </p>
                                <p class="text-[10px] opacity-75">{{ $pendingDeposit->created_at?->format('d/m/Y H:i') }}</p>
                            </div>
                            @include('wallet.partials.cancel-deposit-form', [
                                'deposit' => $pendingDeposit,
                                'iconOnly' => true,
                            ])
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    {{-- Mobile : style Binance / fintech --}}
    <div class="member-fintech-shell">
        @include('wallet.partials.fintech-hero')
        @include('wallet.partials.fintech-actions')
        @include('wallet.partials.fintech-metrics')
        @include('wallet.partials.fintech-bonus-breakdown')
        @include('wallet.partials.fintech-feed')
    </div>

    {{-- Desktop : vue classique --}}
    <div class="member-wallet-classic-shell space-y-4 sm:space-y-6">
        <div class="member-page-intro animate-fadeInUp">
            <h1 class="text-xl sm:text-2xl md:text-3xl font-bold text-[var(--text-primary)]">Mon portefeuille</h1>
            <p class="text-sm sm:text-base text-[var(--text-secondary)] mt-0.5 sm:mt-1">Gérez vos fonds et vos transactions</p>
        </div>

        <div class="member-wallet-bankcard-desktop animate-fadeInUp delay-1">
            @include('wallet.partials.fintech-hero')
        </div>

        <div class="stats-grid grid grid-cols-1 md:grid-cols-3 gap-3 md:gap-4">
            <div class="card-stats animate-fadeInUp delay-1 rounded-2xl border border-slate-100 dark:border-slate-700/80 md:border-l-0">
                <p class="text-xs text-[var(--text-secondary)] uppercase tracking-wide">Solde disponible</p>
                <p class="text-2xl md:text-3xl font-bold text-primary-600 tabular-nums mt-1">${{ number_format($balance ?? 0, 2) }}</p>
            </div>
            <div class="card-stats animate-fadeInUp delay-2 rounded-2xl border border-slate-100 dark:border-slate-700/80 md:border-l-0">
                <p class="text-xs text-[var(--text-secondary)] uppercase tracking-wide">En attente</p>
                <p class="text-2xl md:text-3xl font-bold text-amber-600 tabular-nums mt-1">${{ number_format($pendingBalance ?? 0, 2) }}</p>
            </div>
            <div class="card-stats animate-fadeInUp delay-3 rounded-2xl border border-slate-100 dark:border-slate-700/80 md:border-l-0">
                <p class="text-xs text-[var(--text-secondary)] uppercase tracking-wide">Total retiré</p>
                <p class="text-2xl md:text-3xl font-bold text-slate-700 dark:text-slate-200 tabular-nums mt-1">${{ number_format($totalWithdrawn ?? 0, 2) }}</p>
            </div>
        </div>

        @include('wallet.partials.wallet-bonus-desktop')

        <div class="card animate-fadeInUp delay-4 rounded-2xl border border-slate-100 dark:border-slate-700/80">
            <div class="flex items-center justify-between mb-3 sm:mb-4">
                <h3 class="font-semibold text-[var(--text-primary)] text-sm sm:text-base">Historique des transactions</h3>
                <span class="badge badge-neutral text-[10px] sm:text-xs">{{ $transactions->total() }} transactions</span>
            </div>

            <div class="table-wrap">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th class="text-xs sm:text-sm">Date</th>
                            <th class="text-xs sm:text-sm hidden sm:table-cell">Type</th>
                            <th class="text-xs sm:text-sm hidden md:table-cell">Description</th>
                            <th class="text-xs sm:text-sm text-right">Montant</th>
                            <th class="text-xs sm:text-sm">Statut</th>
                            <th class="text-xs sm:text-sm text-right w-12"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($transactions as $transaction)
                            <tr
                                class="transition-colors cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50"
                                data-wallet-tx-open="{{ base64_encode(json_encode($transaction->memberDetailPayload())) }}"
                            >
                                <td class="text-[var(--text-secondary)] text-[10px] sm:text-sm">
                                    {{ $transaction->created_at->format('d/m/Y H:i') }}
                                </td>
                                <td class="hidden sm:table-cell">
                                    @php
                                        $isRefundLike = $transaction->isRefundLike();
                                        $typeBadge = $isRefundLike
                                            ? 'badge-neutral'
                                            : match ($transaction->type) {
                                                'deposit' => 'badge-info',
                                                'withdrawal' => 'badge-warning',
                                                'commission' => 'badge-success',
                                                'refund' => 'badge-neutral',
                                                default => 'badge-neutral',
                                            };
                                    @endphp
                                    <span class="badge {{ $typeBadge }} text-[10px] sm:text-xs">
                                        {{ $transaction->type_label }}
                                    </span>
                                </td>
                                <td class="hidden md:table-cell text-xs sm:text-sm">{{ $transaction->description ?? '-' }}</td>
                                <td class="text-right font-bold text-xs sm:text-sm {{ $transaction->amount > 0 ? 'text-green-500' : 'text-red-500' }}">
                                    {{ $transaction->amount > 0 ? '+' : '' }}${{ number_format($transaction->amount, 2) }}
                                </td>
                                <td>
                                    @php
                                        $statusUi = match ($transaction->status) {
                                            'completed' => ['badge-success', 'Terminé'],
                                            'failed' => ['badge-danger', 'Échec'],
                                            'cancelled' => ['badge-secondary', 'Annulé'],
                                            default => ['badge-warning', 'En attente'],
                                        };
                                    @endphp
                                    <span class="badge {{ $statusUi[0] }} text-[10px] sm:text-xs">
                                        {{ $statusUi[1] }}
                                    </span>
                                </td>
                                <td class="text-right">
                                    @if($transaction->isRefundLike())
                                        @include('wallet.partials.dismiss-refund-form', [
                                            'transaction' => $transaction,
                                            'iconOnly' => true,
                                        ])
                                    @elseif($transaction->type === 'deposit')
                                        @include('wallet.partials.cancel-deposit-form', [
                                            'deposit' => $transaction,
                                            'iconOnly' => true,
                                        ])
                                    @elseif($transaction->type === 'withdrawal')
                                        @php($relatedWithdrawal = $transaction->relatedWithdrawal())
                                        @if($relatedWithdrawal && $relatedWithdrawal->canBeDismissedByMember())
                                            @include('withdrawal.partials.cancel-withdrawal-form', [
                                                'withdrawal' => $relatedWithdrawal,
                                                'iconOnly' => true,
                                            ])
                                        @elseif($transaction->canBeDismissedByMember())
                                            @include('wallet.partials.cancel-withdrawal-tx-form', [
                                                'transaction' => $transaction,
                                                'iconOnly' => true,
                                            ])
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-6 sm:py-8 text-[var(--text-secondary)] text-sm sm:text-base">
                                    Aucune transaction
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($transactions->hasPages())
                <div class="mt-3 sm:mt-4">
                    <x-salang-pagination :paginator="$transactions" />
                </div>
            @endif
        </div>

        <div class="wallet-actions member-mobile-stack-actions flex flex-wrap gap-2 sm:gap-3 animate-fadeInUp delay-5">
            <a href="{{ route('wallet.deposit') }}" class="btn btn-primary w-full sm:w-auto text-sm sm:text-base py-2 sm:py-2.5">
                Déposer
            </a>
            <a href="{{ route('withdrawal.index') }}" class="btn btn-outline w-full sm:w-auto text-sm sm:text-base py-2 sm:py-2.5">
                Retirer
            </a>
            <a href="{{ route('subscriptions.index') }}" class="btn btn-outline w-full sm:w-auto text-sm sm:text-base py-2 sm:py-2.5">
                Acheter un abonnement
            </a>
        </div>
    </div>
</div>

@include('wallet.partials.transaction-detail-sheet')
@include('commissions.partials.career-detail-sheet', ['careerProgress' => $careerProgress ?? \App\Support\CareerQualificationPrizes::memberProgress(auth()->user())])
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

