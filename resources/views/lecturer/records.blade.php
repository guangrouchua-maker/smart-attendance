@extends('layouts.app')

@section('title', 'Attendance Records')

@push('head')
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
@endpush

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/attendance-records.css') }}?v={{ filemtime(public_path('css/attendance-records.css')) }}">
@endpush

@section('content')
      <a class="back-link" id="back-to-dashboard" href="{{ route('lecturer.dashboard') }}">
        <span aria-hidden="true">←</span> Back to dashboard
      </a>
      <a class="back-link" id="back-to-subjects" href="#" hidden>
        <span aria-hidden="true">←</span> All classes
      </a>
      <a class="back-link" id="back-to-students" href="#" hidden>
        <span aria-hidden="true">←</span> All students
      </a>

      <section class="page-header">
        <p class="eyebrow" id="page-eyebrow">SESSION HISTORY</p>
        <h1 id="page-title">Attendance records</h1>
        <p id="page-subtitle">Select a class to view its session history.</p>
      </section>

      <div class="view-mode-toggle" role="tablist" aria-label="Browse records by">
        <button type="button" class="view-mode-btn active" id="mode-session-btn" role="tab" aria-selected="true">
          <span aria-hidden="true">▤</span> By session
        </button>
        <button type="button" class="view-mode-btn" id="mode-student-btn" role="tab" aria-selected="false">
          <span aria-hidden="true">◉</span> By student
        </button>
      </div>

      <section class="row g-3 records-summary" aria-label="Records summary">
        <div class="col-6 col-md-3">
          <article class="summary-card">
            <span class="card-icon blue" id="card1-icon">▤</span>
            <p id="card1-label">Total sessions</p>
            <strong id="count-sessions">0</strong>
            <small id="count-sessions-label">All classes, all time</small>
          </article>
        </div>
        <div class="col-6 col-md-3">
          <article class="summary-card">
            <span class="card-icon green" id="card2-icon">🗓</span>
            <p id="card2-label">Sessions this week</p>
            <strong id="count-this-week">0</strong>
            <small id="count-this-week-label">Last 7 days</small>
          </article>
        </div>
        <div class="col-6 col-md-3">
          <article class="summary-card">
            <span class="card-icon blue" id="card3-icon">✓</span>
            <p id="card3-label">Average attendance</p>
            <strong id="count-avg-attendance">0%</strong>
            <small id="count-avg-attendance-label">Across all sessions</small>
          </article>
        </div>
        <div class="col-6 col-md-3">
          <article class="summary-card">
            <span class="card-icon amber" id="card4-icon">!</span>
            <p id="card4-label">Flagged records</p>
            <strong id="count-flagged">0</strong>
            <small id="count-flagged-note">See Suspicious attendance</small>
          </article>
        </div>
      </section>

      <div id="subject-view">
        <div class="section-heading">
          <div>
            <h2 id="subject-section-title">Your classes</h2>
            <p id="subject-section-subtitle">Pick a class to see its full session history.</p>
          </div>
        </div>
        <div class="subject-grid" id="subject-grid"></div>
      </div>

      <div id="session-view" hidden>
        <div class="records-toolbar">
          <div class="search-field">
            <span aria-hidden="true">🔍</span>
            <input type="search" id="search-input" placeholder="Search by date or venue…" aria-label="Search sessions">
          </div>
          <div class="filter-selects">
            <select id="filter-date" aria-label="Filter by date"></select>
            <button type="button" class="clear-filters-btn" id="clear-filters" hidden>Clear filters ✕</button>
          </div>
        </div>

        <div class="filter-tabs" role="tablist" aria-label="Filter by session status">
          <button class="filter-tab active" type="button" data-filter="all">All</button>
          <button class="filter-tab" type="button" data-filter="completed">Completed</button>
          <button class="filter-tab" type="button" data-filter="active">Active</button>
        </div>

        <div class="session-list" id="session-list"></div>
        <p class="empty-sessions" id="empty-sessions" hidden>No sessions match your search or filters.</p>
        <div class="pagination-bar" id="pagination-bar"></div>
      </div>

      <div id="student-list-view" hidden>
        <div class="records-toolbar">
          <div class="search-field">
            <span aria-hidden="true">🔍</span>
            <input type="search" id="student-search-input" placeholder="Search by student name or ID…" aria-label="Search students">
          </div>
          <div class="filter-selects">
            <select id="student-filter-status" aria-label="Filter students">
              <option value="all">All students</option>
              <option value="flagged">Has flagged check-ins</option>
              <option value="fraud">Has confirmed fraud</option>
              <option value="low">Attendance below 80%</option>
            </select>
            <button type="button" class="clear-filters-btn" id="student-clear-filters" hidden>Clear filters ✕</button>
          </div>
        </div>

        <div class="student-list" id="student-list"></div>
        <p class="empty-sessions" id="empty-students" hidden>No students match your search or filters.</p>
        <div class="pagination-bar" id="student-pagination-bar"></div>
      </div>

      <div id="student-detail-view" hidden>
        <div class="student-detail-header" id="student-detail-header"></div>
        <p class="checkin-list-label">Check-in history, most recent first</p>
        <div class="checkin-list" id="checkin-list"></div>
        <p class="empty-sessions" id="empty-checkins" hidden>No sessions have been held for this class yet.</p>
      </div>

      <script type="application/json" id="records-data">@json($data)</script>
      <div id="records-config" hidden data-base-url="{{ route('lecturer.records.index') }}"></div>
@endsection

@push('scripts')
  <script src="{{ asset('js/attendance-records.js') }}?v={{ filemtime(public_path('js/attendance-records.js')) }}"></script>
@endpush
