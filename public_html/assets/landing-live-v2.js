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
  const fact = (value, label) => {
    const item = document.createElement('div');
    item.className = 'premium-stat';
    item.append(text('strong', '', value), text('span', '', label));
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
        fact(formatter.format(facts.players), 'Players'),
        fact(formatter.format(facts.open), 'Open matches'),
        fact(`${formatter.format(facts.payouts)} BAC`, 'Total payouts')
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
          fact(formatter.format(facts.live), 'Live matches'),
          fact(formatter.format(facts.tournaments), 'Tournament rooms'),
          fact(formatter.format(facts.completed), 'Completed matches'),
          fact(formatter.format(facts.games), 'Game arenas')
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
