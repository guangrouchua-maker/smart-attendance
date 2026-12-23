// Automatic sign-out after inactivity.

(function () {
  const shell = document.querySelector('.app-shell');
  if (!shell) return;

  const KEY = 'sa_last_activity';

  // Live QR page: never time out, and keep other open tabs signed in too
  if (shell.dataset.idleDisabled === '1') {
    const keepAlive = () => { try { localStorage.setItem(KEY, String(Date.now())); } catch (e) { /* ignore */ } };
    keepAlive();
    setInterval(keepAlive, 30000);
    return;
  }

  const IDLE_MS = Number(shell.dataset.idleMinutes || 30) * 60 * 1000;
  const WARN_MS = 2 * 60 * 1000;
  const PING_URL = shell.dataset.pingUrl;

  const warningEl = document.querySelector('#idle-warning');
  const countdownEl = document.querySelector('#idle-countdown');
  const stayBtn = document.querySelector('#idle-stay');
  const logoutForm = document.querySelector('#logout-form');
  const reasonInput = document.querySelector('#logout-reason');

  let localLast = Date.now();
  const read = () => {
    try { return Number(localStorage.getItem(KEY)) || localLast; } catch (e) { return localLast; }
  };
  const write = (t) => {
    localLast = t;
    try { localStorage.setItem(KEY, String(t)); } catch (e) { /* storage unavailable */ }
  };

  write(Date.now()); // opening a page counts as activity (it was a server request)

  let lastWrite = 0;
  function onActivity() {
    if (!warningEl.hidden) return; // once warned, only the button keeps the session
    const now = Date.now();
    if (now - lastWrite > 5000) { write(now); lastWrite = now; }
  }
  ['click', 'keydown', 'scroll', 'touchstart', 'mousemove'].forEach((evt) =>
    window.addEventListener(evt, onActivity, { passive: true })
  );

  stayBtn.addEventListener('click', async () => {
    try {
      const res = await fetch(PING_URL, { headers: { Accept: 'application/json' } });
      if (res.status === 401 || res.status === 419) { window.location.reload(); return; }
    } catch (e) { /* ignore; next check will handle it */ }
    write(Date.now());
    warningEl.hidden = true;
  });

  let signingOut = false;
  setInterval(() => {
    const idle = Date.now() - Math.max(read(), localLast);
    const left = IDLE_MS - idle;

    if (left <= 0 && !signingOut) {
      signingOut = true;
      reasonInput.value = 'idle';
      logoutForm.submit();
      return;
    }

    if (left <= WARN_MS) {
      const s = Math.max(0, Math.ceil(left / 1000));
      countdownEl.textContent = `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
      warningEl.hidden = false;
    } else {
      warningEl.hidden = true;
    }
  }, 1000);
})();
