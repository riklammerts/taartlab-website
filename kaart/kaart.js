// Ververs de kaart als je terugkomt naar de app of het tabblad, zodat nieuwe stempels meteen zichtbaar zijn.
// Op het beginscherm van een iPhone kun je niet omlaag trekken om te verversen; dit doet het voor je.
(function () {
  var hiddenAt = 0;
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) { hiddenAt = Date.now(); return; }
    if (hiddenAt && Date.now() - hiddenAt > 30000 && !document.querySelector('input:focus')) location.reload();
  });
  window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
})();

// Toon alleen de uitleg voor het eigen toestel. Draait de kaart al als icoon op het beginscherm, dan is de uitleg niet meer nodig.
(function () {
  var boxes = document.querySelectorAll('.howto');
  if (!boxes.length) return;
  var standalone = window.navigator.standalone || window.matchMedia('(display-mode: standalone)').matches;
  var ua = navigator.userAgent, os = /iPhone|iPad|iPod/.test(ua) ? 'ios' : /Android/.test(ua) ? 'android' : '';
  var title = boxes[0].previousElementSibling;
  if (standalone) { boxes.forEach(function (b) { b.hidden = true; }); if (title) title.hidden = true; return; }
  if (!os) return;
  boxes.forEach(function (b) { b.hidden = b.getAttribute('data-os') !== os; });
  var other = document.getElementById('howto-other'), all = document.getElementById('howto-all');
  if (other && all) { other.hidden = false; all.onclick = function (e) { e.preventDefault(); boxes.forEach(function (b) { b.hidden = false; }); other.hidden = true; }; }
})();
