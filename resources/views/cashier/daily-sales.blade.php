{{-- resources/views/cashier/daily-sales.blade.php --}}
@extends('cashier.layouts.app')

@push('styles')
<style>
    .stat-card {
        background: var(--bg-card);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md, 8px);
        padding: 1rem 1.25rem;
        transition: background 0.2s ease;
    }

    .stat-card .stat-value {
        font-size: 1.5rem;
        font-weight: 700;
        line-height: 1.2;
    }

    .stat-card .stat-label {
        font-size: 0.65rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--text-tertiary);
    }

    .stat-icon {
        width: 2.5rem;
        height: 2.5rem;
        border-radius: var(--radius-md, 8px);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .stat-icon-orders { background: rgba(30, 93, 173, 0.10); color: var(--primary); }
    .stat-icon-amount { background: rgba(34, 197, 94, 0.10); color: #22c55e; }
    .stat-icon-average { background: rgba(139, 92, 246, 0.10); color: #e8940f; }
    .stat-icon-ratio { background: rgba(59, 130, 246, 0.10); color: #3b82f6; }

    .cashier-daily-split-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1rem;
    }
    .cashier-daily-split .table tbody tr.sale-row {
        cursor: pointer;
    }
    .badge-membership {
        display: inline-block;
        padding: 0.125rem 0.5rem;
        border-radius: 4px;
        font-size: 0.6rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        background: rgba(139, 92, 246, 0.12);
        color: #7c3aed;
        border: 1px solid rgba(139, 92, 246, 0.15);
    }

    .badge-source-pos {
        background: rgba(34, 197, 94, 0.12);
        color: #16a34a;
    }
    .badge-source-mlm {
        background: rgba(59, 130, 246, 0.12);
        color: #2563eb;
    }

    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.375rem;
        padding: 0.5rem 1.25rem;
        border-radius: var(--radius-md, 6px);
        font-weight: 600;
        font-size: 0.875rem;
        transition: background 0.2s ease;
        cursor: pointer;
        border: none;
        text-decoration: none;
    }

    .btn-primary {
        background: var(--primary);
        color: #FFFFFF;
    }
    .btn-primary:hover {
        background: var(--primary-hover, #134178);
    }

    .btn-outline {
        background: transparent;
        color: var(--text-primary);
        border: 1.5px solid var(--border-color);
    }
    .btn-outline:hover {
        background: var(--bg-secondary);
        border-color: var(--primary);
        color: var(--primary);
    }

    .btn-sm {
        padding: 0.25rem 0.75rem;
        font-size: 0.75rem;
    }

    .card {
        background: var(--bg-card);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md, 8px);
        padding: 1.25rem;
    }

    .table-wrap {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    .table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.813rem;
    }

    .table thead th {
        padding: 0.6rem 0.75rem;
        text-align: left;
        font-size: 0.65rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--text-tertiary);
        border-bottom: 1px solid var(--border-color);
    }

    .table tbody td {
        padding: 0.6rem 0.75rem;
        color: var(--text-secondary);
        vertical-align: middle;
        border-bottom: 1px solid var(--border-color);
    }

    .table thead th.col-total,
    .table tbody td.col-total {
        text-align: left;
    }

    .table tbody td.col-total {
        vertical-align: bottom;
        font-weight: 650;
        color: var(--text-primary);
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    .table tbody tr:hover td {
        background: var(--bg-secondary);
    }

    .badge {
        display: inline-block;
        padding: 0.125rem 0.5rem;
        border-radius: 4px;
        font-size: 0.65rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }

    .badge-success { background: rgba(34, 197, 94, 0.12); color: #16a34a; }
    .badge-warning { background: rgba(245, 158, 11, 0.12); color: #d97706; }
    .badge-danger { background: rgba(179, 42, 42, 0.12); color: #b32a2a; }
    .badge-info { background: rgba(59, 130, 246, 0.12); color: #2563eb; }

    .sale-party {
        display: flex;
        flex-direction: column;
        gap: 0.12rem;
        line-height: 1.25;
        min-width: 0;
    }
    .sale-party__name {
        font-size: 0.8125rem;
        font-weight: 650;
        color: var(--text-primary);
        letter-spacing: -0.01em;
    }
    .sale-party__code {
        display: inline-flex;
        align-items: center;
        width: fit-content;
        padding: 0.1rem 0.4rem;
        border-radius: 4px;
        font-size: 0.65rem;
        font-weight: 650;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        letter-spacing: 0.02em;
        color: var(--primary, #1E5DAD);
        background: color-mix(in srgb, var(--primary, #1E5DAD) 10%, transparent);
        border: 1px solid color-mix(in srgb, var(--primary, #1E5DAD) 18%, var(--border-color));
    }
    .sale-party__empty {
        font-size: 0.8125rem;
        color: var(--text-tertiary);
    }

    @media (max-width: 640px) {
        .stat-card { padding: 0.75rem 1rem; }
        .stat-card .stat-value { font-size: 1.25rem; }
        .stat-icon { width: 2rem; height: 2rem; }
        .stat-icon svg { width: 1.25rem; height: 1.25rem; }
        .table thead th, .table tbody td { padding: 0.4rem 0.5rem; font-size: 0.7rem; }
        .card { padding: 0.875rem; }
        .stats-grid {
            grid-template-columns: 1fr 1fr !important;
        }
        .btn-sm { padding: 0.2rem 0.5rem; font-size: 0.65rem; }
        .btn { padding: 0.35rem 0.75rem; font-size: 0.75rem; }
    }

    @media (max-width: 480px) {
        .stats-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        }
        .table thead th, .table tbody td {
            padding: 0.25rem 0.375rem;
            font-size: 0.6rem;
        }
    }
</style>
@endpush

@section('title', 'Ventes du jour')

@section('content')
@php
    $searchOpen = filled(request('search'));
    $displayedCount = ($productSales->count() ?? 0) + ($membershipSales->count() ?? 0);
    $listSubtitle = now()->format('d/m/Y')
        .' · '.$displayedCount.' affichée(s)'
        .(request('search') ? ' · N° « '.e(request('search')).' »' : '');
@endphp
<div class="space-y-4 sm:space-y-6">

    {{-- BANDEAU MOBILE --}}
    <div class="admin-page-header page-header md:hidden animate-fadeInUp">
        <div class="admin-mobile-page-head is-mobile-banner">
            <div class="admin-title-banner__text">
                <h1 class="page-title">Ventes du jour</h1>
                <p id="listSubtitleMobile" class="page-subtitle">{!! $listSubtitle !!}</p>
            </div>
            <div class="admin-title-banner__tools admin-title-banner__tools--daily-sales">
                <button type="button"
                        class="admin-banner-icon-btn{{ $searchOpen ? ' is-active' : '' }}"
                        data-admin-search-toggle="1"
                        aria-controls="adminSearchPanel"
                        aria-expanded="{{ $searchOpen ? 'true' : 'false' }}"
                        aria-label="Rechercher par N° commande">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </button>
                <a href="{{ route('cashier.pos') }}" class="btn btn-primary btn-sm btn-round-icon" title="Nouvelle vente" aria-label="Nouvelle vente">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                    </svg>
                </a>
            </div>
        </div>
        <div id="adminSearchPanel"
             class="admin-search-panel{{ $searchOpen ? ' is-open' : '' }}"
             data-admin-search-panel="1"
             aria-hidden="{{ $searchOpen ? 'false' : 'true' }}">
            <div class="search-wrapper admin-shop-search">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input type="text"
                       id="searchInput"
                       class="search-input"
                       placeholder="N° commande…"
                       autocomplete="off"
                       value="{{ request('search') }}">
            </div>
        </div>
    </div>

    {{-- EN-TÊTE DESKTOP --}}
    <div class="hidden md:flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl md:text-3xl font-bold text-[var(--text-primary)]">
                <svg class="inline-block w-6 h-6 text-[var(--primary)] mr-2 -mt-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2"/>
                </svg>
                Ventes du jour
            </h1>
            <p id="listSubtitle" class="text-sm sm:text-base text-[var(--text-secondary)] mt-0.5 sm:mt-1">
                {!! $listSubtitle !!}
            </p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <div class="header-search">
                <div class="search-wrapper">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input type="text"
                           id="searchInputDesktop"
                           class="search-input"
                           placeholder="N° commande…"
                           autocomplete="off"
                           value="{{ request('search') }}">
                </div>
            </div>
            <a href="{{ route('cashier.pos') }}" class="btn btn-primary btn-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                </svg>
                Nouvelle vente
            </a>
        </div>
    </div>

    {{-- STATISTIQUES --}}
    <div class="stats-grid grid grid-cols-2 md:grid-cols-4 gap-3 sm:gap-4">
        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="stat-label">Commandes</p>
                    <p class="stat-value text-[var(--primary)]">{{ $stats['total_orders'] ?? 0 }}</p>
                </div>
                <div class="stat-icon stat-icon-orders">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                    </svg>
                </div>
            </div>
        </div>

        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="stat-label">Total ventes</p>
                    <p class="stat-value text-[var(--ui-stat-success)]">${{ number_format($stats['total_amount'] ?? 0, 2) }}</p>
                    <p class="stat-label mt-1">Espèces ${{ number_format($stats['total_cash'] ?? 0, 2) }}</p>
                </div>
                <div class="stat-icon stat-icon-amount">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08.-402.2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
            </div>
        </div>

        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="stat-label">Moyenne</p>
                    <p class="stat-value text-[var(--ui-stat-accent)]">${{ number_format($stats['average_order'] ?? 0, 2) }}</p>
                </div>
                <div class="stat-icon stat-icon-average">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                    </svg>
                </div>
            </div>
        </div>

        <div class="stat-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="stat-label">Ventes / Adhésions</p>
                    <p class="stat-value text-[var(--ui-stat-info)]">
                        {{ $stats['pos_count'] ?? 0 }} / {{ $stats['mlm_count'] ?? 0 }}
                    </p>
                </div>
                <div class="stat-icon stat-icon-ratio">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    {{-- LISTE : ventes produits + adhésions --}}
    <div class="cashier-daily-split-grid">
        <div class="card cashier-daily-split">
            <h3 class="font-semibold text-[var(--text-primary)] text-sm sm:text-base mb-3">Ventes produits</h3>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>N° commande</th>
                            <th>Patient</th>
                            <th>Membre</th>
                            <th>Type</th>
                            <th class="col-total">Total</th>
                            <th>Paiement</th>
                            <th class="hidden sm:table-cell">Heure</th>
                        </tr>
                    </thead>
                    <tbody id="productTableBody">
                        @forelse($productSales ?? [] as $sale)
                            @php
                                $member = $sale->cashierSaleMember($sponsorsById ?? null);
                                $detailUrl = route('cashier.orders.show', $sale->id);
                            @endphp
                            <tr class="sale-row"
                                role="link"
                                tabindex="0"
                                data-href="{{ $detailUrl }}"
                                onclick="window.location.href=this.dataset.href"
                                onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();window.location.href=this.dataset.href}">
                                <td class="font-mono text-[var(--primary)] text-xs sm:text-sm">#{{ $sale->order_number }}</td>
                                <td>
                                    <div class="sale-party">
                                        <span class="sale-party__name">{{ $sale->cashierPatientName() }}</span>
                                    </div>
                                </td>
                                <td>
                                    <span class="sale-party__name">{{ \App\Models\Order::cashierPartyLabel($member) }}</span>
                                </td>
                                <td>
                                    @if($sale->source == 'pos')
                                        <span class="badge badge-source-pos">POS</span>
                                    @elseif($sale->source == 'mlm')
                                        <span class="badge badge-source-mlm">MLM</span>
                                    @else
                                        <span class="badge badge-info">{{ strtoupper($sale->source ?? 'N/A') }}</span>
                                    @endif
                                </td>
                                <td class="col-total">${{ number_format($sale->total, 2) }}</td>
                                <td>
                                    @if($sale->payment_method == 'cash')
                                        <span class="badge badge-success">Espèces</span>
                                    @elseif($sale->payment_method == 'mobile_money')
                                        <span class="badge badge-info">Mobile Money</span>
                                    @elseif($sale->payment_method == 'card')
                                        <span class="badge badge-info">Carte</span>
                                    @else
                                        <span class="badge badge-warning">{{ ucfirst(str_replace('_', ' ', $sale->payment_method ?? 'N/A')) }}</span>
                                    @endif
                                </td>
                                <td class="hidden sm:table-cell text-[var(--text-tertiary)] text-xs">
                                    {{ $sale->created_at->format('H:i') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-6 sm:py-8 text-[var(--text-tertiary)] text-sm sm:text-base">
                                    @if(request('search'))
                                        <p class="text-base font-medium">Aucune vente produit trouvée</p>
                                        <p class="text-sm text-[var(--text-tertiary)]">Aucun N° ne correspond à « {{ request('search') }} »</p>
                                    @else
                                        <p class="text-base font-medium">Aucune vente produit aujourd'hui</p>
                                        <p class="text-sm text-[var(--text-tertiary)]">Les ventes de la caisse apparaîtront ici</p>
                                        <a href="{{ route('cashier.pos') }}" class="btn btn-primary btn-sm mt-3">Faire une vente</a>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card cashier-daily-split">
            <h3 class="font-semibold text-[var(--text-primary)] text-sm sm:text-base mb-3">Adhésions</h3>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>N° commande</th>
                            <th>Membre</th>
                            <th>Parrain</th>
                            <th>Type</th>
                            <th class="col-total">Total</th>
                            <th>Paiement</th>
                            <th class="hidden sm:table-cell">Heure</th>
                        </tr>
                    </thead>
                    <tbody id="membershipTableBody">
                        @forelse($membershipSales ?? [] as $sale)
                            @php
                                $member = $sale->cashierAdhesionMember();
                                $parrain = $sale->cashierAdhesionParrain($sponsorsById ?? null);
                                $sponsorAmount = (float) ($sale->commissions ?? collect())->where('type', 'sponsor')->sum('amount');
                                $payoutMode = data_get($sale->metadata, 'sponsor_commission_payout', 'cash') === 'wallet' ? 'Portefeuille' : 'Espèces';
                                $detailUrl = route('cashier.orders.show', $sale->id);
                            @endphp
                            <tr class="sale-row"
                                role="link"
                                tabindex="0"
                                data-href="{{ $detailUrl }}"
                                onclick="window.location.href=this.dataset.href"
                                onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();window.location.href=this.dataset.href}">
                                <td class="font-mono text-[var(--primary)] text-xs sm:text-sm">#{{ $sale->order_number }}</td>
                                <td>
                                    <span class="sale-party__name">{{ \App\Models\Order::cashierPartyLabel($member) }}</span>
                                </td>
                                <td>
                                    <span class="sale-party__name">{{ \App\Models\Order::cashierPartyLabel($parrain) }}</span>
                                </td>
                                <td>
                                    <span class="badge-membership">Adhésion</span>
                                </td>
                                <td class="col-total">${{ number_format($sale->total, 2) }}</td>
                                <td>
                                    @if($sale->payment_method == 'cash')
                                        <span class="badge badge-success">Espèces</span>
                                    @elseif($sale->payment_method == 'mobile_money')
                                        <span class="badge badge-info">Mobile Money</span>
                                    @elseif($sale->payment_method == 'card')
                                        <span class="badge badge-info">Carte</span>
                                    @else
                                        <span class="badge badge-warning">{{ ucfirst(str_replace('_', ' ', $sale->payment_method ?? 'N/A')) }}</span>
                                    @endif
                                    @if($sponsorAmount > 0)
                                        <div class="text-xs text-[var(--text-tertiary)] mt-1">Commission {{ $payoutMode }}</div>
                                    @endif
                                </td>
                                <td class="hidden sm:table-cell text-[var(--text-tertiary)] text-xs">
                                    {{ $sale->created_at->format('H:i') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-6 sm:py-8 text-[var(--text-tertiary)] text-sm sm:text-base">
                                    @if(request('search'))
                                        <p class="text-base font-medium">Aucune adhésion trouvée</p>
                                        <p class="text-sm text-[var(--text-tertiary)]">Aucun N° ne correspond à « {{ request('search') }} »</p>
                                    @else
                                        <p class="text-base font-medium">Aucune adhésion aujourd'hui</p>
                                        <p class="text-sm text-[var(--text-tertiary)]">Les inscriptions membres apparaîtront ici</p>
                                        <a href="{{ route('cashier.members.create') }}" class="btn btn-primary btn-sm mt-3">Nouvelle adhésion</a>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
@include('cashier.partials.live-list-search', [
    'inputs' => ['searchInput', 'searchInputDesktop'],
    'replaceIds' => ['productTableBody', 'membershipTableBody', 'listSubtitle', 'listSubtitleMobile'],
])
@endpush