@extends('layouts.app')

@section('title', 'Profile')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/profile.css') }}?v={{ filemtime(public_path('css/profile.css')) }}">
@endpush

@php
  $editContact = $errors->has('phone');
  $editPassword = $errors->password->any();
  $overall = $summary['overall'];
  $min = $summary['minimumRate'];
  $low = $overall['rate'] !== null && $overall['rate'] < $min;
@endphp

@section('content')
      <section class="page-header">
        <p class="eyebrow">PROFILE</p>
        <h1>Profile</h1>
        <p>Your account details and password. Most details come from the university's main system.</p>
      </section>

      <section class="profile-header-card">
        <div class="profile-identity">
          <span class="profile-avatar-lg" aria-hidden="true">{{ $user->initials() }}</span>
          <div>
            <span class="profile-role-badge">Student</span>
            <h2>{{ $user->name }}</h2>
            <p class="profile-meta">Student ID: {{ $user->id_number }}{{ $user->programme ? ' · ' . $user->programme : '' }}</p>
          </div>
        </div>
        <button type="button" class="outline-button" id="edit-profile-btn" @if ($editContact) hidden @endif>Edit contact number</button>
      </section>

      {{-- Personal information --}}
      <section class="profile-card">
        <div class="profile-card-header">
          <div>
            <h2>Personal information</h2>
            <p class="card-subtitle">Your details on file.</p>
          </div>
        </div>

        @if (session('status'))
          <p class="profile-alert success" role="status">✓ {{ session('status') }}</p>
        @endif

        <div class="info-grid">
          <div class="info-item"><span class="info-label">Full name <span class="info-source">Main system</span></span><span class="info-value">{{ $user->name }}</span></div>
          <div class="info-item"><span class="info-label">Student ID <span class="info-source">Main system</span></span><span class="info-value">{{ $user->id_number }}</span></div>
          <div class="info-item"><span class="info-label">Email <span class="info-source">Main system</span></span><span class="info-value">{{ $user->email }}</span></div>
          <div class="info-item" id="phone-view" @if ($editContact) hidden @endif>
            <span class="info-label">Phone</span>
            <span class="info-value {{ $user->phone ? '' : 'muted' }}">{{ $user->phone ?: 'Not provided' }}</span>
          </div>
          <div class="info-item"><span class="info-label">Programme <span class="info-source">Main system</span></span><span class="info-value {{ $user->programme ? '' : 'muted' }}">{{ $user->programme ?: '—' }}</span></div>
          <div class="info-item"><span class="info-label">Classes this semester <span class="info-source">Main system</span></span><span class="info-value">{{ count($classes) }} class {{ count($classes) === 1 ? 'group' : 'groups' }} · {{ collect($classes)->pluck('code')->map(fn ($c) => strtok($c, ' '))->unique()->count() }} courses</span></div>
        </div>

        <form id="profile-edit-form" method="POST" action="{{ route('profile.contact') }}" @unless ($editContact) hidden @endunless>
          @csrf
          @method('PUT')
          <div class="form-grid">
            <div class="form-field">
              <label for="edit-phone">Phone</label>
              <input id="edit-phone" name="phone" type="tel" value="{{ old('phone', $user->phone) }}" placeholder="e.g. +60 12-345 6789" maxlength="20">
              @error('phone') <span class="field-error">{{ $message }}</span> @enderror
            </div>
          </div>
          <p class="form-note">Your name, email, student ID and programme are managed by the university's main system (registrar) and can't be changed here. Only your contact number can be updated.</p>
          <div class="form-actions">
            <button type="submit" class="primary-button">Save changes</button>
            <button type="button" class="outline-button" id="cancel-profile-edit-btn">Cancel</button>
          </div>
        </form>
      </section>

      {{-- Enrolled classes --}}
      <section class="profile-card">
        <div class="profile-card-header">
          <div>
            <h2>Enrolled classes</h2>
            <p class="card-subtitle">Class groups you're registered in this semester (from the main system).</p>
          </div>
        </div>
        <div class="course-list">
          @forelse ($classes as $c)
            <div class="course-item">
              <span><strong>{{ $c['course'] }} <span class="course-type">{{ $c['type'] }}</span></strong><small>{{ $c['code'] }}</small></span>
              <span class="course-lecturer">{{ $c['lecturer'] ?? '—' }}</span>
            </div>
          @empty
            <p class="course-empty">You aren't enrolled in any classes this semester.</p>
          @endforelse
        </div>
      </section>

      {{-- Attendance summary --}}
      <section class="profile-card">
        <div class="profile-card-header">
          <div>
            <h2>Attendance summary</h2>
            <p class="card-subtitle">Your standing this semester — at least {{ $min }}% is required.</p>
          </div>
        </div>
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
            <small>This semester, all classes{{ $overall['excused'] ? ' · ' . $overall['excused'] . ' excused (not counted)' : '' }}</small>
          </article>
        </section>
        <div class="history-link-row"><a href="{{ route('student.history') }}">View full history →</a></div>
      </section>

      @include('partials.profile-security')
@endsection

@push('scripts')
  <script src="{{ asset('js/profile.js') }}?v={{ filemtime(public_path('js/profile.js')) }}"></script>
@endpush
