
const records = JSON.parse(document.querySelector('#history-data').textContent);

const STATUS_LABEL = {
  present: 'Present',
  absent: 'Absent',
  excused: 'Excused',
  pending: 'Checked in',
  awaiting: 'Not checked in',
  cancelled: 'Cancelled',
};

function esc(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

const tabButtons = document.querySelectorAll('.filter-tab');
const courseSelect = document.querySelector('#course-filter');
const searchInput = document.querySelector('#search-input');
const rowsEl = document.querySelector('#history-rows');
const emptyEl = document.querySelector('#history-empty-state');
const paginationBarEl = document.querySelector('#pagination-bar');
const tabCountEls = {
  all: document.querySelector('#tab-count-all'),
  present: document.querySelector('#tab-count-present'),
  absent: document.querySelector('#tab-count-absent'),
  excused: document.querySelector('#tab-count-excused'),
};

let currentTab = 'all'; // all | present | absent | excused
let currentCourse = 'all';
let searchQuery = '';
let pageSize = 10;
let currentPage = 1;

function matchesCourseAndSearch(record) {
  if (currentCourse !== 'all' && String(record.groupId) !== currentCourse) return false;
  if (!searchQuery) return true;
  const q = searchQuery.trim().toLowerCase();
  if (!q) return true;
  return (
    record.course.toLowerCase().includes(q) ||
    record.code.toLowerCase().includes(q) ||
    record.dateLabel.toLowerCase().includes(q) ||
    record.day.toLowerCase().includes(q)
  );
}

function getScopedRecords() {
  return records.filter(matchesCourseAndSearch);
}

function getFilteredRecords() {
  const scoped = getScopedRecords();
  if (currentTab === 'all') return scoped;
  return scoped.filter((r) => r.status === currentTab);
}

function recordRowHtml(r) {
  const noteClass = r.status === 'absent' ? 'history-reason' : 'history-note';
  return `
    <div class="table-row history-row">
      <span class="h-date">${esc(r.dateLabel)}<small>${esc(r.day)}, ${esc(r.time.split(' – ')[0])}</small></span>
      <span class="h-class"><strong>${esc(r.course)}</strong><small>${esc(r.code)} · ${esc(r.type)} · ${esc(r.venue)}</small></span>
      <span class="h-status status ${esc(r.status)}">${STATUS_LABEL[r.status] || esc(r.status)}</span>
      ${r.note ? `<p class="${noteClass}">${esc(r.note)}</p>` : ''}
    </div>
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
    <span class="page-range">${startIdx}–${endIdx} of ${totalCount}</span>
    <div class="page-nav">
      <button type="button" id="prev-page-btn" ${currentPage <= 1 ? 'disabled' : ''}>← Prev</button>
      <span id="page-indicator">Page ${currentPage} of ${totalPages}</span>
      <button type="button" id="next-page-btn" ${currentPage >= totalPages ? 'disabled' : ''}>Next →</button>
    </div>
  `;
}

function render() {
  const scoped = getScopedRecords();
  tabCountEls.all.textContent = scoped.length;
  tabCountEls.present.textContent = scoped.filter((r) => r.status === 'present').length;
  tabCountEls.absent.textContent = scoped.filter((r) => r.status === 'absent').length;
  tabCountEls.excused.textContent = scoped.filter((r) => r.status === 'excused').length;

  const filtered = getFilteredRecords();
  const totalPages = Math.max(1, Math.ceil(filtered.length / pageSize));
  if (currentPage > totalPages) currentPage = totalPages;
  if (currentPage < 1) currentPage = 1;

  if (filtered.length === 0) {
    rowsEl.innerHTML = '';
    emptyEl.hidden = false;
    emptyEl.textContent = searchQuery || currentCourse !== 'all'
      ? 'No records match your filters.'
      : (currentTab === 'all' ? 'No classes have been held yet this semester.' : 'No classes in this category.');
    paginationBarEl.innerHTML = '';
    return;
  }

  emptyEl.hidden = true;
  const startIdx = (currentPage - 1) * pageSize;
  const pageItems = filtered.slice(startIdx, startIdx + pageSize);
  rowsEl.innerHTML = pageItems.map(recordRowHtml).join('');
  renderPaginationBar(filtered.length, totalPages);
}

tabButtons.forEach((tab) => {
  tab.addEventListener('click', () => {
    tabButtons.forEach((t) => t.classList.remove('active'));
    tab.classList.add('active');
    currentTab = tab.dataset.tab;
    currentPage = 1;
    render();
  });
});

courseSelect.addEventListener('change', () => {
  currentCourse = courseSelect.value;
  currentPage = 1;
  render();
});

searchInput.addEventListener('input', () => {
  searchQuery = searchInput.value;
  currentPage = 1;
  render();
});

paginationBarEl.addEventListener('change', (event) => {
  const sizeSelect = event.target.closest('#page-size');
  if (sizeSelect) {
    pageSize = Number(sizeSelect.value);
    currentPage = 1;
    render();
  }
});

paginationBarEl.addEventListener('click', (event) => {
  if (event.target.closest('#prev-page-btn')) {
    currentPage = Math.max(1, currentPage - 1);
    render();
    return;
  }
  if (event.target.closest('#next-page-btn')) {
    currentPage += 1;
    render();
  }
});

render();
