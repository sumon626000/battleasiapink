/* Live landing facts, kept outside the compiled app so they can follow the public API. */
(() => {
  const formatter = new Intl.NumberFormat(document.documentElement.lang || 'en');
  let facts = null;
  let nextRefresh = 0;

  const number = value => Number.isFinite(Number(value)) ? Number(value) : 0;
  const futureTime = value => {
    const time = typeof value === 'number' ? value : Date.parse(value || '');
    return Number.isFinite(time) && time > Date.now() ? time : null;
  };
  const text = (tag, className, value) => {
    const node = document.createElement(tag);
    node.className = className;
    node.textContent = value;
    return node;
  };
  const iconPaths = {
    players: ['M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2', 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8', 'M22 21v-2a4 4 0 0 0-3-3.87', 'M16 3.13a4 4 0 0 1 0 7.75'],
    matches: ['M2 9h20v6H2z', 'M7 9V6a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v3', 'M7 15v3a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2v-3', 'M12 9v6'],
    payouts: ['M12 2v20', 'M17 5.5c-1.1-.9-2.7-1.5-5-1.5-3.3 0-5 1.2-5 3.5 0 5.3 10 2.2 10 7.5 0 2.3-1.7 3.5-5 3.5-2.3 0-4-.6-5.2-1.7'],
    live: ['M12 12h.01', 'M8.5 8.5a5 5 0 0 0 0 7', 'M15.5 8.5a5 5 0 0 1 0 7', 'M5.5 5.5a9 9 0 0 0 0 13', 'M18.5 5.5a9 9 0 0 1 0 13'],
    tournaments: ['M8 21h8', 'M12 17v4', 'M7 4h10v6a5 5 0 0 1-10 0V4Z', 'M7 6H4v2a4 4 0 0 0 4 4', 'M17 6h3v2a4 4 0 0 1-4 4'],
    completed: ['M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20Z', 'm7.5 12 3 3 6-6'],
    games: ['M6 12h4', 'M8 10v4', 'M15 11h.01', 'M18 13h.01', 'M7 5h10a5 5 0 0 1 4.8 3.6l1.1 6.1a3 3 0 0 1-4.7 3l-2.1-1.6H7.9l-2.1 1.6a3 3 0 0 1-4.7-3l1.1-6.1A5 5 0 0 1 7 5Z']
  };
  const icon = name => {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '1.8');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    for (const d of iconPaths[name] || []) {
      const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
      path.setAttribute('d', d);
      svg.append(path);
    }
    const badge = document.createElement('span');
    badge.className = `premium-stat-icon premium-stat-icon--${name}`;
    badge.append(svg);
    return badge;
  };
  const fact = (value, label, iconName) => {
    const item = document.createElement('div');
    item.className = 'premium-stat';
    item.append(icon(iconName), text('strong', '', value), text('span', '', label));
    return item;
  };
  const prize = matches => {
    const seen = new Set();
    return matches.reduce((sum, match) => {
      const id = String(match.id || '');
      if (!id || seen.has(id)) return sum;
      seen.add(id);
      return sum + number(match.prizeEstimate);
    }, 0);
  };
  const render = () => {
    if (!facts) return;
    const hero = document.querySelector('.arena-page .ar-hero');
    const cta = hero?.querySelector('.ar-cta-row');
    const art = hero?.querySelector('.ar-hero-art');
    const oldStatus = hero?.querySelector('.ar-eyebrow-timer');
    const pulse = document.querySelector('.arena-page #pulse');
    if (!hero || !cta || !art || !oldStatus) return;

    let status = hero.querySelector('.premium-match-status');
    if (!status) {
      status = document.createElement('a');
      status.className = 'premium-match-status';
      status.href = '/user/play';
      status.setAttribute('aria-label', 'Browse matches');
    }
    const remaining = facts.nextAt ? Math.max(0, facts.nextAt - Date.now()) : 0;
    if (remaining > 0) {
      const hours = Math.floor(remaining / 3600000);
      const minutes = Math.floor(remaining / 60000) % 60;
      const seconds = Math.floor(remaining / 1000) % 60;
      status.innerHTML = '<span class="premium-status-dot"></span><span>Next match starts in</span><strong class="premium-countdown"></strong>';
      status.querySelector('strong').textContent = [hours, minutes, seconds].map(value => String(value).padStart(2, '0')).join(':');
      status.setAttribute('aria-label', `Next match starts in ${hours} hours ${minutes} minutes`);
    } else {
      status.innerHTML = '<span class="premium-status-dot"></span><span>Ready to play</span><strong></strong>';
      status.querySelector('strong').textContent = `${formatter.format(facts.open)} open rooms`;
      status.setAttribute('aria-label', `${facts.open} open rooms. Browse matches`);
    }
    if (oldStatus.nextElementSibling !== status) oldStatus.after(status);

    let stats = hero.querySelector('.premium-hero-stats');
    if (!stats) {
      stats = document.createElement('div');
      stats.className = 'premium-hero-stats';
      stats.setAttribute('aria-label', 'Arena statistics');
    }
    const signature = `${facts.players}|${facts.open}|${facts.payouts}`;
    if (stats.dataset.signature !== signature) {
      stats.replaceChildren(
        fact(formatter.format(facts.players), 'Players', 'players'),
        fact(formatter.format(facts.open), 'Open matches', 'matches'),
        fact(`${formatter.format(facts.payouts)} BAC`, 'Total payouts', 'payouts')
      );
      stats.dataset.signature = signature;
    }
    if (cta.nextElementSibling !== stats) cta.after(stats);

    let prizeCard = art.querySelector('.premium-prize-card');
    if (!prizeCard) {
      prizeCard = document.createElement('div');
      prizeCard.className = 'premium-prize-card';
      prizeCard.setAttribute('aria-label', 'Current prize pool');
      prizeCard.append(text('span', '', 'CURRENT PRIZE POOL'), text('strong', '', ''));
    }
    prizeCard.querySelector('strong').textContent = `${formatter.format(facts.prize)} BAC`;
    if (prizeCard.parentElement !== art) art.append(prizeCard);

    const oldTiles = pulse?.querySelector('.as-tiles');
    if (oldTiles) {
      let grid = pulse.querySelector('.premium-pulse-grid');
      if (!grid) {
        grid = document.createElement('div');
        grid.className = 'premium-pulse-grid';
        grid.setAttribute('aria-label', 'Arena activity');
      }
      const pulseSignature = `${facts.live}|${facts.tournaments}|${facts.completed}|${facts.games}`;
      if (grid.dataset.signature !== pulseSignature) {
        grid.replaceChildren(
          fact(formatter.format(facts.live), 'Live matches', 'live'),
          fact(formatter.format(facts.tournaments), 'Tournament rooms', 'tournaments'),
          fact(formatter.format(facts.completed), 'Completed matches', 'completed'),
          fact(formatter.format(facts.games), 'Game arenas', 'games')
        );
        grid.dataset.signature = pulseSignature;
      }
      if (oldTiles.nextElementSibling !== grid) oldTiles.after(grid);
    }
  };

  const refresh = async () => {
    if (Date.now() < nextRefresh) return;
    nextRefresh = Date.now() + 30000;
    try {
      const response = await fetch('/api/v3/public/dashboard', { credentials: 'same-origin' });
      if (!response.ok) return;
      const payload = (await response.json()).data || {};
      const platform = payload.platform || {};
      const matches = [...(payload.highPrizeMatches || []), ...(payload.ongoingMatches || [])];
      const futureMatches = matches.map(match => futureTime(match.matchSchedule)).filter(Boolean);
      facts = {
        players: number(payload.totalPlayers),
        open: number(platform.openMatches),
        online: number(platform.onlineUsers),
        todayJoins: number(platform.todayJoinedUsers),
        prize: prize(matches),
        payouts: number(platform.totalWinnings),
        live: number(platform.activeMatches),
        tournaments: number(platform.activeMatches) + number(platform.openMatches),
        completed: number(platform.processedMatches),
        games: new Set([...Object.keys(payload.liveCountByGame || {}), ...Object.keys(payload.upcomingCountByGame || {})]).size,
        nextAt: futureTime(platform.nextTournamentAt) || (futureMatches.length ? Math.min(...futureMatches) : null)
      };
      render();
    } catch { /* Keep the normal landing page when public stats are unavailable. */ }
  };

  const observer = new MutationObserver(() => {
    if (!facts) return;
    if (!document.querySelector('.arena-page .premium-hero-stats')) render();
  });
  observer.observe(document.getElementById('root') || document.body, { childList: true, subtree: true });
  setInterval(() => { if (facts) render(); refresh(); }, 1000);
  refresh();
})();
