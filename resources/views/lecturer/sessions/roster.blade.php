@extends('layouts.app')

@php
  $group = $session->classGroup;
  $isActive = $session->isOpen();
@endphp

@section('title', 'Session Roster')

@push('head')
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
@endpush

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/session-roster.css') }}?v={{ filemtime(public_path('css/session-roster.css')) }}">
@endpush

@section('content')
      <a class="back-link" href="{{ route('lecturer.records.index', ['group' => $group->id]) }}">
        <span aria-hidden="true">←</span> Back to session list
      </a>

      <section class="page-header">
        <p class="eyebrow">{{ strtoupper($group->course->name) }} · {{ $group->course->code }} {{ $group->group_code }}</p>
        <h1>{{ $session->starts_at->isToday() ? 'Today' : $session->starts_at->format('j M Y') }} session roster</h1>
        <p>{{ $session->starts_at->format('g:i A') }} – {{ $session->ends_at->format('g:i A') }} · {{ $session->venue }}</p>
        <span class="roster-header-badge {{ $isActive ? 'active' : 'completed' }}">{{ $isActive ? 'Active' : 'Completed' }}</span>
      </section>

      @if (session('status'))
        <p class="roster-alert success" role="status">✓ {{ session('status') }}</p>
      @endif
      @if ($errors->any())
        <p class="roster-alert error" role="alert">{{ $errors->first() }}</p>
      @endif

      <div id="page-content">
        <section class="row g-3 roster-summary" aria-label="Roster summary">
          <div class="col-6 col-md-3">
            <article class="summary-card">
              <span class="card-icon blue">✓</span>
              <p>Present</p>
              <strong id="summary-present">0 / 0</strong>
              <small>Counted as attended</small>
            </article>
          </div>
          <div class="col-6 col-md-3">
            <article class="summary-card">
              <span class="card-icon amber">!</span>
              <p>Flagged</p>
              <strong id="summary-flagged">0</strong>
              <small>Under review or resolved</small>
            </article>
          </div>
          <div class="col-6 col-md-3">
            <article class="summary-card">
              <span class="card-icon red">✕</span>
              <p>Absent</p>
              <strong id="summary-absent">0</strong>
              <small>{{ $isActive ? 'Not checked in yet' : 'No attendance recorded' }}</small>
            </article>
          </div>
          <div class="col-6 col-md-3">
            <article class="summary-card">
              <span class="card-icon purple">✎</span>
              <p>Excused</p>
              <strong id="summary-excused">0</strong>
              <small>MC / valid reason — not counted</small>
            </article>
          </div>
        </section>

        <div id="review-link-wrap"></div>

        <div class="roster-tools">
          <input type="search" id="roster-search" placeholder="Search by student name or ID…" aria-label="Search students">
          <select id="roster-filter" aria-label="Filter by status">
            <option value="all">All students</option>
            <option value="present">Present</option>
            <option value="flagged">Flagged</option>
            <option value="absent">Absent</option>
            <option value="excused">Excused</option>
            <option value="manual">Changed manually</option>
          </select>
        </div>

        <div class="roster-panel">
          <div class="roster-table" id="roster-list"></div>
        </div>

        <div class="pagination-bar" id="pagination-bar"></div>
      </div>

      @php
        $rosterData = [
            'roster' => $roster,
            'active' => $isActive,
            'reviewUrl' => route('lecturer.suspicious.index'),
            'reasons' => \App\Services\ManualAttendanceService::REASONS,
        ];
      @endphp
      <script type="application/json" id="roster-data">@json($rosterData)</script>

      {{-- Manual attendance: mark present / excused / absent with a reason and optional evidence --}}
      <dialog class="attendance-dialog" id="attendance-dialog">
        <form method="POST" action="{{ route('lecturer.sessions.attendance.store', $session) }}" enctype="multipart/form-data" id="attendance-form">
          @csrf
          <input type="hidden" name="student_id" id="att-student-id">
          <h2>Update attendance</h2>
          <p class="att-student" id="att-student"></p>
          <p class="att-current" id="att-current"></p>

          <fieldset class="att-actions">
            <legend>Change to</legend>
            <label><input type="radio" name="action" value="present" required> <span class="opt present">Present</span></label>
            <label><input type="radio" name="action" value="excused"> <span class="opt excused">Excused</span></label>
            <label><input type="radio" name="action" value="absent"> <span class="opt absent">Absent</span></label>
          </fieldset>
          <p class="att-help" id="att-help"></p>

          <label for="att-reason">Reason</label>
          <select name="reason" id="att-reason" required disabled>
            <option value="">Choose what to change first</option>
          </select>

          <label for="att-note">Note <span class="optional" id="att-note-optional">(optional)</span></label>
          <textarea name="note" id="att-note" rows="2" maxlength="300" placeholder="e.g. MC from Klinik Kesihatan, 1–2 Oct"></textarea>

          <label for="att-evidence">Evidence <span class="optional">(optional — JPG, PNG or PDF, max 5 MB)</span></label>
          <input type="file" name="evidence" id="att-evidence" accept=".jpg,.jpeg,.png,.pdf">
          <small class="att-file-note">e.g. a photo of the medical certificate. Stored privately — only you can open it.</small>

          <div class="att-dialog-actions">
            <button type="button" class="att-btn outline" data-close>Cancel</button>
            <button type="submit" class="att-btn primary" id="att-submit">Save</button>
          </div>
        </form>
      </dialog>
@endsection

@push('scripts')
  <script src="{{ asset('js/session-roster.js') }}?v={{ filemtime(public_path('js/session-roster.js')) }}"></script>
@endpush
