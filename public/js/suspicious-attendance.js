// Suspicious attendance review (lecturer).

const CONFIG = document.querySelector('#review-config').dataset;
let records = JSON.parse(document.querySelector('#review-data').textContent).records;

// ---- Dates ------------------------------------------------------------------

function localIso(date) {
  const d = new Date(date);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}
function isoDaysAgo(n) {
  return localIso(Date.now() - n * 86400000);
}
const TODAY_ISO = isoDaysAgo(0);
const YESTERDAY_ISO = isoDaysAgo(1);

function formatDateTime(iso) {
  const d = new Date(iso);
  const datePart = d.toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
  const timePart = d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });
  return `${datePart}, ${timePart}`;
}

function formatSessionDate(iso) {
  if (iso === TODAY_ISO) return 'Today';
  if (iso === YESTERDAY_ISO) return 'Yesterday';
  const [year, month, day] = iso.split('-').map(Number);
  return new Date(year, month - 1, day).toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
}

const DATE_RANGE_OPTIONS = [
  { value: 'all', label: 'All dates' },
  { value: 'today', label: 'Today' },
  { value: 'yesterday', label: 'Yesterday' },
  { value: 'last3', label: 'Last 3 days' },
  { value: 'last7', label: 'Last 7 days' },
  { value: 'last30', label: 'Last 30 days' },
];

function matchesDateFilter(recordDate, filterValue) {
  switch (filterValue) {
    case 'today': return recordDate === TODAY_ISO;
    case 'yesterday': return recordDate === YESTERDAY_ISO;
    case 'last3': return recordDate >= isoDaysAgo(2) && recordDate <= TODAY_ISO;
    case 'last7': return recordDate >= isoDaysAgo(6) && recordDate <= TODAY_ISO;
    case 'last30': return recordDate >= isoDaysAgo(29) && recordDate <= TODAY_ISO;
    default: return true;
  }
}

// ---- Review-period countdown (the server does the actual auto-resolving) ----

function getMillisLeft(record) {
  return record.deadlineAt ? new Date(record.deadlineAt).getTime() - Date.now() : Infinity;
}

function formatCountdown(ms) {
  const totalMinutes = Math.max(0, Math.floor(ms / 60000));
  const hours = Math.floor(totalMinutes / 60);
  const minutes = totalMinutes % 60;
  return hours >= 1 ? `${hours}h ${minutes}m left` : `${minutes}m left`;
}

function buildDeadlineBadge(record) {
  const msLeft = getMillisLeft(record);
  const urgent = msLeft > 0 && msLeft <= 2 * 3600000;
  const text = msLeft <= 0
    ? 'Overdue — will auto-resolve shortly'
    : `⏳ ${formatCountdown(msLeft)} — auto-resolves if unreviewed`;
  return `<span class="deadline-badge" data-id="${record.id}" data-urgent="${urgent}" title="If no action is taken, this record will be auto-resolved and the attendance will remain recorded as present.">${text}</span>`;
}

// ---- Helpers ---------------------------------------------------------------

function esc(value) {
  const div = document.createElement('div');
  div.textContent = value == null ? '' : String(value);
  return div.innerHTML;
}

// ---- DOM refs --------------------------------------------------------------

const flagListEl = document.querySelector('#flag-list');
const emptyEl = document.querySelector('#empty-flags');
const errorEl = document.querySelector('#review-error');
const countPendingEl = document.querySelector('#count-pending');
const countNormalEl = document.querySelector('#count-normal');
const countFraudEl = document.querySelector('#count-fraud');
const countTotalEl = document.querySelector('#count-total');
const navBadgeEls = document.querySelectorAll('.review-badge');
const searchInputEl = document.querySelector('#search-input');
const courseSelectEl = document.querySelector('#filter-course');
const dateSelectEl = document.querySelector('#filter-date');
const severitySelectEl = document.querySelector('#filter-severity');
const clearFiltersBtn = document.querySelector('#clear-filters');
const bulkBarEl = document.querySelector('#bulk-bar');
const paginationBarEl = document.querySelector('#pagination-bar');

let currentFilter = 'all';
let searchTerm = '';
let courseFilter = 'all';
let dateFilter = 'all';
let severityFilter = 'all';
let pageSize = 10;
let currentPage = 1;
const selectedIds = new Set();

