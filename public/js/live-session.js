// Live QR session monitor (lecturer).

const root = document.querySelector('#live-session');
const LIVE_URL = root.dataset.liveUrl;
const END_URL = root.dataset.endUrl;
const CSRF = root.dataset.csrf;
const POLL_MS = 2000;

const qrCodeEl = document.querySelector('#qr-code');
const qrCountdownEl = document.querySelector('#qr-countdown');
const qrFillEl = document.querySelector('#qr-refresh-fill');
const sessionCountdownEl = document.querySelector('#session-countdown');
const presentCountdownEl = document.querySelector('#present-countdown');
const qrPanelEl = document.querySelector('#qr-panel');
const presentOverlayEl = document.querySelector('#present-overlay');
const statusBadgeEl = document.querySelector('#qr-status-badge');
const timerLabelEl = document.querySelector('#session-timer-label');
const presentTimerLabelEl = document.querySelector('#present-timer-label');
const endButton = document.querySelector('#end-session-btn');

const statPresentEl = document.querySelector('#stat-present');
const statPendingEl = document.querySelector('#stat-pending');
const statFlaggedEl = document.querySelector('#stat-flagged');
const flaggedCalloutEl = document.querySelector('#flagged-callout-count');
const checkinRowsEl = document.querySelector('#checkin-rows');
const rejectedCalloutEl = document.querySelector('#rejected-callout');
const testLinkEl = document.querySelector('#test-link'); // only exists when APP_DEBUG=true

let serverOffset = 0;      // server clock minus browser clock (ms)
let currentQrUrl = null;
let rotatesAt = null;      // ms timestamp (server clock)
let refreshSeconds = 30;
let closesAt = null;       // ms timestamp (server clock)
let ended = qrPanelEl.dataset.state === 'ended';
let pollTimer = null;

const serverNow = () => Date.now() + serverOffset;

// --- Drawing the QR code ----------------------------------------------------

function renderQr(text) {
  const qr = qrcode(0, 'L');
  qr.addData(text);
  qr.make();

  const n = qr.getModuleCount();
  let rects = '';
  for (let row = 0; row < n; row++) {
    for (let col = 0; col < n; col++) {
      if (qr.isDark(row, col)) rects += `<rect x="${col}" y="${row}" width="1" height="1"/>`;
    }
  }
  qrCodeEl.innerHTML =
    `<svg viewBox="0 0 ${n} ${n}" shape-rendering="crispEdges" fill="#102e61" role="img" aria-label="Attendance QR code">${rects}</svg>`;
}

// --- Countdowns -----------------------------------------------------------------

function formatDuration(ms) {
  const total = Math.max(0, Math.round(ms / 1000));
  const h = Math.floor(total / 3600);
  const m = Math.floor((total % 3600) / 60);
  const s = total % 60;
  const mmss = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
  return h > 0 ? `${h}:${mmss}` : mmss;
}

function tick() {
  if (ended) return;
  const now = serverNow();

  if (rotatesAt) {
    const remainingMs = Math.max(0, rotatesAt - now);
    qrCountdownEl.textContent = Math.ceil(remainingMs / 1000);
    qrFillEl.style.transition = 'width .25s linear';
    qrFillEl.style.width = `${Math.min(100, (remainingMs / (refreshSeconds * 1000)) * 100)}%`;
    if (remainingMs <= 0) poll(); // fetch the next code right away
  }

  if (closesAt) {
    const text = formatDuration(closesAt - now);
    sessionCountdownEl.textContent = text;
    presentCountdownEl.textContent = text;
  }
}

// --- Live data ---------------------------------------------------------------

function escapeHtml(value) {
  const div = document.createElement('div');
  div.textContent = value;
  return div.innerHTML;
}

const STATUS_LABELS = { present: 'Verified', flagged: 'Flagged', approved: 'Normal', rejected: 'Fraud', auto_resolved: 'Auto-resolved' };

function renderCheckins(checkins) {
  if (!checkins.length) {
    checkinRowsEl.innerHTML = '<p class="empty-row">Waiting for the first check-in…</p>';
    return;
  }
  checkinRowsEl.innerHTML = checkins.map((c) => `
    <div class="table-row">
      <span class="checkin-name">${escapeHtml(c.name)}<span class="checkin-sub">${escapeHtml(c.id_number)}</span></span>
      <span class="checkin-time">${escapeHtml(c.time)}</span>
      <span class="status ${c.status === 'flagged' ? 'flagged' : 'present'}">${STATUS_LABELS[c.status] || c.status}</span>
    </div>`).join('');
}

