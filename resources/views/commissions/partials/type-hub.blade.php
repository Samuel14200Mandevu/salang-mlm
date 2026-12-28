@php
    $bonusByType = $bonusByType ?? [];
    $bonusMonth = $bonusMonth ?? '';
    $bonusMonthLabel = $bonusMonthLabel ?? '';
    $selectedType = $selectedType ?? '';
    $careerProgress = $careerProgress ?? null;
    $typeOrder = ['sponsor', 'direct', 'indirect', 'leadership', 'cash_pos', 'career'];
    $typeMeta = [
        'sponsor' => ['tone' => 'sponsor'],
        'direct' => ['tone' => 'direct'],
        'indirect' => ['tone' => 'indirect'],
        'leadership' => ['tone' => 'leadership'],
        'cash_pos' => ['tone' => 'cash_pos'],
        'career' => ['tone' => 'career'],
    ];
    $typeFallbackLabels = [
        'sponsor' => 'Commission de parrainage',
        'cash_pos' => 'Profit POS',
        'career' => 'Bonus carrière',
    ];
@endphp
<section class="commissions-type-hub" aria-labelledby="commissions-type-hub-title">
    <div class="commissions-type-hub__head">
        <div>
            <h2 id="commissions-type-hub-title" class="commissions-type-hub__title">Mes bonus</h2>
            @if($bonusMonthLabel)
                <p class="commissions-type-hub__month">{{ $bonusMonthLabel }}</p>
            @endif
        </div>
    </div>

    <div class="commissions-type-hub__grid commissions-type-hub__grid--6">
        @foreach($typeOrder as $key)
            @php
                $isCareer = $key === 'career';
                if ($isCareer) {
                    $unlocked = (int) ($careerProgress['unlocked_count'] ?? 0);
                    $total = (int) ($careerProgress['total_count'] ?? 0);
                    $nextReward = $careerProgress['next']['reward'] ?? null;
                    $currentReward = $careerProgress['current']['reward'] ?? null;
                    $row = [
                        'label' => 'Bonus carrière',
                        'value_text' => $currentReward ?: '—',
                        'meta' => $nextReward
                            ? 'Prochain : '.$nextReward
                            : ($unlocked.'/'.$total.' débloqué(s)'),
                    ];
                } else {
                    $row = $bonusByType[$key] ?? [
                        'label' => $typeFallbackLabels[$key] ?? ucfirst($key),
                        'total' => 0,
                        'count' => 0,
                    ];
                    $row['value_text'] = '$'.number_format((float) ($row['total'] ?? 0), 2);
                    $row['meta'] = match ($key) {
                        'cash_pos' => ((int) ($row['count'] ?? 0)).' ligne(s) · cash inclus',
                        'sponsor' => ((int) ($row['count'] ?? 0)).' ligne(s) · déjà payé',
                        default => ((int) ($row['count'] ?? 0)).' ligne(s)',
                    };
                }
                $isActive = ! $isCareer && $selectedType === $key;
            @endphp
            @if($isCareer)
                <button
                    type="button"
                    class="commissions-type-card commissions-type-card--career"
                    data-career-bonus-open
                >
                    <span class="commissions-type-card__text">
                        <span class="commissions-type-card__label">{{ $row['label'] }}</span>
                        <span class="commissions-type-card__value">{{ $row['value_text'] }}</span>
                        <span class="commissions-type-card__meta">{{ $row['meta'] }}</span>
                    </span>
                    <span class="commissions-type-card__chevron" aria-hidden="true">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                    </span>
                </button>
            @else
                <a
                    href="{{ route('commissions.index', array_filter(['type' => $key, 'period' => $bonusMonth ?: null])) }}"
                    class="commissions-type-card commissions-type-card--{{ $typeMeta[$key]['tone'] }}{{ $isActive ? ' is-active' : '' }}"
                    @if($isActive) aria-current="page" @endif
                >
                    <span class="commissions-type-card__text">
                        <span class="commissions-type-card__label">{{ $row['label'] }}</span>
                        <span class="commissions-type-card__value">{{ $row['value_text'] }}</span>
                        <span class="commissions-type-card__meta">{{ $row['meta'] }}</span>
                    </span>
                    <span class="commissions-type-card__chevron" aria-hidden="true">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                    </span>
                </a>
            @endif
        @endforeach
    </div>
</section>
