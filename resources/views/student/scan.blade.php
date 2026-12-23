<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>Smart Attendance | Scan Attendance</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/style.css') }}">
  <link rel="stylesheet" href="{{ asset('css/scan.css') }}?v={{ filemtime(public_path('css/scan.css')) }}">
</head>
<body>
  
  <div class="scan-shell" id="checkin"
       data-scan-url="{{ route('student.checkin.scan') }}"
       data-submit-url="{{ route('student.checkin.store') }}"
       data-ticket="{{ $ticket }}">
    <header class="scan-topbar">
      <a class="brand" href="{{ route('student.dashboard') }}"><span class="brand-mark">SA</span>Smart Attendance</a>
      <a class="cancel-link" href="{{ route('student.dashboard') }}" id="cancel-link">Cancel</a>
    </header>

    <main class="scan-main">
      <div class="scan-card">

        <section class="scan-step" id="step-scan">
          <p class="eyebrow">STEP 1 OF 3</p>
          <h1>Scan the session QR code</h1>
          <p>Point your camera at the QR code your lecturer is displaying.</p>

          <div class="camera-frame" id="camera-frame">
            <div id="qr-reader"></div>
            <div class="camera-corner tl"></div>
            <div class="camera-corner tr"></div>
            <div class="camera-corner bl"></div>
            <div class="camera-corner br"></div>
            <div class="scan-line"></div>
          </div>
          <p class="camera-hint camera-status" id="camera-status">Tap "Start camera", then point it at the QR code</p>

          <div class="zoom-wrap" id="zoom-wrap" hidden>
            <span aria-hidden="true">−</span>
            <input type="range" id="zoom-slider" aria-label="Camera zoom">
            <span aria-hidden="true">+</span>
          </div>

          <button type="button" class="primary-button" id="start-camera-btn">Start camera <span aria-hidden="true">→</span></button>
          <p class="flow-note">Your camera is used only to read the QR code. Sitting far away? Move closer, use the zoom slider if shown, or scan with your phone's own Camera app (it can zoom) — it opens this same check-in.</p>
        </section>

        <section class="scan-step" id="step-location" hidden>
          <p class="eyebrow">STEP 2 OF 3</p>
          <div class="step-icon permission" aria-hidden="true">📍</div>
          <h1>Allow location access</h1>
          <p>QR code scanned. Now confirm you're at the venue.</p>
          <p class="permission-copy">Your location is checked only at the moment you check in, to confirm you're at the venue. It isn't tracked at any other time.</p>

          <div id="location-ask">
            <div class="step-actions">
              <button type="button" class="primary-button" id="allow-location-btn">Allow location access</button>
              <button type="button" class="text-link-button" id="deny-location-btn">Not now</button>
            </div>
          </div>

          <div class="permission-denied" id="permission-denied" hidden>
            <p>Location access is required to check in for attendance.</p>
            <button type="button" class="text-link-button" id="retry-location-btn">Try again</button>
          </div>
        </section>

        <section class="scan-step" id="step-verifying" hidden>
          <p class="eyebrow">STEP 3 OF 3</p>
          <div class="verifying-spinner" aria-hidden="true"></div>
          <h1>Verifying your check-in…</h1>
          <p>Confirming your location and recording attendance.</p>
        </section>

        <section class="scan-step" id="step-result" hidden>
          <div class="step-icon result" aria-hidden="true">✓</div>
          <h1>Attendance recorded</h1>
          <p>Your check-in for <strong id="result-course"></strong> has been recorded.</p>

          <div class="result-card">
            <div><span>Class</span><strong id="result-class"></strong></div>
            <div><span>Venue</span><strong id="result-venue"></strong></div>
            <div><span>Session time</span><strong id="result-session-time"></strong></div>
            <div><span>Checked in at</span><strong id="result-checkin-time"></strong></div>
          </div>

          <a class="primary-button" href="{{ route('student.dashboard') }}">Back to dashboard</a>
        </section>

        <section class="scan-step" id="step-denied" hidden>
          <div class="step-icon denied" aria-hidden="true">✕</div>
          <h1 id="denied-heading">Check-in not recorded</h1>
          <p id="denied-message"></p>
          <div class="step-actions" id="denied-actions"></div>
        </section>

      </div>
    </main>
  </div>

  {{-- Camera QR code reader library --}}
  <script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
  <script src="{{ asset('js/scan-attendance.js') }}"></script>
</body>
</html>
