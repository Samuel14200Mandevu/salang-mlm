{{-- resources/views/products/show.blade.php — fiche type marketplace --}}
@extends('layouts.app')

@section('title', $product->name)

@php
    $flaconPrice = (float) $product->display_price;
    $flaconPv = (int) $product->display_pv;
    $hasHalf = $product->hasHalfOption();
    $halfPrice = $hasHalf ? (float) $product->half_price : null;
    $halfPv = $hasHalf ? (int) $product->half_pv : null;
    $inStock = $product->stock > 0;
    $stockLabel = $product->stock > 10
        ? 'En stock'
        : ($product->stock > 0 ? $product->stock.' restants' : 'Rupture de stock');
    $stockClass = $product->stock > 10 ? 'is-ok' : ($product->stock > 0 ? 'is-low' : 'is-out');
    $imageUrl = ($product->image && file_exists(storage_path('app/public/products/' . $product->image)))
        ? asset('storage/products/' . $product->image)
        : null;
@endphp

@section('content')
<div class="member-shop member-shop--detail shop-pdp">

    <nav class="shop-pdp__crumb member-shop-animate member-shop-animate--1" aria-label="Fil d'Ariane">
        <a href="{{ route('products.index') }}">Pharmacie</a>
        @if($product->category)
            <span class="shop-pdp__crumb-sep" aria-hidden="true">›</span>
            <span>{{ $product->category }}</span>
        @endif
        <span class="shop-pdp__crumb-sep" aria-hidden="true">›</span>
        <span class="shop-pdp__crumb-current">{{ $product->name }}</span>
    </nav>

    <div class="shop-pdp__layout member-shop-animate member-shop-animate--2">
        {{-- Galerie --}}
        <div class="shop-pdp__gallery shop-gallery">
            <div class="shop-pdp__gallery-stage">
                @auth
                    <button type="button"
                            onclick="toggleWishlist({{ $product->id }})"
                            class="shop-gallery-fav {{ $isInWishlist ? 'is-active' : '' }}"
                            id="wishlistBtnFloat"
                            aria-label="Favoris">
                        <svg class="shop-gallery-fav__icon" fill="{{ $isInWishlist ? 'currentColor' : 'none' }}" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/>
                        </svg>
                    </button>
                @endauth

                @if($imageUrl)
                    <img src="{{ $imageUrl }}"
                         alt="{{ $product->name }}"
                         class="shop-pdp__gallery-img"
                         id="shopPdpMainImg">
                @else
                    <div class="shop-pdp__gallery-empty" aria-hidden="true">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7l8 4"/>
                        </svg>
                    </div>
                @endif

                @if($product->is_featured)
                    <span class="shop-pdp__badge">En vedette</span>
                @endif
                @if(! $inStock)
                    <div class="shop-pdp__soldout">
                        <span>Rupture de stock</span>
                    </div>
                @endif
            </div>
        </div>

        {{-- Infos produit --}}
        <div class="shop-pdp__info">
            <p class="shop-pdp__brand">Salang · {{ $product->category ?? 'Produit' }}</p>
            <h1 class="shop-pdp__title">{{ $product->name }}</h1>

            <div class="shop-pdp__meta-row">
                @if($flaconPv > 0)
                    <span class="pv-badge" id="detailPvBadge">{{ $flaconPv }} PV</span>
                @endif
                @if($product->bv_value)
                    <span class="bv-badge">{{ $product->bv_value }} BV</span>
                @endif
                @if($product->sku)
                    <span class="shop-pdp__sku">SKU {{ $product->sku }}</span>
                @endif
            </div>

            <div class="shop-pdp__price-block"
                 data-full-price="{{ number_format($flaconPrice, 2, '.', '') }}"
                 data-half-price="{{ $hasHalf ? number_format($halfPrice, 2, '.', '') : '' }}">
                <span class="shop-pdp__price" id="detailHeroPrice">${{ number_format($flaconPrice, 2) }}</span>
                <span class="shop-pdp__price-note" id="detailHeroHint">Prix flacon</span>
            </div>

            @if($hasHalf)
                <div class="shop-pdp__options">
                    <p class="shop-pdp__options-label">Format</p>
                    <div class="shop-portion-picker" role="group" aria-label="Format">
                        <button type="button"
                                class="shop-portion-opt is-active"
                                data-portion="full"
                                data-price="{{ number_format($flaconPrice, 2, '.', '') }}"
                                data-pv="{{ $flaconPv }}">
                            <span class="shop-portion-opt__label">Flacon</span>
                            <span class="shop-portion-opt__price">${{ number_format($flaconPrice, 2) }}</span>
                            @if($flaconPv > 0)
                                <span class="shop-portion-opt__meta">{{ $flaconPv }} PV</span>
                            @endif
                        </button>
                        <button type="button"
                                class="shop-portion-opt"
                                data-portion="half"
                                data-price="{{ number_format($halfPrice, 2, '.', '') }}"
                                data-pv="{{ $halfPv }}">
                            <span class="shop-portion-opt__label">½ flacon</span>
                            <span class="shop-portion-opt__price">${{ number_format($halfPrice, 2) }}</span>
                            @if($halfPv > 0)
                                <span class="shop-portion-opt__meta">{{ $halfPv }} PV</span>
                            @endif
                        </button>
                    </div>
                </div>
            @endif

            <div class="shop-pdp__about">
                <h2 class="shop-pdp__about-title">À propos de cet article</h2>
                <p class="shop-pdp__about-text">
                    {{ $product->description ?: 'Produit officiel Salang. Commandez via votre portefeuille membre.' }}
                </p>
                <ul class="shop-pdp__bullets">
                    <li>Paiement sécurisé par portefeuille Salang</li>
                    <li>PV crédités à la validation de commande</li>
                    <li>Livraison / retrait selon votre agence</li>
                </ul>
            </div>

            <div class="shop-pdp__links" role="group" aria-label="Actions">
                @auth
                    <button type="button"
                            onclick="toggleWishlist({{ $product->id }})"
                            class="shop-pdp__link {{ $isInWishlist ? 'is-active' : '' }}"
                            id="wishlistBtn">
                        <span id="wishlistText">{{ $isInWishlist ? 'Dans vos favoris' : 'Ajouter aux favoris' }}</span>
                    </button>
                @endauth
                <button type="button"
                        class="shop-pdp__link"
                        data-shop-share-url="{{ url()->current() }}"
                        data-shop-share-title="{{ $product->name }}">
                    Partager
                </button>
                <button type="button" class="shop-pdp__link" onclick="copyLink()">Copier le lien</button>
            </div>
        </div>

        {{-- Buy box --}}
        <aside class="shop-buybox">
            <div class="shop-buybox__price" id="buyBoxPrice">${{ number_format($flaconPrice, 2) }}</div>
            <p class="shop-buybox__ship">
                <span class="shop-buybox__ship-free">Livraison gratuite</span>
                · Paiement portefeuille
            </p>
            <p class="shop-buybox__stock shop-buybox__stock--{{ $stockClass }}">{{ $stockLabel }}</p>

            @if($inStock)
                <form action="{{ route('cart.add') }}" method="POST" id="productAddForm" class="shop-buybox__form">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                    <input type="hidden" name="portion" id="portionInput" value="full">

                    <label class="shop-buybox__qty-label" for="qty">Quantité</label>
                    <div class="shop-qty-stepper shop-buybox__qty">
                        <button type="button" class="shop-qty-btn" onclick="decrementQty()" aria-label="Diminuer">−</button>
                        <input type="number" id="qty" name="quantity" value="1" min="1" max="{{ max(1, (int) $product->stock) }}"
                               class="shop-qty-input" aria-label="Quantité">
                        <button type="button" class="shop-qty-btn" onclick="incrementQty()" aria-label="Augmenter">+</button>
                    </div>

                    <button type="submit" class="shop-cta shop-cta--primary btn-shop-add shop-buybox__add" id="productAddBtn">
                        Ajouter au panier
                    </button>
                    <a href="{{ route('cart.index') }}" class="shop-cta shop-cta--secondary shop-buybox__cart">
                        Voir le panier
                    </a>
                </form>
            @else
                <button type="button" class="shop-cta shop-cta--disabled" disabled>Indisponible</button>
            @endif

            <div class="shop-buybox__secure">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                </svg>
                <span>Transaction sécurisée · Solde portefeuille</span>
            </div>
        </aside>
    </div>

    @if($relatedProducts->count() > 0)
        <section class="shop-pdp__related member-shop-animate member-shop-animate--3">
            <div class="shop-pdp__related-head">
                <h2>Produits similaires</h2>
                <a href="{{ route('products.index') }}">Voir toute la pharmacie</a>
            </div>
            <div class="shop-pdp__related-track">
                @foreach($relatedProducts as $related)
                    <a href="{{ route('products.show', $related->slug) }}" class="shop-pdp__related-card">
                        <div class="shop-pdp__related-media">
                            @if($related->image && file_exists(storage_path('app/public/products/' . $related->image)))
                                <img src="{{ asset('storage/products/' . $related->image) }}" alt="{{ $related->name }}" loading="lazy">
                            @else
                                <span class="shop-pdp__related-ph" aria-hidden="true"></span>
                            @endif
                        </div>
                        <p class="shop-pdp__related-name">{{ $related->name }}</p>
                        <p class="shop-pdp__related-price">${{ number_format($related->display_price, 2) }}</p>
                        @if($related->display_pv)
                            <span class="pv-badge text-[10px]">{{ $related->display_pv }} PV</span>
                        @endif
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</div>

