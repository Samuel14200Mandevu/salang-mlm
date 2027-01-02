<div class="member-fintech-grid-wrap member-fintech-animate member-fintech-animate--d3">
    <p class="member-fintech-section-label">Aperçu réseau</p>
    <div class="member-fintech-grid member-fintech-grid--2x2">
        <article class="member-fintech-tile is-highlight">
            <span class="member-fintech-tile__label">PV perso</span>
            <span class="member-fintech-tile__value" data-count-up="{{ (float) ($pvPersonnel ?? 0) }}" data-count-decimals="0">{{ number_format($pvPersonnel ?? 0) }}</span>
        </article>
        <article class="member-fintech-tile">
            <span class="member-fintech-tile__label">PV équipe</span>
            <span class="member-fintech-tile__value" data-count-up="{{ (float) ($pvCumul ?? 0) }}" data-count-decimals="0">{{ number_format($pvCumul ?? 0) }}</span>
        </article>
        <article class="member-fintech-tile">
            <span class="member-fintech-tile__label">PV mois</span>
            <span class="member-fintech-tile__value" data-count-up="{{ (float) ($rankProgress['monthly_pv'] ?? 0) }}" data-count-decimals="0">{{ number_format($rankProgress['monthly_pv'] ?? 0) }}</span>
        </article>
        <article class="member-fintech-tile">
            <span class="member-fintech-tile__label">PV mois équipe</span>
            <span class="member-fintech-tile__value" data-count-up="{{ (float) ($pvMensuelEquipe ?? 0) }}" data-count-decimals="0" data-pv-mensuel-equipe>{{ number_format($pvMensuelEquipe ?? 0) }}</span>
        </article>
        <article class="member-fintech-tile">
            <span class="member-fintech-tile__label">Filleuls direct</span>
            <span class="member-fintech-tile__value" data-count-up="{{ (float) ($totalDownlines ?? 0) }}" data-count-decimals="0">{{ $totalDownlines ?? 0 }}</span>
        </article>
        <article class="member-fintech-tile" title="Filleuls ayant travaillé ce mois sur le total du réseau">
            <span class="member-fintech-tile__label">Filleuls actifs mois</span>
            <span class="member-fintech-tile__value" data-downline-activity><span data-count-up="{{ (int) ($downlineActivity['worked'] ?? 0) }}" data-count-decimals="0">{{ number_format($downlineActivity['worked'] ?? 0, 0, ',', ' ') }}</span>/{{ number_format($downlineActivity['total'] ?? 0, 0, ',', ' ') }}</span>
        </article>
    </div>
</div>
