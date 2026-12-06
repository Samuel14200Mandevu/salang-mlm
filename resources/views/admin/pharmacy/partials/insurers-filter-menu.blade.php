<div x-show="open" x-cloak x-transition @click.outside="open = false" class="users-filter-menu">
    <a href="{{ $filterUrl(['status' => null]) }}"
       class="{{ ! $filterActive ? 'is-active' : '' }}">
        <span>Tous</span>
        <span class="filter-count">{{ $stats['total'] }}</span>
    </a>

    <div class="products-filter-sep">Statut</div>
    <a href="{{ $filterUrl(['status' => null]) }}"
       class="{{ ! $filterActive ? 'is-active' : '' }}">
        <span>Tous statuts</span>
    </a>
    <a href="{{ $filterUrl(['status' => 'active']) }}"
       class="{{ $statusFilter === 'active' ? 'is-active' : '' }}">
        <span>Actives</span>
        <span class="filter-count">{{ $stats['active'] }}</span>
    </a>
    <a href="{{ $filterUrl(['status' => 'inactive']) }}"
       class="{{ $statusFilter === 'inactive' ? 'is-active' : '' }}">
        <span>Inactives</span>
        <span class="filter-count">{{ ($stats['total'] ?? 0) - ($stats['active'] ?? 0) }}</span>
    </a>
</div>