@if($inStock)
    <div class="shop-sticky-bar md:hidden" aria-hidden="false">
        <div class="shop-sticky-bar__meta">
            <span class="shop-sticky-bar__price" id="stickyPrice">${{ number_format($flaconPrice, 2) }}</span>
            <span class="shop-sticky-bar__stock text-green-600" id="stickyHint">{{ $stockLabel }}</span>
        </div>
        <button type="submit" form="productAddForm" class="shop-sticky-bar__cta">
            Ajouter au panier
        </button>
    </div>
@endif

@push('scripts')
<script>
function incrementQty() {
    var input = document.getElementById('qty');
    var max = parseInt(input.max, 10);
    if (parseInt(input.value, 10) < max) {
        input.value = parseInt(input.value, 10) + 1;
    }
}

function decrementQty() {
    var input = document.getElementById('qty');
    if (parseInt(input.value, 10) > 1) {
        input.value = parseInt(input.value, 10) - 1;
    }
}

function formatMoney(value) {
    var n = parseFloat(value);
    if (isNaN(n)) return '$0.00';
    return '$' + n.toFixed(2);
}

function selectPortion(portion, price, pv) {
    var portionInput = document.getElementById('portionInput');
    if (portionInput) portionInput.value = portion;

    var heroPrice = document.getElementById('detailHeroPrice');
    var heroHint = document.getElementById('detailHeroHint');
    var buyBoxPrice = document.getElementById('buyBoxPrice');
    var stickyPrice = document.getElementById('stickyPrice');
    var stickyHint = document.getElementById('stickyHint');
    var pvBadge = document.getElementById('detailPvBadge');
    var label = portion === 'half' ? 'Prix ½ flacon' : 'Prix flacon';

    if (heroPrice) heroPrice.textContent = formatMoney(price);
    if (heroHint) heroHint.textContent = label;
    if (buyBoxPrice) buyBoxPrice.textContent = formatMoney(price);
    if (stickyPrice) stickyPrice.textContent = formatMoney(price);
    if (stickyHint && stickyHint.dataset.baseStock) {
        stickyHint.textContent = stickyHint.dataset.baseStock;
    }

    if (pvBadge) {
        var pvNum = parseInt(pv, 10) || 0;
        if (pvNum > 0) {
            pvBadge.textContent = pvNum + ' PV';
            pvBadge.style.display = '';
        } else {
            pvBadge.style.display = 'none';
        }
    }

    document.querySelectorAll('.shop-portion-opt').forEach(function(btn) {
        btn.classList.toggle('is-active', btn.getAttribute('data-portion') === portion);
    });
}

