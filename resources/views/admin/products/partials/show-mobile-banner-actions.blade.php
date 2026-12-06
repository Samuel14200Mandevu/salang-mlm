<div class="admin-title-banner__tools">
    <a href="{{ route('admin.products') }}" class="btn btn-outline btn-sm btn-round-icon" title="Retour" aria-label="Retour">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
        </svg>
    </a>
    <a href="{{ route('admin.products.stock', $product->id) }}" class="btn btn-outline btn-sm btn-round-icon" title="Stock" aria-label="Stock">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
        </svg>
    </a>
    <a href="{{ route('admin.products.generate-barcode', $product->id) }}"
       class="btn btn-info btn-sm btn-round-icon"
       title="{{ !empty($hasBarcode) ? 'Régénérer code-barres' : 'Générer code-barres' }}"
       aria-label="{{ !empty($hasBarcode) ? 'Régénérer code-barres' : 'Générer code-barres' }}">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h2m4 0h10M4 12h16M4 18h2m4 0h10"/>
        </svg>
    </a>
    @if($product->is_active)
        <a href="{{ route('admin.products.toggle-status', $product->id) }}" class="btn btn-warning btn-sm btn-round-icon" title="Désactiver" aria-label="Désactiver">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
            </svg>
        </a>
    @else
        <a href="{{ route('admin.products.toggle-status', $product->id) }}" class="btn btn-success btn-sm btn-round-icon" title="Activer" aria-label="Activer">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
            </svg>
        </a>
    @endif
    <a href="{{ route('admin.products.edit', $product->id) }}" class="btn btn-primary btn-sm btn-round-icon" title="Modifier" aria-label="Modifier">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
        </svg>
    </a>
    <button type="button" onclick="openDeleteModal()" class="btn btn-danger btn-sm btn-round-icon" title="Supprimer" aria-label="Supprimer">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
        </svg>
    </button>
</div>
