@extends('layouts.app')

@section('title', 'Suspicious Attendance')

@push('head')
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
@endpush

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/suspicious-attendance.css') }}">
@endpush

@section('content')
      <a class="back-link" href="{{ route('lecturer.dashboard') }}">
        <span aria-hidden="true">←</span> Back to dashboard
      </a>

      <section class="page-header">
        <p class="eyebrow">BEHAVIOURAL REVIEW</p>
        <h1>Suspicious attendance</h1>
        <p>Check-ins flagged by the behaviour analysis (shared browser/device identifiers, repeated suspicious history and late check-in patterns). Flagged records stay counted as present until you decide — unreviewed flags auto-resolve after {{ config('attendance.review.auto_resolve_hours') }} hours.</p>
      </section>

      <section class="row g-3 review-summary" aria-label="Review summary">
        <div class="col-6 col-md-3">
          <article class="summary-card">
            <span class="card-icon amber">!</span>
            <p>Pending review</p>
            <strong id="count-pending">0</strong>
            <small>Needs a decision</small>
          </article>
        </div>
        <div class="col-6 col-md-3">
          <article class="summary-card">
            <span class="card-icon green">✓</span>
            <p>Normal</p>
            <strong id="count-normal">0</strong>
            <small>Counted as present</small>
          </article>
        </div>
        <div class="col-6 col-md-3">
          <article class="summary-card">
            <span class="card-icon red">✕</span>
            <p>Confirmed fraud</p>
            <strong id="count-fraud">0</strong>
            <small>Not counted</small>
          </article>
        </div>
        <div class="col-6 col-md-3">
          <article class="summary-card">
            <span class="card-icon blue">⌑</span>
            <p>Total flagged</p>
            <strong id="count-total">0</strong>
            <small>Across all your classes</small>
          </article>
        </div>
      </section>

      @php
        $ruleConfig = config('attendance.behaviour.rules');
        $enabledRules = collect(\App\Models\FraudFlag::RULES)
            ->filter(fn ($info, $rule) => $ruleConfig[$rule]['enabled'] ?? false)
            ->sortByDesc(fn ($info, $rule) => $ruleConfig[$rule]['points']);
        $maxScore = $enabledRules->keys()->sum(fn ($rule) => $ruleConfig[$rule]['points']);
      @endphp
      <details class="scoring-info">
        <summary>How flags and risk points work</summary>
        <div class="scoring-body">
          <p>Only check-ins that passed every validation check are analysed. Each behavioural indicator below adds risk points. <strong>Any triggered indicator</strong> marks the check-in as suspicious for your review.</p>
          <table class="scoring-table">
            <thead><tr><th>Indicator</th><th>What it checks</th><th>Level</th><th>Points</th></tr></thead>
            <tbody>
              @foreach ($enabledRules as $rule => $info)
                <tr>
                  <td><strong>{{ $info['title'] }}</strong></td>
                  <td>{{ $info['description'] }}</td>
                  <td><span class="level-chip {{ $info['severity'] }}">{{ $info['severity'] === 'high' ? 'High risk' : 'Needs review' }}</span></td>
                  <td class="points">{{ $ruleConfig[$rule]['points'] }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
          <p class="scoring-note"><strong>Risk score = the sum of the points of the indicators triggered</strong> (maximum {{ $maxScore }}). It is <em>not</em> a percentage or probability of fraud — it only helps you decide which records to look at first. The system never confirms fraud; the final decision is always yours.</p>
        </div>
      </details>

      <p class="review-error" id="review-error" role="alert" hidden></p>

      <div class="review-toolbar">
        <div class="search-field">
          <span aria-hidden="true">🔍</span>
          <input type="search" id="search-input" placeholder="Search by student, ID, subject, or code…" aria-label="Search flagged records">
        </div>

        <div class="filter-selects">
          <select id="filter-course" aria-label="Filter by subject"></select>
          <select id="filter-date" aria-label="Filter by date"></select>
          <select id="filter-severity" aria-label="Filter by flag type">
            <option value="all">All flag types</option>
            <option value="high">High risk</option>
            <option value="review">Needs review</option>
          </select>
          <button type="button" class="clear-filters-btn" id="clear-filters" hidden>Clear filters ✕</button>
        </div>
      </div>

      <div class="filter-tabs" role="tablist" aria-label="Filter by status">
        <button class="filter-tab active" type="button" data-filter="all">All</button>
        <button class="filter-tab" type="button" data-filter="pending">Pending</button>
        <button class="filter-tab" type="button" data-filter="normal">Normal</button>
        <button class="filter-tab" type="button" data-filter="fraud">Fraud</button>
        <button class="filter-tab" type="button" data-filter="auto-resolved">Auto-resolved</button>
      </div>

      <div class="bulk-bar" id="bulk-bar" hidden></div>

      <div class="flag-list" id="flag-list"></div>
      <p class="empty-flags" id="empty-flags" hidden>No records match your search or filters.</p>
      <div class="pagination-bar" id="pagination-bar"></div>

      {{-- Data for the page script --}}
      <script type="application/json" id="review-data">@json(['records' => $records])</script>
      <div id="review-config" hidden
           data-data-url="{{ route('lecturer.suspicious.data') }}"
           data-decide-url="{{ route('lecturer.suspicious.decide') }}"
           data-csrf="{{ csrf_token() }}"></div>
@endsection

@push('scripts')
  <script src="{{ asset('js/suspicious-attendance.js') }}"></script>
@endpush
