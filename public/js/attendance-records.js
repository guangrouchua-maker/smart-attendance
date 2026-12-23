// Attendance records (lecturer): browse by session or by student, per class group.

const DATA = JSON.parse(document.querySelector('#records-data').textContent);
const BASE_URL = document.querySelector('#records-config').dataset.baseUrl;
const groups = DATA.groups;
const sessions = DATA.sessions;

// ---- Dates / helpers ---------------------------------------------------------

function localIso(t) {
  const d = new Date(t);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}
const isoDaysAgo = (n) => localIso(Date.now() - n * 86400000);
const TODAY_ISO = isoDaysAgo(0);
const YESTERDAY_ISO = isoDaysAgo(1);

function esc(value) {
  const div = document.createElement('div');
  div.textContent = value == null ? '' : String(value);
  return div.innerHTML;
}

function initialsFor(name) {
  return name.split(' ').filter(Boolean).map((p) => p[0]).slice(0, 2).join('').toUpperCase();
}

function formatSessionDate(iso) {
  if (iso === TODAY_ISO) return 'Today';
  if (iso === YESTERDAY_ISO) return 'Yesterday';
  const [y, m, d] = iso.split('-').map(Number);
  return new Date(y, m - 1, d).toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
}

function dateSearchTokens(iso) {
  const [, month, day] = iso.split('-').map(Number);
  const mm = String(month).padStart(2, '0');
  const dd = String(day).padStart(2, '0');
  return [iso, `${day}/${month}`, `${dd}/${mm}`, formatSessionDate(iso)].join(' ');
}

const DATE_RANGE_OPTIONS = [
  { value: 'all', label: 'All dates' },
  { value: 'today', label: 'Today' },
  { value: 'yesterday', label: 'Yesterday' },
  { value: 'last3', label: 'Last 3 days' },
  { value: 'last7', label: 'Last 7 days' },
  { value: 'last30', label: 'Last 30 days' },
];

function matchesDateFilter(date, filter) {
  switch (filter) {
    case 'today': return date === TODAY_ISO;
    case 'yesterday': return date === YESTERDAY_ISO;
    case 'last3': return date >= isoDaysAgo(2) && date <= TODAY_ISO;
    case 'last7': return date >= isoDaysAgo(6) && date <= TODAY_ISO;
    case 'last30': return date >= isoDaysAgo(29) && date <= TODAY_ISO;
    default: return true;
  }
}

const groupById = (id) => groups.find((g) => g.id === id);
const groupSessions = (groupId) => sessions.filter((s) => s.groupId === groupId);

function pct(part, whole) {
  return whole ? Math.round((part / whole) * 100) : 0;
}

// ---- DOM refs ------------------------------------------------------------------

const $ = (sel) => document.querySelector(sel);
const pageEyebrowEl = $('#page-eyebrow');
const pageTitleEl = $('#page-title');
const pageSubtitleEl = $('#page-subtitle');
const backToDashboardEl = $('#back-to-dashboard');
const backToSubjectsEl = $('#back-to-subjects');
const backToStudentsEl = $('#back-to-students');
const modeSessionBtn = $('#mode-session-btn');
const modeStudentBtn = $('#mode-student-btn');
const subjectSectionSubtitleEl = $('#subject-section-subtitle');

const card1LabelEl = $('#card1-label');
const card2LabelEl = $('#card2-label');
const card3LabelEl = $('#card3-label');
const card4LabelEl = $('#card4-label');
const card4IconEl = $('#card4-icon');
const countSessionsEl = $('#count-sessions');
const countSessionsLabelEl = $('#count-sessions-label');
const countThisWeekEl = $('#count-this-week');
const countThisWeekLabelEl = $('#count-this-week-label');
const countAvgAttendanceEl = $('#count-avg-attendance');
const countAvgAttendanceLabelEl = $('#count-avg-attendance-label');
const countFlaggedEl = $('#count-flagged');
const countFlaggedNoteEl = $('#count-flagged-note');

