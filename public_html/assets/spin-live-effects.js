import { i as react, t as jsxRuntime } from './react-BXM82Vr3.js';
import { Y as useI18n } from './index-TJeaGhiq.js';
import { s as translate } from './LevelBadge-CgZUab9E.js';

const { useEffect, useRef, useState } = react();
const { jsx, jsxs } = jsxRuntime();

function readSeconds(deadline, now) {
  return Math.max(0, Math.ceil((deadline - now) / 1000));
}

function displayTime(seconds) {
  return [Math.floor(seconds / 3600), Math.floor(seconds / 60) % 60, seconds % 60]
    .map(part => String(part).padStart(2, '0')).join(':');
}

export function SpinCountdown({ state, busy, onRefresh }) {
  const { t } = useI18n();
  const start = Date.parse(state.serverTime);
  const deadline = Date.parse(state.nextGrantAt);
  const full = state.queue.count >= state.queue.cap;
  const [seconds, setSeconds] = useState(() => readSeconds(deadline, Number.isFinite(start) ? start : Date.now()));
  const controls = useRef({ onRefresh, busy });
  const refreshed = useRef(null);
  controls.current = { onRefresh, busy };

  useEffect(() => {
    if (!Number.isFinite(deadline) || full) return;
    const anchor = performance.now();
    const serverNow = Number.isFinite(start) ? start : Date.now();
    const tick = () => {
      const remaining = readSeconds(deadline, serverNow + performance.now() - anchor);
      setSeconds(remaining);
      if (remaining === 0 && !controls.current.busy && refreshed.current !== deadline) {
        refreshed.current = deadline;
        controls.current.onRefresh?.();
      }
    };
    tick();
    const interval = window.setInterval(tick, 250);
    return () => window.clearInterval(interval);
  }, [deadline, start, full]);

  if (!Number.isFinite(deadline) || !state.enabled) return null;
  return jsxs('p', {
    className: 'spp-countdown',
    children: [
      jsx('span', { className: 'spp-countdown-dot', 'aria-hidden': 'true' }),
      jsx('span', {
        children: full
          ? translate(t, 'spin.queueFull', 'Use a queued spin to make room for the next one.')
          : translate(t, 'spin.nextIn', 'Next free spin in'),
      }),
      full ? null : jsx('span', {
        className: 'spp-countdown-time',
        role: 'timer',
        'aria-live': 'off',
        children: displayTime(seconds),
      }),
    ],
  });
}

function hudBalanceTarget() {
  for (const element of document.querySelectorAll('.ash-hud .ash-bal-coin, .ash-hud .ash-bal')) {
    const rect = element.getBoundingClientRect();
    if (rect.width && rect.height && rect.top >= 0 && rect.left >= 0 && rect.right <= innerWidth) {
      return { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 };
    }
  }
  return null;
}

export async function playSpinCredit(result, source) {
  if (!source || result.reward?.type !== 'bac' || !(result.reward.amount > 0)
      || document.documentElement.dataset.motion === 'off'
      || window.matchMedia('(prefers-reduced-motion: reduce)').matches
      || typeof Element.prototype.animate !== 'function') return;

  const rect = source.getBoundingClientRect();
  if (!rect.width || !rect.height) return;
  const start = { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 };
  const target = hudBalanceTarget() ?? { x: innerWidth - 58, y: 45 };
  const layer = document.createElement('div');
  layer.className = 'spw-credit-layer';
  layer.setAttribute('aria-hidden', 'true');
  document.body.append(layer);

  try {
    const animations = [-1, 0, 1].map((offset, index) => {
      const coin = document.createElement('img');
      coin.className = 'spw-credit-coin';
      coin.src = '/assets/bac-coin.webp';
      coin.alt = '';
      coin.style.left = start.x + 'px';
      coin.style.top = start.y + 'px';
      layer.append(coin);

      const dx = target.x - start.x;
      const dy = target.y - start.y;
      const move = (x, y, scale, rotate) => 'translate(-50%, -50%) translate(' + x + 'px, ' + y + 'px) scale(' + scale + ') rotate(' + rotate + 'deg)';
      return coin.animate([
        { transform: move(0, 0, .8, 0), opacity: 0 },
        { transform: move(dx * .16 + offset * 25, dy * .25 - 24, 1.1, offset * 20), opacity: 1, offset: .26 },
        { transform: move(dx, dy, .46, offset * 150), opacity: .95, offset: .91 },
        { transform: move(dx, dy, .2, offset * 180), opacity: 0 },
      ], { duration: 595, delay: index * 52, easing: 'ease-in-out', fill: 'both' }).finished;
    });
    await Promise.allSettled(animations);

    const reward = document.createElement('span');
    reward.className = 'spw-credit-badge';
    reward.textContent = '+' + new Intl.NumberFormat().format(result.reward.amount) + ' BAC';
    reward.style.left = Math.min(innerWidth - 52, Math.max(52, target.x)) + 'px';
    reward.style.top = Math.max(20, target.y) + 'px';
    layer.append(reward);
    reward.animate([
      { transform: 'translate(-50%, -35%) scale(.75)', opacity: 0 },
      { transform: 'translate(-50%, -60%) scale(1)', opacity: 1, offset: .25 },
      { transform: 'translate(-50%, -110%) scale(.95)', opacity: 0 },
    ], { duration: 620, easing: 'ease-out' }).finished.then(() => layer.remove(), () => layer.remove());
  } catch {
    layer.remove();
  }
}
