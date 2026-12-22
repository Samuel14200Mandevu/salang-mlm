{{-- resources/views/admin/withdrawals/partials/table_rows.blade.php --}}
@forelse($withdrawals as $withdrawal)
    @php
        $statusLabels = [
            'pending' => 'En attente',
            'processing' => $withdrawal->awaitsTransferConfirmation() ? 'Transfert à confirmer' : 'En traitement',
            'approved' => '2ᵉ validation',
            'completed' => 'Terminé',
            'failed' => 'Échoué',
            'rejected' => 'Refusé',
            'cancelled' => 'Annulé',
        ];
        $statusClasses = [
            'pending' => 'badge-warning',
            'processing' => 'badge-info',
            'approved' => 'badge-info',
            'completed' => 'badge-success',
            'failed' => 'badge-danger',
            'rejected' => 'badge-danger',
            'cancelled' => 'badge-secondary',
        ];
        $showUrl = route('admin.withdrawals.show', $withdrawal->id);
        $owner = $withdrawal->user;
    @endphp
    <tr class="withdrawal-row"
        role="link"
        tabindex="0"
        data-href="{{ $showUrl }}"
        onclick="window.location='{{ $showUrl }}'"
        onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();window.location=this.dataset.href}">
        <td class="font-medium text-sm">
            {{ $owner?->name ?? 'N/A' }}
            <span class="text-[10px] text-[var(--text-secondary)] block">
                @if($owner?->sponsor_id)
                    <span class="font-mono font-semibold text-[var(--color-primary-600)]">{{ $owner->sponsor_id }}</span>
                    @if($owner?->email) · @endif
                @endif
                @if($owner?->email)
                    {{ $owner->email }}
                @endif
            </span>
        </td>
        <td class="font-bold text-sm text-[var(--ui-stat-success)] tabular-nums">
            {{ number_format((float) $withdrawal->amount, 2) }} $
        </td>
        <td class="hidden md:table-cell">
            <span class="badge badge-info text-[10px] sm:text-xs">
                {{ $withdrawal->method_label }}
            </span>
        </td>
        <td>
            <span class="badge {{ $statusClasses[$withdrawal->status] ?? 'badge-warning' }} text-[10px] sm:text-xs">
                {{ $statusLabels[$withdrawal->status] ?? ucfirst((string) $withdrawal->status) }}
            </span>
        </td>
        <td class="hidden lg:table-cell text-[var(--text-secondary)] text-xs sm:text-sm">
            {{ $withdrawal->created_at->format('d/m/Y H:i') }}
        </td>
    </tr>
@empty
    <tr>
        <td colspan="5" class="text-center py-8 text-[var(--text-secondary)]">
            <svg class="w-12 h-12 sm:w-16 sm:h-16 mx-auto text-[var(--text-tertiary)] mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <p class="text-base sm:text-lg font-medium">Aucun retrait</p>
            <p class="text-sm text-[var(--text-tertiary)]">
                @if(request('search') || request('status') || request('method'))
                    Aucun résultat pour ces critères
                @else
                    Les retraits apparaîtront ici lorsqu'ils seront demandés
                @endif
            </p>
        </td>
    </tr>
@endforelse
