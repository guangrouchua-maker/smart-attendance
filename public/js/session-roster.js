
const DATA = JSON.parse(document.querySelector('#roster-data').textContent);
const roster = DATA.roster;
const isActive = DATA.active;

function esc(value) {
  const div = document.createElement('div');
  div.textContent = value == null ? '' : String(value);
  return div.innerHTML;
}

const rosterListEl = document.querySelector('#roster-list');
const paginationBarEl = document.querySelector('#pagination-bar');
const searchEl = document.querySelector('#roster-search');
const filterEl = document.querySelector('#roster-filter');

let pageSize = 20;
let currentPage = 1;

// ---- Summary ---------------------------------------------------------------------

const presentCount = roster.filter((e) => e.present).length;
const flaggedCount = roster.filter((e) => e.outcome).length;
const pendingCount = roster.filter((e) => e.outcome === 'pending').length;
document.querySelector('#summary-present').textContent = `${presentCount} / ${roster.length}`;
document.querySelector('#summary-flagged').textContent = flaggedCount;
document.querySelector('#summary-absent').textContent = roster.filter((e) => !e.present && !e.excused).length;
document.querySelector('#summary-excused').textContent = roster.filter((e) => e.excused).length;

if (flaggedCount > 0) {
  document.querySelector('#review-link-wrap').innerHTML =
    `<a class="roster-summary-link" href="${DATA.reviewUrl}">⚑ ${flaggedCount} flagged in this session${pendingCount ? ` (${pendingCount} pending)` : ''} — review in Suspicious attendance →</a>`;
}

// ---- Rows ------------------------------------------------------------------------------

function statusHtml(e) {
  if (e.outcome === 'pending') {
    return `<span class="roster-status-badge flagged-pending">Flagged · Pending review</span>
            <a class="review-record-link" href="${e.reviewUrl}">Review record →</a>`;
  }
  if (e.outcome) {
    const badge = e.outcome === 'fraud'
      ? '<span class="roster-status-badge absent">Absent</span><span class="flag-subtag">Flagged (confirmed fraud)</span>'
      : `<span class="roster-status-badge present">Present</span><span class="flag-subtag">Flagged (${e.outcome === 'normal' ? 'marked normal' : 'auto-resolved'})</span>`;
    return `${badge}
            ${e.resolvedNote ? `<p class="flag-resolved-note">${esc(e.resolvedNote)}</p>` : ''}
            <a class="review-record-link small" href="${e.reviewUrl}">View full record →</a>`;
  }
  const edit = e.canEdit ? `<button type="button" class="roster-edit-btn" data-edit="${e.id}">✎ Edit</button>` : '';
  if (e.excused) return `<span class="roster-status-badge excused">Excused</span>${edit}`;
  if (e.present) return `<span class="roster-status-badge present">Present</span>${e.manual ? '<span class="flag-subtag">Marked manually</span>' : ''}${edit}`;
  if (e.status === 'absent') return `<span class="roster-status-badge absent">Absent</span><span class="flag-subtag">Marked by lecturer</span>${edit}`;
  if (isActive) return `<span class="roster-status-badge awaiting">Not checked in yet</span>${edit}`;
  return `<span class="roster-status-badge absent">Absent</span>${edit}`;
}

function historyHtml(e) {
  if (!e.history || !e.history.length) return '';
  return `<div class="roster-history">${e.history.map((h) => `
    <p>✎ ${esc(h.detail)} <span>${esc(h.at)}</span>
      ${h.evidenceUrl ? `<a href="${h.evidenceUrl}" target="_blank" rel="noopener">📎 ${esc(h.evidenceName || 'View evidence')}</a>` : ''}</p>
  `).join('')}</div>`;
}

function reasonsHtml(e) {
  return (e.indicators || []).map((ind) => `
    <div class="flag-reason severity-${ind.severity}">
      <span aria-hidden="true">${ind.severity === 'high' ? '⚠' : '📍'}</span>
      <div>
        <strong>${esc(ind.title)}</strong>
        <p>${esc(ind.detail)}</p>
      </div>
    </div>
  `).join('');
}

function checkinLine(e) {
  if (!e.recordId) return 'No check-in recorded';
  if (e.manual) return 'No QR check-in — recorded manually by the lecturer';
  const parts = [`Checked in ${esc(e.checkinTime)}`];
  if (e.distanceM != null) parts.push(`${e.distanceM} m from venue`);
  if (e.submissionDelay != null) parts.push(`scanned ${Number(e.submissionDelay).toFixed(1)} s after code appeared`);
  if (e.deviceIP) parts.push(`IP ${esc(e.deviceIP)} (audit)`);
  return parts.join(' · ');
}

function rejectionsHtml(e) {
  if (!e.rejections || !e.rejections.length) return '';
  return `<div class="roster-rejections">✕ ${e.rejections.length} rejected attempt${e.rejections.length === 1 ? '' : 's'}: ${
    e.rejections.map((r) => `${esc(r.time)} ${esc(r.reason)}${r.details ? ` (${esc(r.details)})` : ''}`).join('; ')
  }</div>`;
}

function renderRow(e) {
  return `
    <div class="roster-row">
      <span class="roster-avatar">${esc(e.initials)}</span>
      <div>
        <div class="roster-name">${esc(e.name)}<span class="roster-id">${esc(e.studentId)}</span></div>
        <div class="roster-checkin">${checkinLine(e)}</div>
        ${reasonsHtml(e)}
        ${rejectionsHtml(e)}
        ${historyHtml(e)}
      </div>
      <div class="roster-status-wrap">${statusHtml(e)}</div>
    </div>
  `;
}

