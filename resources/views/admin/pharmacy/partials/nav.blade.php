@php
    $backUrl = $pharmacyBackUrl ?? route('admin.pharmacy.dashboard');
    $backLabel = $pharmacyBackLabel ?? 'Retour à Pharmacie';
    $backClass = $pharmacyBackClass ?? 'btn btn-outline btn-sm btn-round-icon';
@endphp
<a href="{{ $backUrl }}"
   class="{{ $backClass }}"
   title="{{ $backLabel }}"
   aria-label="{{ $backLabel }}">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
    </svg>
</a>
