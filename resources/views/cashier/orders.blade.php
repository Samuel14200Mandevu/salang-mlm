{{-- resources/views/cashier/orders.blade.php --}}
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

    .stat-card .stat-icon {
        width: 2.5rem;
        height: 2.5rem;
        border-radius: var(--radius-md, 8px);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .stat-icon-sales { background: rgba(34, 197, 94, 0.10); color: #22c55e; }
    .stat-icon-orders { background: rgba(30, 93, 173, 0.10); color: var(--primary); }
    .stat-icon-customers { background: rgba(245, 166, 35, 0.12); color: var(--color-accent-600); }
    .stat-icon-pending { background: rgba(179, 42, 42, 0.10); color: #b32a2a; }

    .stat-value {
        font-size: 1.5rem;
        font-weight: 700;
        line-height: 1.2;
    }

    .stat-label {
        font-size: 0.65rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--text-tertiary);
    }

    .stat-card .stat-detail {
        font-size: 0.625rem;
        color: var(--text-tertiary);
        margin-top: 0.5rem;
        padding-top: 0.5rem;
        border-top: 1px solid var(--border-color);
        display: flex;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 0.25rem;
    }

    .cashier-orders-recent-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1rem;
    }
    @media (min-width: 768px) {
        .cashier-orders-recent-grid {
            gap: 1.25rem;
        }
    }
    .cashier-orders-recent {
        display: flex;
        flex-direction: column;
        min-height: 14rem;
    }
    .cashier-orders-recent .table-wrap {
        flex: 1 1 auto;
        min-height: 0;
        overflow: auto;
    }
    .cashier-orders-recent .table-wrap tbody td[colspan] {
        height: 8rem;
        vertical-align: middle;
    }

    .order-row {
        cursor: pointer;
    }
    .order-row:focus-visible {
        outline: 2px solid color-mix(in srgb, var(--primary) 45%, transparent);
        outline-offset: -2px;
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
        text-align: left;
        padding: 0.6rem 0.75rem;
        font-weight: 600;
        font-size: 0.65rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--text-tertiary);
        border-bottom: 1px solid var(--border-color);
    }

    .table tbody td {
        padding: 0.6rem 0.75rem;
        border-bottom: 1px solid var(--border-color);
        color: var(--text-secondary);
        vertical-align: middle;
    }

    .table tbody tr:last-child td {
        border-bottom: none;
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

    .badge-success {
        background: rgba(34, 197, 94, 0.12);
        color: #16a34a;
    }

    .badge-warning {
        background: rgba(245, 158, 11, 0.12);
        color: #d97706;
    }

    .badge-danger {
        background: rgba(179, 42, 42, 0.12);
        color: #b32a2a;
    }

    .badge-info {
        background: rgba(30, 93, 173, 0.10);
        color: var(--primary);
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

    /* ===== BOUTONS ===== */
    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        padding: 0.5rem 1.25rem;
        border-radius: 8px;
        font-weight: 500;
        font-size: 0.813rem;
        transition: background 0.15s ease, border-color 0.15s ease;
        cursor: pointer;
        border: 1px solid transparent;
        text-decoration: none;
    }
    .btn-sm { padding: 0.25rem 0.75rem; font-size: 0.75rem; }
    .btn-md { padding: 0.5rem 1.25rem; font-size: 0.813rem; }
    .btn-xs { padding: 0.15rem 0.5rem; font-size: 0.65rem; }

    .btn-primary {
        background: var(--primary);
        color: white;
        border-color: var(--primary);
    }
    .btn-primary:hover {
        background: var(--primary-hover, #134178);
        border-color: var(--primary-hover, #134178);
    }

    .btn-outline {
        background: transparent;
        color: var(--text-primary);
        border-color: var(--border-color);
    }
    .btn-outline:hover {
        background: var(--bg-secondary);
        border-color: var(--border-color);
    }

    /* ===== RECHERCHE ===== */
    .header-search .search-wrapper {
        position: relative;
    }

    .header-search .search-wrapper .search-input {
        padding: 0.375rem 0.75rem 0.375rem 2.25rem;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        background: var(--bg-card);
        color: var(--text-primary);
        font-size: 0.813rem;
        width: 220px;
        transition: border-color 0.15s ease, width 0.2s ease;
        outline: none;
    }

    .header-search .search-wrapper .search-input:focus {
        border-color: var(--primary);
        width: 280px;
    }

    .header-search .search-wrapper .search-input::placeholder {
        color: var(--text-tertiary);
    }

    /* ===== FILTRES ===== */
    .filter-section {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        align-items: center;
    }

    .filter-section select,
    .filter-section input[type="text"]:not(.search-input),
    .filter-section input[type="date"] {
        padding: 0.375rem 0.75rem;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        background: var(--bg-card);
        color: var(--text-primary);
        font-size: 0.813rem;
        flex: 1;
        min-width: 120px;
        transition: border-color 0.15s ease;
        outline: none;
    }

    .filter-section select:focus,
    .filter-section input[type="text"]:not(.search-input):focus,
    .filter-section input[type="date"]:focus {
        border-color: var(--primary);
    }

    .filter-section .btn-filter {
        padding: 0.375rem 1.5rem;
        background: var(--primary);
        color: white;
        border: none;
        border-radius: 8px;
        font-weight: 500;
        font-size: 0.813rem;
        cursor: pointer;
        transition: background 0.15s ease;
    }
    .filter-section .btn-filter:hover {
        background: var(--primary-hover, #134178);
    }

    .filter-section .btn-reset {
        padding: 0.375rem 1.5rem;
        background: transparent;
        color: var(--text-secondary);
        border: 1px solid var(--border-color);
        border-radius: 8px;
        font-weight: 500;
        font-size: 0.813rem;
        cursor: pointer;
        transition: background 0.15s ease;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
    }
    .filter-section .btn-reset:hover {
        background: var(--bg-secondary);
    }

    /* ===== RESPONSIVE ===== */
    @media (max-width: 640px) {
        .header-search .search-wrapper .search-input {
            width: 100%;
        }
        .header-search .search-wrapper .search-input:focus {
            width: 100%;
        }
        .filter-section {
            flex-direction: column;
        }
        .filter-section select,
        .filter-section input[type="text"]:not(.search-input),
        .filter-section input[type="date"],
        .filter-section button {
            width: 100%;
            min-width: unset;
        }
        .table thead th, .table tbody td {
            padding: 0.375rem 0.5rem;
            font-size: 0.7rem;
        }
        .btn-sm {
            padding: 0.25rem 0.5rem;
            font-size: 0.65rem;
        }
        .btn-xs {
            padding: 0.15rem 0.375rem;
            font-size: 0.6rem;
        }
        .badge {
            font-size: 0.6rem;
            padding: 0.125rem 0.5rem;
        }
        .stat-card { padding: 0.75rem 1rem; }
        .stat-value { font-size: 1.25rem; }
        .table thead th, .table tbody td { padding: 0.4rem 0.5rem; font-size: 0.7rem; }
        .stats-grid {
            grid-template-columns: 1fr 1fr !important;
        }
    }

    @media (max-width: 480px) {
        .stat-value { font-size: 1rem; }
        .stat-card { padding: 0.5rem 0.75rem; }
        .stat-card .stat-icon { width: 2rem; height: 2rem; }
        .stat-card .stat-icon svg { width: 1.25rem; height: 1.25rem; }
        .table thead th, .table tbody td {
            padding: 0.25rem 0.375rem;
            font-size: 0.6rem;
        }
    }
</style>
@endpush

@section('title', 'Commandes')

@section('content')
@php
    $ordersTotal = (int) (optional($productOrders ?? null)->total() ?? 0)
        + (int) (optional($membershipOrders ?? null)->total() ?? 0);
    $ordersSubtitleHtml = $ordersTotal . ' commandes'
        . (request('search')
            ? ' <span class="text-xs opacity-90">· Résultats pour "' . e(request('search')) . '"</span>'
            : '');
    $searchOpen = filled(request('search'));
    $orderStatusMap = [
        'completed' => ['label' => 'Terminée', 'class' => 'badge-success'],
        'pending' => ['label' => 'En attente', 'class' => 'badge-warning'],
        'cancelled' => ['label' => 'Annulée', 'class' => 'badge-danger'],
        'processing' => ['label' => 'En cours', 'class' => 'badge-info'],
    ];
@endphp
<div class="space-y-4 sm:space-y-6">

    {{-- BANDEAU MOBILE : loupe + Commissions + Nouvelle vente dans le div --}}
    <div class="admin-page-header page-header md:hidden animate-fadeInUp">
        <div class="admin-mobile-page-head is-mobile-banner">
            <div class="admin-title-banner__text">
                <h1 class="page-title">Commandes</h1>
                <p class="page-subtitle">{!! $ordersSubtitleHtml !!}</p>
            </div>
            <div class="admin-title-banner__tools admin-title-banner__tools--orders-index">
                <button type="button"
                        class="admin-banner-icon-btn{{ $searchOpen ? ' is-active' : '' }}"
                        data-admin-search-toggle="1"
                        aria-controls="adminSearchPanel"
                        aria-expanded="{{ $searchOpen ? 'true' : 'false' }}"
                        aria-label="Rechercher">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </button>
                <a href="{{ route('cashier.commissions') }}" class="btn btn-outline btn-sm btn-round-icon" title="Commissions" aria-label="Commissions">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402 2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </a>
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
                       placeholder="Rechercher une commande"
                       autocomplete="off"
                       value="{{ request('search') }}">
            </div>
        </div>
    </div>

    {{-- EN-TÊTE DESKTOP --}}
    <div class="hidden md:flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">
                <svg class="inline-block w-6 h-6 text-[var(--primary)] mr-2 -mt-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
                Commandes
            </h1>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">
                {!! $ordersSubtitleHtml !!}
            </p>
        </div>
        <div class="flex items-center gap-2">
            <div class="header-search">
                <div class="search-wrapper">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input type="text"
                           id="searchInputDesktop"
                           class="search-input"
                           placeholder="Rechercher une commande"
                           autocomplete="off"
                           value="{{ request('search') }}">
                </div>
            </div>
            <a href="{{ route('cashier.commissions') }}" class="btn btn-outline btn-sm sm:btn-md">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402 2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                Commissions
            </a>
            <a href="{{ route('cashier.pos') }}" class="btn btn-primary btn-sm sm:btn-md">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                </svg>
                Nouvelle vente
            </a>
        </div>
    </div>

    {{-- STATISTIQUES — clés contrôleur : pos_count / mlm_count / pending --}}
    <div class="admin-kpi-rail grid grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-3">
        <div class="stat-card">
            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="stat-label">Total</p>
                    <p class="stat-value text-[var(--primary)]" id="kpi-total">{{ $ordersTotal }}</p>
                </div>
                <div class="stat-icon stat-icon-orders">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                    </svg>
                </div>
            </div>
            <div class="stat-detail">
                <span>Commandes</span>
                <span>Toutes</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="stat-label">POS</p>
                    <p class="stat-value text-[var(--ui-stat-success)]" id="kpi-pos">{{ $stats['pos_count'] ?? 0 }}</p>
                </div>
                <div class="stat-icon stat-icon-sales">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402 2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
            </div>
            <div class="stat-detail">
                <span>Ventes</span>
                <span>Produits</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="stat-label">MLM</p>
                    <p class="stat-value text-[var(--color-accent-600)]" id="kpi-mlm">{{ $stats['mlm_count'] ?? 0 }}</p>
                </div>
                <div class="stat-icon stat-icon-customers">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                    </svg>
                </div>
            </div>
            <div class="stat-detail">
                <span>Commandes</span>
                <span>Membres</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="stat-label">En attente</p>
                    <p class="stat-value text-[var(--ui-stat-danger)]" id="kpi-pending">{{ $stats['pending'] ?? 0 }}</p>
                </div>
                <div class="stat-icon stat-icon-pending">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
            </div>
            <div class="stat-detail">
                <span>Commandes</span>
                <span>À traiter</span>
            </div>
        </div>
    </div>

    <div class="cashier-orders-recent-grid animate-fadeInUp">
    @if(!empty($showProducts))
        <div class="card p-3 sm:p-4 cashier-orders-recent">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-3 shrink-0">
                <h3 class="font-semibold text-[var(--text-primary)] text-sm sm:text-base">Ventes produits</h3>
            </div>
            <div class="table-wrap" id="tableContainer">
                <table class="table table-striped" id="ordersTable">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>N° commande</th>
                            <th>Patient</th>
                            <th>Membre</th>
                            <th>Type</th>
                            <th>Montant</th>
                            <th>Statut</th>
                        </tr>
                    </thead>
                    <tbody id="tableBody">
                        @forelse($productOrders ?? [] as $order)
                            @php
                                $member = $order->cashierSaleMember($sponsorsById ?? null);
                                $detailUrl = route('cashier.orders.show', $order->id);
                                $status = $orderStatusMap[$order->status] ?? ['label' => $order->status, 'class' => 'badge-info'];
                            @endphp
                            <tr class="order-row cursor-pointer hover:bg-[var(--bg-secondary)]"
                                role="link"
                                tabindex="0"
                                data-href="{{ $detailUrl }}"
                                onclick="window.location.href=this.dataset.href"
                                onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();window.location.href=this.dataset.href}">
                                <td class="text-[var(--text-tertiary)] text-xs whitespace-nowrap" data-label="Date">
                                    {{ $order->created_at->format('d/m/Y H:i') }}
                                </td>
                                <td class="font-mono text-[var(--primary)] text-xs sm:text-sm" data-label="N° commande">#{{ $order->order_number }}</td>
                                <td class="text-sm font-semibold text-[var(--text-primary)]" data-label="Patient">{{ $order->cashierPatientName() }}</td>
                                <td class="text-sm font-semibold text-[var(--text-primary)]" data-label="Membre">
                                    {{ \App\Models\Order::cashierPartyLabel($member) }}
                                </td>
                                <td data-label="Type">
                                    @if($order->source === 'pos')
                                        <span class="badge badge-info">POS</span>
                                    @elseif($order->source === 'mlm')
                                        <span class="badge badge-success">MLM</span>
                                    @else
                                        <span class="badge badge-warning">{{ $order->source ?? 'N/A' }}</span>
                                    @endif
                                </td>
                                <td class="font-semibold text-sm text-[var(--text-primary)]" data-label="Montant">${{ number_format($order->total, 2) }}</td>
                                <td data-label="Statut">
                                    <span class="badge {{ $status['class'] }}">{{ $status['label'] }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-8 text-[var(--text-secondary)]" data-label="">
                                    <div class="w-full text-center">
                                        <p class="text-base font-medium text-[var(--text-primary)]">Aucune vente produit</p>
                                        <p class="text-sm text-[var(--text-tertiary)] mt-1">Les ventes apparaîtront ici</p>
                                        <a href="{{ route('cashier.pos') }}" class="btn btn-primary btn-sm mt-3">Faire une vente</a>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if(isset($productOrders) && $productOrders->hasPages())
                <div class="mt-3">
                    <x-salang-pagination :paginator="$productOrders" />
                </div>
            @endif
        </div>
    @endif

    @if(!empty($showMemberships))
        <div class="card p-3 sm:p-4 cashier-orders-recent">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-3 shrink-0">
                <h3 class="font-semibold text-[var(--text-primary)] text-sm sm:text-base">Adhésions</h3>
            </div>
            <div class="table-wrap">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>N° commande</th>
                            <th>Membre</th>
                            <th>Parrain</th>
                            <th>Type</th>
                            <th>Montant</th>
                            <th>Statut</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($membershipOrders ?? [] as $order)
                            @php
                                $member = $order->cashierAdhesionMember();
                                $parrain = $order->cashierAdhesionParrain($sponsorsById ?? null);
                                $detailUrl = route('cashier.orders.show', $order->id);
                                $status = $orderStatusMap[$order->status] ?? ['label' => $order->status, 'class' => 'badge-info'];
                            @endphp
                            <tr class="order-row cursor-pointer hover:bg-[var(--bg-secondary)]"
                                role="link"
                                tabindex="0"
                                data-href="{{ $detailUrl }}"
                                onclick="window.location.href=this.dataset.href"
                                onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();window.location.href=this.dataset.href}">
                                <td class="text-[var(--text-tertiary)] text-xs whitespace-nowrap" data-label="Date">
                                    {{ $order->created_at->format('d/m/Y H:i') }}
                                </td>
                                <td class="font-mono text-[var(--primary)] text-xs sm:text-sm" data-label="N° commande">#{{ $order->order_number }}</td>
                                <td class="text-sm font-semibold text-[var(--text-primary)]" data-label="Membre">
                                    {{ \App\Models\Order::cashierPartyLabel($member) }}
                                </td>
                                <td class="text-sm font-semibold text-[var(--text-primary)]" data-label="Parrain">
                                    {{ \App\Models\Order::cashierPartyLabel($parrain) }}
                                </td>
                                <td data-label="Type">
                                    <span class="badge-membership">Adhésion</span>
                                </td>
                                <td class="font-semibold text-sm text-[var(--text-primary)]" data-label="Montant">${{ number_format($order->total, 2) }}</td>
                                <td data-label="Statut">
                                    <span class="badge {{ $status['class'] }}">{{ $status['label'] }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-8 text-[var(--text-secondary)]" data-label="">
                                    <div class="w-full text-center">
                                        <p class="text-base font-medium text-[var(--text-primary)]">Aucune adhésion</p>
                                        <p class="text-sm text-[var(--text-tertiary)] mt-1">Les inscriptions membres apparaîtront ici</p>
                                        <a href="{{ route('cashier.members.create') }}" class="btn btn-primary btn-sm mt-3">Nouvelle adhésion</a>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if(isset($membershipOrders) && $membershipOrders->hasPages())
                <div class="mt-3">
                    <x-salang-pagination :paginator="$membershipOrders" />
                </div>
            @endif
        </div>
    @endif
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInputs = [
        document.getElementById('searchInput'),
        document.getElementById('searchInputDesktop'),
    ].filter(Boolean);
    let searchTimeout;

    function syncSearchInputs(value, source) {
        searchInputs.forEach((input) => {
            if (input !== source) {
                input.value = value;
            }
        });
    }

    function goSearch(query) {
        const url = new URL(window.location.href);
        if (query) {
            url.searchParams.set('search', query);
        } else {
            url.searchParams.delete('search');
        }
        url.searchParams.set('page', '1');
        url.searchParams.delete('membership_page');
        window.location.href = url.toString();
    }

    searchInputs.forEach((input) => {
        input.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            syncSearchInputs(this.value, this);
            const query = this.value.trim();
            searchTimeout = setTimeout(() => goSearch(query), 500);
        });
    });
});
</script>
@endpush
@endsection