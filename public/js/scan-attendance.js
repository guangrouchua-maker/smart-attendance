// Student check-in flow: scan QR -> allow location -> verify -> result

const root = document.querySelector('#checkin');
const SCAN_URL = root.dataset.scanUrl;
const SUBMIT_URL = root.dataset.submitUrl;
const CSRF = document.querySelector('meta[name="csrf-token"]').content;
let ticket = root.dataset.ticket || null;

const steps = {
  scan: document.querySelector('#step-scan'),
  location: document.querySelector('#step-location'),
  verifying: document.querySelector('#step-verifying'),
  result: document.querySelector('#step-result'),
  denied: document.querySelector('#step-denied'),
};
const cancelLinkEl = document.querySelector('#cancel-link');

function showStep(name) {
  Object.entries(steps).forEach(([key, el]) => { el.hidden = key !== name; });
  cancelLinkEl.hidden = name === 'result' || name === 'denied';
}

async function postJson(url, body) {
  const response = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
    body: JSON.stringify(body),
  });
  if (response.status === 429) throw new Error('Too many attempts. Please wait a minute and try again.');
  if (response.status === 419) throw new Error('Your session has expired. Please refresh the page and log in again.');
  if (!response.ok) throw new Error('Something went wrong. Please try again.');
  return response.json();
}

// --- Step 1: camera scanner ---------------------------------------------------

const startCameraBtn = document.querySelector('#start-camera-btn');
const cameraFrameEl = document.querySelector('#camera-frame');
const cameraStatusEl = document.querySelector('#camera-status');
let scanner = null;
let handlingScan = false;

async function stopCamera() {
  if (scanner && scanner.isScanning) {
    try { await scanner.stop(); } catch (e) { /* already stopped */ }
  }
  cameraFrameEl.classList.remove('live');
  if (zoomWrapEl) zoomWrapEl.hidden = true;
}

async function startCamera() {
  if (!window.isSecureContext) {
    cameraStatusEl.textContent = 'The camera needs a secure (https://) connection. Use your phone camera app to scan instead.';
    return;
  }
  if (typeof Html5Qrcode === 'undefined') {
    cameraStatusEl.textContent = 'The QR scanner could not load. Check your internet connection and refresh.';
    return;
  }

  startCameraBtn.disabled = true;
  cameraStatusEl.textContent = 'Starting camera…';
  scanner = scanner || new Html5Qrcode('qr-reader', {
    formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE],
    // Use the phone's built-in QR detector when the browser has one (faster, better with small codes)
    experimentalFeatures: { useBarCodeDetectorIfSupported: true },
    verbose: false,
  });

  try {
    await scanner.start(
      { facingMode: 'environment' },
      {
        fps: 15,
        videoConstraints: {
          facingMode: 'environment',
          width: { ideal: 1920 },
          height: { ideal: 1080 },
        },
      },
      onQrDecoded,
      () => {} // ignore "no QR code in this frame"
    );
    cameraFrameEl.classList.add('live');
    cameraStatusEl.textContent = 'Point at the QR code — it only needs to be visible, not fill the frame';
    startCameraBtn.hidden = true;
    setUpZoom();
  } catch (error) {
    cameraStatusEl.textContent = 'Could not open the camera. Allow camera access, or scan with your phone camera app.';
    startCameraBtn.disabled = false;
  }
}

const zoomWrapEl = document.querySelector('#zoom-wrap');
const zoomSliderEl = document.querySelector('#zoom-slider');

function setUpZoom() {
  try {
    const caps = scanner.getRunningTrackCapabilities();
    if (!caps || !caps.zoom || caps.zoom.max <= caps.zoom.min) return;
    zoomSliderEl.min = caps.zoom.min;
    zoomSliderEl.max = Math.min(caps.zoom.max, 8);
    zoomSliderEl.step = caps.zoom.step || 0.1;
    zoomSliderEl.value = caps.zoom.min;
    zoomWrapEl.hidden = false;
  } catch (e) {
    // zoom not supported — slider stays hidden
  }
}

zoomSliderEl?.addEventListener('input', () => {
  scanner.applyVideoConstraints({ advanced: [{ zoom: Number(zoomSliderEl.value) }] }).catch(() => {});
});

async function onQrDecoded(text) {
  if (handlingScan) return;
  handlingScan = true;
  await stopCamera();
  cameraStatusEl.textContent = 'QR code read — checking…';

  try {
    const data = await postJson(SCAN_URL, { qr: text });
    ticket = data.ticket;
    goToLocationStep();
  } catch (error) {
    showDenied('Check-in not recorded', error.message, 'rescan');
  } finally {
    handlingScan = false;
  }
}

startCameraBtn.addEventListener('click', startCamera);

// --- Step 2: location -----------------------------------------------------------

