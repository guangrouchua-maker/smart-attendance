
const REPORT_DATA = JSON.parse(document.querySelector('#report-data').textContent);
const LECTURER_NAME = REPORT_DATA.lecturer;
const COURSES = REPORT_DATA.courses;       // one entry per class group taught
const reportSessions = REPORT_DATA.sessions; // held sessions, newest first
const INDICATOR_TITLES = REPORT_DATA.indicators || []; // every enabled behaviour rule
const MIN_RATE = REPORT_DATA.minimumRate || 80; // attendance requirement (config/attendance.php)

function localIso(d) {
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

function isoDaysAgo(n) {
  const d = new Date();
  d.setDate(d.getDate() - n);
  return localIso(d);
}

const TODAY_ISO = isoDaysAgo(0);
const YESTERDAY_ISO = isoDaysAgo(1);

function esc(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

function formatSessionDate(iso) {
  if (iso === TODAY_ISO) return 'Today';
  if (iso === YESTERDAY_ISO) return 'Yesterday';
  const [y, m, d] = iso.split('-').map(Number);
  return new Date(y, m - 1, d).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
}

function formatAxisDate(iso) {
  if (iso === TODAY_ISO) return 'Today';
  const [y, m, d] = iso.split('-').map(Number);
  return new Date(y, m - 1, d).toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
}

// Chronological order by actual start time (two sessions can share a date).
const byStartAsc = (a, b) => (a.startsAt < b.startsAt ? -1 : a.startsAt > b.startsAt ? 1 : 0);
const byStartDesc = (a, b) => byStartAsc(b, a);

// "5:34 PM – 7:34 PM" -> "5:34 PM"
function startTime(timeRange) {
  return String(timeRange).split('–')[0].trim();
}

function initialsFor(name) {
  return String(name).split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join('');
}

function buildSessionAttendance(session) {
  return session.roster;
}

// Review status / attendance outcome wording shared by the tables and CSV.
const REVIEW_STATUS_LABEL = {
  pending: 'Pending review',
  approved: 'Marked normal',
  rejected: 'Confirmed fraud',
  auto: 'Auto-resolved',
};
// Short summary of a set of flags by review status, e.g.
// "1 confirmed fraud · 1 marked normal · 3 pending review".
function outcomeBreakdown(flags) {
  const order = ['rejected', 'approved', 'auto', 'pending'];
  const counts = {};
  flags.forEach((f) => { counts[f.outcome] = (counts[f.outcome] || 0) + 1; });
  return order.filter((o) => counts[o]).map((o) => `${counts[o]} ${REVIEW_STATUS_LABEL[o].toLowerCase()}`).join(' · ');
}

const OUTCOME_LABEL = {
  pending: 'Counted present — pending review',
  approved: 'Counted present',
  rejected: 'Not counted',
  auto: 'Counted present — no lecturer decision within 24 h',
};

const DATE_RANGE_OPTIONS = [
  { value: 'all', label: 'All dates' },
  { value: 'today', label: 'Today' },
  { value: 'yesterday', label: 'Yesterday' },
  { value: 'last7', label: 'Last 7 days' },
  { value: 'last30', label: 'Last 30 days' },
  { value: 'last90', label: 'Last 90 days' },
];

function matchesDateFilter(recordDate, filterValue) {
  switch (filterValue) {
    case 'today': return recordDate === TODAY_ISO;
    case 'yesterday': return recordDate === YESTERDAY_ISO;
    case 'last7': return recordDate >= isoDaysAgo(6) && recordDate <= TODAY_ISO;
    case 'last30': return recordDate >= isoDaysAgo(29) && recordDate <= TODAY_ISO;
    case 'last90': return recordDate >= isoDaysAgo(89) && recordDate <= TODAY_ISO;
    default: return true;
  }
}

// ---- DOM refs -------------------------------------------------------------

const courseSelectEl = document.querySelector('#filter-course');
const dateSelectEl = document.querySelector('#filter-date');
const sessionSelectEl = document.querySelector('#filter-session');
const notesEl = document.querySelector('#report-notes');
const generateBtnEl = document.querySelector('#generate-btn');
const downloadCsvBtnEl = document.querySelector('#download-csv-btn');
const printBtnEl = document.querySelector('#print-btn');
const notesBoxEl = document.querySelector('#report-notes-box');
const notesTextEl = document.querySelector('#report-notes-text');

// The optional notes appear in the report preview (and so in the printed /
// PDF copy) as well as at the top of the CSV.
function syncNotes() {
  const notes = notesEl.value.trim();
  notesTextEl.textContent = notes;
  notesBoxEl.hidden = !notes || currentReportSessions.length === 0;
}

const reportPanelTitleEl = document.querySelector('#report-panel-title');
const reportPanelSubtitleEl = document.querySelector('#report-panel-subtitle');
const reportGeneratedNoteEl = document.querySelector('#report-generated-note');
const reportMetaGridEl = document.querySelector('#report-meta-grid');
const reportChartsEl = document.querySelector('#report-charts');
const behaviourSectionEl = document.querySelector('#behaviour-section');
const behaviourChartsEl = document.querySelector('#behaviour-charts');
const studentSectionEl = document.querySelector('#student-section');
const studentSectionNoteEl = document.querySelector('#student-section-note');
const studentChartEl = document.querySelector('#student-chart');
const studentTableEl = document.querySelector('#student-table');
const studentFilterEl = document.querySelector('#student-filter');
const appendixSectionEl = document.querySelector('#appendix-section');
const appendixNoteEl = document.querySelector('#appendix-note');
const disclaimerEl = document.querySelector('#report-disclaimer');
const studentPaginationBarEl = document.querySelector('#student-pagination-bar');
const suspiciousSectionEl = document.querySelector('#suspicious-section');
const suspiciousTableEl = document.querySelector('#suspicious-table');
const sessionListHeadingEl = document.querySelector('#session-list-heading');
const reportSessionListEl = document.querySelector('#report-session-list');
const reportEmptyEl = document.querySelector('#report-empty');

const statSessionsEl = document.querySelector('#stat-sessions');
const statSessionsNoteEl = document.querySelector('#stat-sessions-note');
const statAvgEl = document.querySelector('#stat-avg');
const statTotalEl = document.querySelector('#stat-total');
const statTotalNoteEl = document.querySelector('#stat-total-note');
const statFlaggedEl = document.querySelector('#stat-flagged');

let currentReportSessions = [];
let currentStudentRows = [];
let studentSortedRows = [];
let studentPageSize = 10;
let studentCurrentPage = 1;

// ---- Filter population ----------------------------------------------------

function populateCourseOptions() {
  courseSelectEl.innerHTML = ['<option value="all">All my classes</option>']
    .concat(COURSES.map((c) => `<option value="${c.id}">${esc(c.code)} — ${esc(c.name)} (${esc(c.type)})</option>`))
    .join('');
}

function populateDateOptions() {
  dateSelectEl.innerHTML = DATE_RANGE_OPTIONS
    .map((opt) => `<option value="${opt.value}">${opt.label}</option>`)
    .join('');
}

function populateSessionOptions() {
  const previousValue = sessionSelectEl.value;
  const matches = getMatchingSessions({ ignoreSessionFilter: true });

  const options = ['<option value="all">All matching sessions</option>'].concat(
    matches.map((s) => `<option value="${s.id}">${esc(s.code)} · ${formatSessionDate(s.date)}, ${esc(s.time)}${s.status === 'active' ? ' (in progress)' : ''}</option>`)
  );
  sessionSelectEl.innerHTML = options.join('');

  const stillValid = matches.some((s) => String(s.id) === previousValue);
  sessionSelectEl.value = stillValid ? previousValue : 'all';
}

function getMatchingSessions({ ignoreSessionFilter = false } = {}) {
  const course = courseSelectEl.value;
  const dateRange = dateSelectEl.value;
  const sessionId = ignoreSessionFilter ? 'all' : sessionSelectEl.value;

  return reportSessions.filter((s) => {
    if (course !== 'all' && String(s.groupId) !== course) return false;
    if (!matchesDateFilter(s.date, dateRange)) return false;
    if (sessionId !== 'all' && String(s.id) !== sessionId) return false;
    return true;
  });
}

// ---- Rendering: session cards ---------------------------------------------

function renderSessionCard(session) {
  const pct = session.totalCount ? Math.round((session.presentCount / session.totalCount) * 100) : 0;
  const excusedCount = session.excusedCount || 0;
  const absentCount = session.totalCount - session.presentCount - excusedCount;
  const behaviourFlags = session.flagged;
  const flaggedCount = behaviourFlags.length;
  const badgeHtml = flaggedCount > 0
    ? `<span class="flagged-badge">${flaggedCount} flagged</span>`
    : '<span class="flagged-badge none">None flagged</span>';

  const flaggedDetailHtml = flaggedCount > 0
    ? `<p class="session-meta session-flag-summary">${flaggedCount} behaviour flag${flaggedCount === 1 ? '' : 's'}: ${esc(outcomeBreakdown(behaviourFlags))}</p>`
    : '';

  return `
    <article class="session-card">
      <div class="session-main">
        <span class="session-icon">${esc(initialsFor(session.course))}</span>
        <div class="session-info">
          <h3>${esc(session.course)} <span class="session-code">${esc(session.code)}</span></h3>
          <p class="session-meta">${formatSessionDate(session.date)}, ${esc(session.time)} · ${esc(session.venue)}${session.status === 'active' ? ' · <strong>In progress</strong>' : ''}</p>
          ${flaggedDetailHtml}
        </div>
      </div>
      <div class="session-ratio">
        <strong>${session.presentCount}<span>/${session.totalCount}</span></strong>
        <div class="mini-progress"><span style="width:${pct}%"></span></div>
        <small>present (${pct}%)</small>
        <small class="absent-note">${absentCount} absent${excusedCount ? ` · ${excusedCount} excused` : ''}</small>
      </div>
      ${badgeHtml}
      <a class="view-records-btn" href="${esc(session.rosterUrl)}">
        View roster →
      </a>
    </article>
  `;
}

function describeFilters() {
  const course = courseSelectEl.value;
  const dateRange = dateSelectEl.value;
  const sessionId = sessionSelectEl.value;

  if (sessionId !== 'all') {
    const s = reportSessions.find((r) => String(r.id) === sessionId);
    if (s) return `${s.course} (${s.code}) — ${formatSessionDate(s.date)}, ${s.time}`;
  }

  const chosen = COURSES.find((c) => String(c.id) === course);
  const courseLabel = course === 'all' ? 'All my classes' : chosen ? `${chosen.name} (${chosen.code})` : course;
  const dateLabel = (DATE_RANGE_OPTIONS.find((o) => o.value === dateRange) || {}).label || 'All dates';
  return `${courseLabel} · ${dateLabel}`;
}

// ---- Per-student aggregation ------------------------------------------

function aggregateStudentAttendance(sessions) {
  const byName = new Map();

  sessions.forEach((session) => {
    buildSessionAttendance(session).forEach((entry) => {
      const key = `${entry.studentId}|${session.code}`;
      let record = byName.get(key);
      if (!record) {
        record = {
          name: entry.name,
          studentId: entry.studentId,
          initials: entry.initials,
          course: session.course,
          code: session.code,
          presentCount: 0,
          absentCount: 0,
          pendingCount: 0,
          excusedCount: 0,
          suspiciousCount: 0,
          lastIndicator: null,
        };
        byName.set(key, record);
      }

      // Any behaviour-flagged check-in counts toward the student's flag
      // tally, whatever the review outcome turned out to be.
      if (entry.flaggedOutcome) {
        record.suspiciousCount += 1;
        const flag = session.flagged.find((f) => f.studentId === entry.studentId);
        if (flag) record.lastIndicator = flag.reasonTitle || record.lastIndicator;
      }

      if (entry.excused) {
        record.excusedCount += 1; // MC / valid reason: left out of the rate
      } else if (entry.present) {
        // includes a flagged check-in still pending review (counted until the lecturer decides)
        record.presentCount += 1;
        if (entry.flaggedOutcome === 'pending') record.pendingCount += 1;
      } else {
        record.absentCount += 1;
      }
    });
  });

  return [...byName.values()].map((record) => {
    const counted = record.presentCount + record.absentCount;
    const rate = counted > 0 ? Math.round((record.presentCount / counted) * 100) : null;
    return { ...record, sessionsCounted: counted, rate };
  });
}

// ---- Charts -------------------------------------------------------------

// Part-to-whole: present vs. absent across every included session, combined.
function buildCompositionChart(totalPresent, totalCapacity) {
  const totalAbsent = totalCapacity - totalPresent;
  const presentPct = totalCapacity ? (totalPresent / totalCapacity) * 100 : 0;
  const absentPct = 100 - presentPct;
  const presentPctRounded = Math.round(presentPct);
  const absentPctRounded = 100 - presentPctRounded;

  return `
    <div class="chart-card">
      <h3 class="chart-title">Present vs. absent — all included sessions</h3>
      <div class="composition-bar" role="img"
        aria-label="${presentPctRounded}% present, ${totalPresent} of ${totalCapacity}; ${absentPctRounded}% absent, ${totalAbsent} of ${totalCapacity}.">
        <span class="composition-segment present" style="width:${presentPct}%"></span>
        <span class="composition-segment absent" style="width:${absentPct}%"></span>
      </div>
      <div class="chart-legend">
        <span class="legend-item"><i class="legend-swatch present"></i>Present · ${totalPresent} (${presentPctRounded}%)</span>
        <span class="legend-item"><i class="legend-swatch absent"></i>Absent · ${totalAbsent} (${absentPctRounded}%)</span>
      </div>
    </div>
  `;
}

function buildTrendChart(sessions) {
  if (sessions.length < 2) {
    return `
      <div class="chart-card">
        <h3 class="chart-title">Attendance rate by session</h3>
        <p class="chart-note">Select more than one session to see a trend across sessions — a single session's rate is already shown above.</p>
      </div>
    `;
  }

  const ordered = [...sessions].sort(byStartAsc);
  const showCode = new Set(ordered.map((s) => s.code)).size > 1;
  const pointSlot = 96;
  const plotHeight = 150;
  const topPad = 16;
  const bottomPad = showCode ? 62 : 46; // date + start time (+ class code)
  const leftPad = 34;
  const rightPad = 16;
  const plotWidth = ordered.length * pointSlot;
  const totalWidth = leftPad + plotWidth + rightPad;
  const totalHeight = topPad + plotHeight + bottomPad;
  const baseline = topPad + plotHeight;
  const xFor = (i) => leftPad + (i + 0.5) * pointSlot;
  const yFor = (pct) => topPad + plotHeight - (pct / 100) * plotHeight;

  const gridlines = [0, 25, 50, 75, 100].map((v) => {
    const y = yFor(v);
    return `
      <line class="chart-grid-line" x1="${leftPad}" y1="${y}" x2="${leftPad + plotWidth}" y2="${y}"></line>
      <text class="chart-axis-label" x="${leftPad - 6}" y="${y + 3}" text-anchor="end">${v}%</text>
    `;
  }).join('');

  const points = ordered.map((s, i) => {
    const pct = s.totalCount ? Math.round((s.presentCount / s.totalCount) * 100) : 0;
    return { x: xFor(i), y: yFor(pct), pct, session: s };
  });

  const linePath = points.map((p, i) => `${i === 0 ? 'M' : 'L'}${p.x},${p.y}`).join(' ');
  const areaPath = `${linePath} L${points[points.length - 1].x},${baseline} L${points[0].x},${baseline} Z`;

  const pointGroups = points.map((p) => {
    const behaviourFlagCount = p.session.flagged.length;
    const tooltip = [
      `${p.session.course} (${p.session.code})`,
      `${formatSessionDate(p.session.date)}, ${p.session.time}`,
      `Attendance rate: ${p.pct}%`,
      `Present: ${p.session.presentCount} · Absent: ${p.session.totalCount - p.session.presentCount}`,
      `Behaviour flags: ${behaviourFlagCount}`,
    ].join('\n');
    // Value label sits above the point, or below it when the point is near the top.
    const labelY = p.pct >= 88 ? p.y + 15 : p.y - 9;

    return `
      <g class="chart-point-group" tabindex="0" role="img" aria-label="${esc(tooltip.replace(/\n/g, ', '))}" data-tooltip="${esc(tooltip)}">
        <rect class="hit-rect" x="${p.x - pointSlot / 2}" y="${topPad}" width="${pointSlot}" height="${plotHeight + bottomPad}"></rect>
        <circle class="chart-point" cx="${p.x}" cy="${p.y}" r="4"></circle>
        <text class="chart-value-label" x="${p.x}" y="${labelY}" text-anchor="middle">${p.pct}%</text>
        <text class="chart-axis-label" x="${p.x}" y="${baseline + 18}" text-anchor="middle">${esc(formatAxisDate(p.session.date))}</text>
        <text class="chart-axis-label" x="${p.x}" y="${baseline + 32}" text-anchor="middle">${esc(startTime(p.session.time))}</text>
        ${showCode ? `<text class="chart-axis-label code" x="${p.x}" y="${baseline + 47}" text-anchor="middle">${esc(p.session.code)}</text>` : ''}
      </g>
    `;
  }).join('');

  return `
    <div class="chart-card trend-chart-card">
      <h3 class="chart-title">Attendance rate by session</h3>
      <div class="trend-chart-wrap">
        <svg class="trend-chart" width="${totalWidth}" height="${totalHeight}" viewBox="0 0 ${totalWidth} ${totalHeight}"
          role="group" aria-label="Attendance percentage for each included session, oldest to newest">
          ${gridlines}
          <path class="chart-area" d="${areaPath}"></path>
          <path class="chart-line" d="${linePath}"></path>
          ${pointGroups}
        </svg>
      </div>
      <div class="chart-tooltip" id="chart-tooltip" hidden></div>
    </div>
  `;
}

// Hover/focus tooltip for the trend chart's points.
function attachTrendChartInteractivity() {
  const card = reportChartsEl.querySelector('.trend-chart-card');
  const tooltip = reportChartsEl.querySelector('#chart-tooltip');
  if (!card || !tooltip) return;

  const groups = card.querySelectorAll('.chart-point-group');
  groups.forEach((group) => {
    const point = group.querySelector('.chart-point');

    const show = () => {
      tooltip.textContent = group.getAttribute('data-tooltip');
      tooltip.hidden = false;

      const cardRect = card.getBoundingClientRect();
      const pointRect = point.getBoundingClientRect();
      const tooltipWidth = tooltip.offsetWidth;
      const desiredLeft = pointRect.left - cardRect.left + pointRect.width / 2;
      const minLeft = tooltipWidth / 2 + 4;
      const maxLeft = cardRect.width - tooltipWidth / 2 - 4;
      const left = Math.min(Math.max(desiredLeft, minLeft), maxLeft);

      tooltip.style.left = `${left}px`;
      tooltip.style.top = `${pointRect.top - cardRect.top}px`;
    };
    const hide = () => { tooltip.hidden = true; };

    group.addEventListener('pointerenter', show);
    group.addEventListener('pointermove', show);
    group.addEventListener('pointerleave', hide);
    group.addEventListener('focus', show);
    group.addEventListener('blur', hide);
  });
}

const STUDENT_CHART_LIMIT = 10;

function buildStudentChart(rows) {
  const ranked = rows.filter((r) => r.rate !== null).sort((a, b) => a.rate - b.rate);
  if (ranked.length === 0) {
    return '<p class="chart-note">No resolved attendance yet for this scope — every match is still pending review.</p>';
  }

  const lowest = ranked.slice(0, STUDENT_CHART_LIMIT);
  const rowsHtml = lowest.map((r) => {
    const isLow = r.rate < MIN_RATE;
    return `
      <div class="hbar-row${isLow ? ' below-threshold' : ''}">
        <span class="hbar-name" title="${esc(r.name)} (${esc(r.studentId)}) · ${esc(r.code)}">${esc(r.name)}</span>
        <div class="hbar-track" role="img" aria-label="${esc(r.name)}: ${r.rate}% attendance">
          <span class="hbar-fill" style="width:${r.rate}%"></span>
        </div>
        <span class="hbar-value">${r.rate}% <small>(${r.presentCount}/${r.sessionsCounted})</small></span>
      </div>
    `;
  }).join('');

  return `
    <div class="chart-card">
      <h3 class="chart-title">Lowest attendance — ${lowest.length} of ${ranked.length} student${ranked.length === 1 ? '' : 's'}</h3>
      <div class="hbar-chart lowest-chart">${rowsHtml}</div>
      <p class="chart-note">The ${lowest.length} students with the lowest attendance rate (sessions attended / sessions counted); students with the same rate are listed by name. To see every student below a threshold, use the "Show" filter in the appendix at the end of the report.</p>
    </div>
  `;
}

// How the whole class is spread across attendance-rate bands.
const DISTRIBUTION_BANDS = [
  { label: '90–100%', min: 90, max: 100 },
  { label: '80–89%', min: 80, max: 89 },
  { label: '70–79%', min: 70, max: 79 },
  { label: '60–69%', min: 60, max: 69 },
  { label: '50–59%', min: 50, max: 59 },
  { label: 'Below 50%', min: 0, max: 49 },
];

function buildDistributionChart(rows) {
  const rated = rows.filter((r) => r.rate !== null);
  if (rated.length === 0) return '';
  const counts = DISTRIBUTION_BANDS.map((b) => rated.filter((r) => r.rate >= b.min && r.rate <= b.max).length);
  const maxCount = Math.max(1, ...counts);
  const rowsHtml = DISTRIBUTION_BANDS.map((b, i) => `
    <div class="hbar-row${counts[i] === 0 ? ' zero' : ''}${b.max < MIN_RATE ? ' below-threshold' : ''}">
      <span class="hbar-name">${b.label}</span>
      <div class="hbar-track" role="img" aria-label="${b.label}: ${counts[i]} students">
        <span class="hbar-fill" style="width:${(counts[i] / maxCount) * 100}%"></span>
      </div>
      <span class="hbar-value">${counts[i]}</span>
    </div>
  `).join('');
  const belowMin = rated.filter((r) => r.rate < MIN_RATE).length;

  return `
    <div class="chart-card">
      <h3 class="chart-title">Attendance distribution — ${rated.length} student${rated.length === 1 ? '' : 's'}</h3>
      <div class="hbar-chart">${rowsHtml}</div>
      <p class="chart-note">${belowMin} student${belowMin === 1 ? ' is' : 's are'} below the ${MIN_RATE}% attendance requirement.</p>
    </div>
  `;
}

const STUDENT_FILTER_LABEL = {
  all: 'all students',
  80: 'students below 80%',
  75: 'students below 75%',
  min: `students below the ${MIN_RATE}% requirement`,
  50: 'students below 50%',
  flagged: 'students with behaviour flags',
};

function filterStudentRows(rows) {
  const f = studentFilterEl.value;
  if (f === 'all') return rows;
  if (f === 'flagged') return rows.filter((r) => r.suspiciousCount > 0);
  const limit = f === 'min' ? MIN_RATE : Number(f);
  return rows.filter((r) => r.rate !== null && r.rate < limit);
}

// Re-applies the appendix "Show" filter and goes back to page 1.
function applyStudentFilter() {
  studentSortedRows = filterStudentRows(sortStudentRows(currentStudentRows));
  studentCurrentPage = 1;
  const total = currentStudentRows.length;
  appendixNoteEl.textContent = studentFilterEl.value === 'all'
    ? `${total} student${total === 1 ? '' : 's'} across the included sessions, lowest attendance first.`
    : `Showing ${studentSortedRows.length} of ${total} students — ${STUDENT_FILTER_LABEL[studentFilterEl.value]}. The printed / PDF copy uses the same filter.`;
  renderStudentPage();
}

function sortStudentRows(rows) {
  return [...rows].sort((a, b) => {
    if (a.rate === null && b.rate === null) return a.name.localeCompare(b.name);
    if (a.rate === null) return 1;
    if (b.rate === null) return -1;
    return a.rate - b.rate;
  });
}

function buildStudentTable(pageRows) {
  if (pageRows.length === 0) return '';

  const head = `
    <div class="student-row table-head" aria-hidden="true">
      <span>Student</span><span class="cell-num">Present</span><span class="cell-num">Absent</span><span class="cell-rate">Rate</span><span>Behaviour review</span>
    </div>
  `;

  const rowsHtml = pageRows.map((r) => {
    const rateLabel = r.rate === null ? 'Pending' : `${r.rate}%`;
    const rateClass = r.rate !== null && r.rate < MIN_RATE ? ' low' : '';
    const flagHtml = r.suspiciousCount > 0
      ? `<span class="suspicious-flag-pill yes" title="${esc(r.lastIndicator || 'Flagged for review')}">⚑ ${r.suspiciousCount} flag${r.suspiciousCount === 1 ? '' : 's'}</span>`
      : '<span class="suspicious-flag-pill no">—</span>';

    return `
      <div class="student-row">
        <span class="row-student">
          <span class="row-avatar">${esc(r.initials)}</span>
          <span>
            <span class="row-student-name">${esc(r.name)}</span> <span class="row-student-id">${esc(r.studentId)}</span><br>
            <span class="row-student-sub">${esc(r.course)} · ${esc(r.code)}</span>
          </span>
        </span>
        <span class="cell-num">${r.presentCount}</span>
        <span class="cell-num">${r.absentCount}</span>
        <span class="cell-rate${rateClass}">${rateLabel}</span>
        ${flagHtml}
      </div>
    `;
  }).join('');

  return head + rowsHtml;
}

function renderStudentPaginationBar(totalCount, totalPages) {
  if (totalCount === 0) {
    studentPaginationBarEl.innerHTML = '';
    return;
  }
  const startIdx = (studentCurrentPage - 1) * studentPageSize + 1;
  const endIdx = Math.min(studentCurrentPage * studentPageSize, totalCount);

  studentPaginationBarEl.innerHTML = `
    <div class="page-size-select">
      <label for="student-page-size">Show</label>
      <select id="student-page-size">
        <option value="10" ${studentPageSize === 10 ? 'selected' : ''}>10</option>
        <option value="20" ${studentPageSize === 20 ? 'selected' : ''}>20</option>
        <option value="50" ${studentPageSize === 50 ? 'selected' : ''}>50</option>
      </select>
      <span>per page</span>
    </div>
    <div class="page-nav">
      <span class="page-range">${startIdx}–${endIdx} of ${totalCount}</span>
      <button type="button" id="student-prev-page-btn" ${studentCurrentPage <= 1 ? 'disabled' : ''}>← Prev</button>
      <span id="student-page-indicator">Page ${studentCurrentPage} of ${totalPages}</span>
      <button type="button" id="student-next-page-btn" ${studentCurrentPage >= totalPages ? 'disabled' : ''}>Next →</button>
    </div>
  `;
}

function renderStudentPage() {
  const totalCount = studentSortedRows.length;
  const totalPages = Math.max(1, Math.ceil(totalCount / studentPageSize));
  if (studentCurrentPage > totalPages) studentCurrentPage = totalPages;
  if (studentCurrentPage < 1) studentCurrentPage = 1;

  const startIdx = (studentCurrentPage - 1) * studentPageSize;
  const pageRows = studentSortedRows.slice(startIdx, startIdx + studentPageSize);
  studentTableEl.innerHTML = pageRows.length
    ? buildStudentTable(pageRows)
    : '<p class="chart-note table-empty">No students match this filter.</p>';
  renderStudentPaginationBar(totalCount, totalPages);
}

function buildSuspiciousTable(sessions) {
  const rows = [];
  [...sessions].sort(byStartDesc).forEach((session) => {
    session.flagged.forEach((f) => {
      rows.push({
        name: f.name,
        studentId: f.studentId,
        initials: initialsFor(f.name),
        course: session.course,
        code: session.code,
        date: session.date,
        time: session.time,
        reasonTitle: f.reasonTitle || 'Flagged at check-in',
        evidence: f.evidence || [],
        outcome: f.outcome,
        checkinTime: f.checkinTime,
      });
    });
  });

  if (rows.length === 0) {
    return '<p class="chart-note">No behaviour-based flags in this scope — nothing to review.</p>';
  }

  const head = `
    <div class="suspicious-row table-head" aria-hidden="true">
      <span>Student</span><span>Session</span><span>Indicator</span><span>Review status</span><span>Outcome</span>
    </div>
  `;

  // Review status: where the lecturer's decision stands.
  const reviewStatusLabel = REVIEW_STATUS_LABEL;
  const outcomeLabel = OUTCOME_LABEL;

  const rowsHtml = rows.map((r) => `
    <div class="suspicious-row">
      <span class="row-student">
        <span class="row-avatar">${esc(r.initials)}</span>
        <span>
          <span class="row-student-name">${esc(r.name)}</span><br>
          <span class="row-student-id">${esc(r.studentId)}</span>
        </span>
      </span>
      <span class="row-student-sub">
        <span class="session-cell-line"><strong>${esc(r.code)}</strong> · ${esc(r.course)}</span>
        <span class="session-cell-line">${formatSessionDate(r.date)}, ${esc(r.time)}</span>
        <span class="session-cell-line">Checked in ${esc(r.checkinTime)}</span>
      </span>
      <span class="row-student-sub">
        <span class="indicator-title">${esc(r.reasonTitle)}</span>
        ${r.evidence.map((e) => `<span class="indicator-evidence">${esc(e)}</span>`).join('')}
      </span>
      <span class="status-pill ${esc(r.outcome)}">${esc(reviewStatusLabel[r.outcome] || r.outcome)}</span>
      <span class="row-student-sub">${outcomeLabel[r.outcome] || '—'}</span>
    </div>
  `).join('');

  return head + rowsHtml;
}

// ---- Behaviour Analysis Summary ------------------------------------
function collectBehaviourFlags(sessions) {
  const rows = [];
  sessions.forEach((session) => {
    session.flagged.forEach((f) => {
      rows.push({ ...f, course: session.course, code: session.code, date: session.date, time: session.time });
    });
  });
  return rows;
}

function buildIndicatorBars(rows) {
  // Every enabled indicator is listed, in the order the rules are defined, so a 0 is visible too.
  const byIndicator = new Map(INDICATOR_TITLES.map((t) => [t, 0]));
  rows.forEach((r) => {
    const indicators = r.indicators && r.indicators.length ? r.indicators : [r.reasonTitle || 'Other'];
    indicators.forEach((key) => byIndicator.set(key, (byIndicator.get(key) || 0) + 1));
  });
  const maxCount = Math.max(1, ...byIndicator.values());
  const head = '<div class="hbar-row hbar-head" aria-hidden="true"><span>Indicator</span><span></span><span>Flagged check-ins</span></div>';
  return head + [...byIndicator.entries()].map(([title, count]) => `
    <div class="hbar-row${count === 0 ? ' zero' : ''}">
      <span class="hbar-name" title="${esc(title)}">${esc(title)}</span>
      <div class="hbar-track" role="img" aria-label="${esc(title)}: ${count}">
        <span class="hbar-fill" style="width:${(count / maxCount) * 100}%"></span>
      </div>
      <span class="hbar-value">${count}</span>
    </div>
  `).join('');
}

function buildBehaviourAnalysisSection(sessions) {
  const rows = collectBehaviourFlags(sessions);
  const indicatorRowsHtml = buildIndicatorBars(rows);
  const heading = rows.length === 0
    ? 'Behaviour indicators detected — no flagged check-ins'
    : `Behaviour indicators detected — ${rows.length} flagged check-in${rows.length === 1 ? '' : 's'}`;

  const outcomeCounts = { pending: 0, approved: 0, rejected: 0, auto: 0 };
  rows.forEach((r) => { outcomeCounts[r.outcome] = (outcomeCounts[r.outcome] || 0) + 1; });

  return `
    <div class="chart-card">
      <h3 class="chart-title">${heading}</h3>
      <div class="hbar-chart indicator-chart">${indicatorRowsHtml}</div>
      <p class="chart-note">These are signals for the lecturer to weigh, not a finding of fraud on their own — see the review outcomes below.</p>
    </div>
    <div class="chart-card">
      <h3 class="chart-title">Review outcomes</h3>
      <div class="outcome-summary-row">
        <span class="status-pill pending">${outcomeCounts.pending} pending review</span>
        <span class="status-pill approved">${outcomeCounts.approved} marked normal</span>
        <span class="status-pill rejected">${outcomeCounts.rejected} confirmed fraud</span>
        <span class="status-pill auto">${outcomeCounts.auto} auto-resolved</span>
      </div>
      <p class="chart-note">Full detail for each flag is in the Suspicious attendance table below.</p>
    </div>
  `;
}

function buildReportMeta(sessions, studentCount) {
  const ordered = [...sessions].sort(byStartAsc);
  const periodLabel = ordered.length > 1
    ? `${formatSessionDate(ordered[0].date)} – ${formatSessionDate(ordered[ordered.length - 1].date)}`
    : formatSessionDate(ordered[0].date);
  const courseCodes = [...new Set(sessions.map((s) => s.code))];
  const courseLabel = courseCodes.length === 1
    ? `${sessions[0].course} (${sessions[0].code})`
    : `${courseCodes.length} class groups`;

  const items = [
    ['Class', courseLabel],
    ['Lecturer', LECTURER_NAME],
    ['Sessions', String(sessions.length)],
    ['Students', String(studentCount)],
    ['Period', periodLabel],
  ];

  return items.map(([label, value]) => `
    <div class="report-meta-item"><dt>${esc(label)}</dt><dd>${esc(value)}</dd></div>
  `).join('');
}

// ---- Main render ------------------------------------------------------

function renderReport() {
  currentReportSessions = getMatchingSessions();
  const hasSessions = currentReportSessions.length > 0;

  downloadCsvBtnEl.disabled = !hasSessions;
  printBtnEl.disabled = !hasSessions;

  if (!hasSessions) {
    reportPanelTitleEl.textContent = 'No sessions match these filters';
    reportPanelSubtitleEl.textContent = 'Try a wider date range or a different class. Only sessions that have been started appear here.';
    reportGeneratedNoteEl.hidden = true;
    reportMetaGridEl.hidden = true;
    reportMetaGridEl.innerHTML = '';
    reportChartsEl.innerHTML = '';
    behaviourSectionEl.hidden = true;
    behaviourChartsEl.innerHTML = '';
    studentSectionEl.hidden = true;
    appendixSectionEl.hidden = true;
    disclaimerEl.hidden = true;
    studentPaginationBarEl.innerHTML = '';
    suspiciousSectionEl.hidden = true;
    sessionListHeadingEl.hidden = true;
    reportSessionListEl.innerHTML = '';
    reportEmptyEl.hidden = false;
    statSessionsEl.textContent = '0';
    statSessionsNoteEl.textContent = describeFilters();
    statAvgEl.textContent = '–';
    statTotalEl.textContent = '–';
    statTotalNoteEl.textContent = 'Out of enrolled';
    statFlaggedEl.textContent = '0';
    syncNotes();
    return;
  }

  const totalPresent = currentReportSessions.reduce((sum, s) => sum + s.presentCount, 0);
  // Excused (MC / valid reason) is left out: attendance = counted present ÷ (enrolled − excused)
  const totalCapacity = currentReportSessions.reduce((sum, s) => sum + s.totalCount - (s.excusedCount || 0), 0);
  const avgPct = totalCapacity ? Math.round((totalPresent / totalCapacity) * 100) : 0;
  const flaggedCount = currentReportSessions.reduce((sum, s) => sum + s.flagged.length, 0);
  currentStudentRows = aggregateStudentAttendance(currentReportSessions);

  reportPanelTitleEl.textContent = `Report: ${describeFilters()}`;
  reportPanelSubtitleEl.textContent = `${currentReportSessions.length} session${currentReportSessions.length === 1 ? '' : 's'} included, newest first.`;
  reportGeneratedNoteEl.hidden = false;
  reportGeneratedNoteEl.textContent = `Generated ${new Date().toLocaleString(undefined, { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' })}`;

  reportMetaGridEl.hidden = false;
  reportMetaGridEl.innerHTML = buildReportMeta(currentReportSessions, currentStudentRows.length);

  reportChartsEl.innerHTML = buildCompositionChart(totalPresent, totalCapacity) + buildTrendChart(currentReportSessions);
  attachTrendChartInteractivity();

  behaviourSectionEl.hidden = false;
  behaviourChartsEl.innerHTML = buildBehaviourAnalysisSection(currentReportSessions);

  studentSectionEl.hidden = false;
  studentSectionNoteEl.textContent = `${currentStudentRows.length} student${currentStudentRows.length === 1 ? '' : 's'} across the included sessions. Excused sessions aren't counted; a flagged check-in still pending review counts as attended until you confirm it as fraud.`;
  studentChartEl.innerHTML = buildDistributionChart(currentStudentRows) + buildStudentChart(currentStudentRows);
  appendixSectionEl.hidden = false;
  applyStudentFilter();
  disclaimerEl.hidden = false;

  suspiciousSectionEl.hidden = false;
  suspiciousTableEl.innerHTML = buildSuspiciousTable(currentReportSessions);

  sessionListHeadingEl.hidden = false;
  reportEmptyEl.hidden = true;
  reportSessionListEl.innerHTML = [...currentReportSessions]
    .sort(byStartDesc)
    .map(renderSessionCard)
    .join('');

  statSessionsEl.textContent = String(currentReportSessions.length);
  statSessionsNoteEl.textContent = describeFilters();
  statAvgEl.textContent = `${avgPct}%`;
  // Counted present = present + pending review + marked normal + auto-resolved.
  const totalRecorded = currentReportSessions.reduce((sum, s) => sum + (s.recordedCount ?? s.presentCount), 0);
  const totalManual = currentReportSessions.reduce((sum, s) => sum + (s.manualCount || 0), 0);
  const totalExcused = currentReportSessions.reduce((sum, s) => sum + (s.excusedCount || 0), 0);
  const allFlags = currentReportSessions.flatMap((s) => s.flagged);
  const fraudCount = allFlags.filter((f) => f.outcome === 'rejected').length;
  const pendingCount = allFlags.filter((f) => f.outcome === 'pending').length;
  statTotalEl.textContent = `${totalPresent}/${totalCapacity}`;
  statTotalNoteEl.textContent = `${totalRecorded} check-ins recorded${totalManual ? ` (${totalManual} marked manually)` : ''}; not counted: ${fraudCount} confirmed fraud${totalExcused ? `, ${totalExcused} excused` : ''}${pendingCount ? `; ${pendingCount} pending review (counted until reviewed)` : ''}`;
  statFlaggedEl.textContent = String(flaggedCount);
  syncNotes();
}

// ---- Export: CSV ----

function csvEscape(value) {
  let str = String(value ?? '');
  if (/^[=+\-@]/.test(str)) str = `'${str}`; // stop spreadsheet formula injection
  return /[",\n]/.test(str) ? `"${str.replace(/"/g, '""')}"` : str;
}

function buildCsv() {
  const rows = [];
  rows.push(['Smart Attendance — Attendance Report']);
  rows.push(['Scope', describeFilters()]);
  rows.push(['Generated', new Date().toLocaleString()]);
  const notes = notesEl.value.trim();
  if (notes) rows.push(['Notes', notes]);
  rows.push([]);
  rows.push(['Date', 'Course', 'Code', 'Time', 'Venue', 'Counted present', 'Enrolled', 'Attendance %', 'Recorded check-ins', 'Behaviour flag count', 'Behaviour flags by review status']);

  [...currentReportSessions]
    .sort(byStartDesc)
    .forEach((s) => {
      const pct = s.totalCount ? Math.round((s.presentCount / s.totalCount) * 100) : 0;
      const behaviourFlags = s.flagged;
      const flaggedSummary = outcomeBreakdown(behaviourFlags);
      rows.push([
        s.date, s.course, s.code, s.time, s.venue,
        s.presentCount, s.totalCount, `${pct}%`, s.recordedCount ?? '', behaviourFlags.length, flaggedSummary,
      ]);
    });

  if (currentStudentRows.length > 0) {
    rows.push([]);
    rows.push(['Attendance by student']);
    rows.push(['Student', 'Student ID', 'Course', 'Code', 'Present', 'Absent', 'Excused', 'Attendance %', 'Behaviour flags']);
    [...currentStudentRows]
      .sort((a, b) => (a.rate === null ? 1 : b.rate === null ? -1 : a.rate - b.rate))
      .forEach((r) => {
        rows.push([
          r.name, r.studentId, r.course, r.code, r.presentCount, r.absentCount, r.excusedCount,
          r.rate === null ? 'Pending' : `${r.rate}%`, r.suspiciousCount,
        ]);
      });
  }

  const behaviourRows = collectBehaviourFlags(currentReportSessions);
  if (behaviourRows.length > 0) {
    const reviewStatusLabel = REVIEW_STATUS_LABEL;
    const outcomeLabel = OUTCOME_LABEL;
    rows.push([]);
    rows.push(['Behaviour flags']);
    rows.push(['Student', 'Student ID', 'Course', 'Code', 'Date', 'Session time', 'Check-in time', 'Indicators', 'Evidence', 'Review status', 'Outcome']);
    behaviourRows.forEach((f) => {
      rows.push([
        f.name, f.studentId, f.course, f.code, f.date, f.time, f.checkinTime,
        f.reasonTitle || 'Flagged at check-in',
        (f.evidence || []).join(' | '),
        reviewStatusLabel[f.outcome] || f.outcome, outcomeLabel[f.outcome] || '—',
      ]);
    });
  }

  rows.push([]);
  rows.push(['Note', disclaimerEl.textContent.replace(/\s+/g, ' ').trim()]);

  return rows.map((row) => row.map(csvEscape).join(',')).join('\n');
}

function downloadCsv() {
  if (currentReportSessions.length === 0) return;
  const csv = buildCsv();
  const blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' }); // BOM so Excel shows — and · correctly
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  const dateStamp = new Date().toISOString().slice(0, 10);
  a.href = url;
  a.download = `attendance-report_${dateStamp}.csv`;
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(url);
}

// ---- Wiring -----------------------------------------------------------

courseSelectEl.addEventListener('change', populateSessionOptions);
dateSelectEl.addEventListener('change', populateSessionOptions);

generateBtnEl.addEventListener('click', renderReport);
downloadCsvBtnEl.addEventListener('click', downloadCsv);

studentFilterEl.addEventListener('change', applyStudentFilter);

studentPaginationBarEl.addEventListener('change', (event) => {
  const sizeSelect = event.target.closest('#student-page-size');
  if (sizeSelect) {
    studentPageSize = Number(sizeSelect.value);
    studentCurrentPage = 1;
    renderStudentPage();
  }
});

studentPaginationBarEl.addEventListener('click', (event) => {
  if (event.target.closest('#student-prev-page-btn')) {
    studentCurrentPage = Math.max(1, studentCurrentPage - 1);
    renderStudentPage();
    return;
  }
  if (event.target.closest('#student-next-page-btn')) {
    studentCurrentPage += 1;
    renderStudentPage();
  }
});

printBtnEl.addEventListener('click', () => { syncNotes(); window.print(); });
notesEl.addEventListener('input', syncNotes);

window.addEventListener('beforeprint', () => {
  syncNotes();
  if (studentSortedRows.length > 0) studentTableEl.innerHTML = buildStudentTable(studentSortedRows);
});
window.addEventListener('afterprint', () => {
  if (studentSortedRows.length > 0) renderStudentPage();
});

populateCourseOptions();
populateDateOptions();
populateSessionOptions();
renderReport();