const subjectViewEl = $('#subject-view');
const subjectGridEl = $('#subject-grid');
const sessionViewEl = $('#session-view');
const searchInputEl = $('#search-input');
const dateSelectEl = $('#filter-date');
const clearFiltersBtn = $('#clear-filters');
const sessionListEl = $('#session-list');
const emptyEl = $('#empty-sessions');
const paginationBarEl = $('#pagination-bar');

const studentListViewEl = $('#student-list-view');
const studentListEl = $('#student-list');
const studentSearchInputEl = $('#student-search-input');
const studentFilterStatusEl = $('#student-filter-status');
const studentClearFiltersBtn = $('#student-clear-filters');
const emptyStudentsEl = $('#empty-students');
const studentPaginationBarEl = $('#student-pagination-bar');

const studentDetailViewEl = $('#student-detail-view');
const studentDetailHeaderEl = $('#student-detail-header');
const checkinListEl = $('#checkin-list');
const emptyCheckinsEl = $('#empty-checkins');

let currentLevel = 'subjects';  // subjects | sessions | students | student-detail
let viewMode = 'session';       // session | student
let selectedGroupId = null;
let selectedStudentId = null;
let studentCheckins = [];       // loaded from the server for the open student

let currentFilter = 'all';
let searchTerm = '';
let dateFilter = 'all';
let pageSize = 10;
let currentPage = 1;

let studentSearchTerm = '';
let studentStatusFilter = 'all';
let studentPageSize = 10;
let studentCurrentPage = 1;

dateSelectEl.innerHTML = DATE_RANGE_OPTIONS.map((o) => `<option value="${o.value}">${o.label}</option>`).join('');

function setUrl(params) {
  const query = new URLSearchParams(params).toString();
  history.replaceState(null, '', query ? `${BASE_URL}?${query}` : BASE_URL);
}

function showOnly(view) {
  subjectViewEl.hidden = view !== 'subjects';
  sessionViewEl.hidden = view !== 'sessions';
  studentListViewEl.hidden = view !== 'students';
  studentDetailViewEl.hidden = view !== 'student-detail';
  backToDashboardEl.hidden = view !== 'subjects';
  backToSubjectsEl.hidden = !(view === 'sessions' || view === 'students');
  backToStudentsEl.hidden = view !== 'student-detail';
}

// ---- Class ("subject") grid ------------------------------------------------------

function groupSummary(group) {
  const gs = groupSessions(group.id);
  const present = gs.reduce((sum, s) => sum + s.presentCount, 0);
  const seats = gs.reduce((sum, s) => sum + s.totalCount, 0);
  return {
    ...group,
    sessionCount: gs.length,
    avgAttendance: pct(present, seats),
    flaggedCount: gs.reduce((sum, s) => sum + s.flaggedCount, 0),
    hasActive: gs.some((s) => s.status === 'active'),
  };
}

function renderSubjectCard(g) {
  return `
    <article class="subject-card" data-group="${g.id}">
      <div class="subject-main">
        <span class="subject-icon">${esc(initialsFor(g.course))}</span>
        <div class="subject-info">
          <p class="class-code-line"><span class="class-code-chip">${esc(g.code)}</span><span class="class-type-chip ${esc(g.type)}">${esc(g.typeLabel)}</span></p>
          <h3>${esc(g.course)}</h3>
          ${g.hasActive ? '<span class="live-tag">● Live session</span>' : ''}
        </div>
      </div>
      <div class="subject-stats">
        <div><strong>${g.sessionCount}</strong><small>Sessions</small></div>
        <div><strong>${g.avgAttendance}%</strong><small>Avg. attendance</small></div>
        <div class="${g.flaggedCount ? 'stat-flagged' : ''}"><strong>${g.flaggedCount}</strong><small>Flagged</small></div>
      </div>
      <button type="button" class="view-subject-btn" data-group="${g.id}">${viewMode === 'student' ? 'View students →' : 'View sessions →'}</button>
    </article>
  `;
}