function populateFilterOptions() {
  const courses = [...new Set(records.map((r) => r.course))].sort();
  const current = courseSelectEl.value || 'all';
  courseSelectEl.innerHTML = '<option value="all">All subjects</option>' +
    courses.map((c) => `<option value="${esc(c)}">${esc(c)}</option>`).join('');
  courseSelectEl.value = courses.includes(current) ? current : 'all';

  if (!dateSelectEl.options.length) {
    dateSelectEl.innerHTML = DATE_RANGE_OPTIONS.map((opt) => `<option value="${opt.value}">${opt.label}</option>`).join('');
  }
}

// ---- Decisions -------------------------------------------------------------

let decisionState = null; // { id, action, reason, customText, mode }
let editingId = null;
const expandedIds = new Set();
let focusRecordId = null;
let saving = false;

const NORMAL_REASONS = [
  { value: 'verified', label: 'Verified directly with the student' },
  { value: 'shared-network', label: 'Students legitimately share the same network (e.g. campus Wi-Fi)' },
  { value: 'borrowed-device', label: 'Student borrowed a device with permission (e.g. phone battery flat)' },
  { value: 'network', label: 'Known network or device issue' },
  { value: 'other', label: 'Others (please specify)' },
];

const FRAUD_REASONS = [
  { value: 'proxy', label: 'Confirmed proxy attendance (checked in for someone else)' },
  { value: 'shared-device', label: 'Shared device used for multiple students' },
  { value: 'unreachable', label: 'Student not present when contacted' },
  { value: 'pattern', label: 'Repeated suspicious pattern confirmed' },
  { value: 'other', label: 'Others (please specify)' },
];

const NORMAL_EDIT_REASONS = [
  { value: 'proof', label: 'Student provided proof of attendance' },
  { value: 'mistake', label: 'Original review was a mistake' },
  { value: 'new-evidence', label: 'New evidence resolves the flag' },
  { value: 'other', label: 'Others (please specify)' },
];

const FRAUD_EDIT_REASONS = [
  { value: 'confirmed', label: 'Evidence confirms the flag was valid' },
  { value: 'mistake', label: 'Original review was a mistake' },
  { value: 'no-proof', label: 'Student could not provide adequate proof' },
  { value: 'other', label: 'Others (please specify)' },
];

function reasonsFor(action, mode = 'new') {
  if (mode === 'edit') return action === 'normal' ? NORMAL_EDIT_REASONS : FRAUD_EDIT_REASONS;
  return action === 'normal' ? NORMAL_REASONS : FRAUD_REASONS;
}

function reasonText(action, reasonValue, customText, mode) {
  if (reasonValue === 'other') return customText.trim();
  const match = reasonsFor(action, mode).find((r) => r.value === reasonValue);
  return match ? match.label : '';
}

function statusLabel(status) {
  if (status === 'normal') return 'Normal';
  if (status === 'fraud') return 'Confirmed Fraud';
  if (status === 'auto-resolved') return 'Auto-resolved';
  return 'Pending Review';
}

function showError(message) {
  errorEl.textContent = message;
  errorEl.hidden = !message;
}

async function saveDecision(ids, action, reason, bulk) {
  saving = true;
  showError('');
  try {
    const response = await fetch(CONFIG.decideUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CONFIG.csrf },
      body: JSON.stringify({ ids, action, reason, bulk }),
    });
    if (response.status === 401 || response.status === 419) { window.location.reload(); return false; }
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    const data = await response.json();

    data.records.forEach((updated) => {
      const index = records.findIndex((r) => r.id === updated.id);
      if (index >= 0) records[index] = updated;
    });
    setNavBadge(data.pending);
    return true;
  } catch (error) {
    console.error(error);
    showError('The decision could not be saved. Please check your connection and try again.');
    return false;
  } finally {
    saving = false;
  }
}

async function reloadRecords() {
  try {
    const response = await fetch(CONFIG.dataUrl, { headers: { Accept: 'application/json' } });
    if (response.status === 401 || response.status === 419) { window.location.reload(); return; }
    if (!response.ok) return;
    records = (await response.json()).records;
    populateFilterOptions();
    render();
  } catch (error) {
    console.error(error);
  }
}

// ---- Card building ---------------------------------------------------------

