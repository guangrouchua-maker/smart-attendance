@extends('layouts.app')

@section('title', 'Attendance Sessions')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/sessions.css') }}?v={{ filemtime(public_path('css/sessions.css')) }}">
@endpush

@php
  $label = fn ($s) => $s->classGroup->course->code . ' ' . $s->classGroup->group_code . ' · ' . $s->classGroup->course->name
      . ' · ' . $s->starts_at->format('D j M, g:i A');
  $when = fn ($s) => $s->starts_at->isToday()
      ? 'Today, ' . $s->starts_at->format('g:i A')
      : $s->starts_at->format('D, j M · g:i A');
@endphp

@section('content')
      <section class="page-header">
        <div class="page-header-row">
          <div>
            <p class="eyebrow">ATTENDANCE SESSIONS</p>
            <h1>Attendance sessions</h1>
            <p>Start a session to display the dynamic QR code for your class.</p>
          </div>
          <a class="primary-button" href="{{ route('lecturer.sessions.create') }}">Create attendance session <span aria-hidden="true">+</span></a>
        </div>
      </section>

      @if (session('status'))
        <p class="page-status" role="status">{{ session('status') }}</p>
      @endif

      @if ($errors->any())
        <p class="page-alert" role="alert">{{ $errors->first() }}</p>
      @endif

      {{-- Active now --}}
      <section class="recent-panel">
        <div class="section-heading"><div><h2>Active now</h2><p>Sessions currently accepting check-ins</p></div></div>
        @forelse ($active as $s)
          <div class="session-row">
            <span>
              <strong>{{ $s->classGroup->course->name }} @if ($s->isLecturerCreated())<em class="source-chip">Created by you</em>@endif</strong>
              <small>{{ $s->classGroup->course->code }} {{ $s->classGroup->group_code }} · {{ $s->venue }}</small>
            </span>
            <span>{{ $when($s) }} – {{ $s->ends_at->format('g:i A') }}</span>
            <span><span class="status-pill open">Open</span></span>
            <span class="row-action">
              @if ($s->isLecturerCreated() && $s->attendance_records_count === 0)
                <button type="button" class="small-button danger" data-dialog="delete"
                        data-url="{{ route('lecturer.sessions.destroy', $s) }}" data-label="{{ $label($s) }}">Delete</button>
              @else
                <span class="action-slot"></span>
              @endif
              <a class="small-button" href="{{ route('lecturer.sessions.show', $s) }}">Show QR →</a>
            </span>
          </div>
        @empty
          <p class="empty-note">No session is open right now.</p>
        @endforelse
      </section>

      {{-- Timetabled --}}
      <section class="recent-panel">
        @php
          $weekLabel = match ($week) {
              0 => 'This week',
              1 => 'Next week',
              default => 'Week of ' . $weekStart->format('j M'),
          };
        @endphp
        <div class="section-heading upcoming-heading" id="upcoming">
          <div><h2>Upcoming</h2><p>Timetabled classes from the university timetable — can be started on the day</p></div>
          <nav class="week-nav" aria-label="Choose week">
            @if ($week > 0)
              <a class="week-arrow" href="{{ route('lecturer.sessions.index', ['week' => $week - 1]) }}#upcoming" aria-label="Previous week">‹</a>
            @else
              <span class="week-arrow is-disabled" aria-hidden="true">‹</span>
            @endif
            <span class="week-label">
              <strong>{{ $weekLabel }}</strong>
              <small>{{ $weekStart->format('j M') }} – {{ $weekEnd->format('j M Y') }} · {{ $upcoming->count() }} {{ \Illuminate\Support\Str::plural('class', $upcoming->count()) }}</small>
            </span>
            @if ($hasLaterWeeks)
              <a class="week-arrow" href="{{ route('lecturer.sessions.index', ['week' => $week + 1]) }}#upcoming" aria-label="Next week">›</a>
            @else
              <span class="week-arrow is-disabled" aria-hidden="true">›</span>
            @endif
            @if ($week > 0)
              <a class="week-today" href="{{ route('lecturer.sessions.index') }}#upcoming">This week</a>
            @endif
          </nav>
        </div>
        <div class="session-row session-head"><span>Class</span><span>When</span><span>Status</span><span></span></div>
        @forelse ($upcoming as $s)
          <div class="session-row {{ $s->status === 'cancelled' ? 'is-cancelled' : '' }}">
            <span>
              <strong>{{ $s->classGroup->course->name }}</strong>
              <small>{{ $s->classGroup->course->code }} {{ $s->classGroup->group_code }} · {{ $s->venue }}</small>
              @if ($s->status === 'cancelled')
                <small class="cancel-note">Cancelled: {{ $s->cancel_reason }}</small>
              @endif
            </span>
            <span>{{ $when($s) }}</span>
            <span>
              @if ($s->status === 'cancelled')
                <span class="status-pill cancelled">Cancelled</span>
              @else
                <span class="status-pill scheduled">Scheduled</span>
              @endif
            </span>
            <span class="row-action">
              @if ($s->status === 'cancelled')
                <form method="POST" action="{{ route('lecturer.sessions.restore', $s) }}">
                  @csrf
                  <button class="small-button outline" type="submit">Restore class</button>
                </form>
                <span class="action-slot"></span>
              @else
                @if ($s->isWithinStartWindow())
                  <a class="small-button" href="{{ route('lecturer.sessions.edit', $s) }}">Start session</a>
                @else
                  <a class="small-button outline" href="{{ route('lecturer.sessions.edit', $s) }}">Edit settings</a>
                @endif
                @if ($s->canBeCancelled())
                  <button type="button" class="small-button outline danger-text" data-dialog="cancel"
                          data-url="{{ route('lecturer.sessions.cancel', $s) }}" data-label="{{ $label($s) }}">Cancel class</button>
                @else
                  <span class="action-slot"></span>
                @endif
              @endif
            </span>
          </div>
        @empty
          <p class="empty-note">
            No more timetabled classes {{ $week === 0 ? 'this week' : 'in this week' }}.
            @if ($nextUpcoming)
              Next: {{ $nextUpcoming->classGroup->course->code }} {{ $nextUpcoming->classGroup->group_code }}, {{ $nextUpcoming->starts_at->format('D j M, g:i A') }}.
            @endif
          </p>
        @endforelse
      </section>

      {{-- Recent --}}
      <section class="recent-panel">
        <div class="section-heading"><div><h2>Recent sessions</h2><p>Your latest closed sessions</p></div></div>
        <div class="session-row session-head"><span>Class</span><span>When</span><span>Check-ins</span><span></span></div>
        @forelse ($recent as $s)
          <div class="session-row">
            <span>
              <strong>{{ $s->classGroup->course->name }} @if ($s->isLecturerCreated())<em class="source-chip">Created by you</em>@endif</strong>
              <small>{{ $s->classGroup->course->code }} {{ $s->classGroup->group_code }} · {{ $s->venue }}</small>
            </span>
            <span>{{ $when($s) }}</span>
            <span>{{ $s->attendance_records_count }}</span>
            <span class="row-action">
              @if ($s->isLecturerCreated() && $s->attendance_records_count === 0)
                <button type="button" class="small-button danger" data-dialog="delete"
                        data-url="{{ route('lecturer.sessions.destroy', $s) }}" data-label="{{ $label($s) }}">Delete</button>
              @else
                <span class="action-slot"></span>
              @endif
              <a class="small-button outline" href="{{ route('lecturer.sessions.roster', $s) }}">Roster</a>
            </span>
          </div>
        @empty
          <p class="empty-note">No closed sessions yet.</p>
        @endforelse
      </section>

      <p class="sessions-footnote">
        Sessions you created yourself can be deleted until attendance is recorded in them. Timetabled classes come from
        the university timetable, so they can't be deleted — cancel them instead (e.g. public holiday); cancelled classes
        aren't counted in attendance.
      </p>

      {{-- Confirmation dialogs (filled in by sessions.js) --}}
      <dialog class="session-dialog" id="delete-dialog">
        <form method="POST" id="delete-form">
          @csrf
          @method('DELETE')
          <h2>Delete this session?</h2>
          <p><strong data-slot="label"></strong></p>
          <p class="dialog-note">The session and its QR codes are removed permanently. This can't be undone.</p>
          <div class="dialog-actions">
            <button type="button" class="small-button outline" data-close>Keep session</button>
            <button type="submit" class="small-button danger">Delete session</button>
          </div>
        </form>
      </dialog>

      <dialog class="session-dialog" id="cancel-dialog">
        <form method="POST" id="cancel-form">
          @csrf
          <h2>Cancel this class?</h2>
          <p><strong data-slot="label"></strong></p>
          <label for="cancel-reason-select">Reason</label>
          <select id="cancel-reason-select" required>
            <option value="" selected disabled>Choose a reason</option>
            <option>Public holiday</option>
            <option>Lecturer unavailable</option>
            <option>Venue unavailable</option>
            <option>Class rescheduled (replacement class)</option>
            <option value="other">Other…</option>
          </select>
          <input type="text" id="cancel-reason-other" maxlength="200" placeholder="Describe the reason" hidden>
          <input type="hidden" name="cancel_reason" id="cancel-reason">
          <p class="dialog-note">Students can't check in to a cancelled class and it isn't counted in attendance. You can restore it while it's still upcoming.</p>
          <div class="dialog-actions">
            <button type="button" class="small-button outline" data-close>Keep class</button>
            <button type="submit" class="small-button danger">Cancel class</button>
          </div>
        </form>
      </dialog>
@endsection

@push('scripts')
  <script src="{{ asset('js/sessions.js') }}?v={{ filemtime(public_path('js/sessions.js')) }}"></script>
@endpush
