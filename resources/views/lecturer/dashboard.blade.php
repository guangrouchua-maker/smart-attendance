@extends('layouts.app')

@section('title', 'Lecturer Dashboard')

@push('head')
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
@endpush

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/lecturer-dashboard.css') }}">
@endpush

@php
  $cards = $data['cards'];
  $active = $data['active'];
  $current = $active[0] ?? null;
  $next = $data['next'];
  $plural = fn ($n, $word) => $n . ' ' . $word . ($n === 1 ? '' : 's');
@endphp

@section('content')
      <section class="page-header">
        <div class="row g-3 align-items-lg-end">
          <div class="col-12 col-lg">
            <p class="eyebrow">{{ strtoupper(now()->format('l, j F')) }}</p>
            <h1>{{ $user->greeting() }}, {{ $user->shortName() }}</h1>
            <p>Monitor your sessions and attendance activity.</p>
          </div>

          <div class="col-12 col-lg-auto">
            <a class="primary-button create-session" href="{{ route('lecturer.sessions.create') }}">
              Create attendance session <span aria-hidden="true">+</span>
            </a>
          </div>
        </div>
      </section>

      <section class="row g-3 lecturer-summary" aria-label="Attendance summary">
        <div class="col-6 col-xl-3">
          <article class="summary-card">
            <span class="card-icon blue">⌑</span>
            <p>Active sessions</p>
            <strong data-live="active">{{ $cards['active'] }}</strong>
            <small>
              @if ($current)
                {{ $current['course'] }} is currently open{{ count($active) > 1 ? ' (+' . (count($active) - 1) . ' more)' : '' }}
              @else
                No session is open right now
              @endif
            </small>
          </article>
        </div>

        <div class="col-6 col-xl-3">
          <article class="summary-card">
            <span class="card-icon green">✓</span>
            <p>Counted present today</p>
            <strong data-live="presentToday">{{ $cards['presentToday'] }}</strong>
            <small>{{ $cards['heldToday'] ? 'Across ' . $plural($cards['heldToday'], 'session') . ' held today' : 'No sessions held today yet' }}</small>
          </article>
        </div>

        <div class="col-6 col-xl-3">
          <article class="summary-card">
            <span class="card-icon amber">◷</span>
            <p>Not yet checked in</p>
            <strong data-live="notCheckedIn">{{ $current ? $cards['notCheckedIn'] : '–' }}</strong>
            <small>{{ $current ? 'Enrolled students yet to check in for the active session' : 'No active session' }}</small>
          </article>
        </div>

        <div class="col-6 col-xl-3">
          <a class="summary-card-link" href="{{ route('lecturer.suspicious.index') }}">
            <article class="summary-card">
              <span class="card-icon amber">!</span>
              <p>Requires review</p>
              <strong data-live="pendingReviews">{{ $cards['pendingReviews'] }}</strong>
              <small>Flagged check-ins awaiting your decision</small>
            </article>
          </a>
        </div>
      </section>

      @if ($current)
        {{-- A session is open right now --}}
        <section class="active-session lecturer-session" id="active-session"
                 data-active-ids="{{ implode(',', array_column($active, 'id')) }}"
                 data-live-url="{{ route('lecturer.dashboard.data') }}">
          <div class="session-copy">
            <span class="live-badge"><i></i>Session currently active</span>

            <h2>{{ $current['course'] }}</h2>
            <p class="course-code">{{ $current['code'] }} · {{ $current['type'] }} · {{ $current['venue'] }} · {{ $current['time'] }}</p>

            <div class="session-stats">
              <span><strong data-live-session="present">{{ $current['stats']['present'] }}</strong>Counted present</span>
              <span><strong data-live-session="pending">{{ $current['stats']['pending'] }}</strong>Not checked in</span>
              <span><strong data-live-session="flagged">{{ $current['stats']['flagged'] }}</strong>Flagged</span>
              <span><strong>{{ $current['stats']['enrolled'] }}</strong>Enrolled</span>
            </div>

            <div class="session-actions">
              <a class="primary-button scan-button" href="{{ $current['showUrl'] }}">
                Show dynamic QR <span aria-hidden="true">→</span>
              </a>
              <a class="secondary-button" href="{{ $current['rosterUrl'] }}">View live roster</a>
            </div>

            @if (count($active) > 1)
              <p class="more-active">
                {{ $plural(count($active) - 1, 'other session') }} also open —
                <a href="{{ route('lecturer.sessions.index') }}">see Attendance sessions</a>
              </p>
            @endif
          </div>

          <div class="session-timer">
            <small>SESSION CLOSES IN</small>
            <strong id="session-countdown" data-target-ms="{{ $current['endsAtMs'] }}">--:--</strong>
            <span>Closes automatically at {{ \Illuminate\Support\Str::after($current['time'], '– ') }}</span>
          </div>
        </section>
      @else
        {{-- Nothing open: show the next timetabled class --}}
        <section class="active-session lecturer-session idle-session" id="next-session">
          <div class="session-copy">
            <span class="live-badge idle"><i></i>No session active</span>

            @if ($next)
              <p class="next-label">Next class</p>
              <h2>{{ $next['course'] }}</h2>
              <p class="course-code">{{ $next['code'] }} · {{ $next['type'] }} · {{ $next['venue'] }} · {{ $next['when'] }}</p>

              <div class="session-actions">
                @if ($next['canStart'])
                  <a class="primary-button scan-button" href="{{ $next['editUrl'] }}">Start session <span aria-hidden="true">→</span></a>
                @else
                  <a class="secondary-button" href="{{ $next['editUrl'] }}">Edit settings</a>
                @endif
                <a class="secondary-button" href="{{ route('lecturer.sessions.index') }}">All sessions</a>
              </div>
            @else
              <h2>No upcoming classes</h2>
              <p class="course-code">There are no timetabled sessions coming up.</p>
              <div class="session-actions">
                <a class="primary-button scan-button" href="{{ route('lecturer.sessions.create') }}">Create attendance session <span aria-hidden="true">+</span></a>
              </div>
            @endif
          </div>

          @if ($next)
            <div class="session-timer">
              <small>{{ $next['canStart'] ? 'STARTS IN' : 'SCHEDULED FOR' }}</small>
              @if ($next['canStart'])
                <strong id="session-countdown" data-target-ms="{{ $next['startsAtMs'] }}" data-after="Now">--:--</strong>
                <span>Start it when the class begins</span>
              @else
                <strong class="timer-date">{{ \Illuminate\Support\Str::before($next['when'], ',') }}</strong>
                <span>Can be started on the day</span>
              @endif
            </div>
          @endif
        </section>
      @endif

      <div class="lecturer-grid-wrap">
        <section class="row g-3 lecturer-grid">
          <div class="col-12 col-lg-7">
            <section class="recent-panel" id="records">
              <div class="section-heading">
                <div>
                  <h2>Recent sessions</h2>
                  <p>Your latest held sessions</p>
                </div>

                <a href="{{ route('lecturer.sessions.index') }}">View all →</a>
              </div>

              <div class="records-table">
                <div class="table-row table-head lecturer-row">
                  <span>Session</span>
                  <span>Attendance</span>
                  <span>Status</span>
                </div>

                @forelse ($data['recent'] as $s)
                  <a class="table-row lecturer-row" href="{{ $s['rosterUrl'] }}" title="Open the roster">
                    <span>
                      <strong>{{ $s['course'] }}</strong>
                      <small>{{ $s['code'] }} · {{ $s['when'] }}</small>
                    </span>
                    <span>
                      {{ $s['present'] }} / {{ $s['enrolled'] }} present
                      @if ($s['flagged'] > 0)
                        <small class="row-flag">{{ $s['flagged'] }} pending review</small>
                      @endif
                    </span>
                    @if ($s['status'] === 'open')
                      <span class="status active-status">Active</span>
                    @else
                      <span class="status closed">Completed</span>
                    @endif
                  </a>
                @empty
                  <p class="empty-note">No sessions have been held yet.</p>
                @endforelse
              </div>
            </section>
          </div>

          <div class="col-12 col-lg-5">
            <section class="review-panel" id="review">
              <div class="section-heading">
                <div>
                  <h2>Suspicious attendance</h2>
                  <p>Flagged check-ins needing your review</p>
                </div>

                <span class="review-count" data-live="pendingReviews">{{ $cards['pendingReviews'] }}</span>
              </div>

              @forelse ($data['flagged'] as $f)
                <div class="review-item">
                  <span class="warning-icon">!</span>

                  <div>
                    <strong>{{ $f['student'] }} <span class="review-sid">{{ $f['studentId'] }}</span></strong>
                    <p class="review-meta">{{ $f['code'] }} · {{ $f['course'] }} · {{ $f['when'] }}</p>
                    <p>{{ $f['indicator'] }}{{ $f['indicatorCount'] > 1 ? ' (+' . ($f['indicatorCount'] - 1) . ' more)' : '' }}</p>
                    <a href="{{ route('lecturer.suspicious.index') }}">Review →</a>
                  </div>
                </div>
              @empty
                <p class="review-empty">Nothing to review — no flagged check-ins are waiting for a decision.</p>
              @endforelse

              <p class="review-note">
                Flagged check-ins aren't counted as present until you decide. If they aren't reviewed within
                {{ config('attendance.review.auto_resolve_hours') }} hours, they are auto-resolved and counted as present.
              </p>

              @if ($cards['pendingReviews'] > 0)
                <a class="review-viewall" href="{{ route('lecturer.suspicious.index') }}">View all {{ $cards['pendingReviews'] }} flagged {{ $cards['pendingReviews'] === 1 ? 'check-in' : 'check-ins' }} →</a>
              @endif
            </section>
          </div>
        </section>
      </div>
@endsection

@push('scripts')
  <script src="{{ asset('js/lecturer-dashboard.js') }}"></script>
@endpush
