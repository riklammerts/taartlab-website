// Kopieerknop voor de omschrijving van het betaalverzoek
document.addEventListener('click', function (e) {
  var b = e.target.closest('.copy');
  if (!b) return;
  var t = b.getAttribute('data-copy'), done = function () { var o = b.textContent; b.textContent = 'Gekopieerd'; setTimeout(function () { b.textContent = o; }, 1500); };
  if (navigator.clipboard) navigator.clipboard.writeText(t).then(done, function () { prompt('Kopieer deze tekst:', t); });
  else prompt('Kopieer deze tekst:', t);
});

// Bestelling toevoegen: prijs per taart invullen bij product en prijs, totaal = aantal x prijs + bezorging
(function () {
  var f = document.getElementById('nieuwe-bestelling');
  if (!f) return;
  var p = f.elements.product, a = f.elements.aantal, t = f.elements.prijs, s = f.elements.prijs_stuk, b = f.elements.bezorging,
      out = document.getElementById('tot'), zelf = false,
      std = { hele: '36,50', halve: '19,50' };
  var cent = function (v) { v = String(v || '').replace(/[€\s]/g, '').replace(',', '.'); return v === '' ? 0 : Math.round(parseFloat(v) * 100); };
  var euro = function (c) { return '€ ' + (c / 100).toFixed(2).replace('.', ','); };
  function stel() {
    if (zelf) return;
    s.value = t.value === 'promo' ? '0' : (std[p.value] || s.value);
  }
  function reken() {
    var n = Math.max(1, parseInt(a.value, 10) || 1), u = cent(s.value), z = cent(b.value);
    if (isNaN(u) || isNaN(z)) { out.textContent = ''; return; }
    out.textContent = 'Totaal: ' + n + ' × ' + euro(u) + (z ? ' + ' + euro(z) + ' bezorging' : '') + ' = ' + euro(n * u + z);
  }
  s.addEventListener('input', function () { zelf = true; reken(); });
  [p, t].forEach(function (el) { el.addEventListener('change', function () { stel(); reken(); }); });
  [a, b].forEach(function (el) { el.addEventListener('input', reken); });
  stel(); reken();
})();
