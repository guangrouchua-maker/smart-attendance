@extends('layouts.app')

@php
  // $session is set when reviewing a timetabled session (from the university timetable)
  $session = $session ?? null;
  $isTimetabled = (bool) $session;
  $canStart = $canStart ?? false;
  // Timetabled session: its linked saved venue, or a saved venue with the same room name
  $timetableVenue = $isTimetabled
      ? ($venues->firstWhere('id', $session->venue_id)
          ?? $venues->first(fn ($v) => strcasecmp(trim($v->name), trim($session->venue)) === 0))
      : null;
  $venueUnlinked = $isTimetabled && ! $timetableVenue;
  $selectedVenue = old('venue_id', $isTimetabled ? ($timetableVenue?->id ?? '') : null);
@endphp

@section('title', $isTimetabled ? 'Start Timetabled Session' : 'Create Attendance Session')

@push('head')
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
@endpush

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/create-session.css') }}?v={{ filemtime(public_path('css/create-session.css')) }}">
@endpush

@section('content')
      <a class="back-link" href="{{ route('lecturer.sessions.index') }}">
        <span aria-hidden="true">←</span> Back to sessions
      </a>

      <section class="page-header">
        @if ($isTimetabled)
          <p class="eyebrow">TIMETABLED CLASS</p>
          <h1>{{ $canStart ? 'Start attendance session' : 'Session settings' }}</h1>
          <p>The class, date and time come from the university timetable. Check the venue, check-in radius and QR refresh interval, change them if needed, then {{ $canStart ? 'start the session to show the dynamic QR code' : 'save' }}.</p>
        @else
          <p class="eyebrow">NEW ATTENDANCE SESSION</p>
          <h1>Create attendance session</h1>
          <p>For a class that isn't on the timetable (e.g. a replacement or extra class). Set the session details and location rules, then generate a dynamic QR code for students to check in.</p>
        @endif
      </section>

      @error('session')
        <p class="page-alert" role="alert">{{ $message }}</p>
      @enderror

      <form class="row g-3 create-session-form" id="create-session-form" method="POST"
            action="{{ $isTimetabled ? route('lecturer.sessions.update', $session) : route('lecturer.sessions.store') }}">
        @csrf
        @if ($isTimetabled)
          @method('PUT')
        @endif
        <div class="col-12 col-lg-7">
          <section class="form-card">
            <h2>Session details</h2>
            @if ($isTimetabled)
              <p class="timetable-note">🔒 From the university timetable — these details can't be changed here.</p>
            @endif

            <div class="form-row">
              <label for="course">Class</label>
              <select id="course" name="class_group_id" required @disabled($isTimetabled)>
                <option value="" disabled @selected(! old('class_group_id'))>Select a class</option>
                @foreach ($groups as $group)
                  <option value="{{ $group->id }}"
                          data-last-venue="{{ $lastVenueByGroup[$group->id] ?? '' }}"
                          data-course="{{ $group->course->name }}"
                          data-code="{{ $group->course->code }} {{ $group->group_code }}"
                          @selected($isTimetabled || old('class_group_id') == $group->id)>
                    {{ $group->course->code }} {{ $group->group_code }} — {{ $group->course->name }} ({{ ucfirst($group->type) }}, {{ $group->students_count }} students)
                  </option>
                @endforeach
              </select>
              @error('class_group_id') <span class="field-error">{{ $message }}</span> @enderror
            </div>

            <div class="form-row">
              <label for="session-date">Date</label>
              <input id="session-date" name="date" type="date" value="{{ $isTimetabled ? $session->starts_at->format('Y-m-d') : old('date', now()->format('Y-m-d')) }}" required @disabled($isTimetabled)>
              @error('date') <span class="field-error">{{ $message }}</span> @enderror
            </div>

            <div class="row g-3">
              <div class="col-6">
                <div class="form-row">
                  <label for="start-time">Start time</label>
                  <input id="start-time" name="start_time" type="time" value="{{ $isTimetabled ? $session->starts_at->format('H:i') : old('start_time', now()->format('H:i')) }}" required @disabled($isTimetabled)>
                  @error('start_time') <span class="field-error">{{ $message }}</span> @enderror
                </div>
              </div>
              <div class="col-6">
                <div class="form-row">
                  <label for="end-time">End time</label>
                  <input id="end-time" name="end_time" type="time" value="{{ $isTimetabled ? $session->ends_at->format('H:i') : old('end_time', now()->addHours(2)->format('H:i')) }}" required @disabled($isTimetabled)>
                  @error('end_time') <span class="field-error">{{ $message }}</span> @enderror
                </div>
              </div>
            </div>
          </section>

          <section class="form-card">
            <h2>Location verification</h2>

            <div class="form-row">
              <label for="venue-select">Venue</label>
              <select id="venue-select" name="venue_id">
                @foreach ($venues as $v)
                  <option value="{{ $v->id }}" data-name="{{ $v->name }}" data-lat="{{ $v->latitude }}" data-lng="{{ $v->longitude }}"
                          @selected($selectedVenue == $v->id)>{{ $v->name }}</option>
                @endforeach
                <option value="" @selected(($selectedVenue === null && $venues->isEmpty()) || $selectedVenue === '')>➕ Other location (room change or new venue)…</option>
              </select>
              <small>Pick one of your <a href="{{ route('lecturer.venues.index') }}">saved venues</a> — its location is used automatically. {{ $isTimetabled ? 'The timetabled venue is pre-selected; choose another one if the class has moved.' : "The class's usual venue is pre-selected." }}</small>
              <p class="location-status" id="saved-venue-status" data-state="success" hidden></p>
              @if ($venueUnlinked)
                <p class="location-status" data-state="warning">
                  <strong>Timetabled room: {{ $session->venue }}</strong>
                  This room isn't one of your saved venues (it may have been renamed or deleted). Choose the saved venue for this room,
                  or enter it below. Tick "Use these settings for all upcoming timetabled classes" to fix the other weeks too.
                </p>
              @endif
              @error('venue_id') <span class="field-error">{{ $message }}</span> @enderror
            </div>

            <div id="other-location">
            <div class="form-row">
              <label for="venue">Venue / room name</label>
              <input id="venue" name="venue" type="text" value="{{ old('venue') }}" placeholder="Enter the new venue / room name, e.g. Lab A-102">
              <small>This is the label students will see. It doesn't set the check-in location — capture that below.</small>
              @error('venue') <span class="field-error">{{ $message }}</span> @enderror
            </div>

            <div class="form-row">
              <label>Session location</label>
              <button class="location-button" type="button" id="capture-location">
                <span aria-hidden="true">📍</span> Use my current location
              </button>
              <p class="location-status" id="location-status" data-state="empty" data-warn-accuracy="{{ config('attendance.location.warn_capture_accuracy') }}">
                Not captured yet. Stand at the venue, then capture your location so the system has a point to measure student check-ins against.
              </p>
              <input type="hidden" id="venue-lat" name="venue_latitude" value="{{ old('venue_latitude') }}">
              <input type="hidden" id="venue-lng" name="venue_longitude" value="{{ old('venue_longitude') }}">
              @error('venue_latitude') <span class="field-error">{{ $message }}</span> @enderror

              <details class="manual-coords">
                <summary>Location not working? Enter coordinates manually</summary>
                <div class="row g-2">
                  <div class="col-6"><input type="number" step="any" id="manual-lat" placeholder="Latitude e.g. 3.13900"></div>
                  <div class="col-6"><input type="number" step="any" id="manual-lng" placeholder="Longitude e.g. 101.68690"></div>
                </div>
                <small>Tip: right-click the venue in Google Maps to copy its coordinates.</small>
              </details>

              <label class="save-venue-label"><input type="checkbox" name="save_venue" value="1" @checked(old('save_venue'))> Save this venue for next time</label>
            </div>
            </div>

            <div class="form-row">
              <label>Check-in radius</label>
              <div class="radius-options">
                @foreach ($radiusOptions as $radius)
                  <label class="radius-option"><input type="radio" name="allowed_radius_m" value="{{ $radius }}" @checked(old('allowed_radius_m', $session->allowed_radius_m ?? config('attendance.default_radius')) == $radius)>{{ $radius }} m</label>
                @endforeach
              </div>
              <small>Students must be within this distance of the captured location (allowing for normal GPS inaccuracy of up to {{ config('attendance.location.accuracy_tolerance_max') }} m). Check-ins from further away are rejected.</small>
            </div>
          </section>

          <section class="form-card">
            <h2>Dynamic QR code</h2>

            <div class="form-row">
              <label for="refresh-interval">Refresh interval</label>
              <select id="refresh-interval" name="qr_refresh_seconds">
                @foreach ($refreshOptions as $seconds)
                  <option value="{{ $seconds }}" @selected(old('qr_refresh_seconds', $session->qr_refresh_seconds ?? 30) == $seconds)>Every {{ $seconds }} seconds</option>
                @endforeach
              </select>
              <small>The QR code refreshes automatically at this interval so a screenshot cannot be reused by another student.</small>
            </div>
          </section>

          @if ($isTimetabled)
            <section class="form-card">
              <label class="save-venue-label apply-upcoming">
                <input type="checkbox" name="apply_to_upcoming" value="1" @checked(old('apply_to_upcoming'))>
                Use these settings for all upcoming timetabled classes of {{ $session->classGroup->course->code }} {{ $session->classGroup->group_code }}
              </label>
              <small class="apply-upcoming-note">Saves you changing the venue, radius or QR interval again next week.</small>
            </section>
          @endif
        </div>

        <div class="col-12 col-lg-5">
          <aside class="session-preview">
            <h2>Session preview</h2>
            <p>This is how the session will appear once it starts.</p>

            <div class="preview-card">
              <span class="live-badge preview-badge"><i></i>{{ $isTimetabled ? ($canStart ? 'Starts when you press Start' : 'Timetabled · ' . $session->starts_at->format('D, j M')) : 'Starts once created' }}</span>

              <div>
                <h3 id="preview-course">Select a class</h3>
                <p class="preview-meta" id="preview-meta">Class details will appear here</p>
                <p class="preview-time" id="preview-time">Time not set</p>
                <p class="preview-location" id="preview-location">📍 Location not captured</p>
              </div>

              <div class="preview-stats">
                <span><strong id="preview-radius">50 m</strong>Check-in radius</span>
                <span><strong id="preview-refresh">30s</strong>QR refresh</span>
              </div>
            </div>

            <ul class="preview-notes">
              @if ($isTimetabled)
                <li>{{ $canStart ? 'The session opens when you press Start, and closes automatically at the end time.' : ($startProblem ?? 'This class can be started on the day it is timetabled.') }}</li>
              @else
                <li>The session opens as soon as you create it, and closes automatically at the end time.</li>
              @endif
              <li>Check-ins from outside the radius are rejected and not recorded.</li>
            </ul>
          </aside>

          <div class="form-actions">
            <a class="secondary-button-outline" href="{{ route('lecturer.sessions.index') }}">Cancel</a>
            @if ($isTimetabled)
              <button class="secondary-button-outline" type="submit" name="action" value="save" data-needs-location>Save changes</button>
              @if ($canStart)
                <button class="primary-button" type="submit" name="action" value="start" id="create-session-submit" data-needs-location disabled title="Capture the session location first">Start &amp; show QR <span aria-hidden="true">→</span></button>
              @endif
            @else
              <button class="primary-button" type="submit" id="create-session-submit" data-needs-location disabled title="Capture the session location first">Create &amp; show QR <span aria-hidden="true">→</span></button>
            @endif
          </div>
        </div>
      </form>
@endsection

@push('scripts')
  <script src="{{ asset('js/create-session.js') }}?v={{ filemtime(public_path('js/create-session.js')) }}"></script>
@endpush
