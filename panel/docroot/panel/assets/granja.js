(function(){
  'use strict';
  var API='/panel/granja/api.php';
  var $=function(id){return document.getElementById(id);};
  var rows=[], sel=null, lastThreadSig='', lineNames={}, busy=false;
  var PREG=[['r1_transporte','Transporte'],['r2_quincena','Quincena'],['r3_descansos','Descansos'],['r4_confianza','Confianza']];
  var ESTADOS={pendiente:'Pendiente',en_curso:'En curso',completada:'Completada',omitida:'Omitida',baja:'Baja'};
  var WA_EST={sent:'Enviado',delivered:'Entregado',read:'Leído',failed:'Falló'};
  function waSt(s){return WA_EST[s]||s;}

  // asesor
  // Con sesión Zoho el campo viene de solo lectura con el nombre de la sesión (data-zoho); sin sesión, igual que siempre.
  var asesor=$('asesor'), asesorZoho=asesor.getAttribute('data-zoho')==='1';
  if(!asesorZoho){
    asesor.value=localStorage.getItem('fasimAsesor')||'';
    asesor.addEventListener('change',function(){localStorage.setItem('fasimAsesor',asesor.value.trim());});
  }

  Array.prototype.forEach.call($('fLinea').options,function(o){ if(o.value) lineNames[o.value]=o.getAttribute('data-numero')||o.textContent.replace(' (pendiente)','').trim(); });

  function el(tag,cls,text){var e=document.createElement(tag); if(cls)e.className=cls; if(text!=null)e.textContent=text; return e;}
  function toast(t,err){var x=$('toast'); x.textContent=t; x.className='toast show'+(err?' err':''); clearTimeout(x._t); x._t=setTimeout(function(){x.className='toast';},2600);}
  function setLive(ok){var l=$('live'); l.textContent=ok?'en vivo':'sin conexión'; l.className='live'+(ok?'':' off');}
  function fmtTel(t){t=String(t||''); if(/^521\d{10}$/.test(t)) return '+52 1 '+t.substr(3,3)+' '+t.substr(6,3)+' '+t.substr(9); if(/^52\d{10}$/.test(t)) return '+52 '+t.substr(2,3)+' '+t.substr(5,3)+' '+t.substr(8); return '+'+t;}
  // fechas humanas (las *_local ya vienen en hora de Monterrey: 'YYYY-MM-DD HH:MM:SS')
  var MESES=['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'];
  function hoyMty(dd){ var d=new Date(Date.now()-(dd||0)*86400000);
    try{ return new Intl.DateTimeFormat('en-CA',{timeZone:'America/Monterrey',year:'numeric',month:'2-digit',day:'2-digit'}).format(d); }catch(e){ return d.toISOString().substr(0,10); } }
  function h12(f){ var h=+f.substr(11,2), m=f.substr(14,2); var ap=h<12?'a.m.':'p.m.'; h=h%12||12; return h+':'+m+' '+ap; }
  function diaHum(f){ var d=f.substr(0,10); if(d===hoyMty()) return 'hoy'; if(d===hoyMty(1)) return 'ayer';
    var s=(+f.substr(8,2))+' '+MESES[+f.substr(5,2)-1]; if(f.substr(0,4)!==hoyMty().substr(0,4)) s+=' '+f.substr(0,4); return 'el '+s; }
  function cuando(f){ if(!f||f.length<16) return ''; return diaHum(f)+' a las '+h12(f); }
  function cuandoCorto(f,ref){ if(!f||f.length<16) return ''; return (ref && ref.substr(0,10)===f.substr(0,10)) ? h12(f) : cuando(f); }
  function hora(f){ return cuando(f); }
  // respuesta guardada -> texto normal: quita ' | Nota: ' y palitos, sin repetir partes
  function limpiaResp(v){
    if(v==null) return '';
    var partes=String(v).split(/\s*\|\s*/), out=[], vistos={};
    partes.forEach(function(p){
      p=p.replace(/^\s*nota\s*:\s*/i,'').trim(); if(!p) return;
      if(p==='(omitida)'){ p='Prefirió no contestar'; }
      var k=p.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9ñ ]+/g,' ').replace(/\s+/g,' ').trim();
      if(vistos[k]) return; vistos[k]=1;
      p=p.charAt(0).toUpperCase()+p.slice(1);
      if(!/[.!?…]$/.test(p)) p+='.';
      out.push(p);
    });
    if(out.length>1) out=out.filter(function(p){return p!=='Prefirió no contestar.';});
    return out.join(' ');
  }
  function corto(f){ if(!f) return ''; return f.substr(5,11).replace('-','/'); }
  function lineLabel(r){ return lineNames[r.phone_number_id] || (r.numero_linea?fmtTel(r.numero_linea):'—'); }

  function api(method,action,params,body){
    var url=API+'?action='+encodeURIComponent(action)+(params||'');
    var o={method:method,credentials:'same-origin',headers:{'Accept':'application/json'}};
    if(body){o.headers['Content-Type']='application/json';o.headers['X-Fasim-Panel']='1';o.body=JSON.stringify(body);}
    return fetch(url,o).then(function(r){return r.json().catch(function(){return {ok:false,error:'HTTP '+r.status};}).then(function(j){j._status=r.status;return j;});});
  }

  function filtros(){
    return {q:$('q').value.trim().toLowerCase().replace(/[\s+\-]/g,''), linea:$('fLinea').value, estado:$('fEstado').value,
            atencion:$('fAtencion').value, alerta:$('fAlerta').checked};
  }
  function pasa(r,f){
    if(f.linea && r.phone_number_id!==f.linea) return false;
    if(f.estado && r.estado!==f.estado) return false;
    if(f.atencion && principal(r).k!==f.atencion) return false;
    if(f.alerta && !+r.alerta_riesgo) return false;
    if(f.q){ var h=(String(r.wa_id||r.telefono)+' '+(r.nombre||'')).toLowerCase().replace(/[\s+\-]/g,''); if(h.indexOf(f.q)<0) return false; }
    return true;
  }
  // Un estado principal: En curso | Completada | Baja | Por tomar | En atención | Atendida (+ pendiente/omitida)
  function principal(r){
    if(+r.baja===1||r.estado==='baja') return {k:'baja',l:'Baja'};
    if(r.modo==='humano') return {k:'en_atencion',l:'En atención',s:r.tomado_por?'Tomada por '+r.tomado_por:''};
    if(r.atencion==='por_tomar') return {k:'por_tomar',l:'Por tomar',s:'Pide contacto'};
    if(r.atencion==='atendida') return {k:'atendida',l:'Atendida',s:r.atendida_por?'por '+r.atendida_por:''};
    return {k:r.estado,l:ESTADOS[r.estado]||r.estado};
  }
  function tags(r,box,withLine){
    var p=principal(r);
    var pill=el('span','tag main '+p.k,p.l); if(p.s) pill.title=p.s; box.appendChild(pill);
    if(p.s) box.appendChild(el('span','sub',p.s));
    if(['por_tomar','en_atencion','atendida'].indexOf(p.k)>=0 && ESTADOS[r.estado]) box.appendChild(el('span','sub','Encuesta '+ESTADOS[r.estado].toLowerCase()));
    if(+r.alerta_riesgo){ var a=el('span','alert-ico','⚠'); a.title='Alerta de riesgo'; box.appendChild(a); }
    if(r.ultimo_wa_estado) box.appendChild(el('span','sub wa-'+r.ultimo_wa_estado, waSt(r.ultimo_wa_estado)));
    if(withLine) box.appendChild(el('span','sub linea',lineLabel(r)));
  }
  function renderList(){
    var f=filtros(), list=$('list'), shown=rows.filter(function(r){return pasa(r,f);});
    $('nShown').textContent=shown.length;
    var frag=document.createDocumentFragment();
    if(!shown.length) frag.appendChild(el('p','desc pad',rows.length?'Nada con esos filtros.':'Todavía no hay conversaciones.'));
    shown.forEach(function(r){
      var b=el('button','rowc'+(sel===r.telefono?' sel':'')); b.type='button'; b.setAttribute('data-tel',r.telefono);
      var l1=el('div','l1'); l1.appendChild(el('span','tel',fmtTel(r.wa_id||r.telefono)/*[chats30]*/));
      if(r.nombre && r.nombre!=='~') l1.appendChild(el('span','nm',r.nombre));
      l1.appendChild(el('span','when',corto(r.fecha_ultima_local))); b.appendChild(l1);
      b.appendChild(el('div','l2',(r.ultimo_dir==='out'?'↪ ':'')+(r.ultimo_texto||'')));
      var t=el('div','tags'); tags(r,t,true); b.appendChild(t);
      b.addEventListener('click',function(){abrir(r.telefono);});
      frag.appendChild(b);
    });
    var st=list.scrollTop; list.replaceChildren(frag); list.scrollTop=st;
  }
  function renderCounts(c){
    document.querySelectorAll('#stats [data-k]').forEach(function(n){var k=n.getAttribute('data-k'); n.textContent=(c&&c[k]!=null)?c[k]:0;});
  }
  function cargarLista(){
    return api('GET','list').then(function(j){
      if(!j.ok){setLive(false); if(j._status===401) location.reload(); return;}
      setLive(true); rows=j.rows||[]; renderCounts(j.counts); renderList();
      if(j.now) $('reloj').textContent=j.now;
    }).catch(function(){setLive(false);});
  }
  // líneas: solo en el select #fLinea; las no conectadas llevan "(pendiente)" y se actualizan solas
  function cargarLineas(){
    api('GET','lines').then(function(j){
      if(!j.ok||!j.lineas) return;
      var opt=$('fLinea'), cur=opt.value, sigOld=opt.getAttribute('data-sig')||'';
      var sig=JSON.stringify(j.lineas.map(function(l){return [l.id,l.numero,l.estado];}));
      j.lineas.forEach(function(l){ lineNames[l.id]=l.numero; });
      if(sig!==sigOld){
        var frag=document.createDocumentFragment(); frag.appendChild(new Option('Todas las líneas',''));
        j.lineas.forEach(function(l){
          var ok=l.estado==='CONNECTED';
          var o=new Option(l.numero+(ok?'':' (pendiente)'),l.id);
          o.setAttribute('data-numero',l.numero);
          o.title='Phone Number ID '+l.id+(ok?' · conectado':' · '+(l.estado||'pendiente'))+(l.calidad?' · calidad '+l.calidad:'');
          frag.appendChild(o);
        });
        opt.replaceChildren(frag); opt.setAttribute('data-sig',sig);
        if(cur && !Array.prototype.some.call(opt.options,function(o){return o.value===cur;})) cur='';
        opt.value=cur;
      }
      renderList();
    }).catch(function(){});
  }
  ['q','fLinea','fEstado','fAtencion','fAlerta'].forEach(function(id){
    $(id).addEventListener(id==='q'?'input':'change',function(){
      renderList();
    });
  });

  function abrir(tel){
    sel=tel; lastThreadSig=''; $('threadEmpty').hidden=true; $('thread').hidden=false; $('split').classList.add('open');
    renderList(); cargarHilo(true);
    if(history.replaceState) history.replaceState(null,'','#'+tel);
  }
  $('backBtn').addEventListener('click',function(){$('split').classList.remove('open');});

  function cargarHilo(forceBottom){
    if(!sel) return Promise.resolve();
    var tel=sel;
    return api('GET','thread','&tel='+encodeURIComponent(tel)).then(function(j){
      if(tel!==sel) return;
      if(!j.ok){ if(j._status===404){$('thMeta').textContent='No existe esta conversación.';} return; }
      var sig=JSON.stringify([j.mensajes.length, j.mensajes.length?j.mensajes[j.mensajes.length-1].id:0, j.encuesta, Math.floor((j.ventana_seg||0)/60)]);
      if(sig===lastThreadSig) return; lastThreadSig=sig;
      renderHilo(j, forceBottom);
    });
  }

  /* [banco-resumen] resumen con las preguntas reales del banco */
  var ELEC={asesor:'Pidió hablar con un asesor',grupo:'Pidió el link del grupo',ahora_no:'Dijo «Ahora no»'};
  function renderBanco(b, an){
    var c=el('div','ans ans-cierre');
    c.appendChild(el('b',null,'Cierre'));
    var t=b.eleccion?ELEC[b.eleccion]||b.eleccion:(b.completada?'Aún no elige (asesor / grupo / ahora no)':'Encuesta sin terminar');
    c.appendChild(el('span',null,t+(b.eleccion_local?' · '+hora(b.eleccion_local):'')));
    if(b.incumplimiento===1) c.appendChild(el('span','flag-inc','Señala incumplimiento'));
    if(b.resumen){var dt=el('details','res-env'); dt.appendChild(el('summary',null,'Mensaje de cierre enviado')); dt.appendChild(el('span',null,b.resumen)); c.appendChild(dt);}
    an.appendChild(c);
    b.preguntas.forEach(function(p){
      var d=el('div','ans ans-b'+(p.seg?' ans-seg':'')+(p.dolor>=2?' ans-arde':(p.dolor===1?' ans-reg':'')));
      d.appendChild(el('b',null,p.seg?'↳ Seguimiento':(p.pos+'. '+(p.tema||'Pregunta')+(p.extra?' · extra':''))));
      d.appendChild(el('i','q',p.pregunta));
      if(p.omitida) d.appendChild(el('span','none','La saltó'));
      else if(!p.respondida) d.appendChild(el('span','none','Sin respuesta todavía'));
      else {
        d.appendChild(el('span','op',p.opcion||'(texto)'));
        if(p.detalle && p.detalle!==p.opcion) d.appendChild(el('span','det','«'+p.detalle+'»'));
      }
      an.appendChild(d);
    });
  }
  function renderHilo(j, forceBottom){
    var e=j.encuesta;
    $('thName').textContent=fmtTel(e.wa_id||e.telefono)+(e.nombre&&e.nombre!=='~'?' · '+e.nombre:'');
    var meta='Línea '+lineLabel(e);
    if(e.fecha_inicio_local) meta+=' · empezó '+cuando(e.fecha_inicio_local);
    if(e.fecha_ultima_local) meta+=' · última actividad '+cuandoCorto(e.fecha_ultima_local,e.fecha_inicio_local);
    var nResp=PREG.filter(function(p){return limpiaResp(e[p[0]])!=='';}).length;
    if(e.banco&&e.banco.preguntas&&e.banco.preguntas.length){ /* [banco-resumen] */
      meta+=' · '+e.banco.n_resp+' de '+e.banco.n_plan+' contestadas'+(e.banco.completada?' · encuesta completa':'');
    } else if(e.estado==='en_curso'){
      var sig=PREG.filter(function(p){return limpiaResp(e[p[0]])==='';})[0];
      meta+=' · '+nResp+' de '+PREG.length+' contestadas'+(sig?' · sigue la de '+sig[1].toLowerCase():'');
    } else if(e.estado==='completada') meta+=' · encuesta completa ('+nResp+' de '+PREG.length+' contestadas)';
    $('thMeta').textContent=meta;
    var fl=$('thFlags'); fl.replaceChildren(); tags(e,fl,false);
    var hist=[];
    if(e.fecha_pide_contacto_local && +e.pide_contacto) hist.push('Pidió contacto '+hora(e.fecha_pide_contacto_local));
    if(e.tomado_en_local) hist.push('Tomada'+(e.tomado_por?' por '+e.tomado_por:'')+' '+hora(e.tomado_en_local));
    if(e.modo!=='humano' && e.liberado_en_local) hist.push('Devuelta al bot '+hora(e.liberado_en_local)+(e.atencion==='atendida'?' · atendida':''));
    if(hist.length) fl.appendChild(el('span','hist',hist.join(' → ')));
    var an=$('answers'); an.replaceChildren();
    if(e.banco&&e.banco.preguntas&&e.banco.preguntas.length) renderBanco(e.banco, an); else
    PREG.forEach(function(p,i){var d=el('div','ans'); d.appendChild(el('b',null,(i+1)+'. '+p[1])); var v=limpiaResp(e[p[0]]); d.appendChild(v?el('span',null,v):el('span','none','Sin respuesta')); if(e[p[0]]) d.title=String(e[p[0]]); an.appendChild(d);});
    var box=$('msgs'), nearBottom=box.scrollHeight-box.scrollTop-box.clientHeight<80;
    var frag=document.createDocumentFragment();
    if(!j.mensajes.length) frag.appendChild(el('p','desc','Sin mensajes todavía.'));
    j.mensajes.forEach(function(m){
      var who=m.direccion==='in'?'in':'out', ases=(m.autor||'').indexOf('asesor:')===0;
      var t=m.texto||(m.tipo&&m.tipo!=='text'?'['+m.tipo+']':'');
      var line=el('div','msgline '+who);
      var b=el('div','bub '+who+(ases?' asesor':'')+(/^\[NO ENVIADO\]/.test(t)||m.wa_estado==='failed'?' fail':''));
      var autor=who==='in'?'Trabajador':(ases?'Asesor · '+m.autor.substr(7):'Bot FASIM');
      b.appendChild(el('div','who',autor));
      b.appendChild(el('div','txt',t));
      var meta=(m.fecha_local||'').substr(11,5);
      if(who==='out'&&m.wa_estado) meta+=' · '+waSt(m.wa_estado);
      b.appendChild(el('div','meta',meta));
      b.title=(m.fecha_local||'')+(m.wa_error?' · '+m.wa_error:'');
      line.appendChild(b); frag.appendChild(line);
    });
    box.replaceChildren(frag);
    if(forceBottom||nearBottom) box.scrollTop=box.scrollHeight;
    // controles de asesor
    var humano=e.modo==='humano', baja=+e.baja===1||e.estado==='baja', v=j.ventana_seg;
    $('takeBtn').textContent=e.atencion==='atendida'?'Volver a tomar':'Tomar chat';
    $('takeBtn').hidden=humano; $('releaseBtn').hidden=!humano; $('takeBtn').disabled=baja;
    var puede=humano && !baja && v>0;
    $('texto').disabled=!puede; $('sendBtn').disabled=!puede;
    var note;
    if(baja) note='Esta persona pidió baja. No se le puede escribir.';
    else if(!humano) note='El bot está atendiendo. Toma el chat para responder tú; mientras lo tengas, el bot no contesta.';
    else if(!(v>0)) note='Pasaron más de 24 h desde su último mensaje: WhatsApp no deja mandar texto libre hasta que vuelva a escribir.';
    else note='Tú tienes el chat'+(e.tomado_por?' ('+e.tomado_por+')':'')+'. Ventana de WhatsApp abierta: quedan '+Math.floor(v/3600)+' h '+Math.floor(v%3600/60)+' min. Lo que escribas sale por WhatsApp desde '+lineLabel(e)+'.';
    $('composerNote').textContent=note;
  }
  function accion(action,extra){
    if(!sel||busy) return Promise.resolve();
    busy=true;
    var body={telefono:sel,asesor:asesor.value.trim()}; for(var k in extra) body[k]=extra[k];
    return api('POST',action,'',body).then(function(j){
      if(!j.ok){toast(j.error||'No se pudo',true); return j;}
      lastThreadSig=''; return Promise.all([cargarHilo(true),cargarLista()]).then(function(){return j;});
    }).catch(function(){toast('Sin conexión con el panel',true);}).finally(function(){busy=false;});
  }
  $('takeBtn').addEventListener('click',function(){
    if(!asesorZoho && !asesor.value.trim()){asesor.focus(); toast('Escribe tu nombre de asesor arriba',true); return;}
    accion('take',{}).then(function(j){ if(j&&j.ok){toast('Chat tomado. El bot ya no contesta aquí.'); $('texto').focus();} });
  });
  $('releaseBtn').addEventListener('click',function(){
    if(!confirm('¿Devolver este chat al bot? El bot retoma la encuesta cuando la persona vuelva a escribir.')) return;
    accion('release',{}).then(function(j){ if(j&&j.ok) toast('Chat devuelto al bot'); });
  });
  $('composer').addEventListener('submit',function(ev){
    ev.preventDefault(); var t=$('texto').value.trim(); if(!t) return;
    $('sendBtn').disabled=true;
    accion('send',{texto:t}).then(function(j){ if(j&&j.ok){$('texto').value=''; toast('Enviado por WhatsApp');} else {$('sendBtn').disabled=false;} });
  });
  $('texto').addEventListener('keydown',function(ev){ if(ev.key==='Enter'&&(ev.ctrlKey||ev.metaKey)){ev.preventDefault(); $('composer').requestSubmit();} });

  // alto adaptativo del bloque lista+chat: el espacio visible real que queda bajo los filtros.
  // Si queda muy poco (pantalla baja), usa toda la pantalla bajo la barra fija y la página baja un poco.
  function ajustaAlto(){
    var sp=$('split'), main=document.querySelector('.content.gj'); if(!sp||!main) return;
    var vh=window.innerHeight, bar=document.querySelector('.topbar');
    var barH=bar?bar.getBoundingClientRect().height:0;
    var top=sp.getBoundingClientRect().top+window.scrollY;
    var pad=parseFloat(getComputedStyle(main).paddingBottom)||0;
    var libre=vh-top-pad, completo=vh-barH-2*pad;
    var alto=libre>=completo*0.62?libre:completo;
    document.documentElement.style.setProperty('--gj-alto',Math.max(0,Math.floor(alto))+'px');
  }
  ajustaAlto();
  window.addEventListener('resize',ajustaAlto);
  if(window.ResizeObserver){ var ro=new ResizeObserver(ajustaAlto); ['stats','q'].forEach(function(id){var n=$(id); if(n) ro.observe(n.closest('section')||n);}); }
  // el resumen recuerda si el asesor lo dejó abierto o cerrado
  var rs=$('resumen');
  if(rs){ if(localStorage.getItem('fasimResumen')==='0') rs.open=false;
    rs.addEventListener('toggle',function(){ localStorage.setItem('fasimResumen',rs.open?'1':'0'); }); }

  // tiempo real: lista cada 4 s, hilo abierto cada 3 s, líneas cada 2 min
  cargarLista().then(function(){ var h=location.hash.replace('#',''); if(/^\d{8,40}$/.test(h)) abrir(h); });
  cargarLineas();
  setInterval(function(){ if(!document.hidden) cargarLista(); },4000);
  setInterval(function(){ if(!document.hidden && sel) cargarHilo(false); },3000);
  setInterval(cargarLineas,120000);
  document.addEventListener('visibilitychange',function(){ if(!document.hidden){cargarLista(); cargarHilo(false);} });
})();
