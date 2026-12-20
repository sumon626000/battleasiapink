(() => {
  const id = 'ba-display-mode';
  const sun = '<circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/>';
  const moon = '<path d="M20.9 13A9 9 0 0 1 11 3.1 9 9 0 1 0 20.9 13Z"/>';
  const selectors = [
    '.ar-nav-right', '.ash-right', '.aa-top-right', '.lg-nav-right', '.ops-tools',
    '.admin-top .admin-tools', '.admin-top', '.shop-top', '.ops-top',
    '.aauth-top', '.ar-nav-in', '.ash-hud-in', '.lg-nav-in', '#root header',
  ];

  function start() {
    if (document.getElementById(id)) return;
    const button = document.createElement('button');
    button.id = id;
    button.type = 'button';
    button.className = 'ba-header-mode';
    const fallback = document.createElement('header');
    fallback.className = 'ba-mode-header';

    function update() {
      const dark = document.documentElement.dataset.theme === 'dark';
      const label = dark ? 'Switch to light mode' : 'Switch to dark mode';
      button.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (dark ? sun : moon) + '</svg>';
      button.setAttribute('aria-label', label);
      button.setAttribute('aria-pressed', String(dark));
      button.title = label;
    }

    button.addEventListener('click', () => {
      const theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
      document.documentElement.dataset.theme = theme;
      try {
        localStorage.setItem('ba-theme', theme);
        localStorage.setItem('ba-theme-v', '2');
        const shared = location.hostname === 'battleasia.gg' || location.hostname.endsWith('.battleasia.gg');
        document.cookie = 'ba-theme=' + theme + '; Path=/; Max-Age=31536000; SameSite=Lax' + (shared ? '; Domain=.battleasia.gg' : '');
      } catch {}
      document.querySelector('meta[name="theme-color"]')?.setAttribute('content', theme === 'dark' ? '#0e0f14' : '#f7f8fb');
    });

    function mount() {
      const homeButton = document.querySelector('.arena-page .ba-header-mode:not(#ba-display-mode)');
      button.hidden = Boolean(homeButton?.getClientRects().length);
      if (button.hidden) {
        if (button.parentElement !== document.body) document.body.append(button);
        fallback.remove();
        return;
      }
      const header = selectors.flatMap(selector => [...document.querySelectorAll(selector)])
        .find(node => node.getClientRects().length);
      if (header) {
        if (button.parentElement !== header) {
          const anchor = [...header.children].find(child => child.matches('.locale-select,.locale-btn,.lg-lang,.lang,.nav-burger,.shop-top-tools'));
          header.insertBefore(button, anchor || null);
        }
        fallback.remove();
      } else if (/^\/user(?:\/|$)/.test(location.pathname)) {
        // The player shell mounts asynchronously on refresh.
        button.remove();
        fallback.remove();
      } else {
        if (!fallback.isConnected) document.body.prepend(fallback);
        if (button.parentElement !== fallback) fallback.append(button);
      }
    }

    new MutationObserver(update).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    let queued = false;
    new MutationObserver(() => {
      if (queued) return;
      queued = true;
      requestAnimationFrame(() => {
        queued = false;
        mount();
      });
    }).observe(document.getElementById('root'), { childList: true, subtree: true });
    window.addEventListener('resize', mount);
    update();
    mount();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