document.addEventListener('DOMContentLoaded', function() {
    var qtyInput = document.getElementById('qty');
    var form = document.getElementById('productAddForm');
    var stickyHint = document.getElementById('stickyHint');
    if (stickyHint) stickyHint.dataset.baseStock = stickyHint.textContent.trim();

    document.querySelectorAll('.shop-portion-opt').forEach(function(btn) {
        btn.addEventListener('click', function() {
            selectPortion(
                btn.getAttribute('data-portion'),
                btn.getAttribute('data-price'),
                btn.getAttribute('data-pv')
            );
        });
    });

    if (qtyInput) {
        qtyInput.addEventListener('change', function() {
            var val = parseInt(this.value, 10);
            var min = parseInt(this.min, 10);
            var max = parseInt(this.max, 10);
            if (isNaN(val) || val < min) this.value = min;
            if (val > max) this.value = max;
        });
    }

    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            var qty = parseInt(qtyInput.value, 10);
            var max = parseInt(qtyInput.max, 10);
            if (qty > max) {
                showToast('Quantité maximum : ' + max, 'warning');
                return;
            }
            submitProductAddForm(form);
        });
    }
});

function submitProductAddForm(form) {
    var btn = document.getElementById('productAddBtn');
    var sticky = document.querySelector('.shop-sticky-bar__cta');
    var original = btn ? btn.innerHTML : '';
    if (btn) {
        btn.classList.add('is-loading');
        btn.disabled = true;
    }
    if (sticky) {
        sticky.disabled = true;
        sticky.textContent = '…';
    }

    fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
        }
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (btn) {
            btn.classList.remove('is-loading');
            btn.disabled = false;
            btn.innerHTML = original;
        }
        if (sticky) {
            sticky.disabled = false;
            sticky.textContent = 'Ajouter au panier';
        }
        if (data.success) {
            if (btn) {
                btn.classList.add('is-success');
                btn.textContent = 'Ajouté ✓';
                setTimeout(function() {
                    btn.classList.remove('is-success');
                    btn.innerHTML = original;
                }, 1400);
            }
            if (typeof updateCartCount === 'function') {
                updateCartCount();
            } else if (data.count != null) {
                document.querySelectorAll('#cartCount, [data-cart-count]').forEach(function(el) {
                    el.textContent = data.count > 99 ? '99+' : data.count;
                    el.classList.remove('hidden');
                });
            }
            showToast(data.message || 'Ajouté au panier', 'success');
        } else {
            showToast(data.message || 'Erreur', 'error');
        }
    })
    .catch(function() {
        if (btn) {
            btn.classList.remove('is-loading');
            btn.disabled = false;
            btn.innerHTML = original;
        }
        if (sticky) {
            sticky.disabled = false;
            sticky.textContent = 'Ajouter au panier';
        }
        showToast('Erreur lors de l\'ajout au panier', 'error');
    });
}

