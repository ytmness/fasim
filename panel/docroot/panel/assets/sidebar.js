(function () {
  if (window.__fasimSidebarInit) return;
  window.__fasimSidebarInit = true;

  var side = document.getElementById('sidebar');
  var btn = document.getElementById('menuBtn');
  var bd = document.getElementById('backdrop');

  function close() {
    if (side) side.classList.remove('open');
    if (bd) bd.classList.remove('show');
  }
  function open() {
    if (side) side.classList.add('open');
    if (bd) bd.classList.add('show');
  }
  function toggle() {
    if (!side) return;
    side.classList.contains('open') ? close() : open();
  }
  if (btn) btn.addEventListener('click', toggle);
  if (bd) bd.addEventListener('click', close);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') close();
  });
  if (side) {
    side.querySelectorAll('a').forEach(function (a) {
      a.addEventListener('click', close);
    });
  }

  var clock = document.getElementById('reloj');
  function tick() {
    if (!clock) return;
    try {
      var fmt = new Intl.DateTimeFormat('sv-SE', {
        timeZone: 'America/Monterrey',
        year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', second: '2-digit',
        hour12: false
      });
      clock.textContent = fmt.format(new Date()).replace('T', ' ');
    } catch (e) {}
  }
  tick();
  setInterval(tick, 1000);
})();
