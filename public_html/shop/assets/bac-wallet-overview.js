import { i as react, t as jsxRuntime } from './react-BXM82Vr3.js';
import { n as Link } from './router-Dk8Vd9mm.js';
import { j as request, u as useI18n } from './index-BmIxVlxY.js';

const { useEffect, useState } = react();
const { jsx, jsxs } = jsxRuntime();
const receiptKinds = new Set(['deposit', 'withdrawal', 'transfer', 'order']);

function formatTime(value, zone) {
  try {
    return new Intl.DateTimeFormat(undefined, {
      dateStyle: 'medium', timeStyle: 'short', timeZone: zone,
    }).format(new Date(value));
  } catch { return ''; }
}

function helpUrl(row) {
  const origin = location.hostname === '127.0.0.1' || location.hostname === 'localhost'
    ? location.protocol + '//' + location.hostname + ':8137'
    : 'https://battleasia.gg';
  const url = new URL('/user/support/tickets/new', origin);
  url.searchParams.set('category', 'wallet');
  if (receiptKinds.has(row.kind)) {
    url.searchParams.set('linkedType', row.kind);
    url.searchParams.set('linkedId', row.id);
  } else if (row.kind === 'game' || row.kind === 'reward') {
    url.searchParams.set('linkedType', 'transaction');
    url.searchParams.set('linkedId', row.id);
  }
  if (row.reference) url.searchParams.set('subject', 'Help with ' + row.reference);
  return url.href;
}

export function BacWalletOverview({ balance }) {
  const { t } = useI18n();
  const label = (key, fallback) => {
    const translated = t(key);
    return translated === key ? fallback : translated;
  };
  const [state, setState] = useState({ data: null, error: false });

  useEffect(() => {
    const controller = new AbortController();
    request('/api/v2/wallet/summary?recent=3', { signal: controller.signal })
      .then(result => {
        const data = result.data ?? result;
        if (!controller.signal.aborted) setState({ data, error: false });
      })
      .catch(() => {
        if (!controller.signal.aborted) setState(current => ({ ...current, error: true }));
      });
    return () => controller.abort();
  }, [balance]);

  const formatter = new Intl.NumberFormat(undefined, {
    minimumFractionDigits: 2, maximumFractionDigits: 2,
  });
  const amount = balance ?? state.data?.balance;
  const rows = state.data?.recent ?? [];
  const activity = rows.length
    ? jsx('ul', {
      className: 'bac-shop-activity-list',
      children: rows.map(row => jsxs('li', {
        children: [
          jsxs('div', {
            children: [
              jsx('strong', { children: row.title }),
              jsx('small', {
                children: [row.reference, formatTime(row.createdAt, state.data.timezone),
                  row.status && label('m06.status.' + row.status, row.status)].filter(Boolean).join(' · '),
              }),
            ],
          }),
          jsxs('div', {
            className: 'bac-shop-activity-right',
            children: [
              jsx('strong', {
                className: row.direction === 'in' ? 'is-credit' : '',
                children: (row.direction === 'in' ? '+' : '−') + formatter.format(Math.abs(Number(row.amountBac) || 0)),
              }),
              row.receipt && receiptKinds.has(row.kind)
                ? jsx(Link, {
                  to: '/user/wallet/receipt/' + row.kind + '/' + encodeURIComponent(row.id),
                  children: label('m06.glance.receipt', 'Receipt'),
                })
                : jsx('a', { href: helpUrl(row), children: label('m06.getHelp', 'Get help') }),
            ],
          }),
        ],
      }, row.key ?? row.kind + '-' + row.id)),
    })
    : jsx('p', {
      role: 'status',
      children: state.error ? label('m06.glance.fail', 'Recent activity is unavailable. You can still open your wallet history.')
        : state.data ? label('m06.glance.none', 'No wallet activity yet.')
          : label('common.loading', 'Loading recent activity…'),
    });

  return jsxs('section', {
    className: 'bac-shop-overview',
    'aria-label': label('m06.glance.title', 'BAC wallet overview'),
    children: [
      jsxs('div', {
        className: 'bac-shop-exact',
        children: [
          jsx('h2', { children: label('m06.glance.balance', 'Exact balance') }),
          jsxs('div', {
            className: 'bac-shop-balance-value',
            children: [
              jsx('img', { src: '/assets/bac-coin.webp', width: 34, height: 34, alt: '' }),
              jsx('span', { children: amount == null ? '—' : formatter.format(amount) }),
              jsx('small', { children: 'BAC' }),
            ],
          }),
          jsxs('div', {
            className: 'bac-shop-actions',
            children: [
              jsx('a', { href: '#bac-packages', children: label('m06.glance.deposit', 'Buy BAC') }),
              jsx(Link, { to: '/user/wallet?withdraw=1', children: label('m06.glance.withdraw', 'Withdraw') }),
              jsx(Link, { to: '/user/transfer', children: label('m06.glance.transfer', 'Send BAC') }),
            ],
          }),
        ],
      }),
      jsxs('div', {
        className: 'bac-shop-activity',
        children: [
          jsxs('div', {
            className: 'bac-shop-activity-head',
            children: [
              jsx('h2', { children: label('m06.glance.recent', 'Recent activity') }),
              jsx(Link, { to: '/user/wallet?tab=history', children: label('m06.glance.all', 'Full history') }),
            ],
          }),
          activity,
        ],
      }),
    ],
  });
}
