// Leverdag: elke tweede zaterdag van de maand. Bestellen kan tot de woensdag ervoor, 23:59 (leverancier wil het donderdag voor 13:00 weten).
// Extra leverdag? Zet hem bij extra, met eigen besteldeadline en tijdsloten. Een maand overslaan? Zet die datum bij overslaan.
// Een extra dag verdwijnt vanzelf van de site zodra de deadline voorbij is.
var LEVERING = {
  extra: [{ dag: '2026-12-22', deadline: '2026-12-20T23:59:59', afhalen: ['Middag'], bezorgen: ['Avond'], avond: '16:00–20:00',
           ook: { dag: '2026-12-23', wat: 'Oosterhout', moment: 'Overdag (10:00–17:00)', tekst: 'Woensdag 23 december, overdag (10:00–17:00)' } }],
  overslaan: []
};
(function(){
  var D = ['zondag','maandag','dinsdag','woensdag','donderdag','vrijdag','zaterdag'];
  var M = ['januari','februari','maart','april','mei','juni','juli','augustus','september','oktober','november','december'];
  function iso(d){ return d.getFullYear()+'-'+('0'+(d.getMonth()+1)).slice(-2)+'-'+('0'+d.getDate()).slice(-2); }
  function tweedeZaterdag(j,m){ var d = new Date(j,m,1); d.setDate(1+(6-d.getDay()+7)%7+7); return d; }
  function extraVan(z){ return LEVERING.extra.filter(function(e){ return e.dag===iso(z); })[0]; }
  function deadline(z){ var e = extraVan(z); if (e) { var p = e.deadline.split(/[-T:]/); return new Date(+p[0], p[1]-1, +p[2], +p[3], +p[4], +p[5]); } return new Date(z.getFullYear(), z.getMonth(), z.getDate()-3, 23, 59, 59); }
  function volgende(nu){
    var dagen = LEVERING.extra.map(function(e){ var p = e.dag.split('-'); return new Date(+p[0], p[1]-1, +p[2]); });
    for (var i=0;i<14;i++) dagen.push(tweedeZaterdag(nu.getFullYear(), nu.getMonth()+i));
    return dagen.filter(function(d){ return LEVERING.overslaan.indexOf(iso(d))<0 && deadline(d)>nu; }).sort(function(a,b){ return a-b; })[0];
  }
  function zet(sel,t){ document.querySelectorAll('[data-levering="'+sel+'"]').forEach(function(e){ if('value' in e) e.value=t; else e.textContent=t; }); }
  function tick(){
    var nu = new Date(), z = volgende(nu), dl = deadline(z), r = Math.max(0, dl-nu);
    zet('datum',D[z.getDay()]+' '+z.getDate()+' '+M[z.getMonth()]);
    zet('deadline',D[dl.getDay()]+' '+dl.getDate()+' '+M[dl.getMonth()]+', 23:59');
    var e = extraVan(z), o = e && e.ook && e.ook.dag.split('-');
    zet('ook', o ? ', of in '+e.ook.wat+' op '+D[new Date(+o[0],o[1]-1,+o[2]).getDay()]+' '+(+o[2])+' '+M[o[1]-1] : '');
    var na = volgende(new Date(dl.getTime()+1000));
    zet('nadien', na ? ' Mis je deze, dan is de volgende levering pas op '+D[na.getDay()]+' '+na.getDate()+' '+M[na.getMonth()]+'.' : '');
    zet('dag',z.getDate()); zet('maand',M[z.getMonth()]); zet('iso',iso(z));
    zet('d',Math.floor(r/864e5)); zet('u',Math.floor(r%864e5/36e5)); zet('m',Math.floor(r%36e5/6e4));
  }
  tick(); setInterval(tick,30000);
  window.volgendeLevering = volgende; window.leveringIso = iso; window.leveringDeadline = deadline;
  // Tijdsloten voor een extra leverdag, of null voor de gewone zaterdag
  window.leveringSloten = function(){ var e = extraVan(volgende(new Date())); return e ? { afhalen: e.afhalen, bezorgen: e.bezorgen, avond: e.avond, ook: e.ook } : null; };
})();