function showSubjectView() {
  currentLevel = 'subjects';
  selectedGroupId = null;
  selectedStudentId = null;
  showOnly('subjects');
  pageEyebrowEl.textContent = 'SESSION HISTORY';
  pageTitleEl.textContent = 'Attendance records';
  pageSubtitleEl.textContent = 'Select a class to view its records.';
  subjectSectionSubtitleEl.textContent = viewMode === 'student'
    ? "Pick a class to review its students' attendance."
    : 'Pick a class to see its full session history.';
  subjectGridEl.innerHTML = groups.length
    ? groups.map(groupSummary).map(renderSubjectCard).join('')
    : '<p class="loading-note">You are not assigned to any classes.</p>';
  renderSummaryCards();
  setUrl({});
}

// ---- Summary cards -------------------------------------------------------------------

function renderSummaryCards() {
  card4IconEl.classList.remove('red');
  card4IconEl.classList.add('amber');
  const group = groupById(selectedGroupId);

  if (currentLevel === 'students') {
    const students = group.students;
    const held = groupSessions(group.id).length;
    const attended = students.reduce((sum, s) => sum + s.attended, 0);
    const countedSeats = students.reduce((sum, s) => sum + s.totalSessions, 0); // excused sessions left out
    const flaggedStudents = students.filter((s) => s.flaggedCount > 0).length;
    card1LabelEl.textContent = 'Total students';
    countSessionsEl.textContent = students.length;
    countSessionsLabelEl.textContent = 'Enrolled in this class';
    card2LabelEl.textContent = 'Sessions held';
    countThisWeekEl.textContent = held;
    countThisWeekLabelEl.textContent = 'This class, all time';
    card3LabelEl.textContent = 'Average attendance';
    countAvgAttendanceEl.textContent = countedSeats ? `${pct(attended, countedSeats)}%` : '—';
    countAvgAttendanceLabelEl.textContent = 'Across enrolled students';
    card4LabelEl.textContent = 'Flagged students';
    countFlaggedEl.textContent = flaggedStudents;
    countFlaggedNoteEl.textContent = 'See Suspicious attendance';
    if (students.some((s) => s.fraudCount > 0)) card4IconEl.classList.replace('amber', 'red');
    return;
  }

  if (currentLevel === 'student-detail') {
    const s = group.students.find((x) => x.id === selectedStudentId);
    card1LabelEl.textContent = 'Sessions attended';
    countSessionsEl.textContent = `${s.attended}/${s.totalSessions}`;
    countSessionsLabelEl.textContent = 'This class, all time';
    card2LabelEl.textContent = 'Attendance rate';
    countThisWeekEl.textContent = s.totalSessions ? `${s.attendanceRate}%` : '—';
    countThisWeekLabelEl.textContent = s.excused ? `Excused sessions (${s.excused}) not counted` : 'Of sessions held';
    card3LabelEl.textContent = 'Flagged check-ins';
    countAvgAttendanceEl.textContent = s.flaggedCount;
    countAvgAttendanceLabelEl.textContent = 'Ever raised for review';
    card4LabelEl.textContent = 'Confirmed fraud';
    countFlaggedEl.textContent = s.fraudCount;
    countFlaggedNoteEl.textContent = s.fraudCount > 0 ? 'See Suspicious attendance' : 'None on record';
    if (s.fraudCount > 0) card4IconEl.classList.replace('amber', 'red');
    return;
  }

  const scoped = currentLevel === 'sessions' ? groupSessions(selectedGroupId) : sessions;
  card1LabelEl.textContent = 'Total sessions';
  card2LabelEl.textContent = 'Sessions this week';
  card3LabelEl.textContent = 'Average attendance';
  card4LabelEl.textContent = 'Flagged records';
  countSessionsEl.textContent = scoped.length;
  countSessionsLabelEl.textContent = currentLevel === 'sessions' ? 'This class, all time' : 'All classes, all time';
  countThisWeekEl.textContent = scoped.filter((s) => matchesDateFilter(s.date, 'last7')).length;
  countThisWeekLabelEl.textContent = 'Last 7 days';
  const present = scoped.reduce((sum, s) => sum + s.presentCount, 0);
  const seats = scoped.reduce((sum, s) => sum + s.totalCount, 0);
  countAvgAttendanceEl.textContent = seats ? `${pct(present, seats)}%` : '—';
  countAvgAttendanceLabelEl.textContent = 'Across all sessions';
  countFlaggedEl.textContent = scoped.reduce((sum, s) => sum + s.flaggedCount, 0);
  countFlaggedNoteEl.textContent = 'See Suspicious attendance';
}

