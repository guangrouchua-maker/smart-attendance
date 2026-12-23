{{-- Shared page shell for logged-in users: sidebar, top bar and mobile menu. --}}
@php
  $user = auth()->user();

  // Each menu item: [label, icon, link, route name used to highlight the current page, badge count]
  $pendingReviews = $user->isLecturer() ? app(\App\Services\ReviewService::class)->pendingCount($user) : 0;

  $menu = $user->isLecturer()
      ? [
          ['Dashboard',             '⌂', route('lecturer.dashboard'), 'lecturer.dashboard', null],
          ['Attendance sessions',   '⌑', route('lecturer.sessions.index'), 'lecturer.sessions.*', null],
          ['Attendance records',    '▤', route('lecturer.records.index'), 'lecturer.records.*', null],
          ['Suspicious attendance', '!', route('lecturer.suspicious.index'), 'lecturer.suspicious.*', $pendingReviews],
          ['Attendance reports',    '⎙', route('lecturer.reports.index'), 'lecturer.reports.*', null],
          ['Saved venues',          '⌖', route('lecturer.venues.index'), 'lecturer.venues.*', null],
        ]
      : [
          ['Dashboard',          '⌂', route('student.dashboard'), 'student.dashboard', null],
          ['Scan attendance',    '⌑', route('student.scan'), 'student.scan', null],
          ['Attendance history', '▤', route('student.history'), 'student.history', null],
        ];

  $home = $user->isLecturer() ? route('lecturer.dashboard') : route('student.dashboard');
  $unreadNotifications = $user->unreadNotifications()->count();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Smart Attendance | @yield('title')</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  @stack('head')
  <link rel="stylesheet" href="{{ asset('css/style.css') }}">
  <link rel="stylesheet" href="{{ asset('css/notifications.css') }}?v={{ filemtime(public_path('css/notifications.css')) }}">
  @stack('styles')
</head>
<body>
  <div class="app-shell"
       data-idle-minutes="{{ config('session.lifetime') }}"
       data-idle-disabled="{{ request()->routeIs('lecturer.sessions.show') ? '1' : '0' }}"
       data-ping-url="{{ route('session.ping') }}">
    <aside class="sidebar" aria-label="{{ ucfirst($user->role) }} navigation">
      <a class="brand brand-light" href="{{ $home }}"><span class="brand-mark">SA</span>Smart Attendance</a>

      <nav class="side-nav">
        @foreach ($menu as $item)
          <a class="nav-item {{ $item[3] && request()->routeIs($item[3]) ? 'active' : '' }}" href="{{ $item[2] }}"><span>{{ $item[1] }}</span>{{ $item[0] }}@if (! is_null($item[4]))<span class="nav-badge review-badge" @if (! $item[4]) hidden @endif>{{ $item[4] }}</span>@endif</a>
        @endforeach
      </nav>

      <div class="sidebar-bottom">
        <a class="nav-item {{ request()->routeIs('profile.*') ? 'active' : '' }}" href="{{ route('profile.show') }}"><span>◉</span>Profile</a>
        <form class="logout-form" id="logout-form" method="POST" action="{{ route('logout') }}">
          @csrf
          <input type="hidden" name="reason" value="" id="logout-reason">
          <button class="nav-item" type="submit"><span>↪</span>Logout</button>
        </form>
        <div class="student-card">
          <span class="avatar">{{ $user->initials() }}</span>
          <span><strong>{{ $user->name }}</strong><small>{{ ucfirst($user->role) }} · {{ $user->id_number }}</small></span>
        </div>
      </div>
    </aside>

    <main class="dashboard-main">
      <header class="topbar">
        <a class="brand mobile-only" href="{{ $home }}"><span class="brand-mark">SA</span>Smart Attendance</a>
        <button class="menu-button mobile-only" type="button" data-menu-toggle aria-expanded="false" aria-controls="mobile-menu">☰</button>
        <div class="notification-wrap" id="notification-wrap"
             data-summary-url="{{ route('notifications.summary') }}" data-read-all-url="{{ route('notifications.readAll') }}">
          <button class="notification" type="button" id="notification-bell" aria-haspopup="true" aria-expanded="false"
                  aria-label="Notifications{{ $unreadNotifications ? ' (' . $unreadNotifications . ' unread)' : '' }}">
            <svg class="bell-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">
              <path d="M12 3a6 6 0 0 0-6 6v3.6L4.3 15.4A1 1 0 0 0 5.2 17h13.6a1 1 0 0 0 .9-1.6L18 12.6V9a6 6 0 0 0-6-6z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
              <path d="M9.8 19.5a2.3 2.3 0 0 0 4.4 0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
            </svg><span class="bell-count" id="notification-count" @if (! $unreadNotifications) hidden @endif>{{ $unreadNotifications > 9 ? '9+' : $unreadNotifications }}</span>
          </button>
          <div class="notification-panel" id="notification-panel" hidden>
            <div class="notification-panel-header">
              <span>Notifications</span>
              <button type="button" class="mark-all-link" id="notification-mark-all">Mark all as read</button>
            </div>
            <div class="notification-list" id="notification-list"><p class="notification-empty">Loading…</p></div>
            <div class="notification-panel-footer"><a href="{{ route('notifications.index') }}">View all notifications →</a></div>
          </div>
        </div>
        <a class="avatar" href="{{ route('profile.show') }}" title="Profile">{{ $user->initials() }}</a>
      </header>

      <nav class="mobile-menu" id="mobile-menu" aria-label="{{ ucfirst($user->role) }} navigation">
        @foreach ($menu as $item)
          <a class="{{ $item[3] && request()->routeIs($item[3]) ? 'active' : '' }}" href="{{ $item[2] }}">{{ $item[0] }}@if (! is_null($item[4]))<span class="nav-badge review-badge" @if (! $item[4]) hidden @endif>{{ $item[4] }}</span>@endif</a>
        @endforeach
        <a class="{{ request()->routeIs('profile.*') ? 'active' : '' }}" href="{{ route('profile.show') }}">Profile</a>
        <form class="logout-form" method="POST" action="{{ route('logout') }}">
          @csrf
          <button type="submit">Logout</button>
        </form>
      </nav>

      @yield('content')
    </main>
  </div>

  <div class="idle-warning" id="idle-warning" role="alert" hidden>
    <span>You'll be signed out in <strong id="idle-countdown">2:00</strong> because of inactivity.</span>
    <button type="button" id="idle-stay">Stay signed in</button>
  </div>

  <script src="{{ asset('js/ui.js') }}"></script>
  <script src="{{ asset('js/idle-logout.js') }}"></script>
  <script src="{{ asset('js/notifications.js') }}?v={{ filemtime(public_path('js/notifications.js')) }}"></script>
  @stack('scripts')
</body>
</html>
