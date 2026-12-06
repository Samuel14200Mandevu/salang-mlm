@extends('admin.layouts.app')

@section('title', 'Pharmacie — Caisse')

@push('styles')
@include('admin.pharmacy.partials.filter-menu-styles')
<style>
[x-cloak] { display: none !important; }
.stat-card { background:var(--bg-card); border:1px solid var(--border-color); border-radius:8px; padding:1rem 1.25rem; }
.stat-label { font-size:0.65rem; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:var(--text-tertiary); }
.stat-value { font-size:1.35rem; font-weight:700; line-height:1.2; }
.card { background:var(--bg-card); border:1px solid var(--border-color); border-radius:10px; padding:1.25rem; }
.table-wrap { overflow-x:auto; }
.table { width:100%; border-collapse:collapse; font-size:0.875rem; }
.table thead th { padding:0.5rem 0.75rem; text-align:left; font-size:0.688rem; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:var(--text-secondary); background:var(--bg-secondary); border-bottom:2px solid var(--border-color); }
.table tbody td { padding:0.5rem 0.75rem; border-bottom:1px solid var(--border-light); }
.badge { display:inline-block; padding:0.2rem 0.55rem; border-radius:6px; font-size:0.625rem; font-weight:600; background:var(--bg-secondary); color:var(--text-secondary); }
</style>
@endpush

@section('content')
@php
    $searchOpen = filled(request('search'));
    $filterActive = filled(request('category')) || filled(request('date_from')) || filled(request('date_to'));
    $subtitle = ($entries->total() ?? 0).' mouvement(s)'
        .(request('search') ? ' · « '.e(request('search')).' »' : '');
    $filterQueryBase = array_filter([
        'search' => request('search'),
        'category' => request('category'),
        'date_from' => request('date_from'),
        'date_to' => request('date_to'),
    ], fn ($v) => filled($v));
    $filterUrl = fn (array $o = []) => route('admin.pharmacy.cash.index', array_filter(
        array_merge($filterQueryBase, $o),
        fn ($v) => $v !== null && $v !== ''
    ));
@endphp

<div class="admin-page-header page-header md:hidden animate-fadeInUp">
    <div class="admin-mobile-page-head is-mobile-banner">
        <div class="admin-title-banner__text">
            <h1>Caisse</h1>
            <p class="page-subtitle">{!! $subtitle !!}</p>
        </div>
        <div class="admin-title-banner__tools">
            <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false">
                <button type="button" @click="open = !open" class="admin-banner-icon-btn{{ $filterActive ? ' is-active' : '' }}" :aria-expanded="open" aria-label="Filtrer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                </button>
                @include('admin.pharmacy.partials.cash-filter-menu')
            </div>
            <button type="button" class="admin-banner-icon-btn{{ $searchOpen ? ' is-active' : '' }}" data-admin-search-toggle="1" aria-controls="pharmacyCashSearchPanel" aria-expanded="{{ $searchOpen ? 'true' : 'false' }}" aria-label="Rechercher">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </button>
            <a href="{{ route('admin.pharmacy.cash.create') }}" class="btn btn-primary btn-sm btn-round-icon" title="Nouveau mouvement" aria-label="Nouveau mouvement">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
            </a>
            @include('admin.pharmacy.partials.nav', ['pharmacyBackClass' => 'admin-banner-icon-btn'])
        </div>
    </div>
    <div id="pharmacyCashSearchPanel" class="admin-search-panel{{ $searchOpen ? ' is-open' : '' }}" data-admin-search-panel="1" aria-hidden="{{ $searchOpen ? 'false' : 'true' }}">
        <div class="search-wrapper admin-shop-search">
            <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text" id="searchInputMobile" class="search-input" placeholder="Rechercher un mouvement" value="{{ request('search') }}" autocomplete="off">
        </div>
    </div>
</div>

