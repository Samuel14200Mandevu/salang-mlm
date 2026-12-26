{{-- resources/views/admin/orders/index.blade.php --}}
@extends('admin.layouts.app')

@push('styles')
<style>
[x-cloak] { display: none !important; }

.users-filter-menu {
    position: absolute;
    right: 0;
    top: calc(100% + 0.35rem);
    min-width: 12rem;
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 0.65rem;
    box-shadow: 0 10px 28px rgba(0, 0, 0, 0.12);
    padding: 0.35rem;
    z-index: 40;
}
.users-filter-menu a {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.5rem 0.65rem;
    border-radius: 0.45rem;
    font-size: 0.8125rem;
    color: var(--text-primary);
    text-decoration: none;
}
.users-filter-menu a:hover { background: var(--bg-secondary); }
.users-filter-menu a.is-active {
    background: color-mix(in srgb, var(--primary) 12%, transparent);
    color: var(--primary);
    font-weight: 600;
}
.users-filter-menu .filter-count {
    font-size: 0.65rem;
    font-weight: 700;
    color: var(--text-tertiary);
}
.users-filter-menu a.is-active .filter-count { color: var(--primary); }

.order-row {
    transition: background 0.1s ease;
}
.order-row:hover {
    background: var(--bg-hover);
}

.order-status {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.2rem 0.6rem;
    border-radius: 6px;
    font-size: 0.625rem;
    font-weight: 600;
    border: 1px solid transparent;
}
.order-status-pending {
    background: #FEF1E6;
    color: #A65A0E;
    border-color: #FADCB8;
}
.order-status-processing {
    background: #E8F0F8;
    color: #065F9C;
    border-color: #C8DCE8;
}
.order-status-completed {
    background: #E6F4EC;
    color: #1F7B4D;
    border-color: #B8DFCC;
}
.order-status-cancelled {
    background: #FDE8E8;
    color: #B32A2A;
    border-color: #F5C8C8;
}

.card-stats {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    padding: 0.875rem 1rem;
    transition: border-color 0.15s ease;
}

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

.btn-primary {
    background: var(--primary-navy);
    color: white;
    border-color: var(--primary-navy);
}
.btn-primary:hover {
    background: var(--primary-navy-dark);
    border-color: var(--primary-navy-dark);
}

.btn-success {
    background: #1F7B4D;
    color: white;
    border-color: #1F7B4D;
}
.btn-success:hover {
    background: #16633D;
    border-color: #16633D;
}

.btn-danger {
    background: #B32A2A;
    color: white;
    border-color: #B32A2A;
}
.btn-danger:hover {
    background: #8F2121;
    border-color: #8F2121;
}

.btn-outline {
    background: transparent;
    color: var(--text-primary);
    border-color: var(--border-color);
}
.btn-outline:hover {
    background: var(--bg-hover);
    border-color: var(--border-color);
}

.card {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    padding: 1.25rem;
}

.badge {
    display: inline-block;
    padding: 0.2rem 0.6rem;
    border-radius: 6px;
    font-size: 0.625rem;
    font-weight: 600;
    border: 1px solid transparent;
}
.badge-success {
    background: #E6F4EC;
    color: #1F7B4D;
    border-color: #B8DFCC;
}
.badge-warning {
    background: #FEF1E6;
    color: #A65A0E;
    border-color: #FADCB8;
}
.badge-danger {
    background: #FDE8E8;
    color: #B32A2A;
    border-color: #F5C8C8;
}
.badge-info {
    background: #E8EDF5;
    color: var(--primary-navy);
    border-color: #C8D4E3;
}
.badge-neutral {
    background: var(--bg-secondary);
    color: var(--text-secondary);
    border-color: var(--border-color);
}

.table-wrap { overflow-x: auto; }
.table { width: 100%; border-collapse: collapse; font-size: 0.875rem; }
.table thead th {
    padding: 0.5rem 0.75rem;
    text-align: left;
    font-size: 0.688rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-secondary);
    background: var(--bg-secondary);
    border-bottom: 2px solid var(--border-color);
}
.table tbody td {
    padding: 0.5rem 0.75rem;
    color: var(--text-primary);
    vertical-align: middle;
    border-bottom: 1px solid var(--border-light);
}
.table-striped tbody tr:nth-child(even) { background: var(--bg-secondary); }

