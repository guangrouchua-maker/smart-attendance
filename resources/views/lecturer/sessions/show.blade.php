@extends('layouts.app')

@php
  $group = $session->classGroup;
  $course = $group->course;
  $meta = $course->code . ' ' . $group->group_code . ' · ' . $session->venue . ' · '
        . $session->starts_at->format('g:i A') . ' – ' . $session->ends_at->format('g:i A');
  $state = $session->isOpen() ? 'active' : 'ended';
@endphp

@section('title', 'Live Session')

@push('head')
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
@endpush

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/live-session.css') }}">
@endpush

@push('styles')
  <style>
    .delete-session-form { margin: .4rem 0 0; }
    .delete-session-link { padding: 0; border: 0; background: none; color: var(--red); font-size: .74rem; font-weight: 600; cursor: pointer; text-decoration: underline; }
  </style>
@endpush

@section('content')
      @error('session')
        <p class="page-alert" role="alert" style="margin:0 0 1rem;padding:.75rem .9rem;border:1px solid #fecaca;border-radius:.55rem;background:var(--red-bg);color:var(--red);font-size:.82rem;font-weight:600">{{ $message }}</p>
      @enderror
      <a class="back-link" href="{{ route('lecturer.sessions.index') }}">
        <span aria-hidden="true">←</span> Back to sessions
      </a>

      <section class="page-header">
        <p class="eyebrow">{{ $session->isOpen() ? 'LIVE SESSION' : 'SESSION ENDED' }}</p>
        <h1 id="qr-course-name">{{ $course->name }}</h1>
        <p id="qr-course-meta">{{ $meta }}</p>
      </section>

      <div class="row g-3" id="live-session"
           data-live-url="{{ route('lecturer.sessions.live', $session) }}"
           data-end-url="{{ route('lecturer.sessions.end', $session) }}"
           data-csrf="{{ csrf_token() }}">
        <div class="col-12 col-lg-5">
          <section class="qr-panel" id="qr-panel" data-state="{{ $state }}">
            <div class="qr-panel-header">
              <span class="live-badge" id="qr-status-badge"><i></i>{{ $session->isOpen() ? 'Session currently active' : 'Session ended' }}</span>
              <button type="button" class="present-mode-toggle" id="present-mode-btn">
                <span aria-hidden="true">🖥️</span> Present mode
              </button>
            </div>

            <div class="qr-frame-slot" id="qr-frame-slot">
              <div class="qr-frame" id="qr-frame">
                <div class="qr-code" id="qr-code" aria-label="Attendance QR code"><span class="qr-loading">Loading QR code…</span></div>
              </div>
            </div>

            <p class="qr-ended-note">This session has ended. The QR code is no longer valid and check-ins are closed.</p>

            <div class="qr-refresh-row">
              <div class="qr-refresh-bar"><div class="qr-refresh-bar-fill" id="qr-refresh-fill"></div></div>
              <p>Refreshes in <strong id="qr-countdown">{{ $session->qr_refresh_seconds }}</strong>s — a screenshot can't be reused after that.</p>
            </div>

            <div class="session-timer-box">
              <small id="session-timer-label">{{ $session->isOpen() ? 'SESSION CLOSES IN' : 'SESSION ENDED' }}</small>
              <strong id="session-countdown">--:--</strong>
            </div>

            <div class="session-mini-stats">
              <div>Check-in radius <strong>{{ $session->allowed_radius_m }} m</strong></div>
              <div>Refresh interval <strong>Every {{ $session->qr_refresh_seconds }}s</strong></div>
              <div>Session location <strong>{{ number_format($session->venue_latitude, 5) }}, {{ number_format($session->venue_longitude, 5) }}</strong></div>
            </div>

            @if (config('attendance.show_test_links'))
              {{-- Developer testing aid, hidden by default. Set SHOW_TEST_LINKS=true in .env to show it. --}}
              <p class="test-link" id="test-link" hidden>Testing: <a href="#" target="_blank" rel="noopener">open student check-in link</a></p>
            @endif

            <div class="qr-actions">
              <button class="end-session-button" type="button" id="end-session-btn" @disabled(! $session->isOpen())>{{ $session->isOpen() ? 'End session' : 'Session ended' }}</button>
              <a class="secondary-button-outline" href="{{ route('lecturer.sessions.index') }}">Back to sessions</a>
              @if ($session->canBeDeleted())
                <form method="POST" action="{{ route('lecturer.sessions.destroy', $session) }}" class="delete-session-form"
                      onsubmit="return confirm('Delete this session? It was created by you and has no attendance recorded. This cannot be undone.');">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="delete-session-link">Created by mistake? Delete this session</button>
                </form>
              @endif
            </div>
          </section>
        </div>

        <div class="col-12 col-lg-7">
          <section class="row g-3 live-stats" aria-label="Live session summary">
            <div class="col-4">
              <article class="summary-card">
                <span class="card-icon green">✓</span>
                <p>Present</p>
                <strong id="stat-present">0</strong>
                <small>Checked in successfully</small>
              </article>
            </div>
            <div class="col-4">
              <article class="summary-card">
                <span class="card-icon blue">◷</span>
                <p>Pending</p>
                <strong id="stat-pending">–</strong>
                <small>Not yet checked in</small>
              </article>
            </div>
            <div class="col-4">
              <article class="summary-card">
                <span class="card-icon amber">!</span>
                <p>Flagged</p>
                <strong id="stat-flagged">0</strong>
                <small>Needs your review</small>
              </article>
            </div>
          </section>

          <div class="qr-grid-wrap">
            <section class="recent-panel" id="records">
              <div class="section-heading">
                <div>
                  <h2>Live check-ins</h2>
                  <p>Updates automatically as students scan the QR code</p>
                </div>
              </div>

              <div class="records-table">
                <div class="table-row table-head">
                  <span>Student</span>
                  <span>Time</span>
                  <span>Status</span>
                </div>
                <div id="checkin-rows">
                  <p class="empty-row">Waiting for the first check-in…</p>
                </div>
              </div>
            </section>

            <div class="flagged-callout">
              <p><strong id="flagged-callout-count">0 records flagged</strong><span id="rejected-callout">0 rejected check-in attempts</span> · Flagged records are reviewed on the Suspicious attendance page.</p>
              <a href="{{ route('lecturer.suspicious.index') }}">Review records →</a>
            </div>
          </div>
        </div>
      </div>

  {{-- Projector view: only the QR code, course and countdown — never student names --}}
  <div class="present-overlay" id="present-overlay" data-state="{{ $state }}" hidden>
    <button type="button" class="exit-present-btn" id="exit-present-btn">
      <span aria-hidden="true">✕</span> Exit present mode
    </button>

    <div class="present-content">
      <p class="present-eyebrow">SCAN TO CHECK IN</p>
      <h1>{{ $course->name }}</h1>
      <p>{{ $course->code }} {{ $group->group_code }} · {{ $session->venue }}</p>

      <div class="qr-frame-slot" id="present-qr-slot"></div>

      <p class="present-refresh-note">The QR code refreshes automatically — a screenshot can't be reused after that.</p>
      <p class="present-ended-note">This session has ended. Check-ins are closed.</p>

      <div class="present-timer">
        <small id="present-timer-label">{{ $session->isOpen() ? 'SESSION CLOSES IN' : 'SESSION ENDED' }}</small>
        <strong id="present-countdown">--:--</strong>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
  {{-- QR code generator library (draws the QR code in the browser) --}}
  <script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js"></script>
  <script src="{{ asset('js/live-session.js') }}?v={{ filemtime(public_path('js/live-session.js')) }}"></script>
@endpush