function buildIndicatorsHtml(record) {
  return record.indicators.map((ind) => {
    const icon = ind.severity === 'high' ? '⚠' : '📍';
    let extra = '';
    if (ind.rule === 'repeat_flagged') {
      const priorFlags = (record.studentHistory || []).filter((h) => h.status === 'flagged');
      if (priorFlags.length) {
        extra = `
          <p class="prior-flags-label">Previous flags:</p>
          <ul class="prior-flags-list">
            ${priorFlags.map((f) => `<li>${formatSessionDate(f.date)} (${esc(f.course)}) — ${esc(f.note)}</li>`).join('')}
          </ul>
          <button type="button" class="evidence-jump-btn" data-id="${record.id}">View attendance history →</button>
        `;
      }
    } else if (ind.identifier || ind.deviceIP) {
      extra = `
        ${ind.identifier ? `<p class="device-ip-line">🔑 Browser/device identifier: <code>${esc(ind.identifier)}</code></p>` : ''}
        ${ind.deviceIP ? `<p class="device-ip-line">📡 IP address (audit only): <code>${esc(ind.deviceIP)}</code></p>` : ''}
      `;
    }
    return `
      <div class="flag-reason severity-${ind.severity}">
        <span aria-hidden="true">${icon}</span>
        <div>
          <strong>${esc(ind.title)}</strong>
          <p>${esc(ind.detail)}</p>
          ${extra}
        </div>
      </div>
    `;
  }).join('');
}

// Every recorded check-in already passed these checks (rejected ones are never recorded)
function buildValidationHtml(record) {
  const rows = [
    { label: 'QR code', value: 'Valid' },
    { label: 'Enrolment', value: 'Registered in this class' },
    { label: 'Attendance session', value: 'Active' },
    { label: 'Duplicate attendance', value: 'None' },
    { label: 'Location', value: record.distance != null ? `Within permitted area (${record.distance} m of ${record.radius} m)` : 'Within permitted area' },
  ];
  // Evidence only — shown to help the lecturer, never flags a record by itself
  const timing = record.submissionDelay != null
    ? `<span class="validation-row evidence-row"><span class="validation-check" aria-hidden="true">⏱</span>QR scan timing: <strong>${Number(record.submissionDelay).toFixed(1)} s after this code appeared${record.qrRefresh ? ` (code changes every ${record.qrRefresh} s)` : ''}</strong></span>`
    : '';

  return `
    <p class="section-label">Validation results</p>
    <div class="validation-checklist" aria-label="Attendance validation">
      ${rows.map((r) => `
        <span class="validation-row">
          <span class="validation-check" aria-hidden="true">✓</span>${r.label}: <strong>${esc(r.value)}</strong>
        </span>
      `).join('')}
      ${timing}
    </div>
  `;
}

function buildHistoryTableHtml(record) {
  const rows = record.studentHistory || [];
  if (rows.length === 0) {
    return '<p class="history-empty">No other check-ins on record for this student.</p>';
  }
  const headCells = `
    <span class="history-head-cell">Date</span>
    <span class="history-head-cell">Time</span>
    <span class="history-head-cell">Status</span>
  `;
  const rowCells = rows.map((h) => `
    <span>${formatSessionDate(h.date)} <span class="history-course">${esc(h.course)}</span></span>
    <span>${esc(h.time)}</span>
    <span class="history-status ${h.status}">${h.status === 'flagged' ? '⚠ Flagged' : 'Normal'}</span>
    ${h.status === 'flagged' && h.note ? `<span class="history-note">${esc(h.note)}</span>` : ''}
  `).join('');
  return `
    <p class="section-label">Previous attendance behaviour</p>
    <div class="history-table" role="table" aria-label="${esc(record.name)}'s previous attendance behaviour">${headCells}${rowCells}</div>
  `;
}

function buildReviewHistoryHtml(record) {
  return `
    <p class="section-label">This flag's review history <span class="section-label-hint">— not the student's other sessions</span></p>
    <ul class="review-history-list">
      ${record.history.map((h) => `
        <li class="review-history-entry">
          <span class="review-history-icon" aria-hidden="true">${h.actor === 'System' ? '⚙' : '👤'}</span>
          <div>
            <span class="review-history-meta">${formatDateTime(h.date)} · ${esc(h.actor)}</span>
            <p>${esc(h.detail)}</p>
          </div>
        </li>
      `).join('')}
    </ul>
  `;
}

function renderActions(record) {
  return `
    <div class="flag-actions">
      <button class="normal-btn" type="button" data-id="${record.id}" data-action="normal">Mark as Normal</button>
      <button class="fraud-btn" type="button" data-id="${record.id}" data-action="fraud">Confirm as Fraud</button>
    </div>
  `;
}

