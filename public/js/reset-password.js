// Reset password page: live checklist of the password rules (the server checks the
// same rules) and Show/Hide buttons.

(function () {
  const pw = document.querySelector('#new-password');
  const confirmPw = document.querySelector('#confirm-password');
  const RULES = {
    length: (v) => v.length >= 8,
    upper: (v) => /[A-Z]/.test(v),
    lower: (v) => /[a-z]/.test(v),
    number: (v) => /[0-9]/.test(v),
    symbol: (v) => /[^A-Za-z0-9\s]/.test(v),
    match: (v) => v.length > 0 && v === confirmPw.value,
  };

  function check() {
    let allMet = true;
    document.querySelectorAll('#password-checklist [data-rule]').forEach((li) => {
      const met = RULES[li.dataset.rule](pw.value);
      li.classList.toggle('met', met);
      if (!met) allMet = false;
    });
    pw.setCustomValidity(allMet || !pw.value ? '' : "Your new password doesn't meet all the requirements.");
    confirmPw.setCustomValidity(confirmPw.value && confirmPw.value !== pw.value ? "The passwords don't match." : '');
  }
  pw.addEventListener('input', check);
  confirmPw.addEventListener('input', check);

  document.querySelectorAll('[data-toggle-target]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const input = document.getElementById(btn.dataset.toggleTarget);
      const reveal = input.type === 'password';
      input.type = reveal ? 'text' : 'password';
      btn.textContent = reveal ? 'Hide' : 'Show';
      btn.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
    });
  });
})();