function renderStats(stats) {
  statPresentEl.textContent = stats.present;
  statPendingEl.textContent = stats.pending;
  statFlaggedEl.textContent = stats.flagged;
  flaggedCalloutEl.textContent = `${stats.flagged} record${stats.flagged === 1 ? '' : 's'} flagged`;
  rejectedCalloutEl.textContent = `${stats.rejected_attempts} rejected check-in attempt${stats.rejected_attempts === 1 ? '' : 's'}`;
}

let polling = false;
async function poll() {
  if (polling) return;
  polling = true;
  try {
    const response = await fetch(LIVE_URL, { headers: { Accept: 'application/json' } });
    if (response.status === 401 || response.status === 419) {
      window.location.reload(); // signed out -> the page redirects to the login screen
      return;
    }
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    const data = await response.json();

    serverOffset = data.server_time - Date.now();
    closesAt = data.closes_at;
    renderStats(data.stats);
    renderCheckins(data.checkins);

    const recorded = data.stats.enrolled - data.stats.pending; // every attendance record (QR or manual)
    if (recorded > 0) document.querySelectorAll('.delete-session-form').forEach((el) => el.remove());

    if (data.status !== 'open') {
      showEnded();
      return;
    }

    if (data.qr && data.qr.url !== currentQrUrl) {
      currentQrUrl = data.qr.url;
      rotatesAt = data.qr.rotates_at;
      refreshSeconds = data.qr.refresh_seconds;
      renderQr(currentQrUrl);
      if (testLinkEl) {
        testLinkEl.querySelector('a').href = currentQrUrl;
        testLinkEl.hidden = false;
      }
      qrFillEl.style.transition = 'none';
      qrFillEl.style.width = '100%';
    }
  } catch (error) {
    console.error('Live update failed:', error);
  } finally {
    polling = false;
  }
}

// --- Ending the session -------------------------------------------------------

function showEnded() {
  ended = true;
  clearInterval(pollTimer);
  qrPanelEl.dataset.state = 'ended';
  presentOverlayEl.dataset.state = 'ended';
  statusBadgeEl.innerHTML = '<i></i>Session ended';
  timerLabelEl.textContent = 'SESSION ENDED';
  presentTimerLabelEl.textContent = 'SESSION ENDED';
  sessionCountdownEl.textContent = '00:00';
  presentCountdownEl.textContent = '00:00';
  endButton.textContent = 'Session ended';
  endButton.disabled = true;
  if (testLinkEl) testLinkEl.hidden = true;
}

let confirmingEnd = false;
let confirmResetTimeout = null;

endButton?.addEventListener('click', async () => {
  if (!confirmingEnd) {
    confirmingEnd = true;
    endButton.textContent = 'Click again to confirm';
    confirmResetTimeout = setTimeout(() => {
      confirmingEnd = false;
      endButton.textContent = 'End session';
    }, 4000);
    return;
  }

  clearTimeout(confirmResetTimeout);
  endButton.disabled = true;
  try {
    const response = await fetch(END_URL, {
      method: 'POST',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
    });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    showEnded();
  } catch (error) {
    console.error('Ending the session failed:', error);
    endButton.disabled = false;
    endButton.textContent = 'End session';
    confirmingEnd = false;
  }
});

// --- Present mode (projector view) -------------------------------------------
// The one live QR frame is moved into the overlay and back, so there is never a second copy.

const presentModeBtn = document.querySelector('#present-mode-btn');
const exitPresentBtn = document.querySelector('#exit-present-btn');
const qrFrameEl = document.querySelector('#qr-frame');
const qrFrameHomeSlot = document.querySelector('#qr-frame-slot');
const presentQrSlot = document.querySelector('#present-qr-slot');

function enterPresentMode() {
  presentOverlayEl.dataset.state = qrPanelEl.dataset.state;
  presentQrSlot.appendChild(qrFrameEl);
  presentOverlayEl.hidden = false;
  document.body.style.overflow = 'hidden';
}

function exitPresentMode() {
  qrFrameHomeSlot.appendChild(qrFrameEl);
  presentOverlayEl.hidden = true;
  document.body.style.overflow = '';
}

presentModeBtn?.addEventListener('click', enterPresentMode);
exitPresentBtn?.addEventListener('click', exitPresentMode);
document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape' && !presentOverlayEl.hidden) exitPresentMode();
});

// --- Start ----------------------------------------------------------------------

if (ended) {
  qrCodeEl.innerHTML = '<span class="qr-loading">Session closed</span>';
  poll(); // still load the final counts and check-ins
} else {
  poll();
  pollTimer = setInterval(poll, POLL_MS);
  setInterval(tick, 250);
}
