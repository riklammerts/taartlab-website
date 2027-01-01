/* Hero "de kraam": je loopt langs de uitstalling. Scrollen is lopen; er beweegt niets uit zichzelf. */
(function () {
  var html = document.documentElement, held = document.getElementById('hero'), podium = held.querySelector('.podium'), doek = held.querySelector('canvas'), ctx = doek.getContext('2d'), diep = held.querySelector('.diep'), foto = diep.querySelector('img');
  if (!ctx || !html.classList.contains('beweeg')) return;
  var N = 72, FILM = .76, zuinig = navigator.connection && navigator.connection.saveData;
  var klem = function (x) { return x < 0 ? 0 : x > 1 ? 1 : x; }, glad = function (a, b, x) { var t = klem((x - a) / (b - a)); return t * t * (3 - 2 * t); };
  var sets = { hoog: [], breed: [] }, vorm = '', p = null, raf = 0, vorig = 0, zicht = true, W = 0, H = 0, dpr = 1, laatst = -1, gestart = false, fy = .5;
  // grof naar fijn laden: eerst elke achtste stap, dan ertussen
  var volgorde = []; [8, 4, 2, 1].forEach(function (s) { for (var i = 0; i < N; i += s) if (volgorde.indexOf(i) < 0) volgorde.push(i); }); volgorde.splice(1, 0, N - 1);
  function laad() {
    if (!gestart) return; var v = vorm, set = sets[v], k = 0, rij = zuinig ? volgorde.slice(0, 26) : volgorde; if (set.bezig) return; set.bezig = true;
    function een() { var ny = parseFloat(getComputedStyle(held).getPropertyValue('--fy')) / 100; if (ny !== fy) { fy = ny; laatst = -1; }
    if (v !== vorm) { set.bezig = false; return; } while (k < rij.length && set[rij[k]]) k++; if (k >= rij.length) return; var i = rij[k++], b = new Image(); b.decoding = 'async'; b.onload = function () { set[i] = b; if (Math.abs(i - nu()) < 9) { laatst = -1; wek(); } een(); }; b.onerror = een; b.src = 'assets/kraam/' + v + '-' + (i < 10 ? '0' : '') + i + '.webp?v=1'; }
    for (var n = 0; n < 5; n++) een();
  }
  function nu() { return Math.round(klem((p || 0) / FILM) * (N - 1)); }
  function dichtst(i) { var s = sets[vorm]; for (var d = 0; d < N; d++) { if (s[i - d]) return i - d; if (s[i + d]) return i + d; } return -1; }
  function maat() {
    var r = doek.getBoundingClientRect(), nd = Math.min(devicePixelRatio || 1, 2), v = held.querySelector('.kraam source').media && matchMedia(held.querySelector('.kraam source').media).matches ? 'breed' : 'hoog';
    if (r.width !== W || r.height !== H || nd !== dpr) { W = r.width; H = r.height; dpr = nd; doek.width = Math.round(W * dpr); doek.height = Math.round(H * dpr); laatst = -1; }
    var ny = parseFloat(getComputedStyle(held).getPropertyValue('--fy')) / 100; if (ny !== fy) { fy = ny; laatst = -1; }
    if (v !== vorm) { vorm = v; laatst = -1; laad(); }
  }
  function teken(i) {
    var j = dichtst(i); if (j < 0 || j === laatst) return; var b = sets[vorm][j], s = Math.max(doek.width / b.naturalWidth, doek.height / b.naturalHeight), w = b.naturalWidth * s, h = b.naturalHeight * s;
    ctx.imageSmoothingQuality = 'high'; ctx.drawImage(b, (doek.width - w) / 2, (doek.height - h) * fy, w, h); laatst = j; held.classList.add('film');
    for (var k = -2; k < 5; k++) { var n = sets[vorm][j + k]; if (n && n.decode && !n.klaar) { n.klaar = 1; n.decode().catch(function () { }); } }
  }
  function lus(t) {
    raf = 0; if (!zicht || document.hidden) return; maat(); var r = held.getBoundingClientRect(), doel = klem((kopH() - r.top) / Math.max(1, r.height - podium.offsetHeight)), dt = vorig ? Math.min(.05, (t - vorig) / 1000) : .016; vorig = t;
    p = p === null ? doel : p + (doel - p) * (1 - Math.exp(-dt * 9)); if (Math.abs(doel - p) < .0004) p = doel;
    if (p > .002 || held.classList.contains('film')) teken(nu()); doek.style.visibility = p > .002 ? 'visible' : 'hidden';
    var f = p / FILM; held.dataset.deel = f < .07 ? '1' : f > .27 && f < .49 ? '2' : f > .57 && f < .77 ? '3' : p > .9 ? '6' : p > .785 && p < .885 ? '5' : '0';
    var o = glad(.745, .79, p); doek.style.transform = 'scale(' + (1 + .55 * glad(.70, .80, p)).toFixed(4) + ')'; diep.style.opacity = o.toFixed(3); diep.style.visibility = o > 0 ? 'visible' : 'hidden'; foto.style.transform = 'scale(' + (1.42 - .38 * glad(.74, 1, p)).toFixed(4) + ')';
    if (p !== doel) wek(); else vorig = 0;
  }
  var kopH = function () { return document.querySelector('.kop').offsetHeight; };
  function wek() { if (!raf) raf = requestAnimationFrame(lus); }
  new IntersectionObserver(function (e) { zicht = e[0].isIntersecting; if (zicht) wek(); }).observe(held);
  addEventListener('scroll', wek, { passive: true }); addEventListener('resize', wek); document.addEventListener('visibilitychange', wek);
  var start = function () { gestart = true; maat(); laad(); }; if (document.readyState === 'complete') start(); else addEventListener('load', start); addEventListener('scroll', function () { if (!gestart) start(); }, { once: true, passive: true });
  wek();
})();
