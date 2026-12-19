/* Ideafluxstudio_crm — Theme & Appearance Manager */
(function () {
  const html = document.documentElement;
  const saved = html.getAttribute('data-theme') || 'light';

  function applyResolvedTheme(mode) {
    let resolved = mode;
    if (mode === 'system') {
      resolved = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }
    html.setAttribute('data-theme', resolved);
    html.setAttribute('data-theme-mode', mode);
  }

  applyResolvedTheme(saved);

  if (window.matchMedia) {
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
      if (html.getAttribute('data-theme-mode') === 'system') {
        applyResolvedTheme('system');
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    const toggleBtn = document.getElementById('themeToggleBtn');
    if (toggleBtn) {
      toggleBtn.addEventListener('click', function () {
        const current = html.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
        const next = current === 'dark' ? 'light' : 'dark';
        applyResolvedTheme(next);
        if (window.YBT && window.YBT.postJson) {
          window.YBT.postJson('api/preferences.php', { key: 'theme_mode', value: next }).catch(function () {});
        }
        window.dispatchEvent(new CustomEvent('ybt:theme-changed', { detail: { theme: next } }));
      });
    }
  });
})();
