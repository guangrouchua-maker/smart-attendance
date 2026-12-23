
const courseSelect = document.querySelector('#course');
const dateInput = document.querySelector('#session-date');
const startInput = document.querySelector('#start-time');
const endInput = document.querySelector('#end-time');
const venueInput = document.querySelector('#venue');
const radiusInputs = document.querySelectorAll('input[name="allowed_radius_m"]');
const refreshSelect = document.querySelector('#refresh-interval');

const previewCourse = document.querySelector('#preview-course');
const previewMeta = document.querySelector('#preview-meta');
const previewTime = document.querySelector('#preview-time');
const previewRadius = document.querySelector('#preview-radius');
const previewRefresh = document.querySelector('#preview-refresh');
const previewLocation = document.querySelector('#preview-location');

const captureLocationButton = document.querySelector('#capture-location');
const locationStatus = document.querySelector('#location-status');
const venueLatInput = document.querySelector('#venue-lat');
const venueLngInput = document.querySelector('#venue-lng');
const manualLatInput = document.querySelector('#manual-lat');
const manualLngInput = document.querySelector('#manual-lng');
const submitButtons = document.querySelectorAll('[data-needs-location]');
const venueSelect = document.querySelector('#venue-select');
const savedVenueStatus = document.querySelector('#saved-venue-status');
const otherLocationEl = document.querySelector('#other-location');
let manualLocationCaptured = false; // a one-off location has been captured or typed

function formatTime(value) {
  if (!value) return '';
  const [hours, minutes] = value.split(':').map(Number);
  const period = hours >= 12 ? 'PM' : 'AM';
  const hour12 = ((hours + 11) % 12) + 1;
  return `${hour12}:${String(minutes).padStart(2, '0')} ${period}`;
}

function currentVenueName() {
  const saved = venueSelect.selectedOptions[0];
  return venueSelect.value && saved ? saved.dataset.name : venueInput.value;
}

function updateCourseAndTime() {
  const option = courseSelect.selectedOptions[0];
  const venueName = currentVenueName();
  if (courseSelect.value && option) {
    previewCourse.textContent = option.dataset.course;
    previewMeta.textContent = venueName ? `${option.dataset.code} · ${venueName}` : option.dataset.code;
  } else {
    previewCourse.textContent = 'Select a class';
    previewMeta.textContent = 'Class details will appear here';
  }

  const start = formatTime(startInput.value);
  const end = formatTime(endInput.value);
  // An end time earlier than the start time means the class runs past midnight
  const nextDay = start && end && endInput.value <= startInput.value;
  previewTime.textContent = start && end ? `${start} – ${end}${nextDay ? ' (next day)' : ''}` : 'Time not set';
}

function updateRadius() {
  const checked = document.querySelector('input[name="allowed_radius_m"]:checked');
  previewRadius.textContent = checked ? `${checked.value} m` : '—';
}

function updateRefresh() {
  previewRefresh.textContent = `${refreshSelect.value}s`;
}

[courseSelect, dateInput, startInput, endInput, venueInput].forEach((el) => {
  el.addEventListener('input', updateCourseAndTime);
  el.addEventListener('change', updateCourseAndTime);
});

radiusInputs.forEach((el) => el.addEventListener('change', updateRadius));
refreshSelect.addEventListener('change', updateRefresh);

updateCourseAndTime();
updateRadius();
updateRefresh();

// --- Venue location -------------------------------------------------------

function setLocationStatus(state, html) {
  locationStatus.dataset.state = state;
  locationStatus.innerHTML = html;
}

function setSubmitEnabled(enabled) {
  submitButtons.forEach((btn) => {
    btn.disabled = !enabled;
    btn.title = enabled ? '' : 'Capture the session location first';
  });
}

function setLocationCaptured(captured) {
  setSubmitEnabled(captured);
  previewLocation.textContent = captured ? '📍 Location captured' : '📍 Location not captured';
}

function useCoordinates(lat, lng, note) {
  manualLocationCaptured = true;
  venueLatInput.value = lat;
  venueLngInput.value = lng;
  setLocationStatus('success', `<strong>Location captured</strong>${Number(lat).toFixed(5)}, ${Number(lng).toFixed(5)}${note ? ' · ' + note : ''}`);
  setLocationCaptured(true);
}

