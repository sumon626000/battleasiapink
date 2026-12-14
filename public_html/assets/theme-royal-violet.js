// Pin the player site's campaign palette without changing account preferences.
import { c as themeTokens } from './theme-CfIzZK-Z.js?helpers=1';

const violet = Object.freeze({
  key: 'violet',
  name: 'Royal Violet',
  primary: '#7a2bf5',
  primary2: '#9b30e8',
  primary3: '#b388ff',
  accent: '#b04cf2',
  highlight: '#efe6ff',
  border: '#7a2bf5',
});
const themes = Object.freeze([violet]);
const config = Object.freeze({
  enabled: false,
  defaultTheme: violet.key,
  allowGuestChoice: false,
  themes,
});
const themeEvent = 'ba-theme-color';

function getConfig() { return config; }
function activeColor() { return violet.key; }
function availableThemes() { return themes; }
function syncUserColor() {}
async function selectColor() { return { saved: false, error: 'disabled' }; }

function readMode() {
  try {
    const stored = localStorage.getItem('ba-theme');
    if (stored === 'light' || stored === 'dark') return stored;
  } catch {}
  return document.cookie.match(/(?:^|; )ba-theme=(light|dark)(?:;|$)/)?.[1] || 'light';
}

function initialize() {
  const url = new URL(location.href);
  const requested = url.searchParams.get('ba_theme');
  const mode = requested === 'light' || requested === 'dark' ? requested : readMode();
  for (const key of ['ba_accent', 'ba_color', 'ba_theme']) url.searchParams.delete(key);
  if (url.href !== location.href) history.replaceState(null, '', url.pathname + url.search + url.hash);

  document.documentElement.dataset.themeColor = violet.key;
  document.documentElement.dataset.accent = violet.key;
  document.documentElement.dataset.theme = mode;
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', mode === 'dark' ? '#0E0F14' : '#F7F8FB');
  try {
    localStorage.setItem('ba-theme', mode);
    const domain = location.hostname === 'battleasia.gg' || location.hostname.endsWith('.battleasia.gg')
      ? '; Domain=.battleasia.gg' : '';
    document.cookie = 'ba-theme=' + mode + '; Path=/; Max-Age=31536000; SameSite=Lax' + domain;
  } catch {}
  window.dispatchEvent(new CustomEvent(themeEvent, { detail: violet.key }));
}

function themedUrl(value) {
  try {
    const url = new URL(value, location.origin);
    url.searchParams.set('ba_accent', violet.key);
    url.searchParams.set('ba_theme', readMode());
    return url.toString();
  } catch {
    return value;
  }
}

export {
  getConfig as a, themeTokens as c, activeColor as i, themedUrl as l,
  initialize as n, syncUserColor as o, selectColor as r, availableThemes as s, themeEvent as t,
};
