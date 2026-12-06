@php
    $today = now()->toDateString();
    $periodPresets = [
        'today' => ['date_from' => $today, 'date_to' => $today, 'label' => 'Aujourd’hui'],
        '7d' => ['date_from' => now()->subDays(6)->toDateString(), 'date_to' => $today, 'label' => '7 derniers jours'],
        '30d' => ['date_from' => now()->subDays(29)->toDateString(), 'date_to' => $today, 'label' => '30 derniers jours'],
        'month' => ['date_from' => now()->startOfMonth()->toDateString(), 'date_to' => $today, 'label' => 'Ce mois'],
    ];
    $currentFrom = request('date_from');
    $currentTo = request('date_to');
    $currentCategory = request('category');
    $activePeriod = null;
    foreach ($periodPresets as $key => $preset) {
        if ($currentFrom === $preset['date_from'] && $currentTo === $preset['date_to']) {
            $activePeriod = $key;
            break;
        }
    }
@endphp
<div x-show="open" x-cloak x-transition @click.outside="open = false" class="users-filter-menu">
    <a href="{{ $filterUrl(['category' => null, 'date_from' => null, 'date_to' => null]) }}"
       class="{{ ! $filterActive ? 'is-active' : '' }}">
        <span>Tous</span>
        <span class="filter-count">{{ $stats['count'] ?? 0 }}</span>
    </a>

    <div class="products-filter-sep">Catégories</div>
    <a href="{{ $filterUrl(['category' => null]) }}"
       class="{{ ! $currentCategory ? 'is-active' : '' }}">
        <span>Toutes</span>
    </a>
    @foreach($categories as $key => $label)
        <a href="{{ $filterUrl(['category' => $key]) }}"
           class="{{ $currentCategory === $key ? 'is-active' : '' }}">
            <span>{{ $label }}</span>
            <span class="filter-count">{{ ($categoryCounts ?? [])[$key] ?? 0 }}</span>
        </a>
    @endforeach

    <div class="products-filter-sep">Période</div>
    <a href="{{ $filterUrl(['date_from' => null, 'date_to' => null]) }}"
       class="{{ ! $currentFrom && ! $currentTo ? 'is-active' : '' }}">
        <span>Toutes dates</span>
    </a>
    @foreach($periodPresets as $key => $preset)
        <a href="{{ $filterUrl(['date_from' => $preset['date_from'], 'date_to' => $preset['date_to']]) }}"
           class="{{ $activePeriod === $key ? 'is-active' : '' }}">
            <span>{{ $preset['label'] }}</span>
        </a>
    @endforeach
</div>
