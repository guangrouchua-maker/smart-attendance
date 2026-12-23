@extends('layouts.app')

@section('title', 'Student Dashboard')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/student-dashboard.css') }}?v={{ filemtime(public_path('css/student-dashboard.css')) }}">
@endpush

@php
  $overall = $data['overall'];
  $min = $data['minimumRate'];
  $open = $data['open'];
  $next = $data['next'];
  $resultLabel = [
      'present' => 'Present',
      'absent' => 'Absent',
      'excused' => 'Excused',
      'pending' => 'Checked in',
      'awaiting' => 'Not checked in',
  ];
@endphp

@section('content')
      <div id="dashboard-live" hidden data-version="{{ $data['version'] }}" data-url="{{ route('student.dashboard.version') }}"></div>

      <section class="page-header">
        <p class="eyebrow">{{ strtoupper(now()->format('l, j F')) }}</p>
        <h1>{{ $user->greeting() }}, {{ $user->shortName() }} <span aria-hidden="true">👋</span></h1>
        <p>Here’s an overview of your attendance.</p>
      </section>

      <section class="summary-cards" aria-label="Attendance summary">
        <article class="summary-card">
          <span class="card-icon {{ $overall['rate'] !== null && $overall['rate'] < $min ? 'red' : 'blue' }}">✓</span>
          <p>Overall attendance</p>
          @if ($overall['rate'] === null)
            <strong>–</strong>
            <small>No classes held yet this semester</small>
          @else
            <strong>{{ $overall['rate'] }}<span>%</span></strong>
            <div class="progress {{ $overall['rate'] < $min ? 'low' : '' }}"><span style="width:{{ $overall['rate'] }}%"></span></div>
            <small class="{{ $overall['rate'] < $min ? 'text-warning-strong' : '' }}">
              {{ $overall['rate'] >= $min ? 'Above' : 'Below' }} the {{ $min }}% attendance requirement
            </small>
          @endif
        </article>
        <article class="summary-card">
          <span class="card-icon green">▤</span>
          <p>Classes attended</p>
          <strong>{{ $overall['attended'] }} <span>/ {{ $overall['counted'] }}</span></strong>
          <small>
            This semester, all classes
            @if ($overall['excused']) · {{ $overall['excused'] }} excused (not counted) @endif
            @if ($overall['pending']) · {{ $overall['pending'] }} check-in{{ $overall['pending'] === 1 ? '' : 's' }} being confirmed @endif
          </small>
        </article>
      </section>

      @if ($open)
        {{-- A class is taking attendance right now --}}
        <section class="active-session" id="scan" aria-labelledby="session-heading">
          <div class="session-copy">
            <span class="live-badge"><i></i>Attendance open</span>
            <h2 id="session-heading">{{ $open['course'] }}</h2>
            <p class="course-code">{{ $open['code'] }} · {{ $open['type'] }} · {{ $open['venue'] }} · {{ $open['time'] }}</p>

            @if ($open['checkedIn'])
              <p class="session-note checked-in-note">
                <span aria-hidden="true">✓</span>
                {{ $open['result'] === 'excused' ? 'Your lecturer has recorded you as excused for this class.' : 'Your attendance for this class has been recorded' . ($open['checkedInAt'] ? ' at ' . $open['checkedInAt'] : '') . '.' }}
                You don’t need to scan again.
              </p>
            @else
              <p class="session-note">An attendance session is currently active. Scan the lecturer’s dynamic QR code to check in.</p>
              <a class="primary-button scan-button" href="{{ route('student.scan') }}">Scan QR code <span aria-hidden="true">→</span></a>
              <p class="verification-note">You will be asked for location permission before attendance is recorded.</p>
            @endif

            @if ($open['moreOpen'] > 0)
              <p class="verification-note">{{ $open['moreOpen'] }} other class{{ $open['moreOpen'] === 1 ? ' is' : 'es are' }} also taking attendance.</p>
            @endif
          </div>
          <div class="session-timer student-timer">
            <small>CHECK-IN CLOSES IN</small>
            <strong id="closes-countdown" data-target-ms="{{ $open['closesAtMs'] }}">--:--</strong>
            <span>Scan before the class ends</span>
          </div>
        </section>
      @else
        {{-- Nothing open: show the next timetabled class --}}
        <section class="active-session idle-session" id="scan" aria-labelledby="session-heading">
          <div class="session-copy">
            <span class="live-badge idle"><i></i>No attendance open right now</span>
            @if ($next)
              <p class="next-label">Your next class</p>
              <h2 id="session-heading">{{ $next['course'] }}</h2>
              <p class="course-code">{{ $next['code'] }} · {{ $next['type'] }} · {{ $next['venue'] }}</p>
              <p class="session-note">{{ $next['when'] }}, {{ $next['time'] }}. Attendance opens when your lecturer starts the session in class.</p>
            @else
              <h2 id="session-heading">No upcoming classes</h2>
              <p class="session-note">There are no more classes on your timetable for now.</p>
            @endif
          </div>
        </section>
      @endif

      <div class="student-grid">
        <section class="recent-panel" aria-labelledby="classes-heading">
          <div class="section-heading">
            <div>
              <h2 id="classes-heading">My classes</h2>
              <p>Attendance in each class — at least {{ $min }}% is required</p>
            </div>
          </div>
          <div class="class-rates">
            @forelse ($data['perClass'] as $c)
              @php $low = $c['rate'] !== null && $c['rate'] < $min; @endphp
              <div class="class-rate-row">
                <div class="class-rate-info">
                  <strong>{{ $c['course'] }}</strong>
                  <small>{{ $c['code'] }} · {{ $c['type'] }}{{ $c['lecturer'] ? ' · ' . $c['lecturer'] : '' }}</small>
                </div>
                <div class="class-rate-bar">
                  <div class="progress {{ $low ? 'low' : '' }}"><span style="width:{{ $c['rate'] ?? 0 }}%"></span></div>
                  <small>{{ $c['attended'] }}/{{ $c['counted'] }} attended{{ $c['excused'] ? ' · ' . $c['excused'] . ' excused' : '' }}</small>
                </div>
                <span class="class-rate-value {{ $low ? 'low' : '' }}">{{ $c['rate'] === null ? '–' : $c['rate'] . '%' }}</span>
              </div>
            @empty
              <p class="empty-note">You aren’t enrolled in any classes yet.</p>
            @endforelse
          </div>
        </section>

        <section class="recent-panel" id="history" aria-labelledby="history-heading">
          <div class="section-heading">
            <div>
              <h2 id="history-heading">Recent attendance</h2>
              <p>Your latest classes</p>
            </div>
            <a href="{{ route('student.history') }}">View history →</a>
          </div>
          <div class="records-table">
            <div class="table-row table-head"><span>Date</span><span>Class</span><span>Status</span></div>
            @forelse ($data['recent'] as $r)
              <div class="table-row">
                <span>{{ $r['when'] === 'Today' || $r['when'] === 'Yesterday' ? $r['when'] : $r['date'] }}<small>{{ \Illuminate\Support\Str::before($r['time'], ' –') }}</small></span>
                <span><strong>{{ $r['course'] }}</strong><small>{{ $r['code'] }}</small></span>
                <span class="status {{ $r['result'] }}">{{ $resultLabel[$r['result']] }}</span>
              </div>
            @empty
              <p class="empty-note">No classes have been held yet.</p>
            @endforelse
          </div>
          @if ($overall['pending'])
            <p class="panel-footnote">“Checked in” means your check-in was received and is being confirmed. It counts as attended once confirmed (within 24 hours).</p>
          @endif
          @if ($overall['excused'])
            <p class="panel-footnote">Excused classes (e.g. with a medical certificate) are not counted in your attendance rate.</p>
          @endif
        </section>
      </div>
