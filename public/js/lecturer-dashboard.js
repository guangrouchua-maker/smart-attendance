
(function () {
  // ---- Countdown (to session end, or to the next session's start) ----
  const countdownEl = document.querySelector('#session-countdown');
  if (countdownEl) {
    const target = Number(countdownEl.dataset.targetMs);
    const format = (ms) => {
      const s = Math.max(0, Math.floor(ms / 1000));
      const h = Math.floor(s / 3600);
      const m = Math.floor((s % 3600) / 60);
      const sec = String(s % 60).padStart(2, '0');
      return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${sec}` : `${m}:${sec}`;
    };
    let reloadQueued = false;
    const tick = () => {
      const left = target - Date.now();
      if (left <= 0) {
        countdownEl.textContent = countdownEl.dataset.after || '0:00';
        // An active session has just ended: reload once so the panel updates
        if (document.querySelector('#active-session') && !reloadQueued) {
          reloadQueued = true;
          setTimeout(() => window.location.reload(), 3000);
        }
        return;
      }
      countdownEl.textContent = format(left);
    };
    tick();
    setInterval(tick, 1000);
  }

  // ---- Live numbers while a session is active ----
  const activeEl = document.querySelector('#active-session');
  if (!activeEl) return;

  const url = activeEl.dataset.liveUrl;
  const pageActiveIds = activeEl.dataset.activeIds;
  const currentId = Number(pageActiveIds.split(',')[0]);

  async function refresh() {
    if (document.hidden) return;
    let data;
    try {
      const res = await fetch(url, { headers: { Accept: 'application/json' } });
      if (res.status === 401 || res.status === 419) { window.location.reload(); return; }
      if (!res.ok) return;
      data = await res.json();
    } catch (e) {
      return; // network hiccup — try again next time
    }

    // A session was opened or closed elsewhere: reload to show the right panel
    if (data.activeIds.join(',') !== pageActiveIds) {
      window.location.reload();
      return;
    }

    Object.entries(data.cards).forEach(([key, value]) => {
      document.querySelectorAll(`[data-live="${key}"]`).forEach((el) => { el.textContent = value; });
    });

    const current = data.active.find((s) => s.id === currentId);
    if (current) {
      document.querySelectorAll('[data-live-session]').forEach((el) => {
        el.textContent = current.stats[el.dataset.liveSession];
      });
    }
  }

  setInterval(refresh, 15000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
})();
