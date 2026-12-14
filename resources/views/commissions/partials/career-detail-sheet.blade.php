@php
    $careerProgress = $careerProgress ?? \App\Support\CareerQualificationPrizes::memberProgress(auth()->user());
    $current = $careerProgress['current'] ?? null;
    $next = $careerProgress['next'] ?? null;
    // Image du bonus déjà débloqué ; sinon objectif suivant (aucun bonus encore).
    $hero = $current ?? $next;
    $heroImage = $hero['image_url'] ?? null;
    $unlockedCount = (int) ($careerProgress['unlocked_count'] ?? 0);
    $totalCount = (int) ($careerProgress['total_count'] ?? 0);
    $gradeLevel = (int) ($careerProgress['current_level'] ?? 0);
    $gradeMax = 9;

    if ($current && $next) {
        $title = $current['reward'];
        $subtitle = 'Continuez à développer votre réseau pour atteindre le prochain bonus carrière : '.$next['reward'].' ('.$next['rank_name'].').';
    } elseif ($next) {
        $title = 'Aucun bonus carrière pour le moment';
        $subtitle = 'Travaillez pour atteindre le prochain bonus carrière : '.$next['reward'].' ('.$next['rank_name'].').';
    } elseif ($current) {
        $title = $current['reward'];
        $subtitle = 'Félicitations — vous avez débloqué tous les bonus carrière.';
    } else {
        $title = 'Aucun bonus carrière pour le moment';
        $subtitle = 'Les récompenses de carrière apparaîtront lorsque vous progresserez en grade.';
    }
@endphp
{{-- Même chrome centré que l’historique portefeuille / détail notification --}}
<div
    id="careerBonusDetailSheet"
    class="member-pay-result-overlay member-wallet-tx-sheet career-bonus-sheet"
    hidden
    role="dialog"
    aria-modal="true"
    aria-labelledby="careerBonusDetailTitle"
    data-career-bonus-sheet
>
    <div class="member-pay-result member-pay-result--success career-bonus-sheet__card" data-career-bonus-card>
        <button
            type="button"
            class="member-pay-result__close"
            data-career-bonus-close
            aria-label="Fermer"
        >
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
            </svg>
        </button>

        <div class="career-bonus-sheet__media{{ $heroImage ? '' : ' career-bonus-sheet__media--placeholder' }}" aria-hidden="true">
            @if($heroImage)
                <img src="{{ $heroImage }}" alt="" loading="lazy" decoding="async">
            @else
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            @endif
        </div>

        <div class="career-bonus-sheet__body">
            <h2 id="careerBonusDetailTitle" class="member-pay-result__title">{{ $title }}</h2>
            <p class="member-pay-result__sub">{{ $subtitle }}</p>

            <div class="member-pay-result__details">
                <h3 class="member-pay-result__details-title">Bonus carrière</h3>
                <dl class="member-pay-result__rows">
                    <div class="member-pay-result__row">
                        <dt>Grade</dt>
                        <dd>{{ max(0, min($gradeMax, $gradeLevel)) }} / {{ $gradeMax }}</dd>
                    </div>
                    <div class="member-pay-result__row">
                        <dt>Bonus débloqués</dt>
                        <dd>{{ $unlockedCount }} / {{ $totalCount }}</dd>
                    </div>
                    @if($current)
                        <div class="member-pay-result__row">
                            <dt>Actuel</dt>
                            <dd>{{ $current['reward'] }} · {{ $current['rank_name'] }}</dd>
                        </div>
                    @endif
                    @if($next)
                        <div class="member-pay-result__row">
                            <dt>Prochain</dt>
                            <dd>{{ $next['reward'] }} · {{ $next['rank_name'] }}</dd>
                        </div>
                    @endif
                </dl>
            </div>

            <button type="button" class="member-pay-result__btn" data-career-bonus-close>
                Fermer
            </button>
        </div>
    </div>
</div>
