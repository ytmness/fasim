/* Mi drive: guardar el documento (autoguardado, Ctrl+S, conflicto entre pestañas). */
(function () {
  'use strict';
  var datos = JSON.parse(document.getElementById('mdDoc').textContent);
  var TOKEN = document.body.getAttribute('data-token') || '';
  var estado = document.getElementById('mdEdEstado');
  var bGuardar = document.getElementById('mdEdGuardar');
  var hTitulo = document.getElementById('mdEdTitulo');
  var ed = window.FasimDriveEditor.montar(document.getElementById('mdEditor'), { html: datos.html, titulo: datos.titulo });
  var editor = ed.editor;
  var version = datos.version, ruta = datos.r;
  var ultimoHtml = editor.getHTML(), ultimoTitulo = datos.titulo;
  var sucio = false, guardando = false, otraVez = false, timer = null;

  function toast(m) { var t = document.getElementById('toast'); if (!t) return; t.textContent = m; t.classList.add('show'); clearTimeout(toast._t); toast._t = setTimeout(function () { t.classList.remove('show'); }, 4000); }
  function pintar(txt, cls) { estado.textContent = txt; estado.className = 'md-ed-estado' + (cls ? ' ' + cls : ''); }
  function cambio() {
    var hayCambios = editor.getHTML() !== ultimoHtml || ed.titulo.value.trim() !== ultimoTitulo;
    sucio = hayCambios;
    if (sucio) { pintar('Cambios sin guardar', 'pend'); clearTimeout(timer); timer = setTimeout(guardar, 2500); }
    else pintar('Guardado');
  }
  editor.on('update', cambio);
  ed.titulo.addEventListener('input', cambio);
  ed.titulo.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); editor.commands.focus('start'); } });

  function enviar(forzar) {
    var html = editor.getHTML();
    var titulo = ed.titulo.value.trim() || 'Documento sin título';
    var f = new FormData();
    f.append('accion', 'guardar_doc'); f.append('r', ruta); f.append('html', html === '<p></p>' ? '' : html);
    f.append('version', version); f.append('titulo', titulo);
    if (forzar) f.append('forzar', '1');
    return fetch('/panel/drive/api.php', { method: 'POST', body: f, headers: { 'X-Drive-Token': TOKEN }, credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Respuesta inesperada (' + r.status + ').' }; }).then(function (j) { j._status = r.status; return j; }); })
      .then(function (j) { return { j: j, html: html, titulo: titulo }; });
  }
  function guardar(forzar) {
    clearTimeout(timer);
    if (guardando) { otraVez = true; return Promise.resolve(); }
    if (!sucio && !forzar) return Promise.resolve();
    guardando = true; pintar('Guardando…', 'pend'); bGuardar.disabled = true;
    return enviar(forzar).then(function (res) {
      var j = res.j;
      if (j.ok) {
        version = j.version; ultimoHtml = res.html === '' ? editor.getHTML() : res.html;
        if (j.ruta && j.ruta !== ruta) {
          ruta = j.ruta;
          var u = new URL(location.href); u.searchParams.set('r', ruta); history.replaceState(null, '', u.toString());
        }
        ultimoTitulo = (j.ruta || ruta).split('/').pop().replace(/\.fdoc$/i, '');
        if (ed.titulo.value.trim() !== ultimoTitulo && !j.aviso) ed.titulo.value = ultimoTitulo;
        hTitulo.textContent = ultimoTitulo; document.title = ultimoTitulo + ' · Mi drive · Panel FASIM';
        sucio = editor.getHTML() !== ultimoHtml || ed.titulo.value.trim() !== ultimoTitulo;
        pintar(sucio ? 'Cambios sin guardar' : 'Guardado', sucio ? 'pend' : '');
        if (j.aviso) toast(j.aviso);
      } else if (j.conflicto) {
        pintar('Conflicto', 'err');
        if (window.confirm('Este documento se guardó desde otra pestaña o ventana.\n\nAceptar = guardar MI versión encima.\nCancelar = recargar y ver la otra versión (se pierden tus cambios de aquí).')) {
          guardando = false; return guardar(true);
        }
        sucio = false; location.reload();
      } else {
        pintar('No se guardó', 'err'); toast(j.error || 'No se pudo guardar.');
      }
    }).catch(function () { pintar('Sin conexión · no se guardó', 'err'); })
      .then(function () { guardando = false; bGuardar.disabled = false; if (otraVez) { otraVez = false; if (sucio) guardar(); } });
  }
  bGuardar.addEventListener('click', function () { sucio = true; guardar(); });
  document.getElementById('mdEdPrint').addEventListener('click', function () { ed.imprimir(); });
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) { e.preventDefault(); sucio = true; guardar(); }
  });
  setInterval(function () { if (sucio && !guardando) guardar(); }, 30000);
  window.addEventListener('beforeunload', function (e) { if (sucio) { e.preventDefault(); e.returnValue = ''; } });
  if (!datos.html) editor.commands.focus('start');
})();
