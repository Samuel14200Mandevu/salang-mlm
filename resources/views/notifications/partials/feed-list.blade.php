@php
    use App\Support\NotificationPresenter;
    use Illuminate\Contracts\Pagination\Paginator;
    use Illuminate\Support\Carbon;

    $showRouteName = $showRouteName ?? 'notifications.show';
    $emptyTitle = $emptyTitle ?? 'Aucune notification';
    $emptyHint = $emptyHint ?? 'Vous n’avez pas encore de notifications.';
    $emptyFilteredHint = $emptyFilteredHint ?? 'Aucun résultat pour ces filtres.';
    $isFiltered = (bool) ($isFiltered ?? false);
    $selectable = (bool) ($selectable ?? false);
    $onlyAnnouncementLinks = (bool) ($onlyAnnouncementLinks ?? false);
    $financeSheetInline = (bool) ($financeSheetInline ?? false);
    $accountSheetInline = (bool) ($accountSheetInline ?? $financeSheetInline);
    $markReadRouteName = $markReadRouteName ?? 'notifications.mark-read';

    $items = $notifications instanceof Paginator
        ? collect($notifications->items())
        : collect($notifications);

    $grouped = $items->groupBy(function ($notification) {
        return $notification->created_at->timezone(config('app.timezone'))->toDateString();
    });
@endphp

<div class="notifications-feed notifications-feed--operator {{ $selectable ? 'notifications-feed--selectable' : '' }}"
     @if($selectable) id="notificationsFeedSelectable" @endif>
    @forelse($grouped as $dateKey => $dayNotifications)
        @php
            $dayCarbon = Carbon::parse($dateKey)->locale(app()->getLocale());
            $dayLabel = $dayCarbon->isoFormat('D MMM YYYY');
        @endphp

        <div class="notifications-feed__day">
            <span>{{ $dayLabel }}</span>
        </div>

        @foreach($dayNotifications as $notification)
            @php
                $p = NotificationPresenter::make($notification);
                $isAnnouncement = $p->isPublicationAnnouncement();
                $financePayload = ($financeSheetInline && $p->isFinance()) ? $p->financeSheetPayload() : null;
                $accountPayload = ($accountSheetInline && $p->isAccount()) ? $p->accountSheetPayload() : null;
                $sheetPayload = $financePayload ?: $accountPayload;
                $originUrl = $sheetPayload ? null : $p->feedOriginUrl(true);
                $markReadOnClick = false;

                if ($sheetPayload) {
                    $tag = 'button';
                    $href = null;
                } elseif ($originUrl) {
                    $tag = 'a';
                    $href = $originUrl;
                    // openLinked marque via show si manquant ; sinon mark-read avant navigation
                    $markReadOnClick = ! $isAnnouncement;
                } elseif ($onlyAnnouncementLinks) {
                    $tag = 'div';
                    $href = null;
                } else {
                    $tag = 'a';
                    $href = route($showRouteName, $notification->id);
                }
            @endphp
            <{{ $tag }}
               @if($tag === 'a' && $href) href="{{ $href }}" @endif
               @if($tag === 'button') type="button" @endif
               @if($financePayload)
                   data-wallet-tx-open="{{ base64_encode(json_encode($financePayload, JSON_UNESCAPED_UNICODE)) }}"
                   data-notif-mark-read="{{ route($markReadRouteName, $notification->id) }}"
               @elseif($accountPayload)
                   data-account-notif-open="{{ base64_encode(json_encode($accountPayload, JSON_UNESCAPED_UNICODE)) }}"
                   data-notif-mark-read="{{ route($markReadRouteName, $notification->id) }}"
               @elseif($markReadOnClick)
                   data-notif-mark-read="{{ route($markReadRouteName, $notification->id) }}"
               @endif
               class="notifications-feed__card notifications-feed__card--{{ $p->tone() }} {{ $p->isUnread() ? 'is-unread' : '' }} {{ ($href || $sheetPayload) ? '' : 'is-static' }}"
               data-notif-id="{{ $notification->id }}"
               @if($selectable) data-notif-selectable="1" @endif>
                @if($selectable)
                    <span class="notifications-feed__check" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                        </svg>
                    </span>
                @endif
                <div class="notifications-feed__card-aside">
                    <span class="notifications-feed__card-logo" aria-hidden="true">
                        <img src="{{ asset('images/salang_logo.webp') }}" alt="" width="36" height="36" decoding="async" loading="lazy">
                    </span>
                    @if($p->isUnread())
                        <span class="notifications-feed__card-unread" aria-label="Non lue"></span>
                    @endif
                </div>
                <div class="notifications-feed__card-body">
                    <p class="notifications-feed__card-title">{{ $p->title() }}</p>
                    <p class="notifications-feed__card-message">{{ $p->message() }}</p>
                    <div class="notifications-feed__card-meta">
                        <span>{{ $p->categoryLabel() }}</span>
                        <time datetime="{{ $notification->created_at->toIso8601String() }}">
                            {{ $notification->created_at->format('H:i') }}
                            · {{ $notification->created_at->diffForHumans() }}
                        </time>
                    </div>
                </div>
            </{{ $tag }}>
        @endforeach
    @empty
        <div class="notifications-feed__empty card p-8 text-center">
            <svg class="mx-auto w-12 h-12 text-[var(--text-tertiary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
            </svg>
            <h3 class="mt-3 text-lg font-semibold text-[var(--text-primary)]">{{ $emptyTitle }}</h3>
            <p class="mt-1 text-sm text-[var(--text-secondary)]">
                {{ $isFiltered ? $emptyFilteredHint : $emptyHint }}
            </p>
        </div>
    @endforelse
</div>
