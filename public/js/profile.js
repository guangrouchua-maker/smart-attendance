// Profile page: show/hide the contact-number and password forms, and
// "Show / Hide" buttons on the password fields.

(function () {
  const $ = (sel) => document.querySelector(sel);

  // ---- Contact number ----
  const editBtn = $('#edit-profile-btn');
  const contactForm = $('#profile-edit-form');
  const phoneView = $('#phone-view');

  function showContactForm(show) {
    contactForm.hidden = !show;
    phoneView.hidden = show;
    editBtn.hidden = show;
    if (show) $('#edit-phone').focus();
  }
  editBtn?.addEventListener('click', () => showContactForm(true));
  $('#cancel-profile-edit-btn')?.addEventListener('click', () => {
    contactForm.reset();
    showContactForm(false);
  });

  // ---- Password ----
  const passwordView = $('#password-view');
  const passwordForm = $('#password-edit-form');

  function showPasswordForm(show) {
    passwordForm.hidden = !show;
    passwordView.hidden = show;
    if (show) $('#current-password').focus();
  }
  $('#change-password-btn')?.addEventListener('click', () => showPasswordForm(true));
  $('#cancel-password-edit-btn')?.addEventListener('click', () => {
    passwordForm.reset();
    passwordForm.querySelectorAll('.field-error').forEach((el) => el.remove());
    showPasswordForm(false);
  });

  // New password and confirmation must match (checked before sending)
  const newPw = $('#new-password');
  const confirmPw = $('#confirm-password');
  // Live checklist of the password rules (the server checks the same rules)
  const RULES = {
    length: (v) => v.length >= 8,
    upper: (v) => /[A-Z]/.test(v),
    lower: (v) => /[a-z]/.test(v),
    number: (v) => /[0-9]/.test(v),
    symbol: (v) => /[^A-Za-z0-9\s]/.test(v),
    match: (v) => v.length > 0 && v === confirmPw.value,
  };

  function checkRules() {
    const v = newPw.value;
    let allMet = true;
    document.querySelectorAll('#password-checklist [data-rule]').forEach((li) => {
      const met = RULES[li.dataset.rule](v);
      li.classList.toggle('met', met);
      if (!met) allMet = false;
    });
    newPw.setCustomValidity(allMet || !v ? '' : 'Your new password doesn\'t meet all the requirements below.');
    confirmPw.setCustomValidity(confirmPw.value && confirmPw.value !== v ? "The new passwords don't match." : '');
  }
  newPw?.addEventListener('input', checkRules);
  confirmPw?.addEventListener('input', checkRules);

  document.querySelectorAll('.password-toggle-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const input = document.getElementById(btn.dataset.target);
      const reveal = input.type === 'password';
      input.type = reveal ? 'text' : 'password';
      btn.textContent = reveal ? 'Hide' : 'Show';
      btn.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
    });
  });
})();