.admin-orders-split {
    display: grid;
    grid-template-columns: 1fr;
    gap: 1rem;
}
.admin-orders-split .card {
    min-height: 12rem;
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

@keyframes fadeInUp {
    from { opacity: 0; transform: translateY(12px); }
    to { opacity: 1; transform: translateY(0); }
}
.animate-fadeInUp { animation: fadeInUp 0.3s ease forwards; }
.delay-1 { animation-delay: 0.05s; }
.delay-2 { animation-delay: 0.1s; }
.delay-3 { animation-delay: 0.15s; }
.delay-4 { animation-delay: 0.2s; }
.delay-5 { animation-delay: 0.25s; }

@media (max-width: 640px) {
    .header-search {
        width: 100%;
    }
    .header-search .search-wrapper {
        flex: 1;
    }
    .header-search .search-wrapper .search-input {
        width: 100%;
    }
    .header-search .search-wrapper .search-input:focus {
        width: 100%;
    }
    .table thead th, .table tbody td {
        padding: 0.375rem 0.5rem;
        font-size: 0.7rem;
    }
    .btn-sm {
        padding: 0.25rem 0.5rem;
        font-size: 0.65rem;
    }
    .card-stats {
        padding: 0.625rem;
    }
    .order-status {
        font-size: 0.55rem;
        padding: 0.1rem 0.4rem;
    }
    .card {
        padding: 0.875rem;
    }
    .stats-grid {
        grid-template-columns: 1fr 1fr !important;
    }
}

@media (max-width: 480px) {
    .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    }
}
</style>
@endpush

@section('content')
@php
    $statusFilter = request('status');
    $filterActive = filled($statusFilter);
    $statusLabels = [
        'pending' => 'En attente',
        'processing' => 'En traitement',
        'completed' => 'Terminées',
        'cancelled' => 'Annulées',
    ];
    $filterButtonLabel = $statusLabels[$statusFilter] ?? 'Filtrer';
    $filterQueryBase = array_filter(['search' => request('search')], fn ($v) => filled($v));
    $filterUrl = fn (array $overrides = []) => route('admin.orders.index', array_filter(
        array_merge($filterQueryBase, $overrides),
        fn ($v) => $v !== null && $v !== ''
    ));
    $searchOpen = filled(request('search'));
    $filteredOrdersTotal = (int) (optional($productOrders ?? null)->total() ?? 0)
        + (int) (optional($membershipOrders ?? null)->total() ?? 0);
    $subtitleBits = [$filteredOrdersTotal.' commandes'];
    if ($statusFilter && isset($statusLabels[$statusFilter])) {
        $subtitleBits[] = $statusLabels[$statusFilter];
    }
    if (request('search')) {
        $subtitleBits[] = '« '.request('search').' »';
    }
    $ordersSubtitle = implode(' · ', $subtitleBits);
