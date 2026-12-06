@extends('admin.layouts.app')

@section('title', 'Pharmacie — Achats')

@push('styles')
@include('admin.pharmacy.partials.filter-menu-styles')
<style>
[x-cloak] { display: none !important; }

.order-row { transition: background 0.1s ease; }
.order-row:hover { background: var(--bg-hover); }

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
.order-status-pending { background: #FEF1E6; color: #A65A0E; border-color: #FADCB8; }
.order-status-processing { background: #E8F0F8; color: #065F9C; border-color: #C8DCE8; }
.order-status-completed { background: #E6F4EC; color: #1F7B4D; border-color: #B8DFCC; }

.card-stats {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    padding: 0.875rem 1rem;
}
.card {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    padding: 1.25rem;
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
.badge {
    display: inline-block;
    padding: 0.2rem 0.6rem;
    border-radius: 6px;
    font-size: 0.625rem;
    font-weight: 600;
}
.badge-neutral { background: var(--bg-secondary); color: var(--text-secondary); }

.header-search .search-wrapper { position: relative; }
.header-search .search-wrapper .search-input { padding-right: 2.25rem; }
.clear-btn {
    position: absolute;
    right: 0.5rem;
    top: 50%;
    transform: translateY(-50%);
    display: none;
    padding: 0.25rem;
    color: var(--text-tertiary);
    background: transparent;
    border: 0;
    cursor: pointer;
}
.clear-btn.visible { display: inline-flex; }
.clear-btn:hover { color: var(--text-primary); }
</style>
@endpush

@section('content')
@php
    $statusFilter = request('status');
    $filterActive = filled($statusFilter);
    $statusLabels = [
        'unpaid' => 'Impayés',
        'partial' => 'Partiels',
        'paid' => 'Payés',
    ];
    $filterButtonLabel = $statusLabels[$statusFilter] ?? 'Filtrer';
    $filterQueryBase = array_filter(['search' => request('search')], fn ($v) => filled($v));
    $filterUrl = fn (array $overrides = []) => route('admin.pharmacy.purchases.index', array_filter(
        array_merge($filterQueryBase, $overrides),
        fn ($v) => $v !== null && $v !== ''
    ));
    $searchOpen = filled(request('search'));
    $subtitleBits = [($purchases->total() ?? 0).' achats'];
    if ($statusFilter && isset($statusLabels[$statusFilter])) {
        $subtitleBits[] = $statusLabels[$statusFilter];
    }
    if (request('search')) {
        $subtitleBits[] = '« '.request('search').' »';
    }
    $purchasesSubtitle = implode(' · ', $subtitleBits);

    $statusClass = fn (string $status) => match ($status) {
        'paid' => 'completed',
        'partial' => 'processing',
        default => 'pending',
    };
@endphp

{{-- Mobile --}}
<div class="admin-page-header page-header md:hidden animate-fadeInUp">
    <div class="admin-mobile-page-head is-mobile-banner">
        <div class="admin-title-banner__text">
            <h1>Achats</h1>
            <p id="pharmacyPurchasesSubtitleMobile">{{ $purchasesSubtitle }}</p>
        </div>
        <div class="admin-title-banner__tools">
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
                @include('admin.pharmacy.partials.purchases-filter-menu')
            </div>

            <button type="button"
                    class="admin-banner-icon-btn{{ $searchOpen ? ' is-active' : '' }}"
                    data-admin-search-toggle="1"
                    aria-controls="pharmacyPurchasesSearchPanel"
                    aria-expanded="{{ $searchOpen ? 'true' : 'false' }}"
                    aria-label="Rechercher">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </button>

            <a href="{{ route('admin.pharmacy.purchases.create') }}"
               class="btn btn-primary btn-sm btn-round-icon"
               title="Nouvel achat"
               aria-label="Nouvel achat">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                </svg>
            </a>
            @include('admin.pharmacy.partials.nav', ['pharmacyBackClass' => 'admin-banner-icon-btn'])
        </div>
    </div>

    <div id="pharmacyPurchasesSearchPanel"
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
                   placeholder="Rechercher un achat"
                   autocomplete="off"
                   value="{{ request('search') }}"
                   aria-label="Rechercher un achat">
        </div>
    </div>
</div>

{{-- Desktop --}}
<div class="admin-page-header page-header flex flex-wrap items-center justify-between gap-3 hidden md:flex animate-fadeInUp">
    <div class="admin-mobile-page-head">
        <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">Achats fournisseurs</h1>
        <p class="text-sm text-[var(--text-secondary)] mt-0.5" id="pharmacyPurchasesSubtitle">{{ $purchasesSubtitle }}</p>
    </div>
    <div class="admin-page-header-actions flex items-center gap-2">
        <div class="pharmacy-header-tools">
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
                @include('admin.pharmacy.partials.purchases-filter-menu')
            </div>

            <div class="header-search pharmacy-header-search">
                <div class="search-wrapper">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input type="text"
                           id="searchInput"
                           class="search-input"
                           placeholder="Rechercher…"
                           autocomplete="off"
                           value="{{ request('search') }}"
                           aria-label="Rechercher un achat">
                    <button type="button" id="clearBtn" class="clear-btn {{ request('search') ? 'visible' : '' }}" title="Effacer" aria-label="Effacer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <a href="{{ route('admin.pharmacy.purchases.create') }}"
           class="btn btn-primary btn-sm btn-round-icon"
           title="Nouvel achat"
           aria-label="Nouvel achat">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
            </svg>
        </a>

        @include('admin.pharmacy.partials.nav')
    </div>
</div>

<div class="admin-kpi-rail stats-grid grid grid-cols-2 md:grid-cols-5 gap-2 sm:gap-3 animate-fadeInUp delay-1 mb-4">
    <div class="card-stats">
        <p class="text-[10px] sm:text-xs text-[var(--text-secondary)] uppercase tracking-wider">Total</p>
        <p class="text-lg sm:text-xl font-bold text-[var(--primary-navy)]">{{ $totalPurchases }}</p>
    </div>
    <div class="card-stats animate-fadeInUp delay-2">
        <p class="text-[10px] sm:text-xs text-[var(--text-secondary)] uppercase tracking-wider">Impayés</p>
        <p class="text-lg sm:text-xl font-bold text-[var(--ui-stat-warning)]">{{ $unpaidCount }}</p>
    </div>
    <div class="card-stats animate-fadeInUp delay-3">
        <p class="text-[10px] sm:text-xs text-[var(--text-secondary)] uppercase tracking-wider">Partiels</p>
        <p class="text-lg sm:text-xl font-bold text-[var(--ui-stat-info)]">{{ $partialCount }}</p>
    </div>
    <div class="card-stats animate-fadeInUp delay-4">
        <p class="text-[10px] sm:text-xs text-[var(--text-secondary)] uppercase tracking-wider">Payés</p>
        <p class="text-lg sm:text-xl font-bold text-[var(--ui-stat-success)]">{{ $paidCount }}</p>
    </div>
    <div class="card-stats animate-fadeInUp delay-5">
        <p class="text-[10px] sm:text-xs text-[var(--text-secondary)] uppercase tracking-wider">Dettes</p>
        <p class="text-lg sm:text-xl font-bold text-[var(--primary-navy)]">{{ number_format($debtTotal, 2) }} $</p>
    </div>
</div>

@include('admin.pharmacy.purchases._mobile_list', ['purchases' => $purchases])

@if($purchases instanceof \Illuminate\Pagination\LengthAwarePaginator && $purchases->hasPages())
    <x-salang-pagination :paginator="$purchases" id="paginationContainerMobile" class="md:hidden" />
@endif

<div class="card animate-fadeInUp delay-3 hidden md:block">
    <div class="flex items-center justify-between mb-3">
        <h3 class="font-semibold text-[var(--text-primary)] text-sm sm:text-base">Achats</h3>
        <span class="badge badge-neutral text-[10px] sm:text-xs">{{ $purchases->total() }} achats</span>
    </div>

    <div class="table-wrap">
        <table class="table table-striped admin-table-desktop-only">
            <thead>
                <tr>
                    <th>Facture</th>
                    <th>Fournisseur</th>
                    <th class="hidden sm:table-cell">Date</th>
                    <th class="hidden sm:table-cell">Lignes</th>
                    <th class="text-right">Total</th>
                    <th class="text-right hidden md:table-cell">Payé</th>
                    <th>Statut</th>
                </tr>
            </thead>
            <tbody id="purchasesTable">
                @forelse($purchases as $purchase)
                    <tr class="order-row cursor-pointer"
                        onclick="window.location='{{ route('admin.pharmacy.purchases.show', $purchase) }}'">
                        <td>
                            <span class="font-mono font-semibold text-[var(--text-primary)] text-xs sm:text-sm">
                                {{ $purchase->invoice_number ?: '#'.$purchase->id }}
                            </span>
                        </td>
                        <td class="font-medium text-sm">{{ $purchase->supplier?->name ?? '—' }}</td>
                        <td class="hidden sm:table-cell text-[var(--text-secondary)] text-xs sm:text-sm">
                            {{ $purchase->purchased_at->format('d/m/Y') }}
                        </td>
                        <td class="hidden sm:table-cell text-[var(--text-secondary)] text-xs sm:text-sm">
                            {{ $purchase->items->count() }} ligne(s)
                        </td>
                        <td class="text-right font-bold text-[var(--primary-navy)] text-sm">
                            {{ number_format($purchase->total_amount, 2) }} $
                        </td>
                        <td class="text-right hidden md:table-cell text-sm text-[var(--text-secondary)]">
                            {{ number_format($purchase->paid_amount, 2) }} $
                        </td>
                        <td>
                            <span class="order-status order-status-{{ $statusClass($purchase->status) }}">
                                {{ $purchase->statusLabel() }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-8 text-[var(--text-secondary)]">
                            <p class="text-base sm:text-lg font-medium">Aucun achat</p>
                            <p class="text-sm text-[var(--text-tertiary)] mb-3">Les réceptions fournisseurs apparaîtront ici</p>
                            <a href="{{ route('admin.pharmacy.purchases.create') }}" class="btn btn-primary btn-sm">Nouvel achat</a>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <x-salang-pagination :paginator="$purchases" id="paginationContainer" class="mt-3 sm:mt-4" />
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInputs = [
        document.getElementById('searchInput'),
        document.getElementById('searchInputMobile'),
    ].filter(Boolean);
    const clearBtn = document.getElementById('clearBtn');
    let searchTimeout;

    function goSearch(query) {
        const url = new URL(window.location.href);
        if (query) url.searchParams.set('search', query);
        else url.searchParams.delete('search');
        url.searchParams.set('page', '1');
        window.location.href = url.toString();
    }

    function sync(source, query) {
        searchInputs.forEach(function (other) {
            if (other !== source) other.value = query;
        });
        if (clearBtn) clearBtn.classList.toggle('visible', query.length > 0);
    }

    searchInputs.forEach(function (input) {
        input.addEventListener('input', function () {
            const query = this.value.trim();
            sync(input, query);
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(function () { goSearch(query); }, 300);
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                this.value = '';
                sync(input, '');
                goSearch('');
            }
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(searchTimeout);
                goSearch(this.value.trim());
            }
        });
    });

    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            searchInputs.forEach(function (el) { el.value = ''; });
            clearBtn.classList.remove('visible');
            goSearch('');
        });
    }
});
</script>
@endpush
@endsection