// ---- Pagination (shared) ------------------------------------------------------------

function paginationHtml(prefix, page, size, total) {
  if (total === 0) return '';
  const totalPages = Math.max(1, Math.ceil(total / size));
  const start = (page - 1) * size + 1;
  const end = Math.min(page * size, total);
  return `
    <div class="page-size-select">
      <label for="${prefix}page-size">Show</label>
      <select id="${prefix}page-size">
        ${[10, 20, 50].map((n) => `<option value="${n}" ${size === n ? 'selected' : ''}>${n}</option>`).join('')}
      </select>
      <span>per page</span>
    </div>
    <div class="page-nav">
      <span class="page-range">${start}–${end} of ${total}</span>
      <button type="button" id="${prefix}prev-page-btn" ${page <= 1 ? 'disabled' : ''}>← Prev</button>
      <span>Page ${page} of ${totalPages}</span>
      <button type="button" id="${prefix}next-page-btn" ${page >= totalPages ? 'disabled' : ''}>Next →</button>
    </div>
  `;
}

// ---- By session -------------------------------------------------------------------------

function showSessionView(groupId) {
  currentLevel = 'sessions';
  selectedGroupId = groupId;
  searchTerm = '';
  dateFilter = 'all';
  currentFilter = 'all';
  currentPage = 1;
  searchInputEl.value = '';
  dateSelectEl.value = 'all';
  document.querySelectorAll('#session-view .filter-tab').forEach((t) => t.classList.toggle('active', t.dataset.filter === 'all'));
  showOnly('sessions');

  const g = groupById(groupId);
  pageEyebrowEl.textContent = 'SESSION HISTORY';
  pageTitleEl.textContent = g.course;
  pageSubtitleEl.innerHTML = `<span class="class-code-chip large">${esc(g.code)}</span><span class="class-type-chip ${esc(g.type)}">${esc(g.typeLabel)}</span> ${g.enrolled} students · Search or filter this class's session history.`;
  renderSummaryCards();
  renderSessionList();
  setUrl({ group: groupId });
}

function getFilteredSessions() {
  const term = searchTerm.trim().toLowerCase();
  return groupSessions(selectedGroupId).filter((s) => {
    if (currentFilter !== 'all' && s.status !== currentFilter) return false;
    if (!matchesDateFilter(s.date, dateFilter)) return false;
    if (term && ![s.venue, s.time, dateSearchTokens(s.date)].join(' ').toLowerCase().includes(term)) return false;
    return true;
  });
}

function renderSessionCard(s) {
  const g = groupById(s.groupId);
  const percent = pct(s.presentCount, s.totalCount);
  return `
    <article class="session-card" data-status="${s.status}">
      <div class="session-main">
        <span class="session-icon">${esc(initialsFor(g.course))}</span>
        <div class="session-info">
          <h3>${esc(g.course)} <span class="class-code-chip">${esc(g.code)}</span></h3>
          <p class="session-meta">${formatSessionDate(s.date)}, ${esc(s.time)} · ${esc(s.venue)}</p>
          ${s.flaggedCount ? `<span class="flagged-pill">⚑ ${s.flaggedCount} flagged check-in${s.flaggedCount === 1 ? '' : 's'}</span>` : ''}
        </div>
      </div>
      <div class="session-ratio">
        <strong>${s.presentCount}<span>/${s.totalCount}</span></strong>
        <div class="mini-progress"><span style="width:${percent}%"></span></div>
        <small>present${s.excusedCount ? ` · ${s.excusedCount} excused` : ''}</small>
      </div>
      <span class="session-status-badge ${s.status}">${s.status === 'active' ? 'Active' : 'Completed'}</span>
      <a class="view-records-btn" href="${s.rosterUrl}">View records →</a>
    </article>
  `;
}

