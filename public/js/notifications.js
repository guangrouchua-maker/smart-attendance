// Bell dropdown (on every page): unread count, latest notifications, "mark all as read".

(function () {
  const wrap = document.querySelector('#notification-wrap');
  if (!wrap) return;

  const bell = document.querySelector('#notification-bell');
  const panel = document.querySelector('#notification-panel');
  const list = document.querySelector('#notification-list');
  const countEl = document.querySelector('#notification-count');
  const markAllBtn = document.querySelector('#notification-mark-all');
  const csrf = document.querySelector('input[name="_token"]')?.value;
  const ICON = { info: '!', success: '✓', warning: '!', danger: '✕' };

  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function setCount(n) {
    countEl.hidden = !n;
    countEl.textContent = n > 9 ? '9+' : String(n);
    bell.setAttribute('aria-label', n ? `Notifications (${n} unread)` : 'Notifications');
  }

  function render(items) {
    if (!items.length) {
      list.innerHTML = '<p class="notification-empty">No notifications yet.</p>';
      return;
    }
    list.innerHTML = items.map((n) => `
      <a class="notification-item" href="${esc(n.url)}" data-unread="${n.unread}">
        <span class="notification-tone ${esc(n.tone)}" aria-hidden="true">${ICON[n.tone] || '!'}</span>
        <span class="notification-body">
          <strong>${esc(n.title)}</strong>
          <span class="notification-message">${esc(n.message)}</span>
          <span class="notification-meta">${esc(n.time)}${n.unread ? ' · Unread' : ''}</span>
        </span>
      </a>
    `).join('');
  }

  async function load() {
    try {
      const res = await fetch(wrap.dataset.summaryUrl, { headers: { Accept: 'application/json' } });
      if (!res.ok) return;
      const data = await res.json();
      setCount(data.unread);
      render(data.items);
    } catch (e) { /* offline for a moment — try again later */ }
  }

  function toggle(open) {
    panel.hidden = !open;
    bell.setAttribute('aria-expanded', String(open));
    if (open) load();
  }

  bell.addEventListener('click', (e) => {
    e.stopPropagation();
    toggle(panel.hidden);
  });
  document.addEventListener('click', (e) => {
    if (!panel.hidden && !wrap.contains(e.target)) toggle(false);
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !panel.hidden) toggle(false);
  });

  markAllBtn.addEventListener('click', async () => {
    try {
      await fetch(wrap.dataset.readAllUrl, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
      });
    } catch (e) { /* ignore */ }
    load();
  });

  // Keep the badge up to date
  setInterval(() => { if (!document.hidden && panel.hidden) load(); }, 30000);
})();
