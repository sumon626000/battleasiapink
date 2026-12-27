(() => {
  function updateCountdowns() {
    document.querySelectorAll('.as-match-countdown[data-start]').forEach(element => {
      const start = Date.parse(element.dataset.start);
      if (!Number.isFinite(start) || start <= Date.now()) {
        element.hidden = true;
        return;
      }
      element.hidden = false;
      const seconds = Math.ceil((start - Date.now()) / 1000);
      const hours = String(Math.floor(seconds / 3600)).padStart(2, '0');
      const minutes = String(Math.floor(seconds % 3600 / 60)).padStart(2, '0');
      const remainder = String(seconds % 60).padStart(2, '0');
      element.textContent = `Starts in ${hours}:${minutes}:${remainder}`;
    });
  }
  updateCountdowns();
  setInterval(updateCountdowns, 1000);
})();
