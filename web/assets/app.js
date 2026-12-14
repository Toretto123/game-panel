document.querySelectorAll('[data-confirm]').forEach((button) => {
  button.form?.addEventListener('submit', (event) => {
    if (!window.confirm(button.dataset.confirm)) event.preventDefault();
  });
});