function renderSessionList() {
  clearFiltersBtn.hidden = !(searchTerm.trim() || dateFilter !== 'all' || currentFilter !== 'all');
  const filtered = getFilteredSessions();
  const totalPages = Math.max(1, Math.ceil(filtered.length / pageSize));
  currentPage = Math.min(Math.max(1, currentPage), totalPages);

  if (!filtered.length) {
    sessionListEl.innerHTML = '';
    emptyEl.textContent = groupSessions(selectedGroupId).length
      ? 'No sessions match your search or filters.'
      : 'No sessions have been held for this class yet.';
    emptyEl.hidden = false;
    paginationBarEl.innerHTML = '';
    return;
  }
  emptyEl.hidden = true;
  const start = (currentPage - 1) * pageSize;
  sessionListEl.innerHTML = filtered.slice(start, start + pageSize).map(renderSessionCard).join('');
  paginationBarEl.innerHTML = paginationHtml('', currentPage, pageSize, filtered.length);
}

document.querySelectorAll('#session-view .filter-tab').forEach((tab) => {
  tab.addEventListener('click', () => {
    document.querySelectorAll('#session-view .filter-tab').forEach((t) => t.classList.remove('active'));
    tab.classList.add('active');
    currentFilter = tab.dataset.filter;
    currentPage = 1;
    renderSessionList();
  });
});
searchInputEl.addEventListener('input', (e) => { searchTerm = e.target.value; currentPage = 1; renderSessionList(); });
dateSelectEl.addEventListener('change', (e) => { dateFilter = e.target.value; currentPage = 1; renderSessionList(); });
clearFiltersBtn.addEventListener('click', () => {
  searchTerm = ''; dateFilter = 'all'; currentFilter = 'all';
  searchInputEl.value = ''; dateSelectEl.value = 'all';
  document.querySelectorAll('#session-view .filter-tab').forEach((t) => t.classList.toggle('active', t.dataset.filter === 'all'));
  currentPage = 1;
  renderSessionList();
});
paginationBarEl.addEventListener('change', (e) => {
  if (e.target.id === 'page-size') { pageSize = Number(e.target.value); currentPage = 1; renderSessionList(); }
});
paginationBarEl.addEventListener('click', (e) => {
  if (e.target.closest('#prev-page-btn')) { currentPage -= 1; renderSessionList(); }
  if (e.target.closest('#next-page-btn')) { currentPage += 1; renderSessionList(); }
});

// ---- By student ------------------------------------------------------------------------

function showStudentListView(groupId) {
  currentLevel = 'students';
  selectedGroupId = groupId;
  selectedStudentId = null;
  studentSearchTerm = '';
  studentStatusFilter = 'all';
  studentCurrentPage = 1;
  studentSearchInputEl.value = '';
  studentFilterStatusEl.value = 'all';
  showOnly('students');

  const g = groupById(groupId);
  pageEyebrowEl.textContent = 'STUDENT RECORDS';
  pageTitleEl.textContent = g.course;
  pageSubtitleEl.innerHTML = `<span class="class-code-chip large">${esc(g.code)}</span><span class="class-type-chip ${esc(g.type)}">${esc(g.typeLabel)}</span> ${g.enrolled} students · Search or filter this class's students.`;
  renderSummaryCards();
  renderStudentList();
  setUrl({ group: groupId, mode: 'student' });
}

