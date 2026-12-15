{{-- Liste mobile (cartes Binance) — sync AJAX via #withdrawalsMobileList --}}
<div id="withdrawalsMobileList" class="admin-wallet-list md:hidden">
    @forelse($withdrawals as $withdrawal)
        @php
            $owner = $withdrawal->user;
            $ownerName = $owner?->name ?? ('Utilisateur #' . $withdrawal->user_id);
            $ownerEmail = $owner?->email ?? '';
            $sponsorCode = $owner?->sponsor_id;
            $statusMap = [
                'pending' => ['label' => 'En attente', 'class' => 'badge-warning'],
                'processing' => ['label' => 'En traitement', 'class' => 'badge-info'],
                'approved' => ['label' => '2ᵉ validation', 'class' => 'badge-info'],
                'completed' => ['label' => 'Terminé', 'class' => 'badge-success'],
                'failed' => ['label' => 'Échoué', 'class' => 'badge-danger'],
                'rejected' => ['label' => 'Refusé', 'class' => 'badge-danger'],
                'cancelled' => ['label' => 'Annulé', 'class' => 'badge-secondary'],
            ];
            $status = $statusMap[$withdrawal->status] ?? [
                'label' => ucfirst((string) $withdrawal->status),
                'class' => 'badge-secondary',
            ];
        @endphp
        <a href="{{ route('admin.withdrawals.show', $withdrawal->id) }}" class="admin-wallet-card">
            <div class="admin-wallet-card__main">
                <div class="admin-wallet-card__avatar" aria-hidden="true">
                    {{ strtoupper(substr($ownerName, 0, 1)) }}
                </div>
                <div class="admin-wallet-card__text">
                    <span class="admin-wallet-card__name">{{ $ownerName }}</span>
                    @if($ownerEmail !== '')
                        <span class="admin-wallet-card__email" title="{{ $ownerEmail }}">{{ $ownerEmail }}</span>
                    @endif
                </div>
                <div class="admin-wallet-card__balance-wrap">
                    <span class="admin-wallet-card__balance">${{ number_format((float) $withdrawal->amount, 2) }}</span>
                    <svg class="admin-wallet-card__chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                    </svg>
                </div>
            </div>
            <div class="admin-wallet-card__meta">
                <span class="admin-wallet-card__code">#{{ $withdrawal->id }}</span>
                @if($sponsorCode)
                    <span class="admin-wallet-card__chip">{{ $sponsorCode }}</span>
                @endif
                <span class="admin-wallet-card__chip">{{ ucfirst((string) ($withdrawal->method ?? 'N/A')) }}</span>
                <span class="admin-wallet-card__chip">{{ $withdrawal->created_at->format('d/m/Y') }}</span>
                <span class="admin-wallet-card__status badge {{ $status['class'] }}">
                    {{ $status['label'] }}
                </span>
            </div>
        </a>
    @empty
        <x-ui.empty-state
            title="Aucun retrait"
            description="{{ (request('search') || request('status') || request('method')) ? 'Aucun résultat pour ces filtres.' : 'Les retraits apparaîtront ici lorsqu\'ils seront demandés.' }}"
        >
            <x-slot:icon>
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </x-slot:icon>
        </x-ui.empty-state>
    @endforelse
</div>
