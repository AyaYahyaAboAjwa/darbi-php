// Loaded before the page is drawn, so dark mode never flashes white.
(function () {
  var theme = null;
  try { theme = localStorage.getItem('darbi-theme'); } catch (e) {}
  if (theme !== 'dark' && theme !== 'light') theme = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  document.documentElement.dataset.theme = theme;
})();
