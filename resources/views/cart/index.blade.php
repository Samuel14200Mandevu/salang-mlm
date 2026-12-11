@extends('layouts.app')

@section('title', 'Panier')

@php
    $cartItems = $cart ?? [];
    $cartCount = count($cartItems);
    $cartUnits = (int) array_sum(array_map(fn ($item) => (int) ($item['quantity'] ?? 1), $cartItems));
    $pageTotal = 0;
    $pagePv = 0;
    foreach ($cartItems as $item) {
        $qty = (int) ($item['quantity'] ?? 1);
        $pageTotal += ((float) ($item['price'] ?? 0)) * $qty;
        $pagePv += ((float) ($item['pv_value'] ?? 0)) * $qty;
    }
    $balance = (float) ($walletBalance ?? 0);
    $canAfford = $cartCount > 0 && $balance >= $pageTotal;
    $missing = max(0, $pageTotal - $balance);
@endphp

@section('content')
<div class="cart-page cart-page--amazon space-y-4 sm:space-y-5">

    <div class="cart-page-header-desktop member-list-header animate-fadeInUp">
        <div class="member-page-intro min-w-0">
            <h1 class="text-xl sm:text-2xl md:text-3xl font-bold text-[var(--text-primary)]">Panier</h1>
            <p class="text-sm sm:text-base text-[var(--text-secondary)] mt-0.5 sm:mt-1">
                @if($cartCount > 0)
                    {{ $cartUnits }} article{{ $cartUnits > 1 ? 's' : '' }} · Sous-total ${{ number_format($pageTotal, 2) }}
                @else
                    Votre panier Salang est vide
                @endif
            </p>
        </div>
        <div class="member-header-actions cart-header-actions">
            <a href="{{ route('products.index') }}" class="cart-header-btn cart-header-btn--ghost">
                Continuer vos achats
            </a>
            <a href="{{ route('wallet.index') }}" class="cart-header-btn cart-header-btn--primary">
                Portefeuille
            </a>
        </div>
    </div>

    @include('cart.partials.catalog-head', ['cart' => $cartItems, 'walletBalance' => $balance])

    @if(session('success'))
        <div class="cart-page-flash cart-flash cart-flash--ok animate-fadeIn">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="cart-page-flash cart-flash cart-flash--err animate-fadeIn">{{ session('error') }}</div>
    @endif

    @if($cartCount === 0)
        <div class="cart-empty-card animate-fadeIn">
            <div class="cart-empty-card__icon" aria-hidden="true">
                <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.4 8M17 13l2.4 8M9 21a2 2 0 11-4 0 2 2 0 014 0zm8 0a2 2 0 11-4 0 2 2 0 014 0z"/>
                </svg>
            </div>
            <h3 class="cart-empty-card__title">Votre panier est vide</h3>
            <p class="cart-empty-card__sub">Parcourez la pharmacie et ajoutez des produits avec le bouton +.</p>
            <div class="cart-empty-card__actions">
                <a href="{{ route('products.index') }}" class="btn btn-primary">Retour à la pharmacie</a>
            </div>
        </div>
    @else
        <div class="cart-grid cart-grid--amazon">
            <div class="cart-items-col animate-fadeInLeft">
                <div class="cart-items-panel">
                    <div class="cart-items-panel__head">
                        <div class="cart-items-panel__head-left">
                            <h2 class="cart-items-panel__title">
                                Panier
                                <span class="cart-items-panel__count">({{ $cartUnits }})</span>
                            </h2>
                        </div>
                        <button type="button" onclick="openClearCartModal()" class="cart-items-panel__clear">
                            Tout supprimer
                        </button>
                    </div>

                    <div class="cart-items-list">
                        @foreach($cartItems as $key => $item)
                            @php
                                $qty = max(1, (int) ($item['quantity'] ?? 1));
                                $unit = (float) ($item['price'] ?? 0);
                                $lineTotal = $unit * $qty;
                                $isPackage = ($item['type'] ?? '') === 'package';
                                $portion = $item['portion'] ?? 'full';
                                $pv = (float) ($item['pv_value'] ?? 0);
                                $imageUrl = null;
                                if (! $isPackage) {
                                    $imageUrl = $item['image_url']
                                        ?? (! empty($item['image'])
                                            ? app(\App\Services\ProductImageStorage::class)->url($item['image'])
                                            : null);
                                }
                            @endphp
                            <article class="cart-line cart-line--amazon">
                                <div class="cart-line__media" aria-hidden="true">
                                    @if($imageUrl)
                                        <img src="{{ $imageUrl }}" alt="" class="cart-line__img" loading="lazy">
                                    @else
                                        <span class="cart-line__fallback {{ $isPackage ? 'is-package' : 'is-product' }}">
                                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.75">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
                                            </svg>
                                        </span>
                                    @endif
                                </div>

                                <div class="cart-line__body">
                                    <div class="cart-line__top">
                                        <div class="min-w-0">
                                            <h3 class="cart-line__name">{{ $item['name'] }}</h3>
                                            <p class="cart-line__stock is-ok">En stock</p>
                                            <p class="cart-line__meta">
                                                <span class="cart-line__type">{{ $isPackage ? 'Abonnement' : ($portion === 'half' ? '½ flacon' : 'Flacon') }}</span>
                                                @if($pv > 0)
                                                    <span class="cart-line__dot" aria-hidden="true">·</span>
                                                    <span class="cart-line__pv">{{ number_format($pv * $qty, 0) }} PV</span>
                                                @endif
                                            </p>
                                        </div>
                                        <div class="cart-line__price-col">
                                            <p class="cart-line__total">${{ number_format($lineTotal, 2) }}</p>
                                            @if($qty > 1)
                                                <p class="cart-line__unit">${{ number_format($unit, 2) }} / u.</p>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="cart-line__actions">
                                        @if($isPackage)
                                            <span class="cart-qty-readonly">Qté {{ $qty }}</span>
                                        @else
                                            <form action="{{ route('cart.update') }}" method="POST" class="cart-qty">
                                                @csrf
                                                @method('PUT')
                                                <input type="hidden" name="id" value="{{ $key }}">
                                                <button type="submit"
                                                        name="quantity"
                                                        value="{{ max(1, $qty - 1) }}"
                                                        class="cart-qty__btn"
                                                        @disabled($qty <= 1)
                                                        aria-label="Diminuer">−</button>
                                                <span class="cart-qty__value" aria-live="polite">{{ $qty }}</span>
                                                <button type="submit"
                                                        name="quantity"
                                                        value="{{ $qty + 1 }}"
                                                        class="cart-qty__btn"
                                                        aria-label="Augmenter">+</button>
                                            </form>
                                        @endif

                                        <span class="cart-line__sep" aria-hidden="true">|</span>

                                        <form action="{{ route('cart.remove', $key) }}" method="POST" class="inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="cart-line__remove">Supprimer</button>
                                        </form>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    <div class="cart-items-panel__foot">
                        <p class="cart-items-panel__subtotal">
                            Sous-total ({{ $cartUnits }} article{{ $cartUnits > 1 ? 's' : '' }}) :
                            <strong>${{ number_format($pageTotal, 2) }}</strong>
                        </p>
                    </div>
                </div>

                <div class="mt-3 cart-actions-bar hidden md:flex">
                    <a href="{{ route('products.index') }}" class="btn btn-outline btn-sm">
                        ← Continuer vos achats
                    </a>
                </div>
            </div>

            <div class="cart-summary-col animate-fadeInRight">
                <aside class="cart-summary-panel cart-summary-panel--amazon sticky-top">
                    <p class="cart-summary-panel__subtotal">
                        Sous-total ({{ $cartUnits }} article{{ $cartUnits > 1 ? 's' : '' }}) :
                        <strong>${{ number_format($pageTotal, 2) }}</strong>
                    </p>

                    @if($pagePv > 0)
                        <p class="cart-summary-panel__pv">Vous gagnez <strong>{{ number_format($pagePv, 0) }} PV</strong></p>
                    @endif

                    <p class="cart-summary-panel__ship">
                        <span class="is-free">Livraison gratuite</span> sur cette commande
                    </p>

                    <div class="cart-summary-balance {{ $canAfford ? 'is-ok' : 'is-warn' }}">
                        <div>
                            <p class="cart-summary-balance__label">Portefeuille</p>
                            <p class="cart-summary-balance__value">${{ number_format($balance, 2) }}</p>
                        </div>
                        <p class="cart-summary-balance__hint">
                            @if($canAfford)
                                Solde suffisant
                            @else
                                Il manque ${{ number_format($missing, 2) }}
                            @endif
                        </p>
                    </div>

                    <div class="cart-summary-cta">
                        @if($canAfford)
                            <form action="{{ route('cart.checkout') }}" method="POST">
                                @csrf
                                <button type="submit" class="cart-checkout-btn">
                                    Passer la commande
                                </button>
                            </form>
                        @else
                            <button type="button" class="cart-checkout-btn is-disabled" disabled>
                                Solde insuffisant
                            </button>
                            <a href="{{ route('wallet.deposit') }}" class="cart-checkout-secondary">
                                Alimenter le portefeuille
                            </a>
                        @endif
                    </div>
                </aside>
            </div>
        </div>

        {{-- Barre checkout mobile type Amazon --}}
        <div class="cart-sticky-checkout md:hidden">
            <div class="cart-sticky-checkout__meta">
                <span class="cart-sticky-checkout__label">Sous-total</span>
                <span class="cart-sticky-checkout__total">${{ number_format($pageTotal, 2) }}</span>
            </div>
            @if($canAfford)
                <form action="{{ route('cart.checkout') }}" method="POST" class="cart-sticky-checkout__form">
                    @csrf
                    <button type="submit" class="cart-checkout-btn">Commander</button>
                </form>
            @else
                <a href="{{ route('wallet.deposit') }}" class="cart-checkout-btn">Alimenter</a>
            @endif
        </div>
    @endif
