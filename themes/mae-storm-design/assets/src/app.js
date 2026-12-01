const skipLink = document.querySelector('.skip-link');
const content = document.getElementById('content');

skipLink?.addEventListener('click', () => {
  content?.focus({ preventScroll: true });
});