function renderDecisionPanel() {
  const { action, reason, customText, mode } = decisionState;
  const reasons = reasonsFor(action, mode);
  const isOther = reason === 'other';
  const confirmDisabled = saving || !reason || (isOther && !customText.trim());
  const actionLabel = action === 'normal' ? 'Normal' : 'Confirmed Fraud';
  const label = mode === 'edit'
    ? `Reason to change to ${actionLabel}`
    : `Reason to ${action === 'normal' ? 'mark as normal' : 'confirm as fraud'}`;
  const confirmLabel = mode === 'edit' ? 'Save change' : (action === 'normal' ? 'Mark as Normal' : 'Confirm as Fraud');

  const optionsHtml = reasons.map((r) => `
    <option value="${r.value}" ${reason === r.value ? 'selected' : ''}>${esc(r.label)}</option>
  `).join('');

  return `
    <div class="decision-panel">
      <label class="decision-label">${label}</label>
      <select class="decision-reason">
        <option value="" ${reason === '' ? 'selected' : ''}>Select a reason</option>
        ${optionsHtml}
      </select>
      ${isOther ? `<textarea class="decision-note" maxlength="250" placeholder="Describe the reason…">${esc(customText)}</textarea>` : ''}
      <div class="decision-buttons">
        <button type="button" class="decision-cancel">Cancel</button>
        <button type="button" class="decision-confirm ${action}" ${confirmDisabled ? 'disabled' : ''}>${confirmLabel}</button>
      </div>
    </div>
  `;
}

function buildAutoResolvedBlock(record) {
  return `
    <div class="auto-resolved-block">
      <p class="auto-resolved-title"><span aria-hidden="true">✓</span> Auto-resolved</p>
      <p>No lecturer review was recorded within the review period. The attendance remains recorded as present.</p>
      ${record.resolvedAt ? `<p class="auto-resolved-date">Resolved: ${formatDateTime(record.resolvedAt)}</p>` : ''}
    </div>
    <button type="button" class="edit-decision-btn" data-id="${record.id}">Reopen Review</button>
  `;
}

function renderCard(record) {
  const showingDecision = decisionState && decisionState.id === record.id;
  const showingEditChoice = editingId === record.id && !showingDecision;
  const isPending = record.status === 'pending';
  const isAutoResolved = record.status === 'auto-resolved';
  const isSelected = selectedIds.has(record.id);

  let sideContent;
  if (showingDecision) {
    sideContent = renderDecisionPanel();
  } else if (showingEditChoice) {
    sideContent = `
      <span class="flag-status-badge ${record.status}">${statusLabel(record.status)}</span>
      <div class="flag-actions">
        <button class="normal-btn" type="button" data-id="${record.id}" data-action="normal" data-mode="edit">Mark as Normal</button>
        <button class="fraud-btn" type="button" data-id="${record.id}" data-action="fraud" data-mode="edit">Confirm as Fraud</button>
      </div>
      <button type="button" class="edit-cancel-btn" data-id="${record.id}">Cancel</button>
    `;
  } else if (isPending) {
    sideContent = `
      ${buildDeadlineBadge(record)}
      <span class="flag-status-badge pending">Pending Review</span>
      ${renderActions(record)}
    `;
  } else if (isAutoResolved) {
    sideContent = buildAutoResolvedBlock(record);
  } else {
    sideContent = `
      <div class="status-tags">
        <span class="flag-status-badge ${record.status}">${statusLabel(record.status)}</span>
        ${record.reopened ? '<span class="reopened-tag">↺ Reopened</span>' : ''}
        ${record.edited ? '<span class="edited-tag">Edited</span>' : ''}
      </div>
      <p class="flag-resolved-note">${esc(record.resolvedNote || '')}</p>
      <button type="button" class="edit-decision-btn" data-id="${record.id}">Edit decision</button>
    `;
  }

  const checkboxHtml = isPending
    ? `<input type="checkbox" class="flag-checkbox" data-id="${record.id}" ${isSelected ? 'checked' : ''} aria-label="Select ${esc(record.name)}'s record for bulk action">`
    : '<span class="flag-checkbox-spacer" aria-hidden="true"></span>';

  const isExpanded = expandedIds.has(record.id);
  const indicatorCount = record.indicators.length;

  return `
    <article class="flag-card${record.id === focusRecordId ? ' deep-link-target' : ''}" data-status="${record.status}" data-record-id="${record.id}">
      ${checkboxHtml}
      <span class="flag-avatar">${esc(record.initials)}</span>
      <div class="flag-body">
        <h3>${esc(record.name)}<span class="flag-student-id">${esc(record.studentId)}</span><span class="risk-chip" title="Sum of risk points from the triggered indicators">Risk ${record.riskScore}</span></h3>
        <p class="flag-meta">${esc(record.course)} · ${esc(record.code)} · ${formatSessionDate(record.date)}, ${esc(record.sessionTime)} · ${esc(record.venue)} · Checked in ${esc(record.checkinTime)}</p>
        <p class="section-label">Behaviour analysis — ${indicatorCount} indicator${indicatorCount === 1 ? '' : 's'} detected</p>
        <div class="flag-indicators">${buildIndicatorsHtml(record)}</div>
        ${buildValidationHtml(record)}
        <button type="button" class="evidence-toggle-btn" data-id="${record.id}" aria-expanded="${isExpanded}">
          ${isExpanded ? '▴ Hide' : '▾ Show'} attendance &amp; review history
        </button>
        ${isExpanded ? buildHistoryTableHtml(record) + buildReviewHistoryHtml(record) : ''}
      </div>
      <div class="flag-side">
        ${sideContent}
      </div>
    </article>
  `;
}

