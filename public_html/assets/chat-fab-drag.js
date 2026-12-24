(() => {
  const storageKey = 'battleasia-chat-position';
  let start = null;
  let moved = false;
  let suppressClick = false;

  function button() { return document.querySelector('.arena-page .ar-fab'); }
  function clamp(value, min, max) { return Math.min(Math.max(value, min), max); }
  function place(x, y) {
    const element = button();
    if (!element) return;
    const width = element.offsetWidth || 56;
    const height = element.offsetHeight || 56;
    element.style.left = clamp(x, 8, innerWidth - width - 8) + 'px';
    const nav = document.querySelector('.arena-page .ar-botnav')?.getBoundingClientRect();
    const limit = nav?.height ? nav.top - 12 : innerHeight - 8;
    element.style.top = clamp(y, 8, Math.max(8, limit - height)) + 'px';
    element.style.right = 'auto';
    element.style.bottom = 'auto';
  }
  function finish(event) {
    if (!start || event.pointerId !== start.id) return;
    if (moved) {
      suppressClick = true;
      const element = button();
      if (element) localStorage.setItem(storageKey, JSON.stringify({
        x: parseFloat(element.style.left), y: parseFloat(element.style.top)
      }));
    }
    start = null;
    moved = false;
    window.removeEventListener('pointermove', move);
    window.removeEventListener('pointerup', finish);
    window.removeEventListener('pointercancel', finish);
  }
  function move(event) {
    if (!start || event.pointerId !== start.id) return;
    if (Math.hypot(event.clientX - start.pointerX, event.clientY - start.pointerY) < 7 && !moved) return;
    moved = true;
    event.preventDefault();
    place(start.x + event.clientX - start.pointerX, start.y + event.clientY - start.pointerY);
  }
  window.battleAsiaChatDrag = {
    start(event) {
      if (event.button !== 0 && event.pointerType === 'mouse') return;
      const element = button();
      if (!element) return;
      const rect = element.getBoundingClientRect();
      start = { id: event.pointerId, pointerX: event.clientX, pointerY: event.clientY, x: rect.left, y: rect.top };
      moved = false;
      window.addEventListener('pointermove', move, { passive: false });
      window.addEventListener('pointerup', finish);
      window.addEventListener('pointercancel', finish);
    },
    consumeClick() {
      if (!suppressClick) return false;
      suppressClick = false;
      return true;
    }
  };
  try {
    const saved = JSON.parse(localStorage.getItem(storageKey));
    if (Number.isFinite(saved?.x) && Number.isFinite(saved?.y)) {
      const restore = () => place(saved.x, saved.y);
      document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', restore) : restore();
    }
  } catch {}
  window.addEventListener('resize', () => {
    const element = button();
    if (element?.style.left) place(parseFloat(element.style.left), parseFloat(element.style.top));
  });
})();