@endsection

@push('scripts')
  <script>
    // Live refresh: every 15 s check whether anything on this page changed
    // (session opened / ended / cancelled, attendance recorded or updated by the lecturer)
    (function () {
      const live = document.querySelector('#dashboard-live');
      if (!live) return;
      async function check() {
        if (document.hidden) return;
        try {
          const res = await fetch(live.dataset.url, { headers: { Accept: 'application/json' } });
          if (res.status === 401 || res.status === 419) { location.reload(); return; }
          if (!res.ok) return;
          const { version } = await res.json();
          if (version && version !== live.dataset.version) location.reload();
        } catch (e) { /* offline for a moment — try again next time */ }
      }
      setInterval(check, 15000);
      document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
    })();

    // Countdown to the end of the open session; reload when it ends
    (function () {
      const el = document.querySelector('#closes-countdown');
      if (!el) return;
      const target = Number(el.dataset.targetMs);
      const tick = () => {
        const left = Math.max(0, Math.floor((target - Date.now()) / 1000));
        const h = Math.floor(left / 3600), m = Math.floor((left % 3600) / 60), s = String(left % 60).padStart(2, '0');
        el.textContent = h ? `${h}:${String(m).padStart(2, '0')}:${s}` : `${m}:${s}`;
        if (left === 0) { clearInterval(timer); setTimeout(() => location.reload(), 3000); }
      };
      const timer = setInterval(tick, 1000);
      tick();
    })();
  </script>
@endpush
