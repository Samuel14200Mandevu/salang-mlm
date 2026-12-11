@extends('admin.layouts.app')

@section('title', $presenter->title())

@section('content')
@php
    $dayLabel = $notification->created_at->locale(app()->getLocale())->isoFormat('dddd D MMMM YYYY');
    $dayShort = $notification->created_at->locale(app()->getLocale())->isoFormat('D MMM YYYY');
    $timeLabel = $notification->created_at->format('H:i');
    $detailRows = $presenter->detailRows();
@endphp
<div class="notifications-page notifications-detail admin-notifications-detail"
     x-data="{ menuOpen: false }"
     @keydown.escape.window="menuOpen = false">

    <header class="notifications-thread-bar">
        <a href="{{ route('admin.notifications.index') }}"
           class="notifications-thread-bar__icon-btn notifications-thread-bar__back"
           aria-label="Retour aux notifications">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
            </svg>
        </a>

        <div class="notifications-thread-bar__identity">
            <span class="notifications-thread-bar__avatar" aria-hidden="true">
                <img src="{{ asset('images/salang_logo.webp') }}" alt="" width="28" height="28" decoding="async">
            </span>
            <div class="min-w-0">
                <p class="notifications-thread-bar__name">Salang Group</p>
                <p class="notifications-thread-bar__sub">{{ $presenter->categoryLabel() }} · {{ $timeLabel }}</p>
            </div>
        </div>

        <div class="notifications-thread-bar__actions">
            <div class="notifications-thread-bar__menu" @click.outside="menuOpen = false">
                <button type="button"
                        class="notifications-thread-bar__icon-btn"
                        @click="menuOpen = !menuOpen"
                        :aria-expanded="menuOpen.toString()"
                        aria-haspopup="menu"
                        aria-controls="adminNotificationDetailMenu"
                        aria-label="Options">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="5" cy="12" r="1.75"/>
                        <circle cx="12" cy="12" r="1.75"/>
                        <circle cx="19" cy="12" r="1.75"/>
                    </svg>
                </button>
                <div id="adminNotificationDetailMenu"
                     class="notifications-thread-bar__dropdown"
                     x-show="menuOpen"
                     x-cloak
                     x-transition
                     role="menu">
                    @if($presenter->actionUrl())
                        <a href="{{ $presenter->actionUrl() }}" class="notifications-thread-bar__dropdown-item" role="menuitem" @click="menuOpen = false">
                            {{ $presenter->actionLabel() }}
                        </a>
                    @endif
                    <a href="{{ route('admin.notifications.index') }}" class="notifications-thread-bar__dropdown-item" role="menuitem" @click="menuOpen = false">
                        Retour à la liste
                    </a>
                    <form action="{{ route('admin.notifications.destroy', $notification->id) }}"
                          method="POST"
                          role="none"
                          onsubmit="return confirm('Supprimer cette notification ?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="notifications-thread-bar__dropdown-item notifications-thread-bar__dropdown-item--danger" role="menuitem">
                            Supprimer
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </header>

    <div class="notifications-detail-desktop-actions">
        <a href="{{ route('admin.notifications.index') }}" class="text-sm font-medium text-[var(--text-secondary)] hover:text-[var(--text-primary)]">
            ← Retour aux notifications
        </a>
        <form action="{{ route('admin.notifications.destroy', $notification->id) }}" method="POST"
              onsubmit="return confirm('Supprimer cette notification ?');">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-outline btn-sm text-red-600 border-red-200 hover:bg-red-50">Supprimer</button>
        </form>
    </div>

    <div class="notifications-thread notifications-thread--feed" role="log" aria-live="polite">
        <div class="notifications-thread__messages">
            <div class="notifications-thread__day" title="{{ $dayLabel }}">
                <span>{{ $dayShort }}</span>
            </div>

            <article class="notifications-detail-card notifications-detail-card--{{ $presenter->tone() }}">
                <div class="notifications-detail-card__aside">
                    <span class="notifications-detail-card__logo" aria-hidden="true">
                        <img src="{{ asset('images/salang_logo.webp') }}" alt="" width="40" height="40" decoding="async">
                    </span>
                </div>
                <div class="notifications-detail-card__body">
                    <p class="notifications-detail-card__title">{{ $presenter->title() }}</p>
                    <div class="notifications-detail-card__message">{{ $presenter->message() }}</div>

                    @if(count($detailRows) > 0)
                        <dl class="notifications-detail-card__rows">
                            @foreach($detailRows as $row)
                                <div class="notifications-detail-card__row">
                                    <dt>{{ $row['label'] }}</dt>
                                    <dd>{{ $row['value'] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif

                    <footer class="notifications-detail-card__foot">
                        <time datetime="{{ $notification->created_at->toIso8601String() }}">
                            {{ $timeLabel }} · {{ $notification->created_at->diffForHumans() }}
                        </time>
                        <span class="notifications-detail-card__cat">{{ $presenter->categoryLabel() }}</span>
                    </footer>

                    @if($presenter->actionUrl())
                        <a href="{{ $presenter->actionUrl() }}" class="notifications-detail-card__cta">
                            {{ $presenter->actionLabel() }}
                            <span aria-hidden="true">→</span>
                        </a>
                    @endif
                </div>
            </article>
        </div>
    </div>
</div>
@endsection
