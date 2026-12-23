@extends('layouts.app')

@section('title', 'Saved Venues')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/sessions.css') }}?v={{ filemtime(public_path('css/sessions.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/venues.css') }}?v={{ filemtime(public_path('css/venues.css')) }}">
@endpush

@section('content')
      <section class="page-header">
        <p class="eyebrow">SAVED VENUES</p>
        <h1>Saved venues</h1>
        <p>Save each room's location once, then pick it from a list when you create an attendance session. Tip: capture the location on your phone while standing in the room — phones have GPS and are far more accurate than laptops.</p>
      </section>

      @if (session('status'))
        <p class="page-status" role="status">{{ session('status') }}</p>
      @endif
      @if ($errors->any())
        <p class="page-alert" role="alert">{{ $errors->first() }}</p>
      @endif

      <section class="recent-panel">
        <div class="section-heading"><div><h2>Your venues</h2><p>Used when creating or starting sessions. Editing a venue also updates your upcoming timetabled classes that use it; past sessions keep the location they were held at.</p></div></div>
        @forelse ($venues as $venue)
          <div class="venue-row">
            <form class="venue-edit" method="POST" action="{{ route('lecturer.venues.update', $venue) }}">
              @csrf
              @method('PUT')
              <input type="text" name="name" value="{{ $venue->name }}" required maxlength="100" aria-label="Venue name">
              <input type="number" step="any" name="latitude" value="{{ $venue->latitude }}" required aria-label="Latitude" class="coord">
              <input type="number" step="any" name="longitude" value="{{ $venue->longitude }}" required aria-label="Longitude" class="coord">
              <button type="button" class="small-button outline capture-btn" title="Replace with my current location">📍 Use my location</button>
              <button type="submit" class="small-button">Save</button>
              <button type="button" class="small-button outline danger-text delete-btn"
                      data-form="delete-venue-{{ $venue->id }}" data-name="{{ $venue->name }}"
                      data-sessions="{{ $venue->class_sessions_count }}">Delete</button>
              <span class="venue-usage">{{ $venue->class_sessions_count }} session{{ $venue->class_sessions_count === 1 ? '' : 's' }}</span>
            </form>
            <form method="POST" action="{{ route('lecturer.venues.destroy', $venue) }}" class="venue-delete" id="delete-venue-{{ $venue->id }}" hidden>
              @csrf
              @method('DELETE')
            </form>
            <p class="capture-note" hidden></p>
          </div>
        @empty
          <p class="empty-note">No saved venues yet. Add one below.</p>
        @endforelse
      </section>

      <section class="recent-panel">
        <div class="section-heading"><div><h2>Add a venue</h2><p>Stand in the room and use your location, or copy the coordinates from Google Maps (right-click the spot).</p></div></div>
        <form class="venue-row venue-add" method="POST" action="{{ route('lecturer.venues.store') }}">
          @csrf
          <div class="venue-edit">
            <input type="text" name="name" value="{{ old('name') }}" placeholder="Room name, e.g. Lab A-12-2" required maxlength="100" aria-label="Venue name">
            <input type="number" step="any" name="latitude" value="{{ old('latitude') }}" placeholder="Latitude" required aria-label="Latitude" class="coord">
            <input type="number" step="any" name="longitude" value="{{ old('longitude') }}" placeholder="Longitude" required aria-label="Longitude" class="coord">
            <button type="button" class="small-button outline capture-btn">📍 Use my location</button>
            <button type="submit" class="small-button">Add venue</button>
          </div>
          <p class="capture-note" hidden></p>
        </form>
      </section>

      {{-- Delete confirmation (filled in by venues.js) --}}
      <dialog class="session-dialog" id="venue-delete-dialog">
        <h2>Delete this venue?</h2>
        <p><strong data-slot="name"></strong></p>
        <p class="dialog-note" data-slot="note"></p>
        <div class="dialog-actions">
          <button type="button" class="small-button outline" data-close>Keep venue</button>
          <button type="button" class="small-button danger" data-confirm>Delete venue</button>
        </div>
      </dialog>

      <div id="venues-config" hidden data-warn-accuracy="{{ $warnAccuracy }}"></div>
@endsection

@push('scripts')
  <script src="{{ asset('js/venues.js') }}?v={{ filemtime(public_path('js/venues.js')) }}"></script>
@endpush
