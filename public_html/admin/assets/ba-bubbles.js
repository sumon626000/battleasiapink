(() => {
  const motion = matchMedia('(any-pointer: fine) and (prefers-reduced-motion: no-preference)');
  if (!Element.prototype.animate || window.baBubbles) return;
  window.baBubbles = true;
  const trail = new Set();
  let last = 0, x = -100, y = -100;
  function clear() {
    for (const bubble of trail) bubble.remove();
    trail.clear();
    for (const group of bursts) group.remove();
    bursts.clear();
  }
  function move(e) {
    if (e.pointerType !== 'mouse' || e.buttons || document.hidden) return;
    const now = performance.now();
    if (now - last < 48 || Math.hypot(e.clientX-x,e.clientY-y) < 12 || trail.size >= 15) return;
    if (e.target.closest?.('input,textarea,select,[contenteditable=true]')) return;
    last = now;
    x = e.clientX; y = e.clientY;
    const bubble = document.createElement('i');
    bubble.className = 'ba-mouse-bubble';
    bubble.setAttribute('aria-hidden','true');
    const size = 6 + Math.random()*9;
    Object.assign(bubble.style,{left:x+8+'px',top:y+13+'px',width:size+'px',height:size+'px'});
    document.body.append(bubble);
    trail.add(bubble);
    const drift = Math.random()*40-20;
    const anim = bubble.animate([
      {transform:'translate(0,0) scale(.35)',opacity:0},
      {transform:'translate('+drift*.45+'px,-10px) scale(1)',opacity:.83,offset:.22},
      {transform:'translate('+drift+'px,-'+(42+Math.random()*36)+'px) scale(.65)',opacity:0}
    ],{duration:520+Math.random()*200,easing:'ease-out'});
    anim.onfinish = anim.oncancel = () => { bubble.remove(); trail.delete(bubble); };
  }
  const bursts = new Set();
  function burst(e) {
    if (e.pointerType !== 'mouse' || e.button !== 0 || document.hidden || !motion.matches) return;
    if (bursts.size >= 3) { const oldest = bursts.values().next().value; oldest.remove(); bursts.delete(oldest); }
    const group = document.createElement('span');
    group.className = 'ba-click-burst';
    group.setAttribute('aria-hidden','true');
    group.style.left = e.clientX+'px';
    group.style.top = e.clientY+'px';
    document.body.append(group);
    bursts.add(group);
    function particle(kind,frames,duration) {
      const el = document.createElement('i');
      el.className = kind;
      group.append(el);
      return el.animate(frames,{duration,easing:'cubic-bezier(.2,.65,.35,1)',fill:'forwards'});
    }
    const ring = particle('ba-click-ring',[
      {transform:'scale(.12)',opacity:1},
      {transform:'scale(1)',opacity:0}
    ],450);
    particle('ba-click-star',[
      {transform:'scale(.2) rotate(-25deg)',opacity:1},
      {transform:'scale(1) rotate(0deg)',opacity:1,offset:.35},
      {transform:'scale(.1) rotate(40deg)',opacity:0}
    ],350);
    const phase = Math.random()*Math.PI;
    for(let i=0;i<5;i++){
      const angle = phase + i*Math.PI*2/5;
      const r = 24 + Math.random()*13;
      particle('ba-click-dot',[
        {transform:'scale(.65)',opacity:1},
        {transform:'translate('+Math.cos(angle)*r+'px,'+Math.sin(angle)*r+'px) scale(1.15)',opacity:0}
      ],400);
    }
    ring.onfinish = ring.oncancel = () => {group.remove();bursts.delete(group)};
  }
  document.addEventListener('click',burst,{capture:true,passive:true});
  function sync() {
    clear();
    if (motion.matches) document.addEventListener('pointermove',move,{passive:true,capture:true});
    else document.removeEventListener('pointermove',move,true);
  }
  motion.addEventListener('change',sync);
  document.addEventListener('visibilitychange',clear);
  window.addEventListener('pagehide',clear);
  sync();
})();
