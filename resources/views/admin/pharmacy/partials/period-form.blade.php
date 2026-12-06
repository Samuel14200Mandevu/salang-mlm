<form method="GET"
      action="{{ route('admin.pharmacy.dashboard') }}"
      class="pharmacy-period shrink-0 {{ $periodFormClass ?? '' }}">
    <label class="pharmacy-period__field">
        <span>Du</span>
        <input type="date" name="from" value="{{ $from }}" aria-label="Date de début">
    </label>
    <span class="pharmacy-period__sep" aria-hidden="true">→</span>
    <label class="pharmacy-period__field">
        <span>Au</span>
        <input type="date" name="to" value="{{ $to }}" aria-label="Date de fin">
    </label>
    <button type="submit" class="pharmacy-period__submit" title="Appliquer" aria-label="Appliquer la période">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
        </svg>
    </button>
</form>