function getFilteredStudents() {
  const term = studentSearchTerm.trim().toLowerCase();
  return groupById(selectedGroupId).students.filter((s) => {
    if (studentStatusFilter === 'flagged' && s.flaggedCount === 0) return false;
    if (studentStatusFilter === 'fraud' && s.fraudCount === 0) return false;
    if (studentStatusFilter === 'low' && (s.totalSessions === 0 || s.attendanceRate >= 80)) return false;
    if (term && !`${s.name} ${s.studentId}`.toLowerCase().includes(term)) return false;
    return true;
  });
}

function renderStudentCard(s) {
  const alertTag = s.fraudCount > 0
    ? '<span class="student-alert-tag fraud">⚠ Fraud on record</span>'
    : s.pendingCount > 0 ? '<span class="student-alert-tag pending">⏱ Pending review</span>' : '';
  return `
    <article class="student-row-card" data-student="${s.id}">
      <div class="student-main">
        <span class="student-avatar">${esc(s.initials)}</span>
        <div class="student-info">
          <h3>${esc(s.name)}<span class="student-id-chip">${esc(s.studentId)}</span></h3>
          <p class="student-meta">${s.attended}/${s.totalSessions} sessions attended${s.excused ? ` · ${s.excused} excused` : ''}</p>
        </div>
      </div>
      <div class="student-tag-slot">${alertTag}</div>
      <div class="student-stats">
        <div><strong>${s.totalSessions ? s.attendanceRate + '%' : '—'}</strong><small>Attendance</small></div>
        <div><strong>${s.flaggedCount}</strong><small>Flagged</small></div>
        <div><strong>${s.fraudCount}</strong><small>Fraud</small></div>
      </div>
      <button type="button" class="view-student-btn" data-student="${s.id}">View check-ins →</button>
    </article>
  `;
}

function renderStudentList() {
  studentClearFiltersBtn.hidden = !(studentSearchTerm.trim() || studentStatusFilter !== 'all');
  const filtered = getFilteredStudents();
  const totalPages = Math.max(1, Math.ceil(filtered.length / studentPageSize));
  studentCurrentPage = Math.min(Math.max(1, studentCurrentPage), totalPages);

  if (!filtered.length) {
    studentListEl.innerHTML = '';
    emptyStudentsEl.hidden = false;
    studentPaginationBarEl.innerHTML = '';
    return;
  }
  emptyStudentsEl.hidden = true;
  const start = (studentCurrentPage - 1) * studentPageSize;
  studentListEl.innerHTML = filtered.slice(start, start + studentPageSize).map(renderStudentCard).join('');
  studentPaginationBarEl.innerHTML = paginationHtml('student-', studentCurrentPage, studentPageSize, filtered.length);
}

studentListEl.addEventListener('click', (e) => {
  const card = e.target.closest('.student-row-card');
  if (card) showStudentDetailView(selectedGroupId, Number(card.dataset.student));
});
studentSearchInputEl.addEventListener('input', (e) => { studentSearchTerm = e.target.value; studentCurrentPage = 1; renderStudentList(); });
studentFilterStatusEl.addEventListener('change', (e) => { studentStatusFilter = e.target.value; studentCurrentPage = 1; renderStudentList(); });
studentClearFiltersBtn.addEventListener('click', () => {
  studentSearchTerm = ''; studentStatusFilter = 'all';
  studentSearchInputEl.value = ''; studentFilterStatusEl.value = 'all';
  studentCurrentPage = 1;
  renderStudentList();
});
studentPaginationBarEl.addEventListener('change', (e) => {
  if (e.target.id === 'student-page-size') { studentPageSize = Number(e.target.value); studentCurrentPage = 1; renderStudentList(); }
});
studentPaginationBarEl.addEventListener('click', (e) => {
  if (e.target.closest('#student-prev-page-btn')) { studentCurrentPage -= 1; renderStudentList(); }
  if (e.target.closest('#student-next-page-btn')) { studentCurrentPage += 1; renderStudentList(); }
});

// ---- One student's check-ins ----------------------------------------------------------------

