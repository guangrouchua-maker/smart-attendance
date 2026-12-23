@extends('layouts.app')

@section('title', 'Attendance Reports')

@push('head')
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
@endpush

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/attendance-reports.css') }}?v={{ filemtime(public_path('css/attendance-reports.css')) }}">
@endpush

@section('content')
      <a class="back-link" href="{{ route('lecturer.dashboard') }}">
        <span aria-hidden="true">←</span> Back to dashboard
      </a>

      <section class="page-header">
        <p class="eyebrow">REPORTING</p>
        <h1>Attendance reports</h1>
        <p>Generate a report for a class group or a single session, add any notes, then download it as a CSV or print / save it as a PDF. Only sessions that have been started are included.</p>
      </section>

      <section class="form-card filter-card" aria-label="Report filters">
        <h2>Choose what to include</h2>
        <div class="row g-3">
          <div class="col-12 col-md-4">
            <div class="form-row">
              <label for="filter-course">Class</label>
              <select id="filter-course">
                <option value="all">All my classes</option>
              </select>
            </div>
          </div>
          <div class="col-12 col-md-4">
            <div class="form-row">
              <label for="filter-date">Date range</label>
              <select id="filter-date"></select>
            </div>
          </div>
          <div class="col-12 col-md-4">
            <div class="form-row">
              <label for="filter-session">Session</label>
              <select id="filter-session">
                <option value="all">All matching sessions</option>
              </select>
            </div>
          </div>
        </div>

        <div class="row g-3">
          <div class="col-12 col-md-8">
            <div class="form-row report-notes-row">
              <label for="report-notes">Notes (optional)</label>
              <textarea id="report-notes" rows="2" placeholder="e.g. Public holiday made in lieu on 22 Sep — expect lower turnout."></textarea>
              <small>Included at the top of the downloaded/printed report.</small>
            </div>
          </div>
          <div class="col-12 col-md-4">
            <div class="form-row filter-actions report-notes-row">
              <button type="button" class="primary-button" id="generate-btn">Generate report <span aria-hidden="true">→</span></button>
            </div>
          </div>
        </div>
      </section>

      <section class="report-section" aria-label="Report preview">
        <section class="row g-3 report-summary" aria-label="Report summary">
          <div class="col-6 col-md-3">
            <article class="summary-card">
              <span class="card-icon green">✓</span>
              <p>Overall attendance</p>
              <strong id="stat-avg">–</strong>
              <small>Counted present ÷ enrolled (excused not counted)</small>
            </article>
          </div>
          <div class="col-6 col-md-3">
            <article class="summary-card">
              <span class="card-icon blue">Σ</span>
              <p>Counted present</p>
              <strong id="stat-total">–</strong>
              <small id="stat-total-note">Out of enrolled</small>
            </article>
          </div>
          <div class="col-6 col-md-3">
            <article class="summary-card">
              <span class="card-icon blue">⎙</span>
              <p>Sessions included</p>
              <strong id="stat-sessions">–</strong>
              <small id="stat-sessions-note">Generate a report to see this</small>
            </article>
          </div>
          <div class="col-6 col-md-3">
            <article class="summary-card">
              <span class="card-icon amber">!</span>
              <p>Behaviour Flags</p>
              <strong id="stat-flagged">–</strong>
              <small><a href="{{ route('lecturer.suspicious.index') }}">See Suspicious attendance</a></small>
            </article>
          </div>
        </section>

        <div class="report-panel">
          <div class="report-panel-header">
            <div>
              <h2 id="report-panel-title">No report generated yet</h2>
              <p id="report-panel-subtitle">Choose your filters above and select "Generate report".</p>
              <p class="report-generated-note" id="report-generated-note" hidden></p>
            </div>
            <div class="report-actions">
              <button type="button" class="export-button" id="download-csv-btn" disabled>⭳ Download CSV</button>
              <button type="button" class="export-button" id="print-btn" disabled>⎙ Print / Save as PDF</button>
            </div>
          </div>

          <dl class="report-meta-grid" id="report-meta-grid" hidden></dl>
          <div class="report-notes-box" id="report-notes-box" hidden><strong>Notes</strong><p id="report-notes-text"></p></div>

          <div class="report-charts" id="report-charts"></div>

          <section class="report-subsection" id="behaviour-section" hidden>
            <h3>Behaviour Analysis Summary</h3>
            <p class="subsection-note">Behaviour indicators (shared browser/device identifier, repeated flags, late check-in pattern) on recorded check-ins in this report. Check-ins rejected by validation — outside the radius, invalid or expired QR, not enrolled, duplicate — are never recorded, so they aren't counted here.</p>
            <div class="report-charts" id="behaviour-charts"></div>
          </section>

          <section class="report-subsection" id="student-section" hidden>
            <h3>Attendance by student</h3>
            <p class="subsection-note" id="student-section-note"></p>
            <div class="report-charts" id="student-chart"></div>
          </section>

          <section class="report-subsection" id="suspicious-section" hidden>
            <h3>Suspicious attendance</h3>
            <p class="subsection-note">Check-ins flagged by behaviour analysis — the same records as the Suspicious attendance page, scoped to this report. Auto-resolved means no lecturer decision was made within 24 hours; the check-in stays counted as present.</p>
            <div class="suspicious-table" id="suspicious-table"></div>
          </section>

          <h3 class="session-list-heading" id="session-list-heading" hidden>Sessions included</h3>
          <div class="report-session-list" id="report-session-list"></div>
          <p class="report-disclaimer" id="report-disclaimer" hidden>
            <strong>Behaviour analysis note:</strong> behavioural indicators point to potentially suspicious attendance
            patterns; they do not by themselves establish attendance fraud. The lecturer makes the final decision on each
            flagged check-in. Flagged check-ins with no lecturer decision after 24 hours are auto-resolved and stay counted
            as present. Check-ins rejected by validation (location, QR, enrolment, session status, duplicate) are never
            recorded and are not part of these figures.
          </p>

          <section class="report-subsection report-appendix" id="appendix-section" hidden>
            <div class="appendix-header">
              <div>
                <h3>Appendix — Attendance by student</h3>
                <p class="subsection-note" id="appendix-note"></p>
              </div>
              <div class="appendix-filter">
                <label for="student-filter">Show</label>
                <select id="student-filter">
                  <option value="all">All students</option>
                  <option value="min">Below {{ config('attendance.minimum_attendance_rate', 80) }}% (requirement)</option>
                  <option value="75">Below 75%</option>
                  <option value="50">Below 50%</option>
                  <option value="flagged">With behaviour flags</option>
                </select>
              </div>
            </div>
            <div class="student-table" id="student-table"></div>
            <div class="pagination-bar" id="student-pagination-bar"></div>
          </section>

          <p class="report-empty" id="report-empty">Nothing to show yet — generate a report above.</p>
        </div>
      </section>

      <script type="application/json" id="report-data">@json($data)</script>
@endsection

@push('scripts')
  <script src="{{ asset('js/attendance-reports.js') }}?v={{ filemtime(public_path('js/attendance-reports.js')) }}"></script>
@endpush