// Coming back to the form after a validation error: keep the location already captured
if (venueLatInput.value && venueLngInput.value) {
  useCoordinates(venueLatInput.value, venueLngInput.value, 'kept from before');
}

captureLocationButton?.addEventListener('click', () => {
  if (!('geolocation' in navigator)) {
    setLocationStatus('error', 'Location is not supported on this device or browser. Enter the coordinates manually below.');
    return;
  }

  if (!window.isSecureContext) {
    setLocationStatus('error', 'Your browser only allows location access on https:// pages. Open this site with https:// (see setup notes) or enter the coordinates manually below.');
    return;
  }

  captureLocationButton.disabled = true;
  captureLocationButton.innerHTML = '<span aria-hidden="true">📍</span> Locating…';

  navigator.geolocation.getCurrentPosition(
    (position) => {
      const { latitude, longitude, accuracy } = position.coords;
      useCoordinates(latitude, longitude, `accuracy ±${Math.round(accuracy)} m`);
      const warnAt = Number(locationStatus.dataset.warnAccuracy || 100);
      if (accuracy > warnAt) {
        // Still usable, but the lecturer should know the point may be off
        locationStatus.dataset.state = 'warning';
        locationStatus.innerHTML += `<br><strong>This location is imprecise (±${Math.round(accuracy)} m).</strong> Laptops estimate location from Wi-Fi. For a more accurate point, recapture near a window, capture it on your phone, or enter the venue's coordinates manually.`;
      }
      captureLocationButton.disabled = false;
      captureLocationButton.innerHTML = '<span aria-hidden="true">📍</span> Recapture my current location';
    },
    (error) => {
      let message = 'Could not get your location. Please try again.';
      if (error.code === error.PERMISSION_DENIED) {
        message = 'Location permission denied. Allow location access for this site in your browser, then try again.';
      } else if (error.code === error.POSITION_UNAVAILABLE) {
        message = "Location unavailable. Check your device's location settings or network connection.";
      } else if (error.code === error.TIMEOUT) {
        message = 'Location request timed out. Please try again.';
      }

      setLocationStatus('error', message);
      setLocationCaptured(false);
      captureLocationButton.disabled = false;
      captureLocationButton.innerHTML = '<span aria-hidden="true">📍</span> Use my current location';
    },
    { enableHighAccuracy: true, timeout: 10000 }
  );
});

// --- Saved venues ------------------------------------------------------------

function applyVenueChoice() {
  const saved = venueSelect.selectedOptions[0];
  const usingSaved = Boolean(venueSelect.value);

  otherLocationEl.hidden = usingSaved;
  venueInput.required = !usingSaved;
  savedVenueStatus.hidden = !usingSaved;

  if (usingSaved) {
    const lat = Number(saved.dataset.lat);
    const lng = Number(saved.dataset.lng);
    savedVenueStatus.innerHTML = `<strong>Saved venue location</strong>${lat.toFixed(5)}, ${lng.toFixed(5)}`;
    previewLocation.textContent = '📍 Saved venue';
    setSubmitEnabled(true);
  } else {
    setLocationCaptured(manualLocationCaptured && Boolean(venueLatInput.value));
  }
  updateCourseAndTime();
}

venueSelect.addEventListener('change', applyVenueChoice);

// Choosing a class pre-selects the venue that class used last time
courseSelect.addEventListener('change', () => {
  const lastVenue = courseSelect.selectedOptions[0]?.dataset.lastVenue;
  if (lastVenue && venueSelect.querySelector(`option[value="${lastVenue}"]`)) {
    venueSelect.value = lastVenue;
    applyVenueChoice();
  }
});

// Manual fallback
function onManualInput() {
  const lat = parseFloat(manualLatInput.value);
  const lng = parseFloat(manualLngInput.value);
  if (!Number.isNaN(lat) && !Number.isNaN(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180) {
    useCoordinates(lat, lng, 'entered manually');
  }
}
manualLatInput?.addEventListener('input', onManualInput);
manualLngInput?.addEventListener('input', onManualInput);

applyVenueChoice();
