/* Mi drive · Panel FASIM (Finder). Sin dependencias. */
(function () {
  'use strict';
  var B = document.body;
  var TOKEN = B.getAttribute('data-token') || '';
  var MAX = parseInt(B.getAttribute('data-max') || '0', 10);
  var R = B.getAttribute('data-r') || '';
  var VISTA = B.getAttribute('data-vista') || 'drive';
  var CUOTA = parseInt(B.getAttribute('data-cuota') || '0', 10);
  var USO = parseInt(B.getAttribute('data-uso') || '0', 10);
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var html = document.documentElement;
  var fd = $('#fd');

  function toast(msg, ms) {
    var t = $('#toast'); if (!t) return;
    t.textContent = msg; t.classList.add('show');
    clearTimeout(toast._t); toast._t = setTimeout(function () { t.classList.remove('show'); }, ms || 3200);
  }
  function tam(b) {
    if (b < 1024) return b + ' B';
    if (b < 1048576) return Math.round(b / 1024) + ' KB';
    if (b < 1073741824) return (b / 1048576).toFixed(1) + ' MB';
    return (b / 1073741824).toFixed(2) + ' GB';
  }
  function api(accion, datos, opt) {
    opt = opt || {};
    return new Promise(function (resolve, reject) {
      var fdata = new FormData();
      fdata.append('accion', accion);
      Object.keys(datos || {}).forEach(function (k) { fdata.append(k, datos[k]); });
      var x = new XMLHttpRequest();
      x.open('POST', '/panel/drive/api.php');
      x.setRequestHeader('X-Drive-Token', TOKEN);
      if (opt.progreso && x.upload) x.upload.onprogress = function (e) { if (e.lengthComputable) opt.progreso(e.loaded / e.total); };
      x.onload = function () {
        var j = null; try { j = JSON.parse(x.responseText); } catch (e) {}
        if (x.status === 413) return reject(new Error('El archivo es demasiado grande para el servidor.'));
        if (!j) return reject(new Error('Respuesta inesperada del servidor (' + x.status + ').'));
        if (!j.ok) { var er = new Error(j.error || 'Error'); er.datos = j; er.status = x.status; return reject(er); }
        resolve(j);
      };
      x.onerror = function () { reject(new Error('Sin conexión con el servidor.')); };
      x.send(fdata);
    });
  }
  function recargar() { location.reload(); }

  /* ---------- Diálogo genérico ---------- */
  var dlg = $('#dlgGen');
  function dialogo(o) {
    return new Promise(function (resolve) {
      if (!dlg || typeof dlg.showModal !== 'function') {
        if (o.input) { var v = window.prompt(o.titulo, o.valor || ''); resolve(v === null ? null : v); }
        else resolve(window.confirm(o.titulo + '\n\n' + (o.texto || '')) ? true : null);
        return;
      }
      $('#dlgGenT').textContent = o.titulo;
      $('#dlgGenP').textContent = o.texto || '';
      $('#dlgGenP').hidden = !o.texto;
      var L = $('#dlgGenL'), I = $('#dlgGenI'), ok = $('#dlgGenOk');
      L.hidden = !o.input;
      I.value = o.valor || '';
      ok.textContent = o.ok || 'Aceptar';
      ok.className = 'btn ' + (o.peligro ? 'peligro' : 'btn-rojo');
      var listo = false;
      function fin(v) { if (listo) return; listo = true; dlg.close(); resolve(v); }
      $('#dlgGenForm').onsubmit = function (e) { e.preventDefault(); fin(o.input ? I.value : true); };
      $$('[data-cerrar]', dlg).forEach(function (b) { b.onclick = function () { fin(null); }; });
      dlg.oncancel = function (e) { e.preventDefault(); fin(null); };
      dlg.showModal();
      if (o.input) {
        setTimeout(function () {
          I.focus();
          var p = (o.valor || '').lastIndexOf('.');
          if (o.selBase && p > 0) I.setSelectionRange(0, p); else I.select();
        }, 30);
      } else ok.focus();
    });
  }

  /* ---------- Vista y barra lateral ---------- */
  function pintarVista() {
    var v = html.getAttribute('data-vista') || 'iconos';
    $$('.fd-seg [data-vista]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-vista') === v ? 'true' : 'false'); });
  }
  $$('.fd-seg [data-vista]').forEach(function (b) {
    b.addEventListener('click', function () {
      var v = b.getAttribute('data-vista');
      html.setAttribute('data-vista', v);
      try { localStorage.setItem('md_vista', v); } catch (e) {}
      pintarVista();
    });
  });
  pintarVista();
  var movil = function () { return window.matchMedia('(max-width: 820px)').matches; };
  var sideBtn = $('#fdSideBtn');
  if (sideBtn) sideBtn.addEventListener('click', function () {
    if (movil()) { fd.classList.toggle('side-open'); return; }
    var off = html.getAttribute('data-lateral') === '0';
    html.setAttribute('data-lateral', off ? '1' : '0');
    try { localStorage.setItem('md_lateral', off ? '1' : '0'); } catch (e) {}
  });
  var scrim = $('#fdScrim');
  if (scrim) scrim.addEventListener('click', function () { fd.classList.remove('side-open'); });
  var back = $('#fdBack'), fwd = $('#fdFwd');
  if (back) { back.disabled = history.length < 2; back.addEventListener('click', function () { history.back(); }); }
  if (fwd) fwd.addEventListener('click', function () { history.forward(); });

  if (!fd || !TOKEN) return;

  /* ---------- Selección, abrir, menú ---------- */
  var items = $$('.fd-item');
  var tactil = window.matchMedia('(hover: none)').matches;
  function sel(el) { items.forEach(function (i) { i.classList.toggle('sel', i === el); }); }
  function abrir(el) {
    var u = el.getAttribute('data-open'); if (!u) return;
    var k = el.getAttribute('data-kind');
    if (k === 'file' && /[?&]ver=1/.test(u)) window.open(u, '_blank', 'noopener');
    else location.href = u;
  }
  function nombreVisible(el) {
    var n = el.getAttribute('data-name') || '';
    var k = el.getAttribute('data-kind');
    return (k === 'doc' || k === 'hoja' || k === 'pres') ? n.replace(/\.(fdoc|fsheet|fslide)$/i, '') : n;
  }
  async function renombrar(el) {
    var k = el.getAttribute('data-kind');
    var actual = nombreVisible(el);
    var v = await dialogo({ titulo: 'Cambiar nombre', input: true, valor: actual, ok: 'Guardar', selBase: k === 'file',
      texto: k === 'file' ? 'La extensión del archivo no cambia.' : '' });
    if (v === null) return;
    v = v.trim(); if (!v || v === actual) return;
    try { await api('renombrar', { r: el.getAttribute('data-ruta'), nombre: v }); recargar(); }
    catch (e) { toast(e.message); }
  }
  async function aPapelera(el) {
    var n = nombreVisible(el);
    var ok = await dialogo({ titulo: 'Mover a la papelera', texto: '«' + n + '» se va a tu papelera. Desde ahí lo puedes restaurar.', ok: 'Mover', peligro: true });
    if (!ok) return;
    try { await api('papelera', { r: el.getAttribute('data-ruta') }); recargar(); }
    catch (e) { toast(e.message); }
  }
  var menu = $('#fdMenu');
  function cerrarMenu() { if (menu) menu.hidden = true; }
  function abrirMenu(el, x, y) {
    if (!menu) return;
    sel(el);
    var k = el.getAttribute('data-kind');
    var ops = [['Abrir', function () { abrir(el); }]];
    if (k !== 'folder') ops.push(['Descargar', function () { location.href = el.getAttribute('data-dl'); }]);
    ops.push(['sep']);
    ops.push(['Cambiar nombre', function () { renombrar(el); }]);
    ops.push(['Mover a la papelera', function () { aPapelera(el); }, 'danger']);
    menu.innerHTML = '';
    ops.forEach(function (o) {
      if (o[0] === 'sep') { var s = document.createElement('div'); s.className = 'sep'; menu.appendChild(s); return; }
      var b = document.createElement('button'); b.type = 'button'; b.textContent = o[0]; if (o[2]) b.className = o[2];
      b.addEventListener('click', function () { cerrarMenu(); o[1](); });
      menu.appendChild(b);
    });
    menu.hidden = false;
    var w = menu.offsetWidth, h = menu.offsetHeight;
    menu.style.left = Math.max(6, Math.min(x, window.innerWidth - w - 6)) + 'px';
    menu.style.top = Math.max(6, Math.min(y, window.innerHeight - h - 6)) + 'px';
  }
  document.addEventListener('click', function (e) { if (menu && !menu.hidden && !menu.contains(e.target)) cerrarMenu(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrarMenu(); });
  window.addEventListener('scroll', cerrarMenu, true);

  items.forEach(function (el) {
    el.addEventListener('click', function (e) {
      var more = e.target.closest('.fd-more');
      if (more) { e.stopPropagation(); var r = more.getBoundingClientRect(); abrirMenu(el, r.left, r.bottom + 4); return; }
      if (tactil) { abrir(el); return; }
      sel(el);
    });
    el.addEventListener('dblclick', function () { abrir(el); });
    el.addEventListener('contextmenu', function (e) { e.preventDefault(); abrirMenu(el, e.clientX, e.clientY); });
    el.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); abrir(el); }
      else if (e.key === 'F2') { e.preventDefault(); renombrar(el); }
      else if (e.key === 'Delete' || (e.key === 'Backspace' && (e.metaKey || e.ctrlKey))) { e.preventDefault(); aPapelera(el); }
    });
    el.addEventListener('focus', function () { sel(el); });
  });
  var view = $('#fdView');
  if (view) view.addEventListener('click', function (e) { if (!e.target.closest('.fd-item')) sel(null); });

  /* ---------- Crear ---------- */
  var bCarpeta = $('#mdNuevaCarpeta'), bDoc = $('#mdNuevoDoc'), bSubir = $('#mdSubir'), inFile = $('#mdFile');
  if (bCarpeta) bCarpeta.addEventListener('click', async function () {
    var v = await dialogo({ titulo: 'Nueva carpeta', input: true, valor: 'Carpeta nueva', ok: 'Crear' });
    if (v === null || !v.trim()) return;
    try { await api('crear_carpeta', { r: R, nombre: v.trim() }); recargar(); } catch (e) { toast(e.message); }
  });
  var NUEVOS = {
    doc: { titulo: 'Nuevo documento', valor: 'Documento sin título' },
    hoja: { titulo: 'Nueva hoja de cálculo', valor: 'Hoja de cálculo sin título' },
    pres: { titulo: 'Nueva presentación', valor: 'Presentación sin título' }
  };
  async function crearNuevo(tipo) {
    var c = NUEVOS[tipo]; if (!c) return;
    var v = await dialogo({ titulo: c.titulo, input: true, valor: c.valor, ok: 'Crear y abrir' });
    if (v === null) return;
    try {
      var j = tipo === 'doc' ? await api('crear_doc', { r: R, nombre: v.trim() }) : await api('crear_office', { r: R, tipo: tipo, nombre: v.trim() });
      location.href = j.abrir;
    } catch (e) { toast(e.message); }
  }
  if (bDoc) bDoc.addEventListener('click', function () { crearNuevo('doc'); });
  var bNuevo = $('#mdNuevo'), popNuevo = $('#mdNuevoPop');
  function cerrarNuevo() { if (popNuevo && !popNuevo.hidden) { popNuevo.hidden = true; bNuevo.setAttribute('aria-expanded', 'false'); } }
  if (bNuevo && popNuevo) {
    bNuevo.addEventListener('click', function (e) {
      e.stopPropagation();
      var abrirlo = popNuevo.hidden; popNuevo.hidden = !abrirlo; bNuevo.setAttribute('aria-expanded', abrirlo ? 'true' : 'false');
      if (abrirlo) { var b1 = popNuevo.querySelector('button'); if (b1) b1.focus(); }
    });
    popNuevo.addEventListener('click', function (e) {
      var b = e.target.closest('[data-nuevo]'); if (!b) return;
      cerrarNuevo(); crearNuevo(b.getAttribute('data-nuevo'));
    });
    document.addEventListener('click', function (e) { if (!e.target.closest('.fd-nuevo')) cerrarNuevo(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrarNuevo(); });
  }

  /* ---------- Subir (botón y arrastrar) ---------- */
  var prog = null;
  function progreso(txt, f) {
    if (!prog) { prog = document.createElement('div'); prog.className = 'fd-prog'; prog.innerHTML = '<i></i><span></span>'; fd.appendChild(prog); }
    prog.querySelector('span').textContent = txt;
    prog.querySelector('i').style.width = Math.round((f || 0) * 100) + '%';
  }
  var TAM_PARTE = 8 * 1024 * 1024;
  async function subirPorPartes(f, destino, alProgreso) {
    var off = 0, id = '';
    while (off < f.size) {
      var fin = Math.min(off + TAM_PARTE, f.size);
      var datos = { r: destino, nombre: f.name, total: String(f.size), parte: f.slice(off, fin) };
      if (id) datos.id = id;
      var j = await api('subir_parte', datos);
      var a = j.archivo || {};
      id = a.id || id;
      off = a.recibido || fin;
      alProgreso(off / f.size);
      if (a.listo) return j;
    }
  }
  async function subir(files, destino) {
    files = Array.prototype.slice.call(files || []);
    if (!files.length) return;
    var hechos = 0, errores = [];
    for (var i = 0; i < files.length; i++) {
      var f = files[i];
      if (MAX && f.size > MAX) { errores.push(f.name + ': pasa de ' + tam(MAX)); continue; }
      if (CUOTA && USO + f.size > CUOTA) { errores.push(f.name + ': no hay espacio en tu drive'); continue; }
      try {
        progreso('Subiendo ' + f.name + ' (' + (i + 1) + ' de ' + files.length + ')', 0);
        var alProg = function (p) { progreso('Subiendo ' + f.name + ' (' + (i + 1) + ' de ' + files.length + ')', p); };
        if (f.size > TAM_PARTE) await subirPorPartes(f, destino, alProg);
        else await api('subir', { r: destino, archivo: f }, { progreso: alProg });
        USO += f.size; hechos++;
      } catch (e) { errores.push(f.name + ': ' + e.message); }
    }
    if (prog) { prog.remove(); prog = null; }
    if (errores.length) {
      await dialogo({ titulo: hechos ? 'Se subieron ' + hechos + ' de ' + files.length : 'No se pudo subir', texto: errores.join('\n'), ok: 'Entendido' });
    } else toast(hechos === 1 ? 'Archivo subido.' : hechos + ' archivos subidos.');
    if (hechos) recargar();
  }
  if (bSubir && inFile) {
    bSubir.addEventListener('click', function () { inFile.click(); });
    inFile.addEventListener('change', function () { subir(inFile.files, R); inFile.value = ''; });
  }
  if (VISTA === 'drive' && view) {
    var ov = null, prof = 0;
    function overlay(on, txt) {
      if (!on) { if (ov) { ov.remove(); ov = null; } return; }
      if (!ov) { ov = document.createElement('div'); ov.className = 'fd-dropov'; ov.innerHTML = '<div><svg class="big"><use href="#i-up"></use></svg><b></b><span></span></div>'; view.appendChild(ov); }
      ov.querySelector('b').textContent = txt;
      ov.querySelector('span').textContent = MAX ? 'Máx. ' + tam(MAX) + ' por archivo' : 'Sin límite por archivo · tu drive tiene ' + tam(CUOTA);
    }
    var hayArchivos = function (e) { return e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') >= 0; };
    var marcado = null;
    function marcar(el) { if (marcado && marcado !== el) marcado.classList.remove('fd-drop-ok'); marcado = el; if (el) el.classList.add('fd-drop-ok'); }
    document.addEventListener('dragenter', function (e) { if (!hayArchivos(e)) return; prof++; overlay(true, 'Suelta para subir a ' + (R ? '«' + R.split('/').pop() + '»' : 'Mi drive')); });
    document.addEventListener('dragleave', function (e) { if (!hayArchivos(e)) return; prof = Math.max(0, prof - 1); if (!prof) { overlay(false); marcar(null); } });
    document.addEventListener('dragover', function (e) {
      if (!hayArchivos(e)) return;
      e.preventDefault();
      var f = e.target.closest && e.target.closest('.fd-item.is-folder, .fd-tree a[data-drop-ruta]');
      marcar(f || null);
      if (ov) ov.querySelector('b').textContent = 'Suelta para subir a ' + (f ? '«' + (f.getAttribute('data-name') || f.textContent.trim()) + '»' : (R ? '«' + R.split('/').pop() + '»' : 'Mi drive'));
    });
    document.addEventListener('drop', function (e) {
      if (!hayArchivos(e)) return;
      e.preventDefault(); prof = 0; overlay(false);
      var f = e.target.closest && e.target.closest('.fd-item.is-folder, .fd-tree a[data-drop-ruta]');
      marcar(null);
      var destino = f ? (f.getAttribute('data-ruta') !== null ? f.getAttribute('data-ruta') : f.getAttribute('data-drop-ruta')) : R;
      subir(e.dataTransfer.files, destino || '');
    });
  }

  /* ---------- Papelera ---------- */
  $$('.md-pap-row').forEach(function (row) {
    var marca = row.getAttribute('data-marca'), n = row.getAttribute('data-name');
    $('.md-restaurar', row).addEventListener('click', async function () {
      try { await api('restaurar', { marca: marca }); toast('Restaurado.'); recargar(); } catch (e) { toast(e.message); }
    });
    $('.md-eliminar', row).addEventListener('click', async function () {
      var ok = await dialogo({ titulo: 'Eliminar para siempre', texto: '«' + n.replace(/\.fdoc$/i, '') + '» se borra definitivamente y libera su espacio. No se puede deshacer.', ok: 'Eliminar', peligro: true });
      if (!ok) return;
      try { await api('eliminar', { marca: marca }); toast('Eliminado.'); recargar(); } catch (e) { toast(e.message); }
    });
  });
})();
