@extends('layouts.app')

@section('title', 'Attendance History')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/attendance-history.css') }}?v={{ filemtime(public_path('css/attendance-history.css')) }}">
@endpush

@php
  $overall = $data['overall'];
  $min = $data['minimumRate'];
  $low = $overall['rate'] !== null && $overall['rate'] < $min;
@endphp

@section('content')
      <section class="page-header">
        <p class="eyebrow">ATTENDANCE HISTORY</p>
        <h1>Attendance history</h1>
        <p>Your full attendance record across every class this semester.</p>
      </section>

      <section class="summary-cards" aria-label="Attendance summary">
        <article class="summary-card">
          <span class="card-icon {{ $low ? 'red' : 'blue' }}">✓</span>
          <p>Overall attendance</p>
          @if ($overall['rate'] === null)
            <strong>–</strong>
            <small>No classes held yet this semester</small>
          @else
            <strong>{{ $overall['rate'] }}<span>%</span></strong>
            <div class="progress {{ $low ? 'low' : '' }}"><span style="width:{{ $overall['rate'] }}%"></span></div>
            <small class="{{ $low ? 'text-warning-strong' : '' }}">{{ $low ? 'Below' : 'Above' }} the {{ $min }}% attendance requirement</small>
          @endif
        </article>
        <article class="summary-card">
          <span class="card-icon green">▤</span>
          <p>Classes attended</p>
          <strong>{{ $overall['attended'] }} <span>/ {{ $overall['counted'] }}</span></strong>
          <small>
            This semester, all classes
            @if ($overall['excused']) · {{ $overall['excused'] }} excused (not counted) @endif
          </small>
        </article>
      </section>

      <div class="history-toolbar">
        <div class="filter-tabs" role="tablist" aria-label="Filter by status">
          <button class="filter-tab active" type="button" data-tab="all">All <span class="tab-count" id="tab-count-all">0</span></button>
          <button class="filter-tab" type="button" data-tab="present">Present <span class="tab-count" id="tab-count-present">0</span></button>
          <button class="filter-tab" type="button" data-tab="absent">Absent <span class="tab-count" id="tab-count-absent">0</span></button>
          <button class="filter-tab" type="button" data-tab="excused">Excused <span class="tab-count" id="tab-count-excused">0</span></button>
        </div>
        <div class="toolbar-controls">
          <select id="course-filter" class="course-select" aria-label="Filter by class">
            <option value="all">All classes</option>
            @foreach ($data['classes'] as $c)
              <option value="{{ $c['id'] }}">{{ $c['label'] }}</option>
            @endforeach
          </select>
          <div class="search-field">
            <span aria-hidden="true">⌕</span>
            <input type="search" id="search-input" placeholder="Search…" aria-label="Search by class, code or date">
          </div>
        </div>
      </div>

      <div class="history-panel">
        <div class="records-table" id="history-table">
          <div class="table-row table-head"><span>Date</span><span>Class</span><span>Status</span></div>
          <div id="history-rows"></div>
        </div>
        <p class="history-empty-state" id="history-empty-state" hidden>No records match your filters.</p>
        <div class="pagination-bar" id="pagination-bar"></div>
      </div>

      <script type="application/json" id="history-data">@json($data['rows'])</script>
@endsection

@push('scripts')
  <script src="{{ asset('js/attendance-history.js') }}?v={{ filemtime(public_path('js/attendance-history.js')) }}"></script>
@endpush
