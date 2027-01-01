/* Hero "Toujours taart": een foto van de hele taart, langs de echte snedes in tien punten geknipt.
   Scrollen draait de taart open en brengt je naar binnen. Letters wisselen van kleur waar ze de taart kruisen. */
(function () {
  var html = document.documentElement, held = document.getElementById('hero'), podium = held.querySelector('.podium'), stil = held.querySelector('.taart-stil'),
    canvas = held.querySelector('canvas'), ctx = canvas.getContext('2d'), diep = held.querySelector('.diep'), foto = diep.querySelector('img'), kop = document.querySelector('.kop'),
    beweeg = html.classList.contains('beweeg'), smal = matchMedia('(max-width:900px) and (min-height:501px)');
  if (!ctx) return;
  var klem = function (x) { return x < 0 ? 0 : x > 1 ? 1 : x; }, glad = function (a, b, x) { var t = klem((x - a) / (b - a)); return t * t * (3 - 2 * t); }, mix = function (a, b, t) { return a + (b - a) * t; };
  // de snedes zoals ze in de foto lopen (maat 1024), met de klok mee
  var HART = [500, 512], SNEDE = [[639, 66], [900, 237], [1000, 531], [893, 785], [658, 970], [356, 975], [105, 798], [18, 512], [108, 256], [362, 90]], LOS = 1, VOOR = true;   // welke punt loskomt, en of hij voor de letters ligt
  var punten = [], tekst = [], schaduw, W = 0, H = 0, dpr = 1, cx = 0, cy = 0, D = 0;
  var p = null, rot = 0, duw = 0, vaart = 0, sleep = null, mx = 0, my = 0, tx = 0, ty = 0, begin = 0, raf = 0, vorig = 0, zicht = true, klaar = false, nacht = held.querySelector('.nacht');

  function doek(w, h) { var c = document.createElement('canvas'); c.width = Math.max(1, Math.ceil(w)); c.height = Math.max(1, Math.ceil(h)); return c; }
  function knip() {
    var n = Math.min(stil.naturalWidth, Math.ceil(D * dpr * 1.15)), f = n / 1024, bron = doek(n, n); bron.getContext('2d').drawImage(stil, 0, 0, n, n);
    punten = SNEDE.map(function (a, i) {
      var b = SNEDE[(i + 1) % 10], ha = Math.atan2(a[1] - HART[1], a[0] - HART[0]), hb = Math.atan2(b[1] - HART[1], b[0] - HART[0]); if (hb < ha) hb += 2 * Math.PI;
      var m = (ha + hb) / 2, v = [ha, m, hb].map(function (h, k) { var r = k === 1 ? 640 : 600; return [HART[0] + Math.cos(h) * r, HART[1] + Math.sin(h) * r]; });
      var xs = v.map(function (q) { return q[0]; }).concat(HART[0]), ys = v.map(function (q) { return q[1]; }).concat(HART[1]);
      var x0 = Math.max(0, Math.min.apply(0, xs)), y0 = Math.max(0, Math.min.apply(0, ys)), x1 = Math.min(1024, Math.max.apply(0, xs)), y1 = Math.min(1024, Math.max.apply(0, ys));
      var c = doek((x1 - x0) * f, (y1 - y0) * f), g = c.getContext('2d'); g.scale(f, f); g.translate(-x0, -y0); g.beginPath(); g.moveTo(HART[0] - Math.cos(m) * 3, HART[1] - Math.sin(m) * 3); v.forEach(function (q) { g.lineTo(q[0], q[1]); }); g.closePath(); g.clip(); g.drawImage(bron, 0, 0, 1024, 1024);
      // zachte slagschaduw, klein getekend
      var sf = .22, rand = 60, s = doek((x1 - x0 + rand * 2) * sf, (y1 - y0 + rand * 2) * sf), sg = s.getContext('2d'); sg.shadowColor = 'rgba(66,16,14,.62)'; sg.shadowBlur = 8; sg.shadowOffsetX = 2000; sg.drawImage(c, rand * sf - 2000, rand * sf, (x1 - x0) * sf, (y1 - y0) * sf);
      return { c: c, s: s, x: x0, y: y0, w: x1 - x0, h: y1 - y0, rand: rand, dx: Math.cos(m), dy: Math.sin(m) };
    });
  }
  // elke letter precies op de plek van de HTML, in het lichte kleur
  function zetTekst() {
    var basis = podium.getBoundingClientRect(); tekst.forEach(function (t) { t.el.style.transform = ''; });
    tekst = [].map.call(held.querySelectorAll('.kruis'), function (el) {
      var cs = getComputedStyle(el), r = el.getBoundingClientRect(), rand = parseFloat(cs.fontSize) * .35, c = doek((r.width + rand * 2) * dpr, (r.height + rand * 2) * dpr), g = c.getContext('2d');
      g.scale(dpr, dpr); g.fillStyle = el.dataset.licht || '#FFF6E6'; g.textBaseline = 'alphabetic';
      var loop = document.createTreeWalker(el, 4), n, q = document.createRange();
      while ((n = loop.nextNode())) {
        var ns = getComputedStyle(n.parentNode); g.font = ns.fontWeight + ' ' + ns.fontSize + ' ' + ns.fontFamily; var ma = g.measureText('T'), op = ma.fontBoundingBoxAscent, neer = ma.fontBoundingBoxDescent;
        for (var i = 0; i < n.data.length; i++) { if (!n.data[i].trim()) continue; q.setStart(n, i); q.setEnd(n, i + 1); var b = q.getBoundingClientRect(); g.fillText(n.data[i], b.left - r.left + rand, b.top - r.top + rand + op + (b.height - op - neer) / 2); }
      }
      return { el: el, c: c, x: r.left - basis.left - rand, y: r.top - basis.top - rand, w: r.width + rand * 2, h: r.height + rand * 2, dx: 0, dy: 0, a: 1, naam: el.dataset.stuk };
    });
  }
  function maat() {
    var r = stil.getBoundingClientRect(), b = canvas.parentNode.getBoundingClientRect(), nd = Math.min(devicePixelRatio || 1, smal.matches ? 2 : 1.75);
    if (b.width === W && b.height === H && Math.abs(r.width - D) < 1 && nd === dpr) return; W = b.width; H = b.height; dpr = nd; D = r.width; LOS = smal.matches ? 4 : 1; VOOR = !smal.matches; cx = r.left - b.left + D / 2; cy = r.top - b.top + D / 2;
    canvas.width = W * dpr; canvas.height = H * dpr; knip(); zetTekst();
  }
  function stuk(o, uit, wat, sx, sy) {
    var k = D / 1024 * dpr * zoom, x = (o.x - 512) * k + o.dx * uit, y = (o.y - 512) * k + o.dy * uit;
    if (wat === 's') { ctx.save(); var c = Math.cos(-hoek), s = Math.sin(-hoek), ox = sx * c - sy * s, oy = sx * s + sy * c; ctx.drawImage(o.s, x - o.rand * k + ox, y - o.rand * k + oy, (o.w + o.rand * 2) * k, (o.h + o.rand * 2) * k); ctx.restore(); }
    else ctx.drawImage(o.c, x, y, o.w * k, o.h * k);
  }
  var zoom = 1, hoek = 0;
  function assen() { ctx.setTransform(1, 0, 0, 1, (cx - mx * 10) * dpr, (cy - my * 8) * dpr); ctx.rotate(hoek); }
  function plaats(t) { t.el.style.transform = 'translate3d(' + t.dx.toFixed(1) + 'px,' + t.dy.toFixed(1) + 'px,0)'; t.el.style.opacity = t.a.toFixed(3); t.el.style.visibility = t.a < .01 ? 'hidden' : 'visible'; }

  function zet(dt, nu) {
    var r = held.getBoundingClientRect(), doel = beweeg ? klem(-r.top / Math.max(1, r.height - H)) : 0, k = 1 - Math.exp(-dt * (smal.matches ? 14 : 8)), kz = 1 - Math.exp(-dt * 5);
    p = p === null ? doel : p + (doel - p) * k; mx += (tx - mx) * kz; my += (ty - my) * kz;
    var in1 = beweeg ? glad(0, 2.4, (nu - begin) / 1000) : 1, uitpunt = beweeg ? glad(.7, 1.9, (nu - begin) / 1000) : 1;
    if (!sleep) { duw += vaart * dt; vaart *= Math.exp(-dt * 1.9); if (Math.abs(vaart) < .01) vaart = 0; }
    hoek = -.42 * (1 - in1) + p * 4.2 + duw;
    var open = glad(.13, .33, p), weg = glad(.43, .66, p), R = D / 2 * dpr, spreid = (open * .2 + weg * 1.9) * R * 1; zoom = (1 + (1 - in1) * .06) * mix(1, smal.matches ? .86 : .9, open) * mix(1, 2.5, weg);
    // letters
    var a = glad(.05, .25, p), b = glad(.24, .33, p) * (1 - glad(.42, .49, p));
    tekst.forEach(function (t) {
      if (t.naam === 'links') { t.dx = -a * (t.x + t.w) - mx * 14; t.dy = -my * 9; t.a = 1; }
      else if (t.naam === 'rechts') { t.dx = a * (W - t.x) + mx * 18; t.dy = my * 11; t.a = 1; }
      else { t.dx = mx * 12; t.dy = (1 - glad(.24, .35, p)) * H * .1 - glad(.42, .49, p) * H * .08; t.a = b; }
      plaats(t);
    });
    var don = glad(.12, .27, p); nacht.style.opacity = don.toFixed(3); held.style.setProperty('--weg', glad(.03, .11, p).toFixed(3));
    // taart
    canvas.style.visibility = weg >= 1 ? 'hidden' : 'visible';
    if (weg < 1) {
      ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.globalCompositeOperation = 'source-over'; ctx.clearRect(0, 0, canvas.width, canvas.height); assen();
      var los = uitpunt * (1 - glad(.1, .2, p)) * .17 * R;
      punten.forEach(function (o, i) { if (i !== LOS || los < 1) stuk(o, spreid); else if (!VOOR) stuk(o, spreid + los); });
      // letters in het licht, alleen waar taart ligt
      ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.globalCompositeOperation = 'source-atop';
      tekst.forEach(function (t) { if (t.a > .01 && t.naam !== 'midden') { ctx.globalAlpha = t.a; ctx.drawImage(t.c, (t.x + t.dx) * dpr, (t.y + t.dy) * dpr, t.w * dpr, t.h * dpr); } }); ctx.globalAlpha = 1;
      // schaduw eronder
      ctx.globalCompositeOperation = 'destination-over'; assen(); var sx = mix(.035, .07, open) * R, sy = mix(.075, .13, open) * R; punten.forEach(function (o, i) { if (i !== LOS || los < 1) stuk(o, spreid, 's', sx, sy); else if (!VOOR) stuk(o, spreid + los, 's', sx * 1.4, sy * 1.4); });
      // de losse punt ligt boven op de letters
      ctx.globalCompositeOperation = 'source-over'; if (los >= 1 && VOOR) { stuk(punten[LOS], los + spreid, 's', .05 * R, .11 * R); stuk(punten[LOS], los + spreid); }
      // deze regel ligt overal bovenop
      ctx.setTransform(1, 0, 0, 1, 0, 0); tekst.forEach(function (t) { if (t.naam === 'midden' && t.a > .01) { ctx.globalAlpha = t.a; ctx.drawImage(t.c, (t.x + t.dx) * dpr, (t.y + t.dy) * dpr, t.w * dpr, t.h * dpr); } }); ctx.globalAlpha = 1;
    }
    // naar binnen
    if (beweeg) {
      var straal = weg * Math.hypot(W, H) * 1.05; diep.style.visibility = weg > 0 ? 'visible' : 'hidden'; diep.style.clipPath = 'circle(' + straal.toFixed(1) + 'px at ' + cx.toFixed(1) + 'px ' + cy.toFixed(1) + 'px)';
      var z = mix(mix(1.9, 1.38, glad(.43, .8, p)), 1.03, glad(.74, .97, p)); foto.style.transform = 'translate3d(' + (-mx * 10).toFixed(1) + 'px,' + (-my * 8).toFixed(1) + 'px,0) scale(' + z.toFixed(4) + ')';
      held.dataset.deel = p < .05 ? '1' : p > .84 ? '4' : p > .59 && p < .77 ? '3' : '0'; kop.classList.toggle('op-donker', don > .5);
    }
    return Math.abs(doel - p) > .0003 || (beweeg && nu - begin < 2500) || vaart || sleep !== null || Math.abs(tx - mx) + Math.abs(ty - my) > .004;
  }
  function lus(nu) { raf = 0; if (!zicht || document.hidden || !klaar) return; if (!begin) begin = nu; var dt = vorig ? Math.min(.05, (nu - vorig) / 1000) : .016; vorig = nu; maat(); if (zet(dt, nu)) raf = requestAnimationFrame(lus); else vorig = 0; }
  function wek() { if (!raf) raf = requestAnimationFrame(lus); }

  // met vinger of muis draaien; omhoog en omlaag blijft scrollen
  podium.style.touchAction = 'pan-y'; var x0 = 0, t0 = 0;
  podium.addEventListener('pointerdown', function (e) { if (e.button || e.target.closest('a') || p > .4) return; sleep = e.pointerId; x0 = e.clientX; t0 = e.timeStamp; vaart = 0; });
  podium.addEventListener('pointermove', function (e) {
    if (sleep === e.pointerId) { var onder = e.clientY - podium.getBoundingClientRect().top > cy ? -1 : 1, d = (e.clientX - x0) / (D * .45) * onder; duw += d; vaart = mix(vaart, d / Math.max(.008, (e.timeStamp - t0) / 1000), .35); x0 = e.clientX; t0 = e.timeStamp; if (Math.abs(d) > .01 && !podium.hasPointerCapture(sleep)) podium.setPointerCapture(sleep); wek(); }
    else if (beweeg && e.pointerType === 'mouse') { tx = e.clientX / innerWidth * 2 - 1; ty = e.clientY / innerHeight * 2 - 1; wek(); }
  });
  ['pointerup', 'pointercancel'].forEach(function (n) { podium.addEventListener(n, function (e) { if (sleep !== e.pointerId) return; sleep = null; vaart = !beweeg || e.timeStamp - t0 > 90 ? 0 : Math.max(-6, Math.min(6, vaart)); wek(); }); });
  new IntersectionObserver(function (e) { zicht = e[0].isIntersecting; if (zicht) wek(); }).observe(held);
  addEventListener('scroll', wek, { passive: true });
  addEventListener('resize', wek); document.addEventListener('visibilitychange', wek);

  var fonts = document.fonts ? Promise.all([document.fonts.load('540 40px Affiche'), document.fonts.load('540 40px Cursief')]) : Promise.resolve();
  Promise.all([fonts, stil.complete ? 0 : new Promise(function (ok, fout) { stil.addEventListener('load', ok); stil.addEventListener('error', fout); })]).then(function () { klaar = true; maat(); zet(.016, performance.now()); html.classList.add('taart-klaar'); wek(); }).catch(function () { });
  if (location.search.indexOf('meet') > 0) window.toujours = { stand: function () { return { p: p, D: D, W: W, H: H }; } };
})();
