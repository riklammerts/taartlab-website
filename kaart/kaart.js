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
