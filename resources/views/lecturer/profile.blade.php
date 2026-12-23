@extends('layouts.app')

@section('title', 'Profile')

@push('head')
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
@endpush

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/profile.css') }}?v={{ filemtime(public_path('css/profile.css')) }}">
@endpush

@php
  $editContact = $errors->has('phone');
  $editPassword = $errors->password->any();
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
            <span class="profile-role-badge">Lecturer</span>
            <h2>{{ $user->name }}</h2>
            <p class="profile-meta">Staff ID: {{ $user->id_number }}@if ($user->department) · {{ $user->department }}@endif</p>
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
          <div class="info-item"><span class="info-label">Staff ID <span class="info-source">Main system</span></span><span class="info-value">{{ $user->id_number }}</span></div>
          <div class="info-item"><span class="info-label">Email <span class="info-source">Main system</span></span><span class="info-value">{{ $user->email }}</span></div>
          <div class="info-item" id="phone-view" @if ($editContact) hidden @endif>
            <span class="info-label">Phone</span>
            <span class="info-value {{ $user->phone ? '' : 'muted' }}">{{ $user->phone ?: 'Not provided' }}</span>
          </div>
          <div class="info-item"><span class="info-label">Department <span class="info-source">Main system</span></span><span class="info-value {{ $user->department ? '' : 'muted' }}">{{ $user->department ?: '—' }}</span></div>
          <div class="info-item"><span class="info-label">Position <span class="info-source">Main system</span></span><span class="info-value {{ $user->position ? '' : 'muted' }}">{{ $user->position ?: '—' }}</span></div>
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
          <p class="form-note">Your name, email, staff ID, department and position are managed by the university's main system (HR) and can't be changed here. Only your contact number can be updated.</p>
          <div class="form-actions">
            <button type="submit" class="primary-button">Save changes</button>
            <button type="button" class="outline-button" id="cancel-profile-edit-btn">Cancel</button>
          </div>
        </form>
      </section>

      {{-- Classes teaching --}}
      <section class="profile-card">
        <div class="profile-card-header">
          <div>
            <h2>Classes teaching</h2>
            <p class="card-subtitle">Class groups assigned to you this semester (from the main system).</p>
          </div>
        </div>
        <div class="course-list">
          @forelse ($teaching['groups'] as $g)
            <div class="course-item">
              <span><strong>{{ $g['course'] }} <span class="course-type">{{ $g['type'] }}</span></strong><small>{{ $g['code'] }} · {{ $g['sessions'] }} {{ $g['sessions'] === 1 ? 'session' : 'sessions' }} held</small></span>
              <span class="course-lecturer">{{ $g['students'] }} students</span>
            </div>
          @empty
            <p class="course-empty">No classes are assigned to you this semester.</p>
          @endforelse
        </div>
      </section>

      {{-- Teaching summary --}}
      <section class="profile-card">
        <div class="profile-card-header">
          <div>
            <h2>Teaching summary</h2>
            <p class="card-subtitle">Your classes this semester.</p>
          </div>
        </div>
        <section class="row g-3" aria-label="Teaching summary">
          <div class="col-12 col-sm-4">
            <article class="summary-card"><span class="card-icon blue">⌑</span><p>Courses teaching</p><strong>{{ $teaching['courseCount'] }}</strong><small>{{ $teaching['groupCount'] }} class {{ $teaching['groupCount'] === 1 ? 'group' : 'groups' }}</small></article>
          </div>
          <div class="col-12 col-sm-4">
            <article class="summary-card"><span class="card-icon green">▤</span><p>Total students</p><strong>{{ $teaching['students'] }}</strong><small>Different students across your classes</small></article>
          </div>
          <div class="col-12 col-sm-4">
            <article class="summary-card"><span class="card-icon amber">✓</span><p>Avg. attendance rate</p>
              <strong>{{ $teaching['avgRate'] === null ? '–' : $teaching['avgRate'] }}@if ($teaching['avgRate'] !== null)<span>%</span>@endif</strong>
              <small>Across {{ $teaching['sessionsHeld'] }} {{ $teaching['sessionsHeld'] === 1 ? 'session' : 'sessions' }} held</small></article>
          </div>
        </section>
        <div class="history-link-row"><a href="{{ route('lecturer.records.index') }}">View all attendance records →</a></div>
      </section>

      @include('partials.profile-security')
@endsection

@push('scripts')
  <script src="{{ asset('js/profile.js') }}?v={{ filemtime(public_path('js/profile.js')) }}"></script>
@endpush