<div class="admin-page-header page-header flex flex-wrap items-center justify-between gap-3 hidden md:flex animate-fadeInUp">
    <div>
        <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">Caisse pharmacie</h1>
        <p class="text-sm text-[var(--text-secondary)] mt-0.5">{!! $subtitle !!}</p>
    </div>
    <div class="admin-page-header-actions flex items-center gap-2 flex-wrap">
        <div class="pharmacy-header-tools">
            <div class="relative shrink-0" x-data="{ open: false }" @keydown.escape.window="open = false">
                <button type="button"
                        @click="open = !open"
                        class="btn btn-outline btn-sm btn-round-icon {{ $filterActive ? 'border-[var(--primary)] text-[var(--primary)]' : '' }}"
                        title="Filtrer"
                        aria-label="Filtrer"
                        :aria-expanded="open">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                </button>
                @include('admin.pharmacy.partials.cash-filter-menu')
            </div>
            <div class="header-search pharmacy-header-search">
                <div class="search-wrapper">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" id="searchInput" class="search-input" placeholder="Rechercher…" value="{{ request('search') }}" autocomplete="off" aria-label="Rechercher un mouvement">
                </div>
            </div>
        </div>
        <a href="{{ route('admin.pharmacy.cash.create') }}" class="btn btn-primary btn-sm btn-round-icon" title="Nouveau mouvement" aria-label="Nouveau mouvement">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
        </a>
        @include('admin.pharmacy.partials.nav')
    </div>
</div>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
    <div class="stat-card"><p class="stat-label">Fond de caisse</p><p class="stat-value">{{ number_format($stats['float'], 2) }} $</p></div>
    <div class="stat-card"><p class="stat-label">Entrées</p><p class="stat-value text-[var(--ui-stat-success)]">{{ number_format($stats['in'], 2) }} $</p></div>
    <div class="stat-card"><p class="stat-label">Sorties</p><p class="stat-value text-[var(--ui-stat-danger)]">{{ number_format($stats['out'], 2) }} $</p></div>
    <div class="stat-card">
        <p class="stat-label">Solde global</p>
        <p class="stat-value text-[var(--primary-navy)]">{{ number_format($stats['balance'], 2) }} $</p>
        <p class="text-[10px] text-[var(--text-tertiary)] mt-1">Fond + toutes entrées − sorties</p>
    </div>
</div>

<div class="admin-user-list md:hidden mb-4">
    @forelse($entries as $entry)
        <div class="admin-entity-card">
            <div class="admin-entity-card__top">
                <div class="min-w-0">
                    <div class="admin-entity-card__name">{{ $entry->label }}</div>
                    <div class="admin-entity-card__sub">{{ $entry->entry_date->format('d/m/Y') }} · {{ $entry->categoryLabel() }}</div>
                </div>
                <span class="font-bold text-sm shrink-0 {{ $entry->amount_in > 0 ? 'text-[var(--ui-stat-success)]' : 'text-[var(--ui-stat-danger)]' }}">
                    {{ $entry->amount_in > 0 ? '+'.number_format($entry->amount_in, 2) : '-'.number_format($entry->amount_out, 2) }} $
                </span>
            </div>
        </div>
    @empty
        <div class="admin-empty-state"><p>Aucun mouvement</p></div>
    @endforelse
</div>

@if($entries->hasPages())
    <x-salang-pagination :paginator="$entries" class="md:hidden mb-4" />
@endif

<div class="card hidden md:block">
    <div class="flex items-center justify-between mb-3">
        <h3 class="font-semibold text-sm sm:text-base">Mouvements</h3>
        <span class="badge">{{ $entries->total() }} lignes</span>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Libellé</th>
                    <th>Catégorie</th>
                    <th class="text-right">Entrée</th>
                    <th class="text-right">Sortie</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $entry)
                    <tr>
                        <td>{{ $entry->entry_date->format('d/m/Y') }}</td>
                        <td class="font-medium text-[var(--text-primary)]">{{ $entry->label }}</td>
                        <td><span class="badge">{{ $entry->categoryLabel() }}</span></td>
                        <td class="text-right text-[var(--ui-stat-success)]">{{ $entry->amount_in > 0 ? number_format($entry->amount_in, 2).' $' : '—' }}</td>
                        <td class="text-right text-[var(--ui-stat-danger)]">{{ $entry->amount_out > 0 ? number_format($entry->amount_out, 2).' $' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center py-8 text-[var(--text-secondary)]">Aucun mouvement</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <x-salang-pagination :paginator="$entries" class="mt-3" />
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const inputs = [document.getElementById('searchInput'), document.getElementById('searchInputMobile')].filter(Boolean);
    let t;
    function go(q) {
        const url = new URL(window.location.href);
        if (q) url.searchParams.set('search', q); else url.searchParams.delete('search');
        url.searchParams.set('page', '1');
        window.location.href = url.toString();
    }
    inputs.forEach(function (el) {
        el.addEventListener('input', function () {
            inputs.forEach(o => { if (o !== el) o.value = el.value; });
            clearTimeout(t);
            t = setTimeout(() => go(el.value.trim()), 300);
        });
    });
});
</script>
@endpush
@endsection
