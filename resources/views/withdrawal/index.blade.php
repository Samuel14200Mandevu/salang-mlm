@extends('layouts.app')

@section('title', 'Retraits')

@section('content')
@php
    $methodLabels = [
        'guichet' => 'Guichet',
        'crypto' => 'Crypto',
        'mobile_money' => 'Mobile Money',
        'bank' => 'Banque',
    ];
    $statusLabels = [
        'pending' => 'En attente',
        'approved' => '2ᵉ validation',
        'processing' => 'Transfert en cours',
        'completed' => 'Terminé',
        'rejected' => 'Refusé',
        'cancelled' => 'Annulé',
        'failed' => 'Échec',
    ];
    $withdrawTotal = $withdrawals instanceof \Illuminate\Pagination\AbstractPaginator
        ? $withdrawals->total()
        : ($withdrawals->count() ?? 0);
@endphp

<div class="member-withdraw member-withdraw--fintech">
    {{-- Mobile : style Binance / fintech --}}
    <div class="member-fintech-shell">
        @include('withdrawal.partials.fintech-hero')

        <div class="member-fintech-panel member-withdraw-form-panel member-fintech-animate member-fintech-animate--d3">
            @include('withdrawal.partials.withdraw-form', [
                'formId' => 'withdrawFormMobile',
                'variant' => 'fintech',
            ])
        </div>

        @include('withdrawal.partials.fintech-history')
    </div>

    @include('withdrawal.partials.result-modal')

    {{-- Desktop --}}
    <div class="member-withdraw-classic space-y-4 sm:space-y-6">
        <div class="member-page-intro animate-fadeInUp">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-xl sm:text-2xl md:text-3xl font-bold text-[var(--text-primary)]">Retrait</h1>
                    <p class="text-sm sm:text-base text-[var(--text-secondary)] mt-0.5 sm:mt-1">Guichet (espèces) ou Mobile Money</p>
                </div>
                <a href="{{ route('wallet.index') }}" class="btn btn-outline text-sm">← Portefeuille</a>
            </div>
        </div>

        <div class="stats-grid grid grid-cols-1 sm:grid-cols-3 gap-2 sm:gap-4">
            <div class="card-stats animate-fadeInUp delay-1 border-l-4 border-orange-500">
                <p class="text-[10px] sm:text-sm text-[var(--text-secondary)]">Solde disponible</p>
                <p class="text-2xl sm:text-3xl font-bold text-orange-600">${{ number_format($balance ?? 0, 2) }}</p>
            </div>
            <div class="card-stats animate-fadeInUp delay-2 border-l-4 border-amber-500">
                <p class="text-[10px] sm:text-sm text-[var(--text-secondary)]">Retraits en cours</p>
                <p class="text-2xl sm:text-3xl font-bold text-yellow-500">${{ number_format($pendingWithdrawals ?? 0, 2) }}</p>
            </div>
            <div class="card-stats animate-fadeInUp delay-3 border-l-4 border-blue-500">
                <p class="text-[10px] sm:text-sm text-[var(--text-secondary)]">Total retiré</p>
                <p class="text-2xl sm:text-3xl font-bold text-blue-500">${{ number_format($stats['total_withdrawn'] ?? 0, 2) }}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6">
            <div class="card animate-fadeInLeft delay-2 p-4 md:p-6 member-withdraw-form-panel">
                @include('withdrawal.partials.withdraw-form', [
                    'formId' => 'withdrawFormDesktop',
                    'variant' => 'classic',
                ])
            </div>

            <div class="card animate-fadeInRight delay-3 p-4 md:p-6">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-semibold text-[var(--text-primary)]">Historique</h3>
                    <span class="badge badge-neutral text-xs">{{ $withdrawTotal }} demandes</span>
                </div>

                <div class="table-wrap">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Méthode</th>
                                <th class="text-right">Montant</th>
                                <th>Statut</th>
                                <th class="text-right w-12"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($withdrawals ?? [] as $withdrawal)
                                <tr class="member-wallet-history-row">
                                    <td colspan="4" class="p-0">
                                        <a
                                            href="{{ route('withdrawal.show', $withdrawal->id) }}"
                                            class="member-withdraw-history-row"
                                            data-wallet-tx-open="{{ base64_encode(json_encode($withdrawal->memberDetailPayload())) }}"
                                        >
                                            <span class="member-withdraw-history-row__date text-[var(--text-secondary)] text-sm whitespace-nowrap">
                                                {{ $withdrawal->created_at->format('d/m/Y H:i') }}
                                            </span>
                                            <span class="text-sm">{{ $methodLabels[$withdrawal->method] ?? $withdrawal->method }}</span>
                                            <span class="text-right font-semibold text-sm text-red-500">
                                                −${{ number_format($withdrawal->amount, 2) }}
                                            </span>
                                            <span>
                                                @php
                                                    $statusBadge = match ($withdrawal->status) {
                                                        'completed', 'approved' => 'badge-success',
                                                        'pending', 'processing' => 'badge-warning',
                                                        'cancelled' => 'badge-secondary',
                                                        default => 'badge-danger',
                                                    };
                                                @endphp
                                                <span class="badge {{ $statusBadge }} text-xs">
                                                    {{ $statusLabels[$withdrawal->status] ?? $withdrawal->status }}
                                                </span>
                                            </span>
                                        </a>
                                    </td>
                                    <td class="text-right align-middle pr-3">
                                        @include('withdrawal.partials.cancel-withdrawal-form', ['withdrawal' => $withdrawal, 'iconOnly' => true])
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center py-8 text-[var(--text-secondary)]">Aucune demande de retrait</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($withdrawals instanceof \Illuminate\Pagination\AbstractPaginator && $withdrawals->hasPages())
                    <div class="mt-4">
                        <x-salang-pagination :paginator="$withdrawals" />
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

@include('wallet.partials.transaction-detail-sheet')
@endsection
