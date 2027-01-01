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
  const lucideShapes = {
  "players": "<path d=\"M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2\"/><path d=\"M16 3.128a4 4 0 0 1 0 7.744\"/><path d=\"M22 21v-2a4 4 0 0 0-3-3.87\"/><circle cx=\"9\" cy=\"7\" r=\"4\"/>",
  "matches": "<path d=\"m13 19 6-6\"/><path d=\"M14.5 17.5 3.586 6.586A2 2 0 013 5.172V3h2.172a2 2 0 011.414.586L17.5 14.5\"/><path d=\"m14.828 6.172 2.586-2.586A2 2 0 0118.828 3H21v2.172a2 2 0 01-.586 1.414l-2.586 2.586\"/><path d=\"m16 16 4 4\"/><path d=\"m19 21 2-2\"/><path d=\"m5 14 4 4\"/><path d=\"m5 21-2-2\"/><path d=\"M7.5 16.5 4 20\"/>",
  "payouts": "<path d=\"M13.744 17.736a6 6 0 1 1-7.48-7.48\"/><path d=\"M15 6h1v4\"/><path d=\"m6.134 14.768.866-.5 2 3.464\"/><circle cx=\"16\" cy=\"8\" r=\"6\"/>",
  "live": "<path d=\"M16.247 7.761a6 6 0 0 1 0 8.478\"/><path d=\"M19.075 4.933a10 10 0 0 1 0 14.134\"/><path d=\"M4.925 19.067a10 10 0 0 1 0-14.134\"/><path d=\"M7.753 16.239a6 6 0 0 1 0-8.478\"/><circle cx=\"12\" cy=\"12\" r=\"2\"/>",
  "tournaments": "<path d=\"M10 14.66V17a1 1 0 0 1-1 1 2 2 0 0 0-2 2v2\"/><path d=\"M14 14.66V17a1 1 0 0 0 1 1 2 2 0 0 1 2 2v2\"/><path d=\"M17.916 10H19.5A2.5 2.5 0 0 0 22 7.5V5a1 1 0 0 0-1-1h-3\"/><path d=\"M4 22h16\"/><path d=\"M6 9a6 6 0 0 0 12 0V3a1 1 0 0 0-1-1H7a1 1 0 0 0-1 1z\"/><path d=\"M6.084 10H4.5A2.5 2.5 0 0 1 2 7.5V5a1 1 0 0 1 1-1h3\"/>",
  "completed": "<circle cx=\"12\" cy=\"12\" r=\"10\"/><path d=\"m16 9-5.5 5.5L8 12\"/>",
  "games": "<line x1=\"6\" x2=\"10\" y1=\"11\" y2=\"11\"/><line x1=\"8\" x2=\"8\" y1=\"9\" y2=\"13\"/><line x1=\"15\" x2=\"15.01\" y1=\"12\" y2=\"12\"/><line x1=\"18\" x2=\"18.01\" y1=\"10\" y2=\"10\"/><path d=\"M17.32 5H6.68a4 4 0 0 0-3.978 3.59c-.006.052-.01.101-.017.152C2.604 9.416 2 14.456 2 16a3 3 0 0 0 3 3c1 0 1.5-.5 2-1l1.414-1.414A2 2 0 0 1 9.828 16h4.344a2 2 0 0 1 1.414.586L17 18c.5.5 1 1 2 1a3 3 0 0 0 3-3c0-1.545-.604-6.584-.685-7.258-.007-.05-.011-.1-.017-.151A4 4 0 0 0 17.32 5z\"/>"
};
  const icon = name => {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    svg.innerHTML = lucideShapes[name];
    const badge = document.createElement('div');
    badge.className = 'premium-stat-icon';
    badge.append(svg);
    return badge;
  };
  const showCoins = (node, value) => {
    if (node.dataset.amount === value) return;
    const coin = new Image(18, 18);
    coin.src = '/assets/bac-coin.webp?v=14';
    coin.alt = 'BAC';
    coin.className = 'bac-unit-icon';
    node.replaceChildren(value, coin);
    node.dataset.amount = value;
  };
  const fact = (value, label, iconName) => {
    const item = document.createElement('div');
    item.className = 'premium-stat';
    const amount = text('strong', '', value);
    if (iconName === 'payouts') showCoins(amount, value);
    item.append(icon(iconName), amount, text('span', '', label));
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
    const counting = remaining > 0;
    const key = counting ? 'timer' : 'rooms';
    if (status.dataset.state !== key) {
      status.dataset.state = key;
      status.replaceChildren(text('span','premium-status-dot',''),
        text('span','',counting ? 'Next match starts in' : facts.open ? 'Ready to play' : 'Explore games'),
        text('strong',counting ? 'premium-countdown' : '', ''));
    }
    const seconds = Math.ceil(remaining / 1000);
    const label = counting
      ? [Math.floor(seconds / 3600), Math.floor(seconds / 60) % 60, seconds % 60].map(n=>String(n).padStart(2,'0')).join(':')
      : facts.open ? 'Browse rooms' : 'View arena';
    if (status.lastChild.textContent !== label) {
      status.children[1].textContent = counting ? 'Next match starts in' : facts.open ? 'Ready to play' : 'Explore games';
      status.lastChild.textContent = label;
      status.setAttribute('aria-label', status.children[1].textContent + ' ' + label + '. Browse matches');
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
        fact(formatter.format(facts.payouts), 'Total payouts', 'payouts')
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
    showCoins(prizeCard.querySelector('strong'), formatter.format(facts.prize));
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
        const previous=grid.dataset.signature?.split("|").map(Number);grid.replaceChildren(
          fact(formatter.format(facts.live), 'Live matches', 'live'),
          fact(formatter.format(facts.tournaments), 'Tournament rooms', 'tournaments'),
          fact(formatter.format(facts.completed), 'Completed matches', 'completed'),
          fact(formatter.format(facts.games), 'Game arenas', 'games')
        );

        grid.dataset.signature = pulseSignature;
        const values=pulseSignature.split('|').map(Number);
        grid.querySelectorAll('strong').forEach((el,i)=>{
          const delta=values[i]-(previous?.[i]??values[i]);
          if(delta){
            const badge=text('small','pulse-change',(delta>0?'+':'')+delta);
            badge.title='Change since last update';
            el.append(badge);
          }
          if(previous || !values[i] || matchMedia('(prefers-reduced-motion: reduce)').matches)return;
          const started=performance.now();
          function frame(now){
            const t=Math.min(1,Math.max(0,(now-started)/450));
            el.textContent=formatter.format(Math.round(values[i]*(1-(1-t)**3)));
            if(t<1 && el.isConnected)requestAnimationFrame(frame);
          }
          requestAnimationFrame(frame);
        });
      }
      if (oldTiles.nextElementSibling !== grid) oldTiles.after(grid);
    }
  };

  const refresh = async () => {
    if (document.hidden || !document.querySelector('.arena-page .ar-hero') || Date.now() < nextRefresh) return;
    nextRefresh = Date.now() + 30000;
    try {
      const response = await window.baPublicRead('/api/v3/public/dashboard','include');
      if (!response.ok) return;
      const payload = (await response.json()).data || {};
      const platform = payload.platform || {};
      const matches = [...(payload.highPrizeMatches || []), ...(payload.ongoingMatches || [])];
      const futureMatches = [futureTime(platform.nextTournamentAt), ...matches.filter(match => match.status === 'active').map(match => futureTime(match.matchSchedule))].filter(Boolean);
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
        nextAt: (futureMatches.length ? Math.min(...futureMatches) : null)
      };
      render();
    } catch { /* Keep the normal landing page when public stats are unavailable. */ }
  };

  const observer = new MutationObserver(() => {
    if (!facts) { refresh(); return; }
    if (!document.querySelector('.arena-page .premium-hero-stats') || !document.querySelector('.arena-page .premium-pulse-grid')) render();
  });
  observer.observe(document.getElementById('root') || document.body, { childList: true, subtree: true });
  function tick() {
    if (document.hidden || !document.querySelector('.arena-page .ar-hero')) return;
    if (facts?.nextAt) {
      render();
      if (facts.nextAt <= Date.now()) { facts.nextAt = null; nextRefresh = 0; }
    }
    refresh();
  }
  setInterval(tick, 1000);
  document.addEventListener('visibilitychange', tick);
  refresh();
})();