function copyLink() {
    var link = window.location.href;
    if (navigator.clipboard) {
        navigator.clipboard.writeText(link).then(function() {
            showToast('Lien copié !');
        });
    } else {
        var input = document.createElement('input');
        input.value = link;
        document.body.appendChild(input);
        input.select();
        document.execCommand('copy');
        document.body.removeChild(input);
        showToast('Lien copié !');
    }
}

window.showToast = function showToast(message, type) {
    type = type || 'success';
    document.querySelectorAll('.custom-toast').forEach(function(el) { el.remove(); });

    var toast = document.createElement('div');
    toast.className = 'custom-toast fixed bottom-4 left-4 right-4 sm:left-auto sm:right-4 px-4 sm:px-6 py-3 rounded-lg text-white font-medium shadow-lg z-50';
    toast.style.animation = 'slideUp 0.3s ease forwards';
    toast.style.fontSize = '0.875rem';

    if (type === 'success') {
        toast.style.background = '#22c55e';
    } else if (type === 'error') {
        toast.style.background = '#ef4444';
    } else if (type === 'warning') {
        toast.style.background = '#f59e0b';
    } else {
        toast.style.background = '#5ab638';
    }

    toast.textContent = message;
    document.body.appendChild(toast);

    setTimeout(function() {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(20px)';
        setTimeout(function() { toast.remove(); }, 500);
    }, 3000);
};

function toggleWishlist(productId) {
    const btn = document.getElementById('wishlistBtn');
    const floatBtn = document.getElementById('wishlistBtnFloat');
    const text = document.getElementById('wishlistText');
    const icons = [];
    if (floatBtn) {
        icons.push(floatBtn.querySelector('.shop-gallery-fav__icon'));
    }

    fetch(`/wishlist/toggle/${productId}`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            var active = !!data.added;
            if (btn) btn.classList.toggle('is-active', active);
            if (floatBtn) floatBtn.classList.toggle('is-active', active);
            icons.forEach(function(icon) {
                if (icon) icon.setAttribute('fill', active ? 'currentColor' : 'none');
            });
            if (text) text.textContent = active ? 'Dans vos favoris' : 'Ajouter aux favoris';
            showToast(data.message, 'success');
        } else {
            showToast(data.message, 'error');
        }
    })
    .catch(function() {
        showToast('Une erreur est survenue', 'error');
    });
}
</script>
@endpush
@endsection