function checkinStatusInfo(item) {
  const e = item.entry;
  if (e.outcome === 'pending') return { label: 'Pending review', cls: 'pending' };
  if (e.outcome === 'normal') return { label: 'Normal', cls: 'normal' };
  if (e.outcome === 'fraud') return { label: 'Fraud', cls: 'fraud' };
  if (e.outcome === 'auto-resolved') return { label: 'Auto-resolved', cls: 'normal' };
  if (e.status === 'excused') return { label: 'Excused', cls: 'excused' };
  if (e.present) return { label: e.manual ? 'Present (manual)' : 'Present', cls: 'present' };
  if (e.status === 'absent') return { label: 'Absent (marked)', cls: 'absent' };
  if (item.sessionStatus === 'active') return { label: 'Not checked in yet', cls: 'pending' };
  return { label: 'Absent', cls: 'absent' };
}

function renderCheckinCard(item) {
  const g = groupById(selectedGroupId);
  const e = item.entry;
  const status = checkinStatusInfo(item);

  const metaHtml = e.recordId && e.manual ? `
    <p class="checkin-empty-note">No QR check-in — recorded manually by the lecturer.</p>
  ` : e.recordId ? `
    <div class="checkin-meta-grid">
      <div><small>Check-in time</small><strong>${esc(e.checkinTime)}</strong></div>
      <div><small>Distance from venue</small><strong>${e.distanceM ?? '—'} m <span>(radius ${item.radius} m)</span></strong></div>
      <div><small>IP address (audit)</small><strong>${esc(e.deviceIP || '—')}</strong></div>
      <div><small>QR scan timing</small><strong>${e.submissionDelay != null ? `${Number(e.submissionDelay).toFixed(1)} s after code appeared` : '—'}</strong></div>
    </div>
  ` : '<p class="checkin-empty-note">No check-in was recorded for this session.</p>';

  const reasonsHtml = (e.indicators || []).map((ind) => `
    <div class="checkin-reason severity-${ind.severity}">
      <span aria-hidden="true">${ind.severity === 'high' ? '⚠' : '📍'}</span>
      <div><strong>${esc(ind.title)}</strong><p>${esc(ind.detail)}</p></div>
    </div>
  `).join('');

  const rejectionsHtml = e.rejections && e.rejections.length ? `
    <div class="checkin-rejections">
      <strong>${e.rejections.length} rejected check-in attempt${e.rejections.length === 1 ? '' : 's'}</strong>
      ${e.rejections.map((r) => `${esc(r.time)} — ${esc(r.reason)}${r.details ? ` (${esc(r.details)})` : ''}`).join('<br>')}
    </div>
  ` : '';

  const historyHtml = (e.history || []).length ? `
    <div class="manual-history">
      ${e.history.map((h) => `
        <p>✎ ${esc(h.detail)} <span>${esc(h.at)}</span>
          ${h.evidenceUrl ? `<a href="${h.evidenceUrl}" target="_blank" rel="noopener">📎 ${esc(h.evidenceName || 'Evidence')}</a>` : ''}</p>
      `).join('')}
    </div>
  ` : '';

  const noteHtml = e.resolvedNote ? `<p class="checkin-resolved-note">${esc(e.resolvedNote)}</p>` : '';
  const reviewLink = e.reviewUrl
    ? `<a class="review-record-link small" href="${e.reviewUrl}">View in Suspicious attendance →</a>`
    : (item.rosterUrl ? `<a class="review-record-link small" href="${item.rosterUrl}">Edit attendance in session roster →</a>` : '');

  return `
    <article class="checkin-card">
      <div class="checkin-card-head">
        <div>
          <h3>${esc(g.course)} <span class="class-code-chip">${esc(g.code)}</span></h3>
          <p class="session-meta">${formatSessionDate(item.date)}, ${esc(item.time)} · ${esc(item.venue)}</p>
        </div>
        <span class="checkin-status-badge ${status.cls}">${status.label}</span>
      </div>
      ${metaHtml}
      ${reasonsHtml}
      ${rejectionsHtml}
      ${historyHtml}
      ${noteHtml}
      ${reviewLink}
    </article>
  `;
}

