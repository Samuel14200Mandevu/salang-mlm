{{-- Legacy single-product sale page — unreachable (posSale redirige vers checkout). --}}
@extends('cashier.layouts.app')

@section('title', 'Point de Vente')

@section('content')
<div class="card max-w-lg mx-auto text-center space-y-3 py-8">
    <h1 class="text-xl font-bold text-[var(--text-primary)]">Vente unifiée</h1>
    <p class="text-sm text-[var(--text-secondary)]">
        Les ventes passent uniquement par <strong>Passer la commande</strong>
        (tarifs Normal/Membre et portions Flacon/½).
    </p>
    <a href="{{ route('cashier.pos') }}" class="btn btn-primary inline-flex">Retour au point de vente</a>
</div>
@endsection
