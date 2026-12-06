<div x-show="open" x-cloak x-transition @click.outside="open = false" class="users-filter-menu">
    <a href="{{ $filterUrl(['tab' => 'suppliers', 'status' => null]) }}"
       class="{{ $tab === 'suppliers' && ! $filterActive ? 'is-active' : '' }}">
        <span>Tous</span>
        <span class="filter-count">{{ ($stats['suppliers'] ?? 0) + ($stats['patients'] ?? 0) }}</span>
    </a>

    <div class="products-filter-sep">Type</div>
    <a href="{{ $filterUrl(['tab' => 'suppliers']) }}"
       class="{{ $tab === 'suppliers' ? 'is-active' : '' }}">
        <span>Fournisseurs</span>
        <span class="filter-count">{{ $stats['suppliers'] }}</span>
    </a>
    <a href="{{ $filterUrl(['tab' => 'patients']) }}"
       class="{{ $tab === 'patients' ? 'is-active' : '' }}">
        <span>Patients</span>
        <span class="filter-count">{{ $stats['patients'] }}</span>
    </a>

    <div class="products-filter-sep">Statut</div>
    <a href="{{ $filterUrl(['status' => null]) }}"
       class="{{ ! $filterActive ? 'is-active' : '' }}">
        <span>Tous statuts</span>
    </a>
    <a href="{{ $filterUrl(['status' => 'active']) }}"
       class="{{ $statusFilter === 'active' ? 'is-active' : '' }}">
        <span>Actifs</span>
    </a>
    <a href="{{ $filterUrl(['status' => 'inactive']) }}"
       class="{{ $statusFilter === 'inactive' ? 'is-active' : '' }}">
        <span>Inactifs</span>
    </a>
</div>
