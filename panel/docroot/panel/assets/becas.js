(function(){
  var q='', maxId=0, first=true, TITLE='Rifa de becas · Panel FASIM';
  function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]);});}
  function $(id){return document.getElementById(id);}
  function toast(t){var el=$('toast'); el.textContent=t; el.classList.add('show'); clearTimeout(toast._t); toast._t=setTimeout(function(){el.classList.remove('show');},3500);}
  var cp=$('copyBtn'); if(cp) cp.addEventListener('click',function(){ var t=$('formLink').textContent||''; if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t);} else {var a=document.createElement('textarea');a.value=t;document.body.appendChild(a);a.select();document.execCommand('copy');a.remove();} toast('Link copiado'); });
  var qEl=$('q'), qt; qEl.addEventListener('input',function(){ clearTimeout(qt); qt=setTimeout(function(){ q=qEl.value.trim(); load(); },250); });
  function render(d){
    var t=d.totales; $('n-total').textContent=t.total; $('n-hoy').textContent=t.hoy; $('n-emp').textContent=t.empresas; $('n-cd').textContent=t.ciudades;
    $('meta').textContent='Servidor: '+d.server_time+' (Monterrey) · '+d.registros.length+(d.registros.length===1?' fila':' filas');
    var prev=maxId; maxId=d.max_id||0;
    if(!first && prev && maxId>prev){ var n=d.registros.filter(function(r){return r.id>prev;}); if(n.length){ toast('Nuevo registro: '+n[0].nombre); document.title='('+n.length+') '+TITLE; setTimeout(function(){document.title=TITLE;},8000);} }
    first=false;
    var tb=$('tbody');
    if(!d.registros.length){ tb.innerHTML='<tr><td colspan="6" class="bc-empty">'+(q?'Sin resultados para esa búsqueda.':'Sin registros todavía.')+'</td></tr>'; return; }
    tb.innerHTML=d.registros.map(function(r){
      return '<tr class="'+((prev && r.id>prev)?'new':'')+'"><td class="mono">'+r.id+'</td><td class="nom">'+esc(r.nombre)+'</td><td>'+esc(r.empresa)+'</td>'
        +'<td class="mono"><a class="tel" href="tel:+52'+esc(r.cel)+'">'+esc(r.celular)+'</a></td><td>'+esc(r.ciudad)+'</td><td class="mono">'+esc(r.created_at)+'</td></tr>';
    }).join('');
  }
  function load(){
    fetch('/panel/becas/api.php?q='+encodeURIComponent(q),{credentials:'same-origin',cache:'no-store'})
      .then(function(r){return r.json();}).then(function(j){ if(!j||!j.ok) throw 0; render(j); $('live').textContent='en vivo'; })
      .catch(function(){ $('live').textContent='sin conexión'; });
  }
  load(); setInterval(load,10000);
})();
