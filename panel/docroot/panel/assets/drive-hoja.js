/* Mi drive · hojas de cálculo: carga, importación de .xlsx/.csv, autoguardado con control de versión (409) y exportación. */
(function () {
  'use strict';
  var nodo = document.getElementById('mdHoja');
  if (!nodo) return;
  var cfg = JSON.parse(nodo.textContent || '{}');
  var $ = function (id) { return document.getElementById(id); };
  var elHoja = $('mhHoja'), elEstado = $('mhEstado'), elTitulo = $('mhTitulo'), elAviso = $('mhAviso');
  var ruta = cfg.r, version = cfg.version || '', modo = cfg.modo, ultimo = null, sucio = false, guardando = false, tGuardar = 0, inst = null;
  var tituloGuardado = cfg.titulo;

  function estado(t, c) { elEstado.textContent = t; elEstado.className = 'mh-estado ' + c; }
  var tToast = 0;
  function toast(t) { var e = $('mhToast'); e.textContent = t; e.classList.add('ver'); clearTimeout(tToast); tToast = setTimeout(function () { e.classList.remove('ver'); }, 4200); }
  function aviso(t) { elAviso.textContent = t || ''; elAviso.hidden = !t; }
  function titulo() { var t = (elTitulo.value || '').trim(); return t || 'Hoja de cálculo sin título'; }
  function nombreArchivo(ext) { return titulo().replace(/[\\/:*?"<>|\u0000-\u001f]+/g, '-').slice(0, 120) + '.' + ext; }
  function bajar(blob, nombre) {
    var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = nombre;
    document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 4000);
  }

  function api(accion, datos, nombreBlob) {
    var fd = new FormData(); fd.append('accion', accion);
    Object.keys(datos).forEach(function (k) { var v = datos[k]; if (v instanceof Blob) fd.append(k, v, nombreBlob || 'contenido.json'); else fd.append(k, v); });
    return fetch(cfg.api, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Drive-Token': cfg.token } }).then(function (res) {
      return res.json().catch(function () { return null; }).then(function (j) {
        if (res.status === 409) { var e = new Error((j && j.error) || 'Conflicto'); e.conflicto = true; throw e; }
        if (!res.ok || !j || !j.ok) throw new Error((j && j.error) || ('Error ' + res.status));
        return j;
      });
    });
  }

  function serializar() { return JSON.stringify(inst.obtener()); }
  function urlDe(r) { return '/panel/drive/hoja.php?r=' + encodeURIComponent(r); }

  function guardar(forzar) {
    if (!inst || guardando) return Promise.resolve();
    var json = serializar();
    var cambioTitulo = titulo() !== tituloGuardado;
    if (!forzar && json === ultimo && !cambioTitulo) { sucio = false; estado('Guardado', 'ok'); return Promise.resolve(); }
    guardando = true; estado('Guardando…', 'pend');
    var paso = Promise.resolve();
    if (modo === 'importar') {
      // primera edición de un .xlsx/.csv: se crea una hoja de Mi drive junto al original (el original no se toca)
      paso = api('crear_office', { r: cfg.carpeta, tipo: 'hoja', nombre: titulo() }).then(function (j) {
        ruta = j.ruta; version = j.version || ''; modo = 'nativo';
        var base = String(ruta.split('/').pop() || '').replace(/\.fsheet$/i, '');
        elTitulo.value = base; tituloGuardado = base;
        history.replaceState(null, '', urlDe(ruta));
        aviso('Se creó «' + base + '» en Mi drive con tus cambios. El archivo original no se modificó.');
      });
    }
    return paso.then(function () {
      var datos = { r: ruta, version: forzar ? '' : version, titulo: titulo(), contenido: new Blob([json], { type: 'application/json' }) };
      if (forzar) datos.forzar = '1';
      return api('guardar_office', datos);
    }).then(function (j) {
      version = j.version; ultimo = json;
      if (j.ruta && j.ruta !== ruta) { ruta = j.ruta; history.replaceState(null, '', urlDe(ruta)); }
      tituloGuardado = j.ruta ? String(j.ruta.split('/').pop()).replace(/\.fsheet$/i, '') : titulo();
      if (j.aviso) { toast(j.aviso); elTitulo.value = tituloGuardado; }
      document.title = tituloGuardado + ' · Mi drive · Panel FASIM';
      sucio = false; estado('Guardado', 'ok');
    }).catch(function (e) {
      if (e && e.conflicto) {
        estado('Conflicto', 'err'); guardando = false;
        if (window.confirm('Esta hoja cambió en otra pestaña o ventana.\n\nAceptar: guardar tu versión encima.\nCancelar: recargar la versión guardada (pierdes tus cambios sin guardar).')) return guardar(true);
        sucio = false; location.reload(); return;
      }
      estado('No se guardó', 'err'); toast((e && e.message) || 'No se pudo guardar.');
    }).then(function () { guardando = false; });
  }
  function programar(ms) { clearTimeout(tGuardar); tGuardar = setTimeout(guardar, ms || 2500); }
  function marcar() { sucio = true; estado('Sin guardar', 'pend'); programar(); }

  function cargarSnapshot(H) {
    if (modo !== 'importar') return Promise.resolve({ snapshot: cfg.contenido && cfg.contenido.sheets ? cfg.contenido : null, filtros: null });
    return fetch(cfg.origen, { credentials: 'same-origin' }).then(function (r) {
      if (!r.ok) throw new Error('No se pudo leer el archivo original.');
      return r.arrayBuffer();
    }).then(function (buf) {
      if (cfg.ext === 'csv') {
        var txt;
        try { txt = new TextDecoder('utf-8', { fatal: true }).decode(buf); } catch (e) { txt = new TextDecoder('windows-1252').decode(buf); }
        return H.csvASnapshot(txt, cfg.titulo);
      }
      return H.xlsxASnapshot(buf, cfg.titulo);
    });
  }

  function iniciar() {
    var H = window.FasimHojas;
    if (modo === 'importar') aviso('Estás viendo «' + cfg.titulo + '.' + cfg.ext + '». Si lo editas, tus cambios se guardan en una hoja nueva de Mi drive; el archivo original no se modifica. Usa «Descargar» para obtener un .xlsx.');
    cargarSnapshot(H).then(function (d) {
      elHoja.innerHTML = '';
      inst = H.montar(elHoja, { snapshot: d.snapshot, filtros: d.filtros, nombre: cfg.titulo });
      window.FasimHojaActual = inst;
      setTimeout(function () {
        var nueva = modo === 'nativo' && !(cfg.contenido && cfg.contenido.sheets);
        ultimo = nueva ? '' : serializar();
        estado(nueva ? 'Sin guardar' : (modo === 'importar' ? 'Original sin cambios' : 'Guardado'), nueva ? 'pend' : 'ok');
        if (nueva) programar(600);
        inst.alCambiar(marcar);
        if (cfg.exportar === 'xlsx' || cfg.exportar === 'csv') accion(cfg.exportar);
      }, modo === 'importar' ? 2500 : 900);   // deja terminar el cálculo inicial de fórmulas
    }).catch(function (e) {
      elHoja.innerHTML = '';
      var p = document.createElement('p'); p.className = 'mh-404';
      p.textContent = 'No se pudo abrir el archivo: ' + ((e && e.message) || e) + '. Puedes descargarlo desde Mi drive.';
      elHoja.appendChild(p); estado('Error', 'err');
    });
  }

  function accion(a) {
    if (!inst) return;
    if (a === 'xlsx') return inst.exportarXlsx().then(function (b) { bajar(b, nombreArchivo('xlsx')); }).catch(function (e) { toast('No se pudo exportar: ' + e.message); });
    if (a === 'csv') return inst.exportarCsv().then(function (b) { bajar(b, nombreArchivo('csv')); }).catch(function (e) { toast('No se pudo exportar: ' + e.message); });
    if (a === 'imprimir') return inst.imprimir();
    if (a === 'copia') {
      toast('Guardando copia .xlsx…');
      return inst.exportarXlsx().then(function (b) { return api('subir', { r: cfg.carpeta, archivo: b }, nombreArchivo('xlsx')); })
        .then(function (j) { toast('Copia guardada en Mi drive: ' + ((j.archivo && j.archivo.nombre) || nombreArchivo('xlsx'))); })
        .catch(function (e) { toast('No se pudo guardar la copia: ' + e.message); });
    }
  }

  // menús
  function cerrarMenus() { document.querySelectorAll('.mh-pop').forEach(function (m) { m.hidden = true; }); }
  document.querySelectorAll('[data-menu]').forEach(function (b) {
    b.addEventListener('click', function (e) { e.stopPropagation(); var m = $(b.getAttribute('data-menu')); var ab = m.hidden; cerrarMenus(); m.hidden = !ab; });
  });
  document.addEventListener('click', cerrarMenus);
  document.querySelectorAll('[data-acc]').forEach(function (b) { b.addEventListener('click', function () { cerrarMenus(); accion(b.getAttribute('data-acc')); }); });
  document.querySelectorAll('[data-graf]').forEach(function (b) {
    b.addEventListener('click', function () {
      cerrarMenus(); if (!inst) return;
      var t = window.prompt('Título de la gráfica (opcional):', '');
      if (t === null) return;
      inst.insertarGrafica(b.getAttribute('data-graf'), t).then(function () { marcar(); }).catch(function (e) { toast(e.message || 'No se pudo crear la gráfica.'); });
    });
  });
  $('mhGuardar').addEventListener('click', function () { guardar(); });
  elTitulo.addEventListener('input', function () { sucio = true; estado('Sin guardar', 'pend'); programar(1500); });
  elTitulo.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); elTitulo.blur(); guardar(); } });
  window.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) { e.preventDefault(); e.stopPropagation(); guardar(); } }, true);
  window.addEventListener('beforeunload', function (e) { if (sucio || guardando) { e.preventDefault(); e.returnValue = ''; } });
  setInterval(function () { if (sucio) guardar(); }, 30000);

  if (window.FasimHojas) iniciar(); else window.addEventListener('fasim-hojas-listo', iniciar, { once: true });
})();
