import { i as react, t as jsxRuntime } from './react-BXM82Vr3.js';
import { c as useLocation } from './router-CCmAQPnP.js';
import { m as shopLink } from './index-TJeaGhiq.js';

const { useEffect } = react();
const { jsx } = jsxRuntime();
const legacyWalletPaths = new Set(['/user/wallet', '/user/shop/wallet', '/user/account/wallet']);

function targetPath(pathname, search, hash) {
  const path = pathname.replace(/\/+$/, '');
  const incoming = new URLSearchParams(search);
  if (path === '/user/account/my-orders') return '/user/wallet?tab=history';
  if (path === '/user/transfer') return '/user/transfer';
  if (path === '/user/withdrawal' || (legacyWalletPaths.has(path) && incoming.get('withdraw') === '1')) {
    return '/user/wallet?withdraw=1';
  }
  if (legacyWalletPaths.has(path)) {
    return incoming.get('tab') === 'history' || hash === '#history' ? '/user/wallet?tab=history' : '/user/wallet';
  }
  if (/^\/user\/wallet\/receipt\/(deposit|withdrawal|transfer|order)\/[a-z0-9-]+$/i.test(path)) return path;
  return null;
}

function shopOrigin() {
  const { hostname, protocol } = window.location;
  return hostname === 'localhost' || hostname === '127.0.0.1'
    ? protocol + '//' + hostname + ':8138'
    : 'https://shop.battleasia.gg';
}

export function bacShopUrl(path) {
  // Reuse the existing sign-in handoff and theme/locale context.
  const url = new URL(shopLink(path));
  return shopOrigin() + url.pathname + url.search + url.hash;
}

export function PlayerFinanceBoundary({ children }) {
  const { pathname, search, hash } = useLocation();
  const target = targetPath(pathname, search, hash);
  useEffect(() => {
    if (target) window.location.replace(bacShopUrl(target));
  }, [target]);

  if (!target) return children;
  return jsx('main', {
    className: 'play-main',
    children: jsx('a', {
      className: 'aa-btn aa-btn--primary',
      href: shopOrigin() + target,
      children: 'Continue to BAC Shop',
    }),
  });
}
