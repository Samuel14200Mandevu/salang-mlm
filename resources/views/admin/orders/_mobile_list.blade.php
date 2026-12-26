<div class="md:hidden space-y-4" id="adminOrdersMobileList">
    <div>
        <div class="flex items-center justify-between mb-2 px-0.5">
            <h3 class="font-semibold text-[var(--text-primary)] text-sm">Ventes produits</h3>
            <span class="badge badge-neutral text-[10px]">{{ optional($productOrders ?? null)->total() ?? 0 }}</span>
        </div>
        <div class="admin-user-list">
        @forelse($productOrders ?? [] as $order)
            @php
                $member = $order->cashierSaleMember($sponsorsById ?? null);
            @endphp
            <a href="{{ route('admin.orders.show', $order) }}" class="admin-entity-card">
                <div class="admin-entity-card__top">
                    <div class="min-w-0">
                        <div class="admin-entity-card__name">#{{ $order->order_number }}</div>
                        <div class="admin-entity-card__sub">{{ $order->cashierPatientName() }}</div>
                    </div>
                    <span class="font-bold text-[var(--primary-navy)] text-sm shrink-0">${{ number_format($order->total, 2) }}</span>
                </div>
                <div class="admin-entity-card__meta">
                    <span class="text-xs text-[var(--text-secondary)]">{{ \App\Models\Order::cashierPartyLabel($member) }}</span>
                    @if($order->source === 'pos')
                        <span class="badge badge-info">POS</span>
                    @elseif($order->source === 'mlm')
                        <span class="badge badge-success">MLM</span>
                    @else
                        <span class="badge badge-warning">{{ $order->source ?? 'N/A' }}</span>
                    @endif
                    <span class="order-status order-status-{{ $order->status }}">
                        @if($order->status == 'pending') En attente
                        @elseif($order->status == 'processing') En traitement
                        @elseif($order->status == 'completed') Terminée
                        @elseif($order->status == 'cancelled') Annulée
                        @else {{ ucfirst($order->status) }}
                        @endif
                    </span>
                    <span class="text-xs text-[var(--text-secondary)]">{{ $order->created_at->format('d/m/Y H:i') }}</span>
                </div>
            </a>
        @empty
            <div class="admin-empty-state">
                <p>Aucune vente produit</p>
            </div>
        @endforelse
        </div>
        @if(isset($productOrders) && $productOrders instanceof \Illuminate\Pagination\LengthAwarePaginator && $productOrders->hasPages())
            <x-salang-pagination :paginator="$productOrders" id="paginationContainerMobile" class="mt-3" />
        @endif
    </div>

    <div>
        <div class="flex items-center justify-between mb-2 px-0.5">
            <h3 class="font-semibold text-[var(--text-primary)] text-sm">Adhésions</h3>
            <span class="badge badge-neutral text-[10px]">{{ optional($membershipOrders ?? null)->total() ?? 0 }}</span>
        </div>
        <div class="admin-user-list">
        @forelse($membershipOrders ?? [] as $order)
            @php
                $member = $order->cashierAdhesionMember();
                $parrain = $order->cashierAdhesionParrain($sponsorsById ?? null);
            @endphp
            <a href="{{ route('admin.orders.show', $order) }}" class="admin-entity-card">
                <div class="admin-entity-card__top">
                    <div class="min-w-0">
                        <div class="admin-entity-card__name">#{{ $order->order_number }}</div>
                        <div class="admin-entity-card__sub">{{ \App\Models\Order::cashierPartyLabel($member) }}</div>
                    </div>
                    <span class="font-bold text-[var(--primary-navy)] text-sm shrink-0">${{ number_format($order->total, 2) }}</span>
                </div>
                <div class="admin-entity-card__meta">
                    <span class="text-xs text-[var(--text-secondary)]">Parrain · {{ \App\Models\Order::cashierPartyLabel($parrain) }}</span>
                    <span class="badge-membership">Adhésion</span>
                    <span class="order-status order-status-{{ $order->status }}">
                        @if($order->status == 'pending') En attente
                        @elseif($order->status == 'processing') En traitement
                        @elseif($order->status == 'completed') Terminée
                        @elseif($order->status == 'cancelled') Annulée
                        @else {{ ucfirst($order->status) }}
                        @endif
                    </span>
                    <span class="text-xs text-[var(--text-secondary)]">{{ $order->created_at->format('d/m/Y H:i') }}</span>
                </div>
            </a>
        @empty
            <div class="admin-empty-state">
                <p>Aucune adhésion</p>
            </div>
        @endforelse
        </div>
        @if(isset($membershipOrders) && $membershipOrders instanceof \Illuminate\Pagination\LengthAwarePaginator && $membershipOrders->hasPages())
            <x-salang-pagination :paginator="$membershipOrders" id="membershipPaginationContainerMobile" class="mt-3" />
        @endif
    </div>
</div>
