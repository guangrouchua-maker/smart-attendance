document.querySelector('[data-password-toggle]')?.addEventListener('click', function () {
  const input = document.querySelector('#password');
  const reveal = input.type === 'password';
  input.type = reveal ? 'text' : 'password';
  this.textContent = reveal ? 'Hide' : 'Show';
  this.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
});

document.querySelector('[data-menu-toggle]')?.addEventListener('click', function () {
  const menu = document.querySelector('#mobile-menu');
  const expanded = this.getAttribute('aria-expanded') === 'true';
  this.setAttribute('aria-expanded', String(!expanded));
  menu.classList.toggle('open', !expanded);
});