async function showStudentDetailView(groupId, studentId) {
  const g = groupById(groupId);
  const s = g && g.students.find((x) => x.id === studentId);
  if (!s) { showStudentListView(groupId); return; }

  currentLevel = 'student-detail';
  selectedGroupId = groupId;
  selectedStudentId = studentId;
  showOnly('student-detail');

  pageEyebrowEl.textContent = 'STUDENT RECORDS';
  pageTitleEl.textContent = s.name;
  pageSubtitleEl.textContent = `${g.course} · ${g.code} · Check-in history for this student.`;
  studentDetailHeaderEl.innerHTML = `
    <span class="student-avatar large">${esc(s.initials)}</span>
    <div>
      <h2>${esc(s.name)} <span class="student-id-chip">${esc(s.studentId)}</span></h2>
      <p>${esc(g.course)} · ${esc(g.code)} · ${s.attended}/${s.totalSessions} sessions attended (${s.attendanceRate}%)</p>
    </div>
  `;
  renderSummaryCards();
  setUrl({ group: groupId, mode: 'student', student: studentId });

  checkinListEl.innerHTML = '<p class="loading-note">Loading check-ins…</p>';
  emptyCheckinsEl.hidden = true;
  try {
    const url = g.studentsUrl.replace('__STUDENT__', studentId);
    const response = await fetch(url, { headers: { Accept: 'application/json' } });
    if (response.status === 401 || response.status === 419) { location.reload(); return; }
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    studentCheckins = (await response.json()).checkins;
  } catch (error) {
    console.error(error);
    checkinListEl.innerHTML = '<p class="loading-note">Could not load check-ins. Please refresh the page.</p>';
    return;
  }
  if (selectedStudentId !== studentId) return; // user moved on meanwhile

  if (!studentCheckins.length) {
    checkinListEl.innerHTML = '';
    emptyCheckinsEl.hidden = false;
    return;
  }
  checkinListEl.innerHTML = studentCheckins.map(renderCheckinCard).join('');
}

// ---- Navigation --------------------------------------------------------------------------

function setViewMode(mode) {
  viewMode = mode;
  modeSessionBtn.classList.toggle('active', mode === 'session');
  modeStudentBtn.classList.toggle('active', mode === 'student');
  modeSessionBtn.setAttribute('aria-selected', String(mode === 'session'));
  modeStudentBtn.setAttribute('aria-selected', String(mode === 'student'));

  if (currentLevel === 'subjects') showSubjectView();
  else if (mode === 'student') showStudentListView(selectedGroupId);
  else showSessionView(selectedGroupId);
}

modeSessionBtn.addEventListener('click', () => setViewMode('session'));
modeStudentBtn.addEventListener('click', () => setViewMode('student'));
backToSubjectsEl.addEventListener('click', (e) => { e.preventDefault(); showSubjectView(); });
backToStudentsEl.addEventListener('click', (e) => { e.preventDefault(); showStudentListView(selectedGroupId); });

subjectGridEl.addEventListener('click', (e) => {
  const card = e.target.closest('.subject-card');
  if (!card) return;
  const id = Number(card.dataset.group);
  if (viewMode === 'student') showStudentListView(id); else showSessionView(id);
});

// ---- Start (restores the view from the address bar, e.g. after "Back to session list") ----

const params = new URLSearchParams(location.search);
const startGroup = Number(params.get('group'));
if (startGroup && groupById(startGroup)) {
  if (params.get('mode') === 'student') {
    viewMode = 'student';
    modeSessionBtn.classList.remove('active');
    modeStudentBtn.classList.add('active');
    const startStudent = Number(params.get('student'));
    if (startStudent) showStudentDetailView(startGroup, startStudent);
    else showStudentListView(startGroup);
  } else {
    showSessionView(startGroup);
  }
} else {
  showSubjectView();
}
