// Small progressive enhancements – the app works without JavaScript.
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('form').forEach((form) => {
    form.addEventListener('submit', (event) => {
      // Forms with data-confirm ask before submitting (e.g. deleting an account).
      if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
        return;
      }
      const btn = form.querySelector('button[type="submit"]');
      if (btn && form.method.toLowerCase() === 'post') {
        btn.disabled = true;
        btn.classList.add('is-busy');
      }
    });
  });
});
