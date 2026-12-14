@php
    $careerProgress = $careerProgress ?? [
        'current' => null,
        'next' => null,
        'unlocked_count' => 0,
        'total_count' => 0,
        'complete' => false,
    ];
    $current = $careerProgress['current'] ?? null;
    $next = $careerProgress['next'] ?? null;
    $hero = $current ?? $next;
    $heroImage = $hero['image_url'] ?? null;
    $unlockedCount = (int) ($careerProgress['unlocked_count'] ?? 0);
    $totalCount = (int) ($careerProgress['total_count'] ?? 0);
@endphp
<div class="commissions-career-panel animate-fadeInUp delay-6">
    <div class="commissions-career-panel__card">
        @if($heroImage)
            <div class="commissions-career-panel__media">
                <img src="{{ $heroImage }}" alt="{{ $hero['reward'] ?? 'Bonus carrière' }}" loading="lazy">
            </div>
        @else
            <div class="commissions-career-panel__media commissions-career-panel__media--placeholder" aria-hidden="true">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </div>
        @endif

        <div class="commissions-career-panel__body">
            @if($current)
                <p class="commissions-career-panel__eyebrow">Votre bonus carrière</p>
                <h3 class="commissions-career-panel__title">{{ $current['reward'] }}</h3>
                <p class="commissions-career-panel__rank">Grade {{ $current['rank_name'] }} · niveau {{ $current['level'] }}</p>
                <p class="commissions-career-panel__meta">{{ $unlockedCount }} / {{ $totalCount }} bonus débloqué(s)</p>
            @else
                <p class="commissions-career-panel__eyebrow">Bonus carrière</p>
                <h3 class="commissions-career-panel__title">Pas encore débloqué</h3>
                <p class="commissions-career-panel__rank">Atteignez le grade Directeur pour votre première récompense</p>
            @endif

            @if($next)
                <div class="commissions-career-panel__next">
                    <p class="commissions-career-panel__next-label">Prochain objectif</p>
                    <p class="commissions-career-panel__next-reward">{{ $next['reward'] }}</p>
                    <p class="commissions-career-panel__message">
                        Continuez à développer votre réseau pour atteindre le prochain bonus carrière :
                        <strong>{{ $next['reward'] }}</strong>
                        ({{ $next['rank_name'] }}).
                    </p>
                </div>
            @elseif(!empty($careerProgress['complete']))
                <div class="commissions-career-panel__next">
                    <p class="commissions-career-panel__message">
                        Félicitations — vous avez débloqué tous les bonus carrière. Continuez à inspirer votre équipe.
                    </p>
                </div>
            @endif
        </div>
    </div>
</div>