function filtered() {
  const term = searchEl.value.trim().toLowerCase();
  const filter = filterEl.value;
  return roster.filter((e) => {
    if (filter === 'present' && !e.present) return false;
    if (filter === 'absent' && (e.present || e.excused)) return false;
    if (filter === 'excused' && !e.excused) return false;
    if (filter === 'manual' && !(e.history && e.history.length)) return false;
    if (filter === 'flagged' && !e.outcome) return false;
    if (term && !`${e.name} ${e.studentId}`.toLowerCase().includes(term)) return false;
    return true;
  });
}

function render() {
  const rows = filtered();
  const totalPages = Math.max(1, Math.ceil(rows.length / pageSize));
  currentPage = Math.min(Math.max(1, currentPage), totalPages);

  if (!rows.length) {
    rosterListEl.innerHTML = '<p class="roster-empty" style="padding:1.2rem;color:var(--muted)">No students match your search or filter.</p>';
    paginationBarEl.innerHTML = '';
    return;
  }

  const start = (currentPage - 1) * pageSize;
  rosterListEl.innerHTML = rows.slice(start, start + pageSize).map(renderRow).join('');
  paginationBarEl.innerHTML = `
    <div class="page-size-select">
      <label for="page-size">Show</label>
      <select id="page-size">
        ${[20, 50, 100].map((n) => `<option value="${n}" ${pageSize === n ? 'selected' : ''}>${n}</option>`).join('')}
      </select>
      <span>per page</span>
    </div>
    <div class="page-nav">
      <span class="page-range">${start + 1}–${Math.min(start + pageSize, rows.length)} of ${rows.length}</span>
      <button type="button" id="prev-page-btn" ${currentPage <= 1 ? 'disabled' : ''}>← Prev</button>
      <span>Page ${currentPage} of ${totalPages}</span>
      <button type="button" id="next-page-btn" ${currentPage >= totalPages ? 'disabled' : ''}>Next →</button>
    </div>
  `;
}

searchEl.addEventListener('input', () => { currentPage = 1; render(); });
filterEl.addEventListener('change', () => { currentPage = 1; render(); });
paginationBarEl.addEventListener('change', (e) => {
  if (e.target.id === 'page-size') { pageSize = Number(e.target.value); currentPage = 1; render(); }
});
paginationBarEl.addEventListener('click', (e) => {
  if (e.target.closest('#prev-page-btn')) { currentPage -= 1; render(); }
  if (e.target.closest('#next-page-btn')) { currentPage += 1; render(); }
});

render();

// ---- Manual attendance dialog ---------------------------------------------------------

const dialog = document.querySelector('#attendance-dialog');
const form = document.querySelector('#attendance-form');
const reasonEl = document.querySelector('#att-reason');
const noteEl = document.querySelector('#att-note');
const noteOptionalEl = document.querySelector('#att-note-optional');
const helpEl = document.querySelector('#att-help');
const HELP = {
  present: 'Counted as attended. Use this when the student was in class but couldn\'t check in (e.g. phone problem).',
  excused: 'Left out of the attendance rate completely (neither attended nor absent) — e.g. medical certificate.',
  absent: 'Counted as absent. Use this to remove a check-in recorded by mistake or for a student who left early.',
};

function currentLabel(e) {
  if (e.excused) return 'Excused';
  if (e.present) return e.manual ? 'Present (marked manually)' : 'Present (QR check-in)';
  if (e.status === 'absent') return 'Absent (marked by lecturer)';
  return isActive ? 'Not checked in yet' : 'Absent (no check-in)';
}

function currentAction(e) {
  if (e.excused) return 'excused';
  if (e.present) return 'present';
  if (e.status === 'absent') return 'absent';
  return null;
}

function openDialog(e) {
  form.reset();
  document.querySelector('#att-student-id').value = e.id;
  document.querySelector('#att-student').textContent = `${e.name} · ${e.studentId}`;
  document.querySelector('#att-current').textContent = `Currently: ${currentLabel(e)}`;
  const current = currentAction(e);
  form.querySelectorAll('input[name="action"]').forEach((radio) => {
    radio.disabled = radio.value === current;
    radio.closest('label').classList.toggle('is-current', radio.value === current);
  });
  reasonEl.innerHTML = '<option value="">Choose what to change first</option>';
  reasonEl.disabled = true;
  helpEl.textContent = '';
  noteOptionalEl.textContent = '(optional)';
  noteEl.required = false;
  dialog.showModal();
}

form.addEventListener('change', (event) => {
  if (event.target.name === 'action') {
    const reasons = DATA.reasons[event.target.value] || {};
    reasonEl.innerHTML = '<option value="" selected disabled>Choose a reason</option>'
      + Object.entries(reasons).map(([key, label]) => `<option value="${key}">${esc(label)}</option>`).join('');
    reasonEl.disabled = false;
    helpEl.textContent = HELP[event.target.value] || '';
  }
  if (event.target === reasonEl) {
    const other = reasonEl.value === 'other';
    noteEl.required = other;
    noteOptionalEl.textContent = other ? '(required)' : '(optional)';
  }
});

form.addEventListener('submit', (event) => {
  const file = document.querySelector('#att-evidence').files[0];
  if (file && file.size > 5 * 1024 * 1024) {
    event.preventDefault();
    alert('The evidence file must be 5 MB or smaller.');
    return;
  }
  document.querySelector('#att-submit').disabled = true;
  document.querySelector('#att-submit').textContent = 'Saving…';
});

rosterListEl.addEventListener('click', (event) => {
  const btn = event.target.closest('[data-edit]');
  if (!btn) return;
  const entry = roster.find((e) => String(e.id) === btn.dataset.edit);
  if (entry) openDialog(entry);
});

dialog.addEventListener('click', (event) => {
  if (event.target.closest('[data-close]')) dialog.close();
});

if (isActive) setInterval(() => { if (!dialog.open) location.reload(); }, 30000);
