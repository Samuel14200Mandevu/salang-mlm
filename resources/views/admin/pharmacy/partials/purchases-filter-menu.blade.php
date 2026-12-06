<div x-show="open" x-cloak x-transition @click.outside="open = false" class="users-filter-menu">
    <a href="{{ $filterUrl(['status' => null]) }}"
       class="{{ ! $filterActive ? 'is-active' : '' }}">
        <span>Tous</span>
        <span class="filter-count">{{ $totalPurchases }}</span>
    </a>

    <div class="products-filter-sep">Statut</div>
    <a href="{{ $filterUrl(['status' => null]) }}"
       class="{{ ! $filterActive ? 'is-active' : '' }}">
        <span>Tous statuts</span>
    </a>
    <a href="{{ $filterUrl(['status' => 'unpaid']) }}"
       class="{{ $statusFilter === 'unpaid' ? 'is-active' : '' }}">
        <span>Impayés</span>
        <span class="filter-count">{{ $unpaidCount }}</span>
    </a>
    <a href="{{ $filterUrl(['status' => 'partial']) }}"
       class="{{ $statusFilter === 'partial' ? 'is-active' : '' }}">
        <span>Partiels</span>
        <span class="filter-count">{{ $partialCount }}</span>
    </a>
    <a href="{{ $filterUrl(['status' => 'paid']) }}"
       class="{{ $statusFilter === 'paid' ? 'is-active' : '' }}">
        <span>Payés</span>
        <span class="filter-count">{{ $paidCount }}</span>
    </a>
</div>
