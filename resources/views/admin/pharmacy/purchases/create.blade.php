@extends('admin.layouts.app')

@section('title', 'Nouvel achat pharmacie')

@push('styles')
@include('admin.pharmacy.partials.form-styles')
<style>
.purchase-lines-head {
    display: none;
    grid-template-columns: minmax(0, 2fr) 5.5rem 7rem 2.25rem;
    gap: 0.5rem;
    padding: 0 0.15rem 0.35rem;
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-tertiary);
}
.purchase-line {
    display: grid;
    grid-template-columns: 1fr;
    gap: 0.5rem;
    padding: 0.75rem;
    margin-bottom: 0.65rem;
    border: 1px solid var(--border-color);
    border-radius: 8px;
    background: var(--bg-secondary);
}
.purchase-line__field label {
    display: block;
    font-size: 0.7rem;
    font-weight: 700;
    color: var(--text-tertiary);
    margin-bottom: 0.2rem;
}
.purchase-line__remove {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    border: 1px solid var(--border-color);
    border-radius: 6px;
    background: var(--bg-card);
    color: var(--text-secondary);
    cursor: pointer;
}
.purchase-line__remove:hover {
    border-color: var(--danger);
    color: var(--danger);
}
.purchase-total {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    margin-top: 0.75rem;
    padding: 0.75rem 0.9rem;
    border-radius: 8px;
    background: color-mix(in srgb, var(--primary-navy) 6%, transparent);
    border: 1px solid color-mix(in srgb, var(--primary-navy) 12%, transparent);
}
.purchase-total__label {
    font-size: 0.813rem;
    font-weight: 600;
    color: var(--text-secondary);
}
.purchase-total__value {
    font-size: 1.05rem;
    font-weight: 700;
    color: var(--primary-navy);
    font-variant-numeric: tabular-nums;
}
@media (min-width: 768px) {
    .purchase-lines-head {
        display: grid;
    }
    .purchase-line {
        grid-template-columns: minmax(0, 2fr) 5.5rem 7rem 2.25rem;
        align-items: end;
        padding: 0.55rem;
        background: var(--bg-card);
    }
    .purchase-line__field label {
        display: none;
    }
}
</style>
@endpush

