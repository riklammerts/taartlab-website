// Leverdag: elke tweede zaterdag van de maand. Bestellen kan tot de woensdag ervoor, 23:59 (leverancier wil het donderdag voor 13:00 weten).
// Extra leverdag? Zet hem hieronder erbij. Een maand overslaan? Zet die datum bij overslaan.
var LEVERING = { extra: [], overslaan: [] };
(function(){
  var M = ['januari','februari','maart','april','mei','juni','juli','augustus','september','oktober','november','december'];
  function iso(d){ return d.getFullYear()+'-'+('0'+(d.getMonth()+1)).slice(-2)+'-'+('0'+d.getDate()).slice(-2); }
  function tweedeZaterdag(j,m){ var d = new Date(j,m,1); d.setDate(1+(6-d.getDay()+7)%7+7); return d; }
  function deadline(z){ return new Date(z.getFullYear(), z.getMonth(), z.getDate()-3, 23, 59, 59); }
  function volgende(nu){
    var dagen = LEVERING.extra.map(function(s){ var p = s.split('-'); return new Date(+p[0], p[1]-1, +p[2]); });
    for (var i=0;i<14;i++) dagen.push(tweedeZaterdag(nu.getFullYear(), nu.getMonth()+i));
    return dagen.filter(function(d){ return LEVERING.overslaan.indexOf(iso(d))<0 && deadline(d)>nu; }).sort(function(a,b){ return a-b; })[0];
  }
  function zet(sel,t){ document.querySelectorAll('[data-levering="'+sel+'"]').forEach(function(e){ if('value' in e) e.value=t; else e.textContent=t; }); }
  function tick(){
    var nu = new Date(), z = volgende(nu), dl = deadline(z), r = Math.max(0, dl-nu);
    zet('datum','zaterdag '+z.getDate()+' '+M[z.getMonth()]);
    zet('deadline','woensdag '+dl.getDate()+' '+M[dl.getMonth()]+', 23:59');
    zet('dag',z.getDate()); zet('maand',M[z.getMonth()]); zet('iso',iso(z));
    zet('d',Math.floor(r/864e5)); zet('u',Math.floor(r%864e5/36e5)); zet('m',Math.floor(r%36e5/6e4));
  }
  tick(); setInterval(tick,30000);
  window.volgendeLevering = volgende; window.leveringIso = iso;
})();
