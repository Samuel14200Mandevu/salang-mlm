@extends('admin.layouts.app')

@section('title', 'Détail poubelle')

@section('content')
<div class="mx-auto max-w-3xl space-y-4">
    <div class="flex items-center justify-between gap-3">
        <div>
            <a href="{{ route('admin.member-trash.index') }}" class="text-sm text-[var(--text-secondary)] hover:underline">← Poubelle</a>
            <h1 class="text-xl font-semibold text-[var(--text-primary)]">{{ $item->title ?? 'Élément poubelle' }}</h1>
        </div>
        @unless($item->isPurged())
            <form method="POST" action="{{ route('admin.member-trash.destroy', $item->id) }}" onsubmit="return confirm('Retirer définitivement cet élément de la poubelle ?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline btn-sm text-red-600 border-red-300">Purger</button>
            </form>
        @endunless
    </div>

    <div class="rounded-xl border border-[var(--border-color)] bg-[var(--bg-card)] p-4 space-y-3">
        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 text-sm">
            <div>
                <dt class="text-xs text-[var(--text-secondary)]">Membre</dt>
                <dd class="font-medium">{{ $item->user?->name ?? '—' }}</dd>
                <dd class="text-xs text-[var(--text-secondary)]">{{ $item->user?->email }} · {{ $item->user?->sponsor_id }}</dd>
            </div>
            <div>
                <dt class="text-xs text-[var(--text-secondary)]">Date suppression</dt>
                <dd>{{ $item->trashed_at?->format('d/m/Y H:i') ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-[var(--text-secondary)]">Type</dt>
                <dd>{{ $item->item_type_label }}</dd>
            </div>
            <div>
                <dt class="text-xs text-[var(--text-secondary)]">Action</dt>
                <dd>{{ $item->action_label }}</dd>
            </div>
            <div>
                <dt class="text-xs text-[var(--text-secondary)]">Montant</dt>
                <dd class="font-semibold">${{ number_format((float) $item->amount, 2) }} {{ $item->currency }}</dd>
            </div>
            <div>
                <dt class="text-xs text-[var(--text-secondary)]">Référence</dt>
                <dd>{{ $item->reference ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-[var(--text-secondary)]">Méthode / canal</dt>
                <dd>{{ $item->method ?? '—' }} @if($item->provider)· {{ $item->provider }}@endif</dd>
            </div>
            <div>
                <dt class="text-xs text-[var(--text-secondary)]">Statut</dt>
                <dd>{{ $item->status_before ?? '—' }} → {{ $item->status_after ?? '—' }}</dd>
            </div>
            @if($item->summary)
                <div class="sm:col-span-2">
                    <dt class="text-xs text-[var(--text-secondary)]">Résumé</dt>
                    <dd>{{ $item->summary }}</dd>
                </div>
            @endif
            @if($item->isPurged())
                <div class="sm:col-span-2">
                    <dt class="text-xs text-[var(--text-secondary)]">Purgé</dt>
                    <dd>{{ $item->purged_at?->format('d/m/Y H:i') }} par {{ $item->purgedBy?->name ?? 'admin' }}</dd>
                </div>
            @endif
        </dl>
    </div>

    <div class="rounded-xl border border-[var(--border-color)] bg-[var(--bg-card)] p-4">
        <h2 class="mb-2 text-sm font-semibold">Snapshot</h2>
        <pre class="overflow-x-auto rounded-lg bg-[var(--bg-secondary)] p-3 text-xs text-[var(--text-secondary)]">{{ json_encode($item->snapshot ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
    </div>
</div>
@endsection