@section('content')
<div class="space-y-4 sm:space-y-6 pharmacy-form">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">Nouvel achat</h1>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">Réception fournisseur → stock</p>
        </div>
        @include('admin.pharmacy.partials.nav', [
            'pharmacyBackUrl' => route('admin.pharmacy.purchases.index'),
            'pharmacyBackLabel' => 'Retour',
        ])
    </div>

    @if($suppliers->isEmpty())
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm">
            Aucun fournisseur. <a class="underline text-[var(--primary)]" href="{{ route('admin.pharmacy.registers.index', ['tab' => 'suppliers']) }}">Créer un fournisseur</a> d’abord.
        </div>
    @endif

    @if($errors->any())
        <div class="p-3 salang-flash-error border rounded-lg text-sm">
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.pharmacy.purchases.store') }}" x-data="purchaseForm()">
        @csrf

        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
                Informations
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="purchased_at">Date <span class="required">*</span></label>
                    <input type="date"
                           id="purchased_at"
                           name="purchased_at"
                           value="{{ old('purchased_at', now()->toDateString()) }}"
                           class="form-control"
                           required>
                </div>
                <div class="form-group">
                    <label for="invoice_number">N° facture</label>
                    <input type="text"
                           id="invoice_number"
                           name="invoice_number"
                           value="{{ old('invoice_number') }}"
                           class="form-control"
                           placeholder="Ex: FAC-2026-001">
                    <span class="help-text">Vide = généré automatiquement (ACH-AAAAMMJJ-001)</span>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="supplier_id">Fournisseur <span class="required">*</span></label>
                    <select id="supplier_id" name="supplier_id" class="form-control" required @disabled($suppliers->isEmpty())>
                        <option value="">— Sélectionner —</option>
                        @foreach($suppliers as $s)
                            <option value="{{ $s->id }}" @selected(old('supplier_id') == $s->id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label for="paid_amount">Montant payé ($)</label>
                    <input type="number"
                           step="0.01"
                           min="0"
                           id="paid_amount"
                           name="paid_amount"
                           value="{{ old('paid_amount', 0) }}"
                           class="form-control"
                           placeholder="0.00">
                </div>
            </div>

            <div class="form-group">
                <label for="notes">Notes</label>
                <input type="text"
                       id="notes"
                       name="notes"
                       value="{{ old('notes') }}"
                       class="form-control"
                       placeholder="Référence, livraison…">
            </div>
        </div>

        <div class="form-section">
            <div class="form-section-title">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                </svg>
                Lignes
                <button type="button"
                        class="btn btn-outline btn-sm ml-auto"
                        @click="addLine()"
                        style="font-weight: 600; text-transform: none; letter-spacing: 0;">
                    + Ligne
                </button>
            </div>

            <div class="purchase-lines-head" aria-hidden="true">
                <span>Produit</span>
                <span>Qté</span>
                <span>Coût unit.</span>
                <span></span>
            </div>

            <template x-for="(line, index) in lines" :key="index">
                <div class="purchase-line">
                    <div class="purchase-line__field">
                        <label :for="'product_'+index">Produit</label>
                        <select :id="'product_'+index"
                                :name="`items[${index}][product_id]`"
                                class="form-control"
                                x-model="line.product_id"
                                @change="onProduct(index)"
                                required>
                            <option value="">— Produit —</option>
                            @foreach($products as $p)
                                <option value="{{ $p->id }}" data-cost="{{ $p->cost }}">
                                    {{ $p->name }} ({{ $p->sku ?: 'n/a' }} · stock {{ $p->stock }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="purchase-line__field">
                        <label :for="'qty_'+index">Qté</label>
                        <input type="number"
                               min="1"
                               :id="'qty_'+index"
                               :name="`items[${index}][quantity]`"
                               class="form-control"
                               x-model.number="line.quantity"
                               required>
                    </div>
                    <div class="purchase-line__field">
                        <label :for="'cost_'+index">Coût unit.</label>
                        <input type="number"
                               step="0.01"
                               min="0"
                               :id="'cost_'+index"
                               :name="`items[${index}][unit_cost]`"
                               class="form-control"
                               x-model.number="line.unit_cost"
                               required>
                    </div>
                    <button type="button"
                            class="purchase-line__remove"
                            @click="removeLine(index)"
                            :disabled="lines.length === 1"
                            title="Supprimer la ligne"
                            aria-label="Supprimer la ligne">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
            </template>

            <div class="purchase-total">
                <span class="purchase-total__label">Total estimé</span>
                <span class="purchase-total__value" x-text="total().toFixed(2) + ' $'"></span>
            </div>
        </div>

        <button type="submit" class="btn-submit" @if($suppliers->isEmpty()) disabled @endif>
            <svg class="inline-block w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            Enregistrer l’achat
        </button>
    </form>
</div>
@endsection

@push('scripts')
<script>
function purchaseForm() {
    return {
        lines: [{ product_id: '', quantity: 1, unit_cost: 0 }],
        addLine() {
            this.lines.push({ product_id: '', quantity: 1, unit_cost: 0 });
        },
        removeLine(index) {
            if (this.lines.length <= 1) return;
            this.lines.splice(index, 1);
        },
        onProduct(i) {
            const sel = document.querySelector(`select[name="items[${i}][product_id]"]`);
            const opt = sel?.selectedOptions?.[0];
            if (opt?.dataset?.cost) this.lines[i].unit_cost = parseFloat(opt.dataset.cost) || 0;
        },
        total() {
            return this.lines.reduce((s, l) => s + (Number(l.quantity) || 0) * (Number(l.unit_cost) || 0), 0);
        }
    }
}
</script>
@endpush