@endphp

    {{-- Mobile : bandeau Commandes + outils (pas de relocation JS) --}}
    <div class="admin-page-header page-header md:hidden animate-fadeInUp">
        <div class="admin-mobile-page-head is-mobile-banner">
            <div class="admin-title-banner__text">
                <h1>Commandes</h1>
                <p id="adminOrdersSubtitleMobile">{{ $ordersSubtitle }}</p>
            </div>
            <div class="admin-title-banner__tools">
                <button type="button"
                        class="admin-banner-icon-btn{{ $searchOpen ? ' is-active' : '' }}"
                        data-admin-search-toggle="1"
                        aria-controls="adminOrdersSearchPanel"
                        aria-expanded="{{ $searchOpen ? 'true' : 'false' }}"
                        aria-label="Rechercher">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </button>

                <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false">
                    <button type="button"
                            @click="open = !open"
                            class="admin-banner-icon-btn{{ $filterActive ? ' is-active' : '' }}"
                            :aria-expanded="open"
                            aria-label="{{ $filterButtonLabel }}">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                        </svg>
                    </button>
                    <div x-show="open" x-cloak @click.outside="open = false" class="users-filter-menu">
                        <a href="{{ $filterUrl(['status' => null]) }}" class="{{ ! $filterActive ? 'is-active' : '' }}">
                            <span>Tous</span>
                            <span class="filter-count">{{ $totalOrders ?? 0 }}</span>
                        </a>
                        <a href="{{ $filterUrl(['status' => 'pending']) }}" class="{{ $statusFilter === 'pending' ? 'is-active' : '' }}">
                            <span>En attente</span>
                            <span class="filter-count">{{ $pendingCount ?? 0 }}</span>
                        </a>
                        <a href="{{ $filterUrl(['status' => 'processing']) }}" class="{{ $statusFilter === 'processing' ? 'is-active' : '' }}">
                            <span>En traitement</span>
                            <span class="filter-count">{{ $processingCount ?? 0 }}</span>
                        </a>
                        <a href="{{ $filterUrl(['status' => 'completed']) }}" class="{{ $statusFilter === 'completed' ? 'is-active' : '' }}">
                            <span>Terminées</span>
                            <span class="filter-count">{{ $completedCount ?? 0 }}</span>
                        </a>
                        <a href="{{ $filterUrl(['status' => 'cancelled']) }}" class="{{ $statusFilter === 'cancelled' ? 'is-active' : '' }}">
                            <span>Annulées</span>
                            <span class="filter-count">{{ $cancelledCount ?? 0 }}</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div id="adminOrdersSearchPanel"
             class="admin-search-panel{{ $searchOpen ? ' is-open' : '' }}"
             data-admin-search-panel="1"
             aria-hidden="{{ $searchOpen ? 'false' : 'true' }}">
            <div class="search-wrapper admin-shop-search">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input type="text"
                       id="searchInputMobile"
                       class="search-input"
                       placeholder="Rechercher une commande"
                       autocomplete="off"
                       value="{{ request('search') }}"
                       aria-label="Rechercher une commande">
            </div>
        </div>
    </div>

    {{-- Desktop : titre + recherche + filtres --}}
    <div class="admin-page-header page-header flex flex-wrap items-center justify-between gap-3 hidden md:flex animate-fadeInUp">
        <div class="admin-mobile-page-head">
            <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">Commandes</h1>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5" id="adminOrdersSubtitle">
                {{ $ordersSubtitle }}
            </p>
        </div>
        <div class="admin-page-header-actions flex items-center gap-2">
            <div class="header-search admin-search-full">
                <div class="search-wrapper">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input type="text"
                           id="searchInput"
                           class="search-input"
                           placeholder="Rechercher une commande"
                           autocomplete="off"
                           value="{{ request('search') }}"
                           aria-label="Rechercher une commande">
                    <button type="button" id="clearBtn" class="clear-btn {{ request('search') ? 'visible' : '' }}" title="Effacer" aria-label="Effacer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="relative shrink-0" x-data="{ open: false }" @keydown.escape.window="open = false">
                <button type="button"
                        @click="open = !open"
                        class="btn btn-outline btn-sm btn-round-icon {{ $filterActive ? 'border-[var(--primary)] text-[var(--primary)]' : '' }}"
                        :aria-expanded="open"
                        aria-haspopup="true"
                        title="{{ $filterButtonLabel }}"
                        aria-label="{{ $filterButtonLabel }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                    </svg>
                </button>
                <div x-show="open" x-cloak x-transition @click.outside="open = false" class="users-filter-menu">
                    <a href="{{ $filterUrl(['status' => null]) }}" class="{{ ! $filterActive ? 'is-active' : '' }}">
                        <span>Tous</span>
                        <span class="filter-count">{{ $totalOrders ?? 0 }}</span>
                    </a>
                    <a href="{{ $filterUrl(['status' => 'pending']) }}" class="{{ $statusFilter === 'pending' ? 'is-active' : '' }}">
                        <span>En attente</span>
                        <span class="filter-count">{{ $pendingCount ?? 0 }}</span>
                    </a>
                    <a href="{{ $filterUrl(['status' => 'processing']) }}" class="{{ $statusFilter === 'processing' ? 'is-active' : '' }}">
                        <span>En traitement</span>
                        <span class="filter-count">{{ $processingCount ?? 0 }}</span>
                    </a>
                    <a href="{{ $filterUrl(['status' => 'completed']) }}" class="{{ $statusFilter === 'completed' ? 'is-active' : '' }}">
                        <span>Terminées</span>
                        <span class="filter-count">{{ $completedCount ?? 0 }}</span>
                    </a>
                    <a href="{{ $filterUrl(['status' => 'cancelled']) }}" class="{{ $statusFilter === 'cancelled' ? 'is-active' : '' }}">
                        <span>Annulées</span>
                        <span class="filter-count">{{ $cancelledCount ?? 0 }}</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Statistics -->
    <div class="admin-kpi-rail stats-grid grid grid-cols-2 md:grid-cols-5 gap-2 sm:gap-3 animate-fadeInUp delay-1">
        <div class="card-stats">
            <p class="text-[10px] sm:text-xs text-[var(--text-secondary)] uppercase tracking-wider">Total</p>
            <p class="text-lg sm:text-xl font-bold text-[var(--primary-navy)]">{{ $totalOrders ?? 0 }}</p>
        </div>
        <div class="card-stats animate-fadeInUp delay-2">
            <p class="text-[10px] sm:text-xs text-[var(--text-secondary)] uppercase tracking-wider">En attente</p>
            <p class="text-lg sm:text-xl font-bold text-[var(--ui-stat-warning)]">{{ $pendingCount ?? 0 }}</p>
        </div>
        <div class="card-stats animate-fadeInUp delay-3 hidden md:block">
            <p class="text-[10px] sm:text-xs text-[var(--text-secondary)] uppercase tracking-wider">En traitement</p>
            <p class="text-lg sm:text-xl font-bold text-[var(--ui-stat-info)]">{{ $processingCount ?? 0 }}</p>
        </div>
        <div class="card-stats animate-fadeInUp delay-4">
            <p class="text-[10px] sm:text-xs text-[var(--text-secondary)] uppercase tracking-wider">Terminées</p>
            <p class="text-lg sm:text-xl font-bold text-[var(--ui-stat-success)]">{{ $completedCount ?? 0 }}</p>
        </div>
        <div class="card-stats animate-fadeInUp delay-5">
            <p class="text-[10px] sm:text-xs text-[var(--text-secondary)] uppercase tracking-wider">Annulées</p>
            <p class="text-lg sm:text-xl font-bold text-[var(--ui-stat-danger)]">{{ $cancelledCount ?? 0 }}</p>
        </div>
    </div>

    <div id="adminOrdersLists" class="admin-orders-split animate-fadeInUp delay-3">
        @include('admin.orders._mobile_list', [
            'productOrders' => $productOrders,
            'membershipOrders' => $membershipOrders,
            'sponsorsById' => $sponsorsById ?? collect(),
        ])

        <div class="card hidden md:block">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-semibold text-[var(--text-primary)] text-sm sm:text-base">Ventes produits</h3>
                <span class="badge badge-neutral text-[10px] sm:text-xs">{{ $productOrders->total() ?? 0 }} ventes</span>
            </div>
            <div class="table-wrap">
                <table class="table table-striped admin-table-desktop-only">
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
                    <tbody id="productOrdersTable">
                        @forelse($productOrders ?? [] as $order)
                            @php
                                $member = $order->cashierSaleMember($sponsorsById ?? null);
                            @endphp
                            <tr class="order-row cursor-pointer hover:bg-[var(--bg-secondary)]"
                                onclick="window.location='{{ route('admin.orders.show', $order) }}'">
                                <td class="text-[var(--text-secondary)] text-xs whitespace-nowrap">{{ $order->created_at->format('d/m/Y H:i') }}</td>
                                <td>
                                    <span class="font-mono font-semibold text-[var(--text-primary)] text-xs sm:text-sm">#{{ $order->order_number }}</span>
                                </td>
                                <td class="font-medium text-sm">{{ $order->cashierPatientName() }}</td>
                                <td class="font-medium text-sm">{{ \App\Models\Order::cashierPartyLabel($member) }}</td>
                                <td>
                                    @if($order->source === 'pos')
                                        <span class="badge badge-info">POS</span>
                                    @elseif($order->source === 'mlm')
                                        <span class="badge badge-success">MLM</span>
                                    @else
                                        <span class="badge badge-warning">{{ $order->source ?? 'N/A' }}</span>
                                    @endif
                                </td>
                                <td class="font-bold text-[var(--primary-navy)] text-sm">${{ number_format($order->total, 2) }}</td>
                                <td>
                                    <span class="order-status order-status-{{ $order->status }}">
                                        @if($order->status == 'pending') En attente
                                        @elseif($order->status == 'processing') En traitement
                                        @elseif($order->status == 'completed') Terminée
                                        @elseif($order->status == 'cancelled') Annulée
                                        @else {{ ucfirst($order->status) }}
                                        @endif
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-8 text-[var(--text-secondary)]">
                                    <p class="text-base font-medium">Aucune vente produit</p>
                                    <p class="text-sm text-[var(--text-tertiary)]">Les ventes apparaîtront ici</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($productOrders instanceof \Illuminate\Pagination\LengthAwarePaginator && $productOrders->hasPages())
                <x-salang-pagination :paginator="$productOrders" id="paginationContainer" class="mt-3 sm:mt-4 hidden md:block" />
            @endif
        </div>

        <div class="card hidden md:block">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-semibold text-[var(--text-primary)] text-sm sm:text-base">Adhésions</h3>
                <span class="badge badge-neutral text-[10px] sm:text-xs">{{ $membershipOrders->total() ?? 0 }} adhésions</span>
            </div>
            <div class="table-wrap">
                <table class="table table-striped admin-table-desktop-only">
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
                    <tbody id="membershipOrdersTable">
                        @forelse($membershipOrders ?? [] as $order)
                            @php
                                $member = $order->cashierAdhesionMember();
                                $parrain = $order->cashierAdhesionParrain($sponsorsById ?? null);
                            @endphp
                            <tr class="order-row cursor-pointer hover:bg-[var(--bg-secondary)]"
                                onclick="window.location='{{ route('admin.orders.show', $order) }}'">
                                <td class="text-[var(--text-secondary)] text-xs whitespace-nowrap">{{ $order->created_at->format('d/m/Y H:i') }}</td>
                                <td>
                                    <span class="font-mono font-semibold text-[var(--text-primary)] text-xs sm:text-sm">#{{ $order->order_number }}</span>
                                </td>
                                <td class="font-medium text-sm">{{ \App\Models\Order::cashierPartyLabel($member) }}</td>
                                <td class="font-medium text-sm">{{ \App\Models\Order::cashierPartyLabel($parrain) }}</td>
                                <td><span class="badge-membership">Adhésion</span></td>
                                <td class="font-bold text-[var(--primary-navy)] text-sm">${{ number_format($order->total, 2) }}</td>
                                <td>
                                    <span class="order-status order-status-{{ $order->status }}">
                                        @if($order->status == 'pending') En attente
                                        @elseif($order->status == 'processing') En traitement
                                        @elseif($order->status == 'completed') Terminée
                                        @elseif($order->status == 'cancelled') Annulée
                                        @else {{ ucfirst($order->status) }}
                                        @endif
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-8 text-[var(--text-secondary)]">
                                    <p class="text-base font-medium">Aucune adhésion</p>
                                    <p class="text-sm text-[var(--text-tertiary)]">Les inscriptions membres apparaîtront ici</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($membershipOrders instanceof \Illuminate\Pagination\LengthAwarePaginator && $membershipOrders->hasPages())
                <x-salang-pagination :paginator="$membershipOrders" id="membershipPaginationContainer" class="mt-3 sm:mt-4 hidden md:block" />
            @endif
        </div>
    </div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInputs = [
        document.getElementById('searchInput'),
        document.getElementById('searchInputMobile'),
    ].filter(Boolean);
    const clearBtn = document.getElementById('clearBtn');
    let searchTimeout;

    function currentStatus() {
        return new URL(window.location.href).searchParams.get('status') || '';
    }

    function syncSearchInputs(source, query) {
        searchInputs.forEach(function (other) {
            if (other !== source) {
                other.value = query;
            }
        });
        if (clearBtn) {
            clearBtn.classList.toggle('visible', query.length > 0);
        }
    }

    searchInputs.forEach(function (searchInput) {
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            const query = this.value.trim();
            syncSearchInputs(searchInput, query);
            searchTimeout = setTimeout(() => {
                fetchOrders(query, currentStatus());
            }, 300);
        });

        searchInput.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                this.value = '';
                syncSearchInputs(searchInput, '');
                fetchOrders('', currentStatus());
                this.blur();
            }
        });
    });

    // Focus avec la touche / (desktop)
    document.addEventListener('keydown', function(e) {
        if (e.key === '/' && !e.ctrlKey && !e.metaKey && !e.altKey) {
            const active = document.activeElement;
            if (active && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA' || active.tagName === 'SELECT')) {
                return;
            }
            const desktop = document.getElementById('searchInput');
            if (!desktop) return;
            e.preventDefault();
            desktop.focus();
            desktop.select();
        }
    });

    if (clearBtn) {
        clearBtn.addEventListener('click', function() {
            searchInputs.forEach(function (el) { el.value = ''; });
            clearBtn.classList.remove('visible');
            fetchOrders('', currentStatus());
            const desktop = document.getElementById('searchInput');
            if (desktop) desktop.focus();
        });
    }

    function fetchOrders(query, status) {
        const url = new URL(window.location.href);
        if (query) {
            url.searchParams.set('search', query);
        } else {
            url.searchParams.delete('search');
        }
        if (status) {
            url.searchParams.set('status', status);
        } else {
            url.searchParams.delete('status');
        }
        url.searchParams.set('page', '1');
        url.searchParams.delete('membership_page');

        const lists = document.getElementById('adminOrdersLists');
        if (!lists) return;

        lists.innerHTML = '<div class="admin-empty-state"><p>Recherche en cours…</p></div>';

        fetch(url.toString(), {
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(response => {
            if (!response.ok) throw new Error('Erreur réseau');
            return response.text();
        })
        .then(html => {
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');

            const newLists = doc.getElementById('adminOrdersLists');
            if (newLists) {
                lists.innerHTML = newLists.innerHTML;
            }

            const subtitle = document.getElementById('adminOrdersSubtitle');
            const newSubtitle = doc.getElementById('adminOrdersSubtitle');
            if (subtitle && newSubtitle) {
                subtitle.innerHTML = newSubtitle.innerHTML;
            }
            const subtitleMobile = document.getElementById('adminOrdersSubtitleMobile');
            const newSubtitleMobile = doc.getElementById('adminOrdersSubtitleMobile');
            if (subtitleMobile && newSubtitleMobile) {
                subtitleMobile.innerHTML = newSubtitleMobile.innerHTML;
            }

            updateStats(doc);
        })
        .catch(error => {
            console.error('Erreur de recherche:', error);
            lists.innerHTML = '<div class="admin-empty-state"><p>Une erreur est survenue lors de la recherche</p></div>';
        });
    }

    function updateStats(doc) {
        const statValues = doc.querySelectorAll('.card-stats .text-lg, .card-stats .text-xl');
        const currentStats = document.querySelectorAll('.card-stats .text-lg, .card-stats .text-xl');
        
        if (statValues.length === currentStats.length && statValues.length > 0) {
            statValues.forEach((stat, index) => {
                if (currentStats[index]) {
                    currentStats[index].textContent = stat.textContent;
                }
            });
        }
    }

    // Recharger les données lors du retour sur la page
    document.addEventListener('visibilitychange', function() {
        if (!document.hidden && searchInputs.length) {
            const currentQuery = (document.getElementById('searchInput') || searchInputs[0]).value.trim();
            if (!currentQuery) {
                fetchOrders('', currentStatus());
            }
        }
    });
});
</script>
@endpush
@endsection