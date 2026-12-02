<?php
declare(strict_types=1);
require_once '/var/www/fasim-panel/lib/sidebar.php';
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Resultados votación | FASIM</title>
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="<?php echo fasim_panel_h(fasim_panel_sidebar_css_href()); ?>">
<style>

/* Integración con el sidebar fijo del panel */
.top .menu-toggle, .header .menu-toggle { border-color: rgba(255,255,255,.35); color: #fff; }
.header .menu-toggle { margin-right: 8px; }

@font-face{font-family:'Inter';src:url('/fonts/Inter-Regular.woff2') format('woff2');font-weight:400;font-display:swap}
@font-face{font-family:'Inter';src:url('/fonts/Inter-Medium.woff2') format('woff2');font-weight:500;font-display:swap}
@font-face{font-family:'Inter';src:url('/fonts/Inter-Bold.woff2') format('woff2');font-weight:700;font-display:swap}
:root{
  --rojo:#E11E2E; --rojo-osc:#B8121F; --rojo-hero:#EA3837;
  --carbon:#232424; --gris:#595A5A; --hueso:#F3F3F2; --blanco:#FFFFFF; --tinta:#1B1C1C;
  --linea:rgba(35,36,36,.12); --texto-claro:#C9CACA;
  --sans:'Inter','Helvetica Neue',Arial,sans-serif; --logo-map:var(--blanco);
}
*{box-sizing:border-box}
body{margin:0;font:400 14px/1.45 var(--sans);color:var(--tinta);background:var(--hueso)}
.top{background:var(--carbon);color:var(--blanco);padding:14px 20px;display:flex;align-items:center;gap:16px;position:sticky;top:0;z-index:20;box-shadow:0 2px 12px rgba(0,0,0,.2)}
.top .logo{width:140px;color:var(--blanco);--logo-map:var(--blanco);display:block;flex:none}
.top .logo svg{width:100%;height:auto;display:block}
.top h1{font-size:16px;margin:0;font-weight:700}
.top .sub{color:var(--texto-claro);font-size:12px;margin:2px 0 0}
.top-mid{flex:1;min-width:0}
.top-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap;justify-content:flex-end}
.btn{display:inline-flex;align-items:center;gap:8px;font:700 13px/1 var(--sans);padding:10px 14px;border:0;border-radius:6px;cursor:pointer;text-decoration:none}
.btn-rojo{background:var(--rojo);color:#fff}.btn-rojo:hover{background:var(--rojo-osc)}
.btn-ghost{background:transparent;color:#fff;border:1px solid rgba(255,255,255,.25)}
.btn-ghost:hover{background:rgba(255,255,255,.08)}
.bell{position:relative;width:40px;height:40px;border-radius:8px;border:1px solid rgba(255,255,255,.2);background:transparent;color:#fff;cursor:pointer;display:grid;place-items:center}
.bell .badge{position:absolute;top:-4px;right:-4px;min-width:18px;height:18px;padding:0 5px;border-radius:999px;background:var(--rojo);color:#fff;font:700 11px/18px var(--sans);text-align:center}
.bell.muted{opacity:.55}
.wrap{max-width:1200px;margin:0 auto;padding:22px 16px 60px}
.cards{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:18px}
@media(max-width:800px){.cards{grid-template-columns:repeat(2,1fr)}}
.stat{background:var(--blanco);border-radius:8px;padding:16px 18px;box-shadow:0 4px 16px rgba(0,0,0,.05)}
.stat .lbl{font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--gris);margin:0 0 6px}
.stat .num{font-size:32px;font-weight:700;margin:0;color:var(--tinta)}
.stat.regalo .num{color:var(--rojo)}
.toolbar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:14px}
.toolbar input[type=search]{flex:1;min-width:180px;padding:11px 14px;border:2px solid var(--linea);border-radius:6px;font:500 14px var(--sans)}
.toolbar input:focus{outline:none;border-color:var(--rojo)}
.filters{display:flex;flex-wrap:wrap;gap:6px}
.toolbar-empresas{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.toolbar-empresas .lbl-emp{font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--gris)}
.chip{padding:9px 12px;border-radius:999px;border:1.5px solid var(--linea);background:var(--blanco);font:600 13px var(--sans);cursor:pointer}
.chip.on{background:var(--rojo);border-color:var(--rojo);color:#fff}
.panel{background:var(--blanco);border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.05);overflow:auto}
table{width:100%;border-collapse:collapse;min-width:900px}
th,td{padding:11px 12px;text-align:left;border-bottom:1px solid var(--linea);vertical-align:top}
th{font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--gris);background:var(--hueso);position:sticky;top:0}
tr.new{background:#FFE1E3}
tr.rep td.nombre{font-weight:700}
.tag{display:inline-block;padding:4px 8px;border-radius:4px;font:700 12px/1 var(--sans)}
.tag.regalo{background:#fde8ea;color:var(--rojo-osc)}
.tag.rifa{background:var(--hueso);color:var(--carbon)}
.tag.rep{background:#303030;color:#fff;margin-left:6px}
.empty{padding:40px;text-align:center;color:var(--gris)}
.foot-meta{margin-top:12px;font-size:12px;color:var(--gris);display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap}
.toast{position:fixed;right:16px;bottom:16px;background:var(--carbon);color:#fff;padding:14px 16px;border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.25);max-width:320px;z-index:50;display:none}
.toast.show{display:block}
.toast strong{color:var(--rojo-hero)}
.mono{font-variant-numeric:tabular-nums;letter-spacing:.02em}
@media(max-width:640px){.top{flex-wrap:wrap}.stat .num{font-size:26px}}
</style>
</head>
<body>
<?php fasim_panel_shell_open('vot'); ?>
<header class="top">
  <button type="button" class="menu-toggle" id="menuBtn" aria-label="Abrir menú">☰</button>
<a class="logo" href="https://fasim.com.mx/" aria-label="FASIM">
    <svg viewBox="0 0 672.98 212.56" role="img" aria-hidden="true"><use href="#logo-fasim"/></svg>
  </a>
  <div class="top-mid">
    <h1>Votación fin de año</h1>
    <p class="sub">Resultados en vivo · America/Monterrey</p>
  </div>
  <div class="top-actions">
    <button type="button" class="bell" id="bell" title="Notificaciones" aria-label="Notificaciones">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2a2 2 0 0 1-.6 1.4L4 17h5"/><path d="M9 17a3 3 0 0 0 6 0"/></svg>
      <span class="badge" id="badge" hidden>0</span>
    </button>
    <button type="button" class="btn btn-ghost" id="btnAvisos">Activar avisos</button>
    <a class="btn btn-ghost" id="exp-csv" href="export.php?fmt=csv&amp;empresa=schneider">CSV</a>
    <a class="btn btn-rojo" id="exp-xlsx" href="export.php?fmt=xlsx&amp;empresa=schneider">Excel</a>
  </div>
</header>
<div class="wrap">
  <div class="cards">
    <div class="stat"><p class="lbl">Total</p><p class="num" id="n-total">0</p></div>
    <div class="stat regalo"><p class="lbl">Regalo parejo</p><p class="num" id="n-regalo">0</p></div>
    <div class="stat"><p class="lbl">Mega rifa</p><p class="num" id="n-rifa">0</p></div>
    <div class="stat"><p class="lbl">Nombres repetidos</p><p class="num" id="n-rep">0</p></div>
  </div>
  <div class="toolbar">
    <input type="search" id="q" placeholder="Buscar nombre, nómina, teléfono o correo…" autocomplete="off">
    <div class="toolbar-empresas" id="empresas">
      <span class="lbl-emp">Empresa</span>
      <button type="button" class="chip on" data-e="schneider">Schneider Electric</button>
      <button type="button" class="chip" data-e="trouw-nutrition">Trouw Nutrition</button>
      <button type="button" class="chip" data-e="todas">Todas las empresas</button>
    </div>
    <div class="filters" id="filters">
      <button type="button" class="chip on" data-f="todas">Todas</button>
      <button type="button" class="chip" data-f="regalo">Regalo</button>
      <button type="button" class="chip" data-f="rifa">Rifa</button>
      <button type="button" class="chip" data-f="repetidos">Repetidos</button>
    </div>
  </div>
  <div class="panel">
    <table>
      <thead><tr id="thead-row">
        <th>ID</th><th>Nombre</th><th>Nómina</th><th>Teléfono</th><th>Correo</th><th>Voto</th><th>Fecha y hora</th>
      </tr></thead>
      <tbody id="tbody"><tr><td colspan="7" class="empty">Cargando…</td></tr></tbody>
    </table>
  </div>
  <div class="foot-meta">
    <span id="meta">—</span>
    <span>Recarga cada 10 s</span>
  </div>
</div>
<div class="toast" id="toast"></div>
<script>
(function(){
  var filtro='todas', empresa='schneider', q='', maxId=0, seenMax=0, unread=0, mute=false;
  var LS_READ='fasim_votacion_read_max', LS_MUTE='fasim_votacion_mute';
  try{ seenMax=parseInt(localStorage.getItem(LS_READ)||'0',10)||0; mute=localStorage.getItem(LS_MUTE)==='1'; }catch(e){}
  var bell=document.getElementById('bell'), badge=document.getElementById('badge');
  if(mute) bell.classList.add('muted');
  function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]);});}
  function setBadge(){
    if(unread>0){badge.hidden=false;badge.textContent=String(unread); document.title='('+unread+') Resultados votación | FASIM';}
    else{badge.hidden=true; document.title='Resultados votación | FASIM';}
  }
  function toast(html){var t=document.getElementById('toast'); t.innerHTML=html; t.classList.add('show'); clearTimeout(toast._tm); toast._tm=setTimeout(function(){t.classList.remove('show');},5000);}
  function beep(){ if(mute) return; try{ var ctx=new (window.AudioContext||window.webkitAudioContext)(); var o=ctx.createOscillator(), g=ctx.createGain(); o.connect(g); g.connect(ctx.destination); o.frequency.value=880; g.gain.value=0.04; o.start(); setTimeout(function(){o.stop();ctx.close();},180);}catch(e){} }
  function notify(title, body){ if(mute) return; if(window.Notification && Notification.permission==='granted'){ try{ new Notification(title,{body:body}); }catch(e){} } }
  document.getElementById('btnAvisos').addEventListener('click',function(){ if(!window.Notification){ alert('Este navegador no soporta avisos.'); return; } Notification.requestPermission(); });
  bell.addEventListener('click',function(){ mute=!mute; bell.classList.toggle('muted',mute); try{ localStorage.setItem(LS_MUTE, mute?'1':'0'); }catch(e){} if(!mute){ unread=0; setBadge(); try{ localStorage.setItem(LS_READ,String(maxId)); seenMax=maxId; }catch(e){} } });
  document.getElementById('filters').addEventListener('click',function(e){ var b=e.target.closest('.chip'); if(!b) return; filtro=b.getAttribute('data-f'); [].forEach.call(document.querySelectorAll('#filters .chip'),function(c){c.classList.toggle('on',c===b);}); load(); });
  document.getElementById('empresas').addEventListener('click',function(e){ var b=e.target.closest('.chip'); if(!b) return; empresa=b.getAttribute('data-e')||'schneider'; [].forEach.call(document.querySelectorAll('#empresas .chip'),function(c){c.classList.toggle('on',c===b);}); maxId=0; load(); });
  var qEl=document.getElementById('q'), qtm; qEl.addEventListener('input',function(){ clearTimeout(qtm); qtm=setTimeout(function(){ q=qEl.value.trim(); load(); },250); });
  function syncExport(){
    var e=encodeURIComponent(empresa);
    var csv=document.getElementById('exp-csv'), xlsx=document.getElementById('exp-xlsx');
    if(csv) csv.href='export.php?fmt=csv&empresa='+e;
    if(xlsx) xlsx.href='export.php?fmt=xlsx&empresa='+e;
  }
  function render(data){
    document.getElementById('n-total').textContent=data.totales.total;
    document.getElementById('n-regalo').textContent=data.totales.regalo;
    document.getElementById('n-rifa').textContent=data.totales.rifa;
    document.getElementById('n-rep').textContent=data.totales.nombres_repetidos;
    document.getElementById('meta').textContent='Servidor: '+data.server_time+' (Monterrey) · '+data.votos.length+' filas';
    var showEmp=empresa==='todas';
    var colCount=showEmp?8:7;
    var head=document.getElementById('thead-row');
    if(head){
      head.innerHTML=showEmp
        ? '<th>ID</th><th>Empresa</th><th>Nombre</th><th>Nómina</th><th>Teléfono</th><th>Correo</th><th>Voto</th><th>Fecha y hora</th>'
        : '<th>ID</th><th>Nombre</th><th>Nómina</th><th>Teléfono</th><th>Correo</th><th>Voto</th><th>Fecha y hora</th>';
    }
    var prevMax=maxId; maxId=data.max_id||0;
    if(prevMax && maxId>prevMax){
      var nuevos=data.votos.filter(function(v){return v.id>prevMax;});
      if(nuevos.length){ unread += nuevos.length; setBadge(); beep(); var n=nuevos[0]; toast('<strong>Nuevo voto</strong><br>'+esc(n.nombre)+' · '+esc(n.opcion_label)); notify('Nuevo voto FASIM', n.nombre+' · '+n.opcion_label); }
    } else if(!prevMax && seenMax && maxId>seenMax){ unread = Math.max(0, maxId-seenMax); setBadge(); }
    if(!mute){ try{ localStorage.setItem(LS_READ,String(maxId)); seenMax=maxId; }catch(e){} }
    var tb=document.getElementById('tbody');
    if(!data.votos.length){ tb.innerHTML='<tr><td colspan="'+colCount+'" class="empty">Sin votos todavía.</td></tr>'; return; }
    tb.innerHTML=data.votos.map(function(v){
      var cls='';
      if(prevMax && v.id>prevMax) cls+=' new';
      if(v.repetido) cls+=' rep';
      return '<tr class="'+cls.trim()+'">'
        +'<td class="mono">'+v.id+'</td>'
        +(showEmp?'<td>'+esc(v.empresa_label||v.empresa||'')+'</td>':'')
        +'<td class="nombre">'+esc(v.nombre)+(v.repetido?' <span class="tag rep">×'+v.veces+'</span>':'')+'</td>'
        +'<td class="mono">'+esc(v.nomina)+'</td>'
        +'<td class="mono">'+esc(v.telefono)+'</td>'
        +'<td>'+esc(v.correo)+'</td>'
        +'<td><span class="tag '+esc(v.opcion)+'">'+esc(v.opcion_label)+'</span></td>'
        +'<td class="mono">'+esc(v.created_at)+'</td>'
        +'</tr>';
    }).join('');
  }
  function load(){
    syncExport();
    var url='datos.php?opcion='+encodeURIComponent(filtro)+'&empresa='+encodeURIComponent(empresa)+'&q='+encodeURIComponent(q)+'&since='+encodeURIComponent(String(seenMax||0));
    fetch(url,{credentials:'same-origin',cache:'no-store'})
      .then(function(r){ if(r.status===401){ throw new Error('auth'); } return r.json(); })
      .then(function(j){ if(!j||!j.ok) throw 0; render(j); })
      .catch(function(err){
        if(err && err.message==='auth'){ document.getElementById('tbody').innerHTML='<tr><td colspan="7" class="empty">Necesitas iniciar sesión (mismo acceso que confirmaciones).</td></tr>'; }
      });
  }
  load(); setInterval(load,10000);
})();
</script>
<?php fasim_panel_shell_close(); fasim_panel_sidebar_script(); ?>
</body>
</html>