// ---- Filtering, bulk bar, pagination ----------------------------------------

function getFilteredRecords() {
  const term = searchTerm.trim().toLowerCase();
  return keepIncidentsTogether(records).filter((r) => {
    if (currentFilter !== 'all' && r.status !== currentFilter) return false;
    if (courseFilter !== 'all' && r.course !== courseFilter) return false;
    if (!matchesDateFilter(r.date, dateFilter)) return false;
    if (severityFilter !== 'all' && r.severity !== severityFilter) return false;
    if (term) {
      const haystack = `${r.name} ${r.studentId} ${r.course} ${r.code}`.toLowerCase();
      if (!haystack.includes(term)) return false;
    }
    return true;
  });
}

// Moves the members of each incident next to the first one, keeping the overall order
function keepIncidentsTogether(list) {
  const out = [];
  const placed = new Set();
  list.forEach((r) => {
    if (placed.has(r.id)) return;
    const key = r.incident && r.incident.key;
    const members = key ? list.filter((x) => x.incident && x.incident.key === key) : [r];
    members.forEach((m) => { placed.add(m.id); out.push(m); });
  });
  return out;
}

function updateClearFiltersVisibility() {
  clearFiltersBtn.hidden = !(searchTerm.trim() || courseFilter !== 'all' || dateFilter !== 'all' ||
    severityFilter !== 'all' || currentFilter !== 'all');
}

function getPendingInView() {
  return getFilteredRecords().filter((r) => r.status === 'pending');
}

let bulkDecisionState = null; // { action, reason, customText }

function renderBulkBar() {
  const pendingInView = getPendingInView();

  if (pendingInView.length === 0 && selectedIds.size === 0) {
    bulkBarEl.innerHTML = '';
    bulkBarEl.hidden = true;
    return;
  }
  bulkBarEl.hidden = false;

  if (bulkDecisionState) {
    const { action, reason, customText } = bulkDecisionState;
    const reasons = reasonsFor(action, 'new');
    const isOther = reason === 'other';
    const confirmDisabled = saving || !reason || (isOther && !customText.trim());
    const verb = action === 'normal' ? 'Mark as Normal' : 'Confirm as Fraud';
    const count = selectedIds.size;

    bulkBarEl.innerHTML = `
      <div class="bulk-decision-panel">
        <label class="decision-label">Reason to ${action === 'normal' ? 'mark' : 'confirm'} ${count} record${count === 1 ? '' : 's'} as ${action === 'normal' ? 'normal' : 'fraud'}</label>
        <div class="bulk-decision-row">
          <select class="decision-reason" id="bulk-decision-reason">
            <option value="" ${reason === '' ? 'selected' : ''}>Select a reason</option>
            ${reasons.map((r) => `<option value="${r.value}" ${reason === r.value ? 'selected' : ''}>${esc(r.label)}</option>`).join('')}
          </select>
          <button type="button" class="decision-cancel" id="bulk-decision-cancel">Cancel</button>
          <button type="button" class="decision-confirm ${action}" id="bulk-decision-confirm" ${confirmDisabled ? 'disabled' : ''}>${verb} (${count})</button>
        </div>
        ${isOther ? `<textarea class="decision-note" id="bulk-decision-note" maxlength="250" placeholder="Describe the reason…">${esc(customText)}</textarea>` : ''}
      </div>
    `;
    return;
  }

  const allSelected = pendingInView.length > 0 && pendingInView.every((r) => selectedIds.has(r.id));
  const isFiltered = courseFilter !== 'all' || dateFilter !== 'all' || severityFilter !== 'all' ||
    Boolean(searchTerm.trim()) || currentFilter !== 'all';

  bulkBarEl.innerHTML = `
    <label class="bulk-select-all">
      <input type="checkbox" id="select-all-checkbox" ${allSelected ? 'checked' : ''} ${pendingInView.length === 0 ? 'disabled' : ''}>
      Select all pending${isFiltered ? ' matching filters' : ''}${pendingInView.length ? ` (${pendingInView.length})` : ''}
    </label>
    ${selectedIds.size > 0 ? `
      <div class="bulk-actions">
        <span class="bulk-count">${selectedIds.size} selected</span>
        <button type="button" class="normal-btn" id="bulk-normal-btn">Mark as Normal</button>
        <button type="button" class="fraud-btn" id="bulk-fraud-btn">Confirm as Fraud</button>
      </div>
    ` : ''}
  `;
}

