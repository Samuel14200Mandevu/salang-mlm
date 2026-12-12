{{-- Cloche membre — pastille ronde (styles inline pour affichage garanti) --}}
@auth
@php
    $actionFeedbackType = \App\Notifications\ActionFeedbackNotification::class;
    $actionUnread = auth()->user()?->unreadNotifications()
        ->where('type', $actionFeedbackType)
        ->count() ?? 0;
    $inboxUnread = auth()->user()?->unreadNotifications()
        ->where('type', '!=', $actionFeedbackType)
        ->count() ?? 0;
    $bellUnread = (int) $actionUnread + (int) $inboxUnread;
@endphp

<a href="{{ route('notifications.index') }}"
   id="memberBellBtn"
   class="member-mobile-topbar__notify member-mobile-topbar__notifications relative inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-slate-200 bg-slate-100 text-slate-700"
   style="width:2.5rem;height:2.5rem;border-radius:999px;background:#e8edf4;border:1px solid rgba(15,23,42,.1);color:#334155;"
   title="Notifications"
   aria-label="Notifications{{ $bellUnread > 0 ? ' ('.$bellUnread.' non lue'.($bellUnread > 1 ? 's' : '').')' : '' }}">
    <svg class="h-5 w-5" style="width:1.25rem;height:1.25rem;" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
    </svg>

    <span id="memberHeaderDot"
          class="notification-dot workflow-notify-accent"
          @if($bellUnread <= 0) hidden @endif
          aria-hidden="true"></span>
    <span id="memberHeaderBadge"
          class="workflow-notify-accent absolute -top-0.5 -right-0.5 flex items-center justify-center min-w-[1rem] h-4 px-1 text-[8px] font-bold rounded-full text-white"
          @if($bellUnread <= 0) hidden @endif
          data-notif-unread="{{ $bellUnread }}">
        {{ $bellUnread > 0 ? ($bellUnread > 99 ? '99+' : $bellUnread) : '0' }}
    </span>
</a>

@if(session('_action_feedback_pulse'))
    <script>
    (function () {
        document.body.classList.add('has-action-feedback-notify');
        var btn = document.getElementById('memberBellBtn');
        if (btn) {
            btn.classList.add('action-feedback-bell-pulse');
            setTimeout(function () { btn.classList.remove('action-feedback-bell-pulse'); }, 1800);
        }
    })();
    </script>
@endif
@endauth
