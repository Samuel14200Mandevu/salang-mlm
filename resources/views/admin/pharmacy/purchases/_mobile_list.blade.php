<div class="admin-user-list md:hidden" id="pharmacyPurchasesMobileList">
@forelse($purchases ?? [] as $purchase)
    <a href="{{ route('admin.pharmacy.purchases.show', $purchase) }}" class="admin-entity-card">
        <div class="admin-entity-card__top">
            <div class="min-w-0">
                <div class="admin-entity-card__name">{{ $purchase->invoice_number ?: '#'.$purchase->id }}</div>
                <div class="admin-entity-card__sub">{{ $purchase->supplier?->name ?? '—' }}</div>
            </div>
            <span class="font-bold text-[var(--primary-navy)] text-sm shrink-0">{{ number_format($purchase->total_amount, 2) }} $</span>
        </div>
        <div class="admin-entity-card__meta">
            <span class="order-status order-status-{{ $purchase->status === 'paid' ? 'completed' : ($purchase->status === 'partial' ? 'processing' : 'pending') }}">
                {{ $purchase->statusLabel() }}
            </span>
            <span class="text-xs text-[var(--text-secondary)]">{{ $purchase->purchased_at->format('d/m/Y') }}</span>
            <span class="text-xs text-[var(--text-secondary)]">{{ $purchase->items->count() }} lig.</span>
        </div>
    </a>
@empty
    <div class="admin-empty-state">
        <p>Aucun achat</p>
    </div>
@endforelse
</div>
