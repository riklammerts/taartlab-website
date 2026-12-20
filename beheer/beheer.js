// Kopieerknop voor de omschrijving van het betaalverzoek
document.addEventListener('click', function (e) {
  var b = e.target.closest('.copy');
  if (!b) return;
  var t = b.getAttribute('data-copy'), done = function () { var o = b.textContent; b.textContent = 'Gekopieerd'; setTimeout(function () { b.textContent = o; }, 1500); };
  if (navigator.clipboard) navigator.clipboard.writeText(t).then(done, function () { prompt('Kopieer deze tekst:', t); });
  else prompt('Kopieer deze tekst:', t);
});