</div>

<div id="clearCartModal" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-icon modal-icon-warning">
            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
        </div>
        <h3 class="modal-title">Vider le panier ?</h3>
        <p class="modal-text">
            Supprimer tous les articles du panier ?
            <br>
            <span class="text-xs text-[var(--text-tertiary)]">Cette action est irréversible.</span>
        </p>
        <div class="modal-actions">
            <button type="button" onclick="closeClearCartModal()" class="btn btn-outline btn-sm">Annuler</button>
            <form id="clearCartForm" action="{{ route('cart.clear') }}" method="POST">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger btn-sm" id="confirmClearBtn">Tout supprimer</button>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
function openClearCartModal() {
    document.getElementById('clearCartModal').classList.add('active');
    document.body.style.overflow = 'hidden';
}
function closeClearCartModal() {
    document.getElementById('clearCartModal').classList.remove('active');
    document.body.style.overflow = '';
}
document.querySelectorAll('.modal-overlay').forEach(function (modal) {
    modal.addEventListener('click', function (e) {
        if (e.target === this) {
            this.classList.remove('active');
            document.body.style.overflow = '';
        }
    });
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay.active').forEach(function (modal) {
            modal.classList.remove('active');
            document.body.style.overflow = '';
        });
    }
});
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('clearCartForm');
    if (form) {
        form.addEventListener('submit', function () {
            var btn = document.getElementById('confirmClearBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = 'Suppression...';
            }
        });
    }
});
</script>
@endpush
@endsection
