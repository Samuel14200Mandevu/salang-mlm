@php
    $careerProgress = $careerProgress ?? [
        'current' => null,
        'next' => null,
        'unlocked_count' => 0,
        'total_count' => 0,
        'complete' => false,
    ];
    $bonusMonth = $bonusMonth ?? '';
    $current = $careerProgress['current'] ?? null;
    $next = $careerProgress['next'] ?? null;
    $hero = $current ?? $next;
    $heroImage = $hero['image_url'] ?? null;
    $unlockedCount = (int) ($careerProgress['unlocked_count'] ?? 0);
    $totalCount = (int) ($careerProgress['total_count'] ?? 0);

    if ($current && $next) {
        $title = $current['reward'];
        $message = 'Continuez à développer votre réseau pour atteindre le prochain bonus carrière : '.$next['reward'].' ('.$next['rank_name'].').';
    } elseif ($next) {
        $title = 'Aucun bonus carrière pour le moment';
        $message = 'Travaillez pour atteindre le prochain bonus carrière : '.$next['reward'].' ('.$next['rank_name'].').';
    } elseif ($current) {
        $title = $current['reward'];
        $message = 'Félicitations — vous avez débloqué tous les bonus carrière.';
    } else {
        $title = 'Aucun bonus carrière pour le moment';
        $message = 'Les récompenses de carrière apparaîtront lorsque vous progresserez en grade.';
    }
@endphp
<div class="commissions-mobile-feed commissions-mobile-feed--detail commissions-mobile-feed--career animate-fadeInUp delay-6">
    <ul class="commissions-mobile-feed__list">
        <li class="commissions-mobile-feed__empty">
            @if($heroImage)
                <img
                    class="commissions-career-empty__image"
                    src="{{ $heroImage }}"
                    alt="{{ $hero['reward'] ?? 'Bonus carrière' }}"
                    loading="lazy"
                >
            @else
                <svg class="w-12 h-12 mx-auto text-[var(--text-tertiary)] mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            @endif
            <p class="font-semibold text-[var(--text-primary)]">{{ $title }}</p>
            <p class="text-sm text-[var(--text-secondary)] mt-1">{{ $message }}</p>
            @if($current)
                <p class="text-xs text-[var(--text-tertiary)] mt-2">
                    {{ $unlockedCount }} / {{ $totalCount }} débloqué(s)
                    · {{ $current['rank_name'] }}
                </p>
            @endif
            <a href="{{ route('commissions.index', array_filter(['period' => $bonusMonth ?: null])) }}" class="btn btn-outline btn-sm mt-3 inline-flex w-auto">Retour aux bonus</a>
        </li>
    </ul>
</div>

{{-- Desktop : même message dans la carte détail --}}
<div class="commissions-table-card card animate-fadeInUp delay-6 commissions-career-desktop">
    <div class="commissions-mobile-feed__empty py-8">
        @if($heroImage)
            <img
                class="commissions-career-empty__image"
                src="{{ $heroImage }}"
                alt="{{ $hero['reward'] ?? 'Bonus carrière' }}"
                loading="lazy"
            >
        @endif
        <p class="font-semibold text-[var(--text-primary)] text-base sm:text-lg">{{ $title }}</p>
        <p class="text-sm text-[var(--text-secondary)] mt-1 max-w-md mx-auto">{{ $message }}</p>
        @if($current)
            <p class="text-xs text-[var(--text-tertiary)] mt-2">
                {{ $unlockedCount }} / {{ $totalCount }} débloqué(s)
                · {{ $current['rank_name'] }}
            </p>
        @endif
        <a href="{{ route('commissions.index', array_filter(['period' => $bonusMonth ?: null])) }}" class="btn btn-outline btn-sm mt-4 inline-flex w-auto">Retour aux bonus</a>
    </div>
</div>