function renderPaginationBar(totalCount, totalPages) {
  if (totalCount === 0) {
    paginationBarEl.innerHTML = '';
    return;
  }
  const startIdx = (currentPage - 1) * pageSize + 1;
  const endIdx = Math.min(currentPage * pageSize, totalCount);

  paginationBarEl.innerHTML = `
    <div class="page-size-select">
      <label for="page-size">Show</label>
      <select id="page-size">
        <option value="10" ${pageSize === 10 ? 'selected' : ''}>10</option>
        <option value="20" ${pageSize === 20 ? 'selected' : ''}>20</option>
        <option value="50" ${pageSize === 50 ? 'selected' : ''}>50</option>
      </select>
      <span>per page</span>
    </div>
    <div class="page-nav">
      <span class="page-range">${startIdx}–${endIdx} of ${totalCount}</span>
      <button type="button" id="prev-page-btn" ${currentPage <= 1 ? 'disabled' : ''}>← Prev</button>
      <span id="page-indicator">Page ${currentPage} of ${totalPages}</span>
      <button type="button" id="next-page-btn" ${currentPage >= totalPages ? 'disabled' : ''}>Next →</button>
    </div>
  `;
}

function setNavBadge(count) {
  navBadgeEls.forEach((el) => {
    el.textContent = count;
    el.hidden = count === 0;
  });
}

function render() {
  // Drop selections that are no longer pending (e.g. decided or auto-resolved)
  [...selectedIds].forEach((id) => {
    const r = records.find((x) => x.id === id);
    if (!r || r.status !== 'pending') selectedIds.delete(id);
  });

  const pendingCount = records.filter((r) => r.status === 'pending').length;
  countPendingEl.textContent = pendingCount;
  countNormalEl.textContent = records.filter((r) => r.status === 'normal').length;
  countFraudEl.textContent = records.filter((r) => r.status === 'fraud').length;
  countTotalEl.textContent = records.length;
  setNavBadge(pendingCount);

  updateClearFiltersVisibility();
  renderBulkBar();

  const filtered = getFilteredRecords();
  const totalPages = Math.max(1, Math.ceil(filtered.length / pageSize));
  currentPage = Math.min(Math.max(1, currentPage), totalPages);

  if (filtered.length === 0) {
    flagListEl.innerHTML = '';
    emptyEl.textContent = records.length === 0
      ? 'No suspicious attendance so far — flagged check-ins will appear here.'
      : 'No records match your search or filters.';
    emptyEl.hidden = false;
    paginationBarEl.innerHTML = '';
    return;
  }

  emptyEl.hidden = true;
  const startIdx = (currentPage - 1) * pageSize;
  flagListEl.innerHTML = groupIntoIncidents(filtered.slice(startIdx, startIdx + pageSize))
    .map((unit) => (unit.incident ? renderIncident(unit) : renderCard(unit.record)))
    .join('');
  renderPaginationBar(filtered.length, totalPages);
}

// ---- Shared browser/device identifier incidents -------------------------------

function groupIntoIncidents(list) {
  const units = [];
  const byKey = new Map();
  list.forEach((record) => {
    const key = record.incident && record.incident.key;
    if (!key) { units.push({ record }); return; }
    if (!byKey.has(key)) {
      const unit = { incident: record.incident, records: [] };
      byKey.set(key, unit);
      units.push(unit);
    }
    byKey.get(key).records.push(record);
  });
  return units;
}

