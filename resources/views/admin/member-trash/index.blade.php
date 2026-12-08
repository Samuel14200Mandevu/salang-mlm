@extends('admin.layouts.app')

@section('title', 'Poubelle membre')

@section('content')
<div class="space-y-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <div>
                <a href="{{ route('admin.settings') }}" class="text-sm text-[var(--text-secondary)] hover:underline">← Paramètres</a>
                <h1 class="text-xl font-semibold text-[var(--text-primary)]">Poubelle membre</h1>
                <p class="text-sm text-[var(--text-secondary)]">
                    Suppressions et masquages effectués par les membres (dépôts / retraits). Visible admin uniquement.
                </p>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
        <div class="rounded-xl border border-[var(--border-color)] bg-[var(--bg-card)] p-3">
            <p class="text-xs text-[var(--text-secondary)]">Total</p>
            <p class="text-lg font-semibold">{{ $stats['total'] }}</p>
        </div>
        <div class="rounded-xl border border-[var(--border-color)] bg-[var(--bg-card)] p-3">
            <p class="text-xs text-[var(--text-secondary)]">Dépôts</p>
            <p class="text-lg font-semibold">{{ $stats['deposits'] }}</p>
        </div>
        <div class="rounded-xl border border-[var(--border-color)] bg-[var(--bg-card)] p-3">
            <p class="text-xs text-[var(--text-secondary)]">Retraits</p>
            <p class="text-lg font-semibold">{{ $stats['withdrawals'] }}</p>
        </div>
        <div class="rounded-xl border border-[var(--border-color)] bg-[var(--bg-card)] p-3">
            <p class="text-xs text-[var(--text-secondary)]">Annulés</p>
            <p class="text-lg font-semibold">{{ $stats['cancelled'] }}</p>
        </div>
        <div class="rounded-xl border border-[var(--border-color)] bg-[var(--bg-card)] p-3">
            <p class="text-xs text-[var(--text-secondary)]">Masqués</p>
            <p class="text-lg font-semibold">{{ $stats['hidden'] }}</p>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.member-trash.index') }}" class="flex flex-col gap-2 rounded-xl border border-[var(--border-color)] bg-[var(--bg-card)] p-3 sm:flex-row sm:items-center">
        <input
            type="search"
            name="search"
            value="{{ request('search') }}"
            placeholder="Membre, référence…"
            class="input flex-1"
        >
        <select name="type" class="input sm:w-40">
            <option value="">Tous types</option>
            <option value="deposit" @selected(request('type') === 'deposit')>Dépôts</option>
            <option value="withdrawal" @selected(request('type') === 'withdrawal')>Retraits</option>
        </select>
        <select name="action" class="input sm:w-44">
            <option value="">Toutes actions</option>
            <option value="cancelled" @selected(request('action') === 'cancelled')>Annulé</option>
            <option value="hidden" @selected(request('action') === 'hidden')>Masqué</option>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Filtrer</button>
    </form>

    <div class="overflow-hidden rounded-xl border border-[var(--border-color)] bg-[var(--bg-card)]">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-[var(--bg-secondary)] text-left text-xs uppercase tracking-wide text-[var(--text-secondary)]">
                    <tr>
                        <th class="px-3 py-2">Date</th>
                        <th class="px-3 py-2">Membre</th>
                        <th class="px-3 py-2">Type</th>
                        <th class="px-3 py-2">Action</th>
                        <th class="px-3 py-2">Montant</th>
                        <th class="px-3 py-2">Réf.</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        <tr class="border-t border-[var(--border-light)] hover:bg-[var(--bg-hover)]">
                            <td class="px-3 py-2 whitespace-nowrap">
                                {{ $item->trashed_at?->format('d/m/Y H:i') }}
                            </td>
                            <td class="px-3 py-2">
                                <div class="font-medium">{{ $item->user?->name ?? '—' }}</div>
                                <div class="text-xs text-[var(--text-secondary)]">
                                    {{ $item->user?->sponsor_id ?? $item->user?->email }}
                                </div>
                            </td>
                            <td class="px-3 py-2">{{ $item->item_type_label }}</td>
                            <td class="px-3 py-2">{{ $item->action_label }}</td>
                            <td class="px-3 py-2 font-medium">${{ number_format((float) $item->amount, 2) }}</td>
                            <td class="px-3 py-2 text-xs">{{ $item->reference ?? '—' }}</td>
                            <td class="px-3 py-2 text-right">
                                <a href="{{ route('admin.member-trash.show', $item->id) }}" class="btn btn-outline btn-sm">Voir</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-3 py-8 text-center text-[var(--text-secondary)]">
                                Aucune suppression membre pour le moment.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($items->hasPages())
            <div class="border-t border-[var(--border-light)] p-3">
                <x-salang-pagination :paginator="$items" />
            </div>
        @endif
    </div>
</div>
@endsection