const allowLocationBtn = document.querySelector('#allow-location-btn');
const denyLocationBtn = document.querySelector('#deny-location-btn');
const retryLocationBtn = document.querySelector('#retry-location-btn');
const permissionDeniedEl = document.querySelector('#permission-denied');
const permissionDeniedTextEl = permissionDeniedEl.querySelector('p');
const locationAskEl = document.querySelector('#location-ask');

function goToLocationStep() {
  permissionDeniedEl.hidden = true;
  locationAskEl.hidden = false;
  showStep('location');
}

function showLocationProblem(message) {
  permissionDeniedTextEl.textContent = message;
  locationAskEl.hidden = true;
  permissionDeniedEl.hidden = false;
}

allowLocationBtn.addEventListener('click', () => {
  if (!window.isSecureContext) {
    showLocationProblem('Location access needs a secure (https://) connection, so your browser blocked it on this page.');
    return;
  }
  if (!('geolocation' in navigator)) {
    showLocationProblem("This browser doesn't support location access.");
    return;
  }

  allowLocationBtn.disabled = true;
  allowLocationBtn.textContent = 'Requesting location…';

  navigator.geolocation.getCurrentPosition(
    (position) => {
      allowLocationBtn.disabled = false;
      allowLocationBtn.textContent = 'Allow location access';
      const { latitude, longitude, accuracy } = position.coords;
      submitCheckIn({ latitude, longitude, accuracy });
    },
    (error) => {
      allowLocationBtn.disabled = false;
      allowLocationBtn.textContent = 'Allow location access';
      if (error.code === error.PERMISSION_DENIED) {
        submitCheckIn({}); // permission refused -> the server rejects and logs it
      } else if (error.code === error.TIMEOUT) {
        showLocationProblem('Getting your location took too long. Please try again.');
      } else {
        showLocationProblem("Your device's location could not be determined. Please try again.");
      }
    },
    { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
  );
});

denyLocationBtn.addEventListener('click', () => submitCheckIn({}));

retryLocationBtn.addEventListener('click', () => {
  permissionDeniedEl.hidden = true;
  locationAskEl.hidden = false;
});

// --- Step 3: verification --------------------------------------------------------

const HEADINGS = {
  location_denied: 'Location access needed',
  qr_invalid: "This QR code isn't valid",
  qr_expired: 'QR code expired',
  not_enrolled: 'Not registered for this class',
  session_inactive: 'Session not open',
  outside_radius: 'Outside the permitted area',
  duplicate: 'Already checked in',
};

async function submitCheckIn(location) {
  showStep('verifying');
  try {
    const result = await postJson(SUBMIT_URL, { ticket, ...location });

    if (result.accepted) {
      document.querySelector('#result-course').textContent = result.course;
      document.querySelector('#result-class').textContent = result.class;
      document.querySelector('#result-venue').textContent = result.venue;
      document.querySelector('#result-session-time').textContent = result.session_time;
      document.querySelector('#result-checkin-time').textContent = result.checked_in_at;
      showStep('result');
      return;
    }

    const next = result.reason === 'location_denied' ? 'relocate'
      : result.reason === 'duplicate' || result.reason === 'not_enrolled' ? 'dashboard'
      : 'rescan';
    showDenied(HEADINGS[result.reason] || 'Check-in not recorded', result.message, next);
  } catch (error) {
    showDenied('Check-in not recorded', error.message, 'rescan');
  }
}

// --- Rejected --------------------------------------------------------------------

function showDenied(heading, message, next) {
  document.querySelector('#denied-heading').textContent = heading;
  document.querySelector('#denied-message').textContent = message;

  const actions = document.querySelector('#denied-actions');
  const dashboardUrl = document.querySelector('.scan-topbar .brand').href;
  actions.innerHTML = '';

  if (next === 'relocate') {
    actions.innerHTML = '<button type="button" class="primary-button" id="denied-retry-btn">Try again</button>';
    actions.querySelector('#denied-retry-btn').addEventListener('click', goToLocationStep);
  } else if (next === 'rescan') {
    actions.innerHTML = '<button type="button" class="primary-button" id="denied-retry-btn">Scan again</button>';
    actions.querySelector('#denied-retry-btn').addEventListener('click', () => {
      ticket = null;
      startCameraBtn.hidden = false;
      startCameraBtn.disabled = false;
      cameraStatusEl.textContent = 'Tap "Start camera", then point it at the QR code';
      showStep('scan');
    });
  }
  actions.insertAdjacentHTML('beforeend', `<a class="text-link-button" href="${dashboardUrl}">Back to dashboard</a>`);

  showStep('denied');
}

// --- Start ---------------------------------------------------------------------------

if (ticket) {
  goToLocationStep();   // arrived from the phone camera app: QR already scanned
} else {
  showStep('scan');
}