function renderIncident(unit) {
  const all = records.filter((r) => r.incident && r.incident.key === unit.incident.key);
  const pending = all.filter((r) => r.status === 'pending').length;
  const hidden = all.length - unit.records.length;
  return `
    <section class="incident-card">
      <header class="incident-header">
        <span class="incident-icon" aria-hidden="true">⚠</span>
        <div>
          <h3>Shared browser/device identifier detected</h3>
          <p>${esc(unit.incident.sessionLabel)} · <strong>${all.length} student accounts</strong> used the same browser/device identifier <code>${esc(unit.incident.identifier)}</code>${pending ? ` · ${pending} pending` : ''}</p>
          <p class="incident-note">One incident, individual decisions: review each student below. A shared identifier is not proof of fraud.${hidden > 0 ? ` (${hidden} more not shown by the current filters or page.)` : ''}</p>
        </div>
      </header>
      <div class="incident-members">
        ${unit.records.map(renderCard).join('')}
      </div>
    </section>
  `;
}

// Refresh countdown badges every 30 s; if a record's review period has ended, reload from the server
function tick() {
  const overdue = records.some((r) => r.status === 'pending' && getMillisLeft(r) <= 0);
  if (overdue && !decisionState && !bulkDecisionState) {
    reloadRecords();
    return;
  }
  document.querySelectorAll('.deadline-badge[data-id]').forEach((el) => {
    const record = records.find((r) => r.id === Number(el.dataset.id));
    if (record) el.outerHTML = buildDeadlineBadge(record);
  });
}

// ---- Events ----------------------------------------------------------------

function onFilterChange() {
  decisionState = null;
  editingId = null;
  focusRecordId = null;
  currentPage = 1;
  render();
}

document.querySelectorAll('.filter-tab').forEach((tab) => {
  tab.addEventListener('click', () => {
    document.querySelectorAll('.filter-tab').forEach((t) => t.classList.remove('active'));
    tab.classList.add('active');
    currentFilter = tab.dataset.filter;
    onFilterChange();
  });
});

searchInputEl.addEventListener('input', (e) => { searchTerm = e.target.value; onFilterChange(); });
courseSelectEl.addEventListener('change', (e) => { courseFilter = e.target.value; onFilterChange(); });
dateSelectEl.addEventListener('change', (e) => { dateFilter = e.target.value; onFilterChange(); });
severitySelectEl.addEventListener('change', (e) => { severityFilter = e.target.value; onFilterChange(); });

clearFiltersBtn.addEventListener('click', () => {
  searchTerm = '';
  courseFilter = 'all';
  dateFilter = 'all';
  severityFilter = 'all';
  currentFilter = 'all';
  searchInputEl.value = '';
  courseSelectEl.value = 'all';
  dateSelectEl.value = 'all';
  severitySelectEl.value = 'all';
  document.querySelectorAll('.filter-tab').forEach((t) => t.classList.toggle('active', t.dataset.filter === 'all'));
  onFilterChange();
});

flagListEl.addEventListener('click', async (event) => {
  const evidenceToggle = event.target.closest('.evidence-toggle-btn');
  if (evidenceToggle) {
    const id = Number(evidenceToggle.dataset.id);
    if (expandedIds.has(id)) expandedIds.delete(id); else expandedIds.add(id);
    render();
    return;
  }

  const jumpBtn = event.target.closest('.evidence-jump-btn');
  if (jumpBtn) {
    expandedIds.add(Number(jumpBtn.dataset.id));
    render();
    return;
  }

  const editBtn = event.target.closest('.edit-decision-btn');
  if (editBtn) {
    editingId = Number(editBtn.dataset.id);
    decisionState = null;
    render();
    return;
  }

  if (event.target.closest('.edit-cancel-btn')) {
    editingId = null;
    render();
    return;
  }

  const openBtn = event.target.closest('button[data-action]');
  if (openBtn) {
    const mode = openBtn.dataset.mode === 'edit' ? 'edit' : 'new';
    decisionState = { id: Number(openBtn.dataset.id), action: openBtn.dataset.action, reason: '', customText: '', mode };
    render();
    return;
  }

  if (event.target.closest('.decision-cancel')) {
    decisionState = null;
    editingId = null;
    render();
    return;
  }

  const confirmBtn = event.target.closest('.decision-confirm');
  if (confirmBtn && !confirmBtn.disabled && decisionState && !saving) {
    const { id, action, reason, customText, mode } = decisionState;
    confirmBtn.disabled = true;
    confirmBtn.textContent = 'Saving…';
    const ok = await saveDecision([id], action, reasonText(action, reason, customText, mode), false);
    if (ok) {
      if (id === focusRecordId) focusRecordId = null;
      decisionState = null;
      editingId = null;
    }
    render();
  }
});

