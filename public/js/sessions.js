
(function () {
  const deleteDialog = document.querySelector('#delete-dialog');
  const cancelDialog = document.querySelector('#cancel-dialog');
  const reasonSelect = document.querySelector('#cancel-reason-select');
  const reasonOther = document.querySelector('#cancel-reason-other');
  const reasonHidden = document.querySelector('#cancel-reason');

  document.addEventListener('click', (event) => {
    const btn = event.target.closest('[data-dialog]');
    if (btn) {
      const dialog = btn.dataset.dialog === 'delete' ? deleteDialog : cancelDialog;
      dialog.querySelector('form').action = btn.dataset.url;
      dialog.querySelector('[data-slot="label"]').textContent = btn.dataset.label;
      if (dialog === cancelDialog) {
        reasonSelect.value = '';
        reasonOther.value = '';
        reasonOther.hidden = true;
      }
      dialog.showModal();
      return;
    }
    const close = event.target.closest('[data-close]');
    if (close) close.closest('dialog').close();
  });

  reasonSelect.addEventListener('change', () => {
    const other = reasonSelect.value === 'other';
    reasonOther.hidden = !other;
    reasonOther.required = other;
    if (other) reasonOther.focus();
  });

  cancelDialog.querySelector('form').addEventListener('submit', () => {
    reasonHidden.value = reasonSelect.value === 'other' ? reasonOther.value.trim() : reasonSelect.value;
  });
})();
