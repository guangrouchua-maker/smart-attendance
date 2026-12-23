@extends('layouts.app')

@section('title', 'Notifications')

@php
  $icon = ['info' => '!', 'success' => '✓', 'warning' => '!', 'danger' => '✕'];
@endphp

@section('content')
      <section class="page-header">
        <p class="eyebrow">NOTIFICATIONS</p>
        <h1>Notifications</h1>
        <p>{{ auth()->user()->isLecturer() ? 'Updates about check-ins that need your review.' : 'Updates about your classes and attendance records.' }}</p>
      </section>

      @if (session('status'))
        <p class="notif-page-status" role="status">✓ {{ session('status') }}</p>
      @endif

      <div class="notif-toolbar">
        <div class="filter-tabs" role="tablist" aria-label="Filter notifications">
          <a class="filter-tab {{ $filter === 'all' ? 'active' : '' }}" href="{{ route('notifications.index') }}">All <span class="tab-count">{{ $totalCount }}</span></a>
          <a class="filter-tab {{ $filter === 'unread' ? 'active' : '' }}" href="{{ route('notifications.index', ['filter' => 'unread']) }}">Unread <span class="tab-count">{{ $unreadCount }}</span></a>
        </div>
        @if ($unreadCount)
          <form method="POST" action="{{ route('notifications.readAll') }}">
            @csrf
            <button type="submit" class="mark-all-page-btn">Mark all as read</button>
          </form>
        @endif
      </div>

      <div class="notif-history-panel">
        <div class="notification-list">
          @forelse ($notifications as $n)
            @php $tone = $n->data['tone'] ?? 'info'; @endphp
            <a class="notification-item" href="{{ route('notifications.open', $n->id) }}" data-unread="{{ $n->read_at ? 'false' : 'true' }}">
              <span class="notification-tone {{ $tone }}" aria-hidden="true">{{ $icon[$tone] ?? '!' }}</span>
              <span class="notification-body">
                <strong>{{ $n->data['title'] ?? 'Notification' }}</strong>
                <span class="notification-message">{{ $n->data['message'] ?? '' }}</span>
                <span class="notification-meta">{{ $n->created_at->format('j M Y, g:i A') }} · {{ $n->created_at->diffForHumans() }}{{ $n->read_at ? '' : ' · Unread' }}</span>
              </span>
            </a>
          @empty
            <p class="notification-empty-state">{{ $filter === 'unread' ? 'No unread notifications.' : 'No notifications yet.' }}</p>
          @endforelse
        </div>

        @if ($notifications->hasPages())
          <div class="notif-pager">
            @if ($notifications->onFirstPage())
              <span class="disabled">← Newer</span>
            @else
              <a href="{{ $notifications->previousPageUrl() }}">← Newer</a>
            @endif
            <span>Page {{ $notifications->currentPage() }} of {{ $notifications->lastPage() }}</span>
            @if ($notifications->hasMorePages())
              <a href="{{ $notifications->nextPageUrl() }}">Older →</a>
            @else
              <span class="disabled">Older →</span>
            @endif
          </div>
        @endif
      </div>
@endsection
