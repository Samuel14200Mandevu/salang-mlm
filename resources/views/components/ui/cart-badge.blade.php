@props([
    /** @var 'sidebar'|'topbar'|'bottom-nav' */
    'variant' => 'topbar',
])

@php
    $cartCount = session('cart') ? array_sum(array_column(session('cart'), 'quantity')) : 0;
    $cartLabel = $cartCount > 99 ? '99+' : (string) $cartCount;
@endphp

@if ($variant === 'sidebar')
    @if ($cartCount > 0)
        <span {{ $attributes->merge(['class' => 'absolute -top-2 -right-2 flex items-center justify-center w-5 h-5 text-xs font-bold text-white bg-red-500 rounded-full']) }}>
            {{ $cartLabel }}
        </span>
    @endif
@elseif ($variant === 'bottom-nav')
    @if ($cartCount > 0)
        <span {{ $attributes->merge(['class' => 'badge-count']) }}>
            {{ $cartLabel }}
        </span>
    @endif
@else
    <span {{ $attributes->merge([
        'class' => 'member-topbar-cart-badge'.($cartCount > 0 ? '' : ' is-empty'),
        'id' => 'cartCount',
        'data-cart-count' => true,
        'aria-hidden' => $cartCount > 0 ? 'false' : 'true',
    ]) }}>{{ $cartCount > 0 ? $cartLabel : '' }}</span>
@endif