flagListEl.addEventListener('change', (event) => {
  const checkbox = event.target.closest('.flag-checkbox');
  if (checkbox) {
    const id = Number(checkbox.dataset.id);
    if (checkbox.checked) selectedIds.add(id); else selectedIds.delete(id);
    render();
    return;
  }

  const select = event.target.closest('.decision-reason');
  if (select && decisionState) {
    decisionState.reason = select.value;
    if (decisionState.reason !== 'other') decisionState.customText = '';
    render();
  }
});

flagListEl.addEventListener('input', (event) => {
  const textarea = event.target.closest('.decision-note');
  if (textarea && decisionState) {
    decisionState.customText = textarea.value;
    const btn = textarea.closest('.decision-panel')?.querySelector('.decision-confirm');
    if (btn) btn.disabled = !decisionState.customText.trim();
  }
});

bulkBarEl.addEventListener('change', (event) => {
  const selectAll = event.target.closest('#select-all-checkbox');
  if (selectAll) {
    const pendingInView = getPendingInView();
    if (selectAll.checked) pendingInView.forEach((r) => selectedIds.add(r.id));
    else pendingInView.forEach((r) => selectedIds.delete(r.id));
    render();
    return;
  }

  const reasonSelect = event.target.closest('#bulk-decision-reason');
  if (reasonSelect && bulkDecisionState) {
    bulkDecisionState.reason = reasonSelect.value;
    if (bulkDecisionState.reason !== 'other') bulkDecisionState.customText = '';
    render();
  }
});

bulkBarEl.addEventListener('input', (event) => {
  const note = event.target.closest('#bulk-decision-note');
  if (note && bulkDecisionState) {
    bulkDecisionState.customText = note.value;
    const btn = document.querySelector('#bulk-decision-confirm');
    if (btn) btn.disabled = !bulkDecisionState.customText.trim();
  }
});

bulkBarEl.addEventListener('click', async (event) => {
  if (event.target.closest('#bulk-normal-btn')) { bulkDecisionState = { action: 'normal', reason: '', customText: '' }; render(); return; }
  if (event.target.closest('#bulk-fraud-btn')) { bulkDecisionState = { action: 'fraud', reason: '', customText: '' }; render(); return; }
  if (event.target.closest('#bulk-decision-cancel')) { bulkDecisionState = null; render(); return; }

  const confirmBtn = event.target.closest('#bulk-decision-confirm');
  if (confirmBtn && !confirmBtn.disabled && bulkDecisionState && !saving) {
    const { action, reason, customText } = bulkDecisionState;
    confirmBtn.disabled = true;
    confirmBtn.textContent = 'Saving…';
    const ok = await saveDecision([...selectedIds], action, reasonText(action, reason, customText, 'new'), true);
    if (ok) {
      selectedIds.clear();
      bulkDecisionState = null;
    }
    render();
  }
});

paginationBarEl.addEventListener('change', (event) => {
  const sizeSelect = event.target.closest('#page-size');
  if (sizeSelect) {
    pageSize = Number(sizeSelect.value);
    focusRecordId = null;
    currentPage = 1;
    render();
  }
});

paginationBarEl.addEventListener('click', (event) => {
  if (event.target.closest('#prev-page-btn')) { currentPage = Math.max(1, currentPage - 1); focusRecordId = null; render(); return; }
  if (event.target.closest('#next-page-btn')) { currentPage += 1; focusRecordId = null; render(); }
});

// Deep link: ?record=<id> opens that record expanded (used by links from other pages)
function applyDeepLink() {
  const id = Number(new URLSearchParams(location.search).get('record'));
  if (!id) return;
  const match = records.find((r) => r.id === id);
  if (!match) return;

  focusRecordId = match.id;
  expandedIds.add(match.id);
  const idx = getFilteredRecords().findIndex((r) => r.id === match.id);
  if (idx >= 0) currentPage = Math.floor(idx / pageSize) + 1;
}

// ---- Start -------------------------------------------------------------------

populateFilterOptions();
applyDeepLink();
render();

if (focusRecordId != null) {
  const target = flagListEl.querySelector(`[data-record-id="${focusRecordId}"]`);
  if (target) target.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

setInterval(tick, 30000);
setInterval(() => { if (!decisionState && !bulkDecisionState && !saving) reloadRecords(); }, 60000);
