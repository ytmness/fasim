(function () {
  'use strict';
  var API = '/panel/archivo/api.php';
  var B = document.body;
  var token = B.getAttribute('data-token') || '';
  var MAX = parseInt(B.getAttribute('data-max') || '0', 10);
  var PUEDE = B.getAttribute('data-puede') === '1';
  var ADMIN = B.getAttribute('data-admin') === '1';
  var NIVEL = B.getAttribute('data-nivel') || '';
  var TITULAR = B.getAttribute('data-titular') || '';
  var SIN_PERMISO = 'Sólo ' + (TITULAR || 'el titular asignado') + ' o el administrador pueden hacer esto.';
  var SOLO_ADMIN = 'Sólo el administrador puede mandar a la papelera o restaurar.';
  var toastEl = document.getElementById('toast');
  var tTimer = null;
  var root = document.documentElement;
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }

  function toast(msg) {
    if (!toastEl) { alert(msg); return; }
    toastEl.textContent = msg;
    toastEl.classList.add('show');
    clearTimeout(tTimer);
    tTimer = setTimeout(function () { toastEl.classList.remove('show'); }, Math.max(4500, Math.min(15000, String(msg).length * 70)));
  }

  function post(fd) {
    fd.append('token', token);
    return fetch(API, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Archivo-Token': token } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Respuesta inválida (' + r.status + ')' }; }); })
      .then(function (j) { if (!j.ok) throw new Error(j.error || 'Error'); return j; });
  }
  function recargar() { location.reload(); }

  function carpeta() {
    var el = document.getElementById('carpetaQ');
    try { return el ? JSON.parse(el.textContent) : null; } catch (e) { return null; }
  }
  function fdCarpeta(accion, q) {
    q = q || carpeta() || {};
    var fd = new FormData();
    fd.append('accion', accion);
    ['e', 'c'].forEach(function (k) { fd.append(k, q[k] == null ? '' : q[k]); });
    if (q.req) fd.append('req', q.req);
    return fd;
  }

  /* ---------- Diálogos ---------- */
  document.addEventListener('click', function (e) {
    var c = e.target.closest && e.target.closest('[data-cerrar]');
    if (c) { var d = c.closest('dialog'); if (d && d.close) d.close(); return; }
    if (e.target.tagName === 'DIALOG' && e.target.open) e.target.close();
  });

  function pedir(o) {
    return new Promise(function (resolve) {
      var d = $('#dlgGen');
      if (!d || !d.showModal) {
        if (o.input) resolve(prompt(o.titulo, o.valor || ''));
        else resolve(confirm(o.titulo + (o.texto ? '\n' + o.texto : '')) ? 'ok' : null);
        return;
      }
      var inp = $('#dlgGenI'), lab = $('#dlgGenL'), ok = $('#dlgGenOk'), done = false;
      $('#dlgGenT').textContent = o.titulo;
      $('#dlgGenP').textContent = o.texto || '';
      lab.hidden = !o.input;
      lab.style.display = o.input ? '' : 'none';
      var selM = document.getElementById('dlgGenSel');
      if (selM) { if (o.mantenerSel) { selM.hidden = false; selM.style.display = 'block'; } else { selM.hidden = true; selM.style.display = 'none'; } }
      inp.value = o.valor || '';
      inp.required = !!o.input && !o.opcional;
      ok.textContent = o.ok || 'Aceptar';
      ok.classList.toggle('peligro', !!o.peligro);
      function fin(v) { if (done) return; done = true; if (d.open) d.close(); resolve(v); }
      $('#dlgGenForm').onsubmit = function (e) { e.preventDefault(); fin(o.input ? inp.value.trim() : 'ok'); };
      d.onclose = function () { fin(null); };
      d.showModal();
      if (o.input) { inp.focus(); inp.select(); }
    });
  }

  /* ---------- Formularios simples (empresa, planta, año, evento) ---------- */
  $$('form[data-accion]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var fd = new FormData(f);
      fd.append('accion', f.getAttribute('data-accion'));
      var b = f.querySelector('button[type=submit]');
      if (b) b.disabled = true;
      post(fd).then(recargar).catch(function (e) { toast(e.message); if (b) b.disabled = false; });
    });
  });

  var dlgNueva = $('#dlgNueva'), btnNueva = $('#fdNueva');
  if (btnNueva && dlgNueva) btnNueva.addEventListener('click', function () { dlgNueva.showModal(); var i = $('input:not([type=hidden])', dlgNueva); if (i) i.focus(); });
  var dlgAnio = $('#dlgAnio'), btnAnio = $('#fdAnio');
  if (btnAnio && dlgAnio) btnAnio.addEventListener('click', function () { dlgAnio.showModal(); var i = $('input[name=anio]', dlgAnio); if (i) i.focus(); });
  var dlgPend = $('#dlgPend'), btnPend = $('#fdPend');
  if (btnPend && dlgPend) btnPend.addEventListener('click', function () { dlgPend.showModal(); });
  var dlgTitular = $('#dlgTitular'), btnTitular = $('#fdTitularBtn');
  if (btnTitular && dlgTitular) btnTitular.addEventListener('click', function () { dlgTitular.showModal(); var i = $('input[name=correo]', dlgTitular); if (i) i.focus(); });

  /* ---------- Subida ---------- */
  var prog = $('#progreso');
  var TAM_PARTE = 8 * 1024 * 1024;
  function postParte(fd) {
    return new Promise(function (resolve, reject) {
      var x = new XMLHttpRequest();
      x.open('POST', API);
      x.setRequestHeader('X-Archivo-Token', token);
      x.onload = function () {
        var j = null; try { j = JSON.parse(x.responseText); } catch (e) {}
        if (x.status === 413) { reject(new Error('archivo demasiado grande')); return; }
        if (!j || !j.ok) { reject(new Error((j && j.error) || ('error ' + x.status))); return; }
        resolve(j);
      };
      x.onerror = function () { reject(new Error('error de red')); };
      x.upload.onprogress = function () {};
      x.send(fd);
    });
  }
  function subirPorPartes(file, q, onProg) {
    var offset = 0, id = '', total = file.size;
    function sig() {
      if (offset >= total) return Promise.resolve({ ok: true });
      var fin = Math.min(offset + TAM_PARTE, total);
      var blob = file.slice(offset, fin);
      var fd = fdCarpeta('subir_parte', q);
      fd.append('token', token);
      fd.append('nombre', file.name);
      fd.append('total', String(total));
      if (id) fd.append('id', id);
      fd.append('parte', blob, file.name);
      return postParte(fd).then(function (j) {
        id = j.id || id;
        offset = j.recibido || fin;
        if (onProg) onProg(offset / total);
        if (j.listo) return j;
        return sig();
      });
    }
    return sig();
  }
  function subirUno(file, q) {
    return new Promise(function (resolve, reject) {
      if (MAX && file.size > MAX) { reject(new Error(file.name + ': pasa del límite de ' + Math.round(MAX / 1048576) + ' MB')); return; }
      function marcar(p) {
        if (!prog) return;
        prog.querySelector('i').style.width = Math.round(100 * p) + '%';
      }
      if (file.size > TAM_PARTE) {
        subirPorPartes(file, q, marcar).then(resolve).catch(function (e) { reject(new Error(file.name + ': ' + e.message)); });
        return;
      }
      var fd = fdCarpeta('subir', q);
      fd.append('archivo', file, file.name);
      fd.append('token', token);
      var x = new XMLHttpRequest();
      x.open('POST', API);
      x.setRequestHeader('X-Archivo-Token', token);
      x.upload.onprogress = function (e) {
        if (!e.lengthComputable || !prog) return;
        marcar(e.loaded / e.total);
      };
      x.onload = function () {
        var j = null;
        try { j = JSON.parse(x.responseText); } catch (e) {}
        if (x.status === 413) { reject(new Error(file.name + ': archivo demasiado grande')); return; }
        if (!j || !j.ok) { reject(new Error(file.name + ': ' + ((j && j.error) || ('error ' + x.status)))); return; }
        resolve(j);
      };
      x.onerror = function () { reject(new Error(file.name + ': error de red')); };
      x.send(fd);
    });
  }
  function subir(files, q) {
    files = Array.prototype.slice.call(files || []);
    if (!files.length) return;
    if (prog) prog.hidden = false;
    var errores = [], i = 0;
    function sig() {
      if (i >= files.length) {
        if (errores.length) { toast(errores.join(' · ')); setTimeout(recargar, 3800); } else recargar();
        return;
      }
      var f = files[i++];
      if (prog) { prog.querySelector('i').style.width = '0'; prog.querySelector('span').textContent = 'Subiendo ' + i + ' de ' + files.length + ': ' + f.name; }
      subirUno(f, q).catch(function (e) { errores.push(e.message); }).then(sig);
    }
    sig();
  }
  var input = $('#files'), btnSubir = $('#fdSubir'), fd0 = $('#fd');
  var HOJA = !!fd0 && fd0.getAttribute('data-hoja') === '1';
  if (input) input.addEventListener('change', function () { subir(input.files); });
  if (btnSubir && input) btnSubir.addEventListener('click', function () { input.click(); });

  /* Arrastrar y soltar: al fondo de la carpeta abierta, o encima de un ícono/fila/árbol. */
  var ov = $('#fdDropOv'), ovTxt = $('#fdDropTxt'), depth = 0;
  function conArchivos(e) {
    var t = e.dataTransfer && e.dataTransfer.types;
    return !!t && Array.prototype.indexOf.call(t, 'Files') >= 0;
  }
  function limpiarDest() {
    $$('.fd-drop-ok, .fd-drop-no').forEach(function (x) { x.classList.remove('fd-drop-ok', 'fd-drop-no'); });
  }
  function destDe(el) {
    if (!el || !el.closest) return null;
    var n = el.closest('.fd-item.is-folder, .fd-tree .row');
    if (!n) return null;
    var drop = n.getAttribute('data-drop');
    if (drop !== 'ok' && drop !== 'no') return null;
    var nombre = n.getAttribute('data-name') || '';
    if (!nombre) {
      var a = n.querySelector('a, .fd-name span');
      nombre = a ? (a.textContent || '').trim() : '';
    }
    return {
      el: n,
      ok: drop === 'ok',
      puede: n.getAttribute('data-puede-editar') === '1',
      aviso: n.getAttribute('data-drop-aviso') || 'Esta carpeta no admite documentos.',
      nombre: nombre,
      q: { e: n.getAttribute('data-e') || '', c: n.getAttribute('data-c') || '' }
    };
  }
  function pintarDest(d) {
    limpiarDest();
    if (!d) return;
    d.el.classList.add((d.ok && d.puede) ? 'fd-drop-ok' : 'fd-drop-no');
  }
  function ocultarOv() {
    depth = 0;
    limpiarDest();
    if (ov) ov.hidden = true;
  }
  function actualizarDrag(e) {
    var d = destDe(e.target);
    pintarDest(d);
    if (d) {
      /* La carpeta resaltada se tiene que ver; el overlay a pantalla completa la taparía. */
      if (ov) ov.hidden = true;
      try { e.dataTransfer.dropEffect = (d.ok && d.puede) ? 'copy' : 'none'; } catch (x) {}
      return;
    }
    if (!ov) return;
    var ok = HOJA && PUEDE;
    ov.classList.toggle('deny', !ok);
    ovTxt.textContent = ok ? 'Suelta para subir aquí' : (!HOJA ? 'Suelta el archivo sobre una subcarpeta o una carpeta extra' : 'Sin permiso para subir aquí');
    ov.hidden = false;
    try { e.dataTransfer.dropEffect = ok ? 'copy' : 'none'; } catch (x) {}
  }
  window.addEventListener('dragenter', function (e) { if (!conArchivos(e)) return; e.preventDefault(); depth++; actualizarDrag(e); });
  window.addEventListener('dragover', function (e) {
    if (!conArchivos(e)) return;
    e.preventDefault();
    actualizarDrag(e);
  });
  window.addEventListener('dragleave', function (e) { if (!conArchivos(e)) return; depth = Math.max(0, depth - 1); if (!depth) ocultarOv(); });
  window.addEventListener('drop', function (e) {
    if (!conArchivos(e)) return;
    e.preventDefault();
    var d = destDe(e.target);
    var files = e.dataTransfer.files;
    ocultarOv();
    if (d) {
      if (d.ok && d.puede) { subir(files, d.q); return; }
      if (d.ok && !d.puede) { toast('Sin permiso para subir a «' + d.nombre + '». ' + SIN_PERMISO); return; }
      toast(d.aviso); return;
    }
    if (!HOJA) { toast('No se pueden soltar documentos aquí. Abre una subcarpeta (o una carpeta extra) o suelta el archivo encima de ella.'); return; }
    if (!PUEDE) { toast(SIN_PERMISO); return; }
    subir(files);
  });

  /* ---------- Menú contextual ---------- */
  var menu = $('#fdMenu');
  function menuOcultar() { if (menu) { menu.hidden = true; menu.innerHTML = ''; } }
  function menuMostrar(acc, x, y) {
    if (!menu) return;
    menu.innerHTML = '';
    acc.forEach(function (a) {
      if (a === '-') { var hr = document.createElement('div'); hr.className = 'sep'; menu.appendChild(hr); return; }
      var b = document.createElement('button');
      b.type = 'button'; b.setAttribute('role', 'menuitem'); b.textContent = a.t;
      if (a.danger) b.classList.add('danger');
      if (a.d) { b.disabled = true; b.title = SIN_PERMISO; }
      b.addEventListener('click', function (e) { e.stopPropagation(); menuOcultar(); if (!a.d) a.f(); });
      menu.appendChild(b);
    });
    menu.hidden = false;
    var w = menu.offsetWidth, h = menu.offsetHeight;
    var vx = Math.max(6, Math.min(x, window.innerWidth - w - 6));
    var vy = Math.max(6, Math.min(y, window.innerHeight - h - 6));
    menu.style.left = vx + 'px'; menu.style.top = vy + 'px';
    var p = $('button:not([disabled])', menu); if (p) p.focus({ preventScroll: true });
  }
  document.addEventListener('pointerdown', function (e) { if (menu && !menu.hidden && !menu.contains(e.target)) menuOcultar(); }, true);
  window.addEventListener('scroll', menuOcultar, true);
  window.addEventListener('resize', menuOcultar);

  /* ---------- Elementos: selección, abrir, acciones ---------- */
  var view = $('#fdView'), sel = null, lastPt = 'mouse', suprimir = false;
  document.addEventListener('pointerdown', function (e) { lastPt = e.pointerType || 'mouse'; }, true);

  function itemsEl() { return $$('.fd-item', view); }
  function seleccionar(el) {
    itemsEl().forEach(function (i) { i.classList.remove('sel'); i.removeAttribute('aria-selected'); });
    sel = el || null;
    if (el) { el.classList.add('sel'); el.setAttribute('aria-selected', 'true'); try { el.focus({ preventScroll: true }); } catch (e) {} }
  }
  function abrir(el) {
    if (!el) return;
    if (el.dataset.kind === 'folder') { location.href = el.dataset.open; return; }
    if (el.dataset.ver === '1') { var w = window.open(el.dataset.open, '_blank', 'noopener'); if (!w) location.href = el.dataset.open; }
    else location.href = el.dataset.open;
  }
  function renombrar(el) {
    var actual = el.dataset.file, base = actual.replace(/\.[^.]+$/, '');
    pedir({ titulo: 'Renombrar', texto: 'La extensión (' + (actual.match(/\.[^.]+$/) || [''])[0] + ') se conserva.', input: true, valor: base, ok: 'Renombrar' }).then(function (v) {
      if (!v || v === base) return;
      var fd = fdCarpeta('renombrar'); fd.append('archivo', actual); fd.append('nuevo', v);
      return post(fd).then(recargar).catch(function (e) { toast(e.message); });
    });
  }
  function papelera(el) {
    var n = el.dataset.file;
    pedir({ titulo: 'Mandar a la papelera', texto: '«' + n + '» se mueve a la papelera; se puede restaurar después.', ok: 'Mandar a papelera', peligro: true }).then(function (v) {
      if (!v) return;
      var fd = fdCarpeta('borrar'); fd.append('archivo', n);
      return post(fd).then(recargar).catch(function (e) { toast(e.message); });
    });
  }
  function papeleraCarpeta(el) {
    var n = el.dataset.name || 'esta carpeta';
    var tipo = el.dataset.tipoCarpeta || '';
    var et = tipo === 'empresa' ? 'la empresa, con sus notas' : (tipo === 'tramite' ? 'el trámite, con su lista de requisitos' : 'la carpeta extra');
    pedir({ titulo: 'Mandar carpeta a la papelera', texto: '«' + n + '» y todo lo que tiene (' + et + ') se mueve a la papelera. Se puede restaurar después. No se borra del servidor.', ok: 'Mandar a papelera', peligro: true }).then(function (v) {
      if (!v) return;
      var fd = new FormData();
      fd.append('accion', 'borrar_carpeta');
      fd.append('e', el.dataset.e || B.getAttribute('data-e') || '');
      fd.append('c', el.dataset.c || '');
      return post(fd).then(recargar).catch(function (e) { toast(e.message); });
    });
  }

  function qDeExtra(el) {
    return { e: el.getAttribute('data-e') || B.getAttribute('data-e') || '', c: el.getAttribute('data-c') || '' };
  }
  function renombrarExtra(el) {
    var actual = el.dataset.name || '';
    pedir({ titulo: 'Cambiar nombre', texto: 'La carpeta extra y lo que tiene se quedan en el mismo lugar.', input: true, valor: actual, ok: 'Guardar' }).then(function (v) {
      if (!v || v === actual) return;
      var fd = fdCarpeta('renombrar_extra', qDeExtra(el));
      fd.append('nombre', v);
      return post(fd).then(recargar).catch(function (e) { toast(e.message); });
    });
  }
  function renombrarTramite(el) {
    var actual = el.dataset.name || '';
    var desc = actual.indexOf(' — ') >= 0 ? actual.split(' — ').slice(1).join(' — ') : '';
    pedir({ titulo: 'Descripción del trámite', texto: 'El tipo de trámite y sus documentos no cambian. Deja vacío para quitar la descripción.', input: true, opcional: true, valor: desc, ok: 'Guardar' }).then(function (v) {
      if (v === null || v === desc) return;
      var fd = fdCarpeta('renombrar_tramite', qDeExtra(el));
      fd.append('nombre', v);
      return post(fd).then(recargar).catch(function (e) { toast(e.message); });
    });
  }
  function nuevaSubExtra(el) {
    pedir({ titulo: 'Nueva subcarpeta', texto: 'Se crea dentro de «' + (el.dataset.name || 'esta carpeta') + '».', input: true, valor: '', ok: 'Crear' }).then(function (v) {
      if (!v) return;
      var fd = fdCarpeta('crear_extra', qDeExtra(el));
      fd.append('nombre', v);
      return post(fd).then(recargar).catch(function (e) { toast(e.message); });
    });
  }
  function moverExtra(el) {
    var q = qDeExtra(el);
    var fd0 = fdCarpeta('destinos_extra', q);
    post(fd0).then(function (j) {
      var dest = (j.destinos || []);
      if (!dest.length) { toast('No hay otro lugar a donde moverla en esta empresa.'); return; }
      var d = document.getElementById('dlgGen');
      var inp = document.getElementById('dlgGenI'), lab = document.getElementById('dlgGenL');
      var sel = document.getElementById('dlgGenSel');
      if (!sel) {
        sel = document.createElement('select');
        sel.id = 'dlgGenSel';
        sel.style.width = '100%';
        sel.style.margin = '8px 0';
        lab.parentNode.insertBefore(sel, lab);
      }
      sel.innerHTML = '';
      dest.forEach(function (o, i) {
        var op = document.createElement('option');
        op.value = String(i);
        op.textContent = o.label;
        sel.appendChild(op);
      });
      sel.hidden = false;
      sel.style.display = 'block';
      pedir({ titulo: 'Mover carpeta extra', texto: '«' + (el.dataset.name || '') + '» se mueve con todo lo que tiene.', ok: 'Mover', mantenerSel: true }).then(function (v) {
        sel.hidden = true; sel.style.display = 'none';
        if (!v) return;
        var o = dest[parseInt(sel.value, 10)];
        if (!o) return;
        var fd = fdCarpeta('mover_extra', q);
        fd.append('destino_padre', o.padre || '');
        return post(fd).then(recargar).catch(function (e) { toast(e.message); });
      });
    }).catch(function (e) { toast(e.message); });
  }

  function accionesItem(el) {
    var out = [{ t: 'Abrir', f: function () { abrir(el); } }];
    if (el.dataset.kind === 'file') {
      out.push({ t: 'Renombrar', d: !PUEDE, f: function () { renombrar(el); } });
      out.push({ t: 'Descargar', f: function () { location.href = el.dataset.dl; } });
      if (ADMIN) {
        out.push('-');
        out.push({ t: 'Mandar a papelera', danger: true, f: function () { papelera(el); } });
      }
    } else if (el.dataset.kind === 'folder') {
      var tc = el.dataset.tipoCarpeta || '';
      if (tc === 'extra') {
        var puedeEx = el.getAttribute('data-puede-extra') === '1' || ADMIN;
        out.push({ t: 'Cambiar nombre', d: !puedeEx, f: function () { renombrarExtra(el); } });
        out.push({ t: 'Nueva subcarpeta', d: !puedeEx, f: function () { nuevaSubExtra(el); } });
        out.push({ t: 'Mover…', d: !puedeEx, f: function () { moverExtra(el); } });
        if (ADMIN) {
          out.push('-');
          out.push({ t: 'Mandar a papelera', danger: true, f: function () { papeleraCarpeta(el); } });
        }
      } else if (tc === 'tramite') {
        out.push({ t: 'Cambiar descripción', d: !PUEDE, f: function () { renombrarTramite(el); } });
        if (ADMIN) {
          out.push('-');
          out.push({ t: 'Mandar a papelera', danger: true, f: function () { papeleraCarpeta(el); } });
        }
      } else if (ADMIN && tc === 'empresa') {
        out.push('-');
        out.push({ t: 'Mandar a papelera', danger: true, f: function () { papeleraCarpeta(el); } });
      }
    }
    return out;
  }
  function vistaActual() { return root.getAttribute('data-vista') === 'lista' ? 'lista' : 'iconos'; }
  function accionesVista() {
    var out = [];
    if (HOJA) out.push({ t: 'Subir documentos…', d: !PUEDE, f: function () { if (input) input.click(); } });
    if (btnNueva) out.push({ t: (btnNueva.textContent || '').trim(), f: function () { btnNueva.click(); } });
    if (out.length) out.push('-');
    out.push({ t: vistaActual() === 'lista' ? 'Ver como íconos' : 'Ver como lista', f: function () { fijarVista(vistaActual() === 'lista' ? 'iconos' : 'lista'); } });
    out.push({ t: 'Actualizar', f: recargar });
    return out;
  }

  if (view) {
    view.addEventListener('click', function (e) {
      if (suprimir) { suprimir = false; return; }
      var it = e.target.closest('.fd-item');
      if (e.target.closest('.fd-more') && it) {
        e.stopPropagation(); seleccionar(it);
        var r = e.target.closest('.fd-more').getBoundingClientRect();
        menuMostrar(accionesItem(it), r.right - 4, r.bottom + 2);
        return;
      }
      if (it) { seleccionar(it); if (lastPt === 'touch') abrir(it); return; }
      if (!e.target.closest('.fd-vacio, .fd-panel, .fd-info')) seleccionar(null);
    });
    view.addEventListener('dblclick', function (e) {
      var it = e.target.closest('.fd-item');
      if (it && lastPt !== 'touch') abrir(it);
    });
    view.addEventListener('contextmenu', function (e) {
      if (e.target.closest('.fd-panel, .fd-info')) return;
      e.preventDefault();
      var it = e.target.closest('.fd-item');
      if (it) { seleccionar(it); menuMostrar(accionesItem(it), e.clientX, e.clientY); }
      else { seleccionar(null); menuMostrar(accionesVista(), e.clientX, e.clientY); }
    });
    /* Pulsación larga en celular */
    var lp = null, lpx = 0, lpy = 0;
    view.addEventListener('pointerdown', function (e) {
      var it = e.target.closest('.fd-item');
      if (!it || e.pointerType !== 'touch') return;
      lpx = e.clientX; lpy = e.clientY;
      clearTimeout(lp);
      lp = setTimeout(function () {
        suprimir = true; setTimeout(function () { suprimir = false; }, 700);
        seleccionar(it);
        if (navigator.vibrate) try { navigator.vibrate(10); } catch (x) {}
        menuMostrar(accionesItem(it), lpx, lpy);
      }, 520);
    });
    ['pointerup', 'pointercancel'].forEach(function (t) { view.addEventListener(t, function () { clearTimeout(lp); }); });
    view.addEventListener('pointermove', function (e) { if (lp && (Math.abs(e.clientX - lpx) > 10 || Math.abs(e.clientY - lpy) > 10)) clearTimeout(lp); });
    /* Miniatura rota: cae al ícono del tipo */
    document.addEventListener('error', function (e) {
      var im = e.target;
      if (!im || !im.classList || !im.classList.contains('fd-thumb')) return;
      var ns = 'http://www.w3.org/2000/svg', s = document.createElementNS(ns, 'svg'), u = document.createElementNS(ns, 'use');
      s.setAttribute('class', 'fd-svg'); u.setAttribute('href', '#' + (im.getAttribute('data-icono') || 'fd-file'));
      s.appendChild(u); im.replaceWith(s);
    }, true);
  }

  /* Teclado */
  document.addEventListener('keydown', function (e) {
    var t = e.target;
    if (e.key === 'Escape') { menuOcultar(); return; }
    if (!view || (t.closest && t.closest('dialog')) || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) return;
    var its = itemsEl();
    if (!its.length) return;
    var i = sel ? its.indexOf(sel) : -1;
    if (e.key === 'Enter' && sel) { e.preventDefault(); abrir(sel); }
    else if (e.key === 'F2' && sel && sel.dataset.kind === 'file') { e.preventDefault(); if (PUEDE) renombrar(sel); else toast(SIN_PERMISO); }
    else if (e.key === 'F2' && sel && sel.dataset.kind === 'folder' && sel.dataset.tipoCarpeta === 'extra') { e.preventDefault(); if (sel.getAttribute('data-puede-extra') === '1' || ADMIN) renombrarExtra(sel); else toast(SIN_PERMISO); }
    else if (e.key === 'Delete' && sel && sel.dataset.kind === 'file') { e.preventDefault(); if (ADMIN) papelera(sel); else toast(SOLO_ADMIN); }
    else if (e.key === 'Delete' && sel && sel.dataset.kind === 'folder') { e.preventDefault(); var tc = sel.dataset.tipoCarpeta || ''; if (!ADMIN) toast(SOLO_ADMIN); else if (tc === 'empresa' || tc === 'tramite' || tc === 'extra') papeleraCarpeta(sel); else toast('Las secciones, años y subcarpetas fijas no se eliminan. Abre la carpeta y manda los documentos a la papelera.'); }
    else if (e.key === 'ArrowRight' || e.key === 'ArrowDown') { e.preventDefault(); seleccionar(its[Math.min(its.length - 1, i + 1)]); }
    else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') { e.preventDefault(); seleccionar(its[Math.max(0, i - 1)]); }
  });

  /* ---------- Barra tipo Finder ---------- */
  function fijarVista(v) {
    root.setAttribute('data-vista', v);
    try { localStorage.setItem('fa_vista', v); } catch (e) {}
    $$('.fd-seg [data-vista]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-vista') === v ? 'true' : 'false'); });
  }
  $$('.fd-seg [data-vista]').forEach(function (b) { b.addEventListener('click', function () { fijarVista(b.getAttribute('data-vista')); }); });
  fijarVista(vistaActual());

  var back = $('#fdBack'), fwd = $('#fdFwd'), padre = B.getAttribute('data-padre') || '';
  function puedeAtras() { return (window.navigation && typeof navigation.canGoBack === 'boolean') ? navigation.canGoBack : history.length > 1; }
  function puedeAdelante() { return (window.navigation && typeof navigation.canGoForward === 'boolean') ? navigation.canGoForward : true; }
  function estadoNav() {
    if (back) back.disabled = !(puedeAtras() || NIVEL !== 'root');
    if (fwd) fwd.disabled = !puedeAdelante();
  }
  if (back) back.addEventListener('click', function () { if (puedeAtras()) history.back(); else if (padre) location.href = padre; });
  if (fwd) fwd.addEventListener('click', function () { history.forward(); });
  estadoNav();
  window.addEventListener('pageshow', estadoNav);

  /* Barra lateral */
  var fdEl = $('#fd'), sideBtn = $('#fdSideBtn'), scrim = $('#fdScrim'), mq = window.matchMedia('(max-width:820px)');
  if (sideBtn && fdEl) {
    sideBtn.addEventListener('click', function () {
      if (mq.matches) { fdEl.classList.toggle('side-open'); return; }
      var off = root.getAttribute('data-lateral') === '0';
      if (off) root.removeAttribute('data-lateral'); else root.setAttribute('data-lateral', '0');
      try { localStorage.setItem('fa_lateral', off ? '1' : '0'); } catch (e) {}
    });
  }
  if (scrim && fdEl) scrim.addEventListener('click', function () { fdEl.classList.remove('side-open'); });
  $$('.fd-tree .chev:not(.ph)').forEach(function (c) {
    c.addEventListener('click', function (e) { e.preventDefault(); c.closest('li').classList.toggle('open'); });
  });

  /* Menú "más" de la barra */
  var btnMas = $('#fdMas');
  if (btnMas) btnMas.addEventListener('click', function (e) {
    e.stopPropagation();
    var datos = []; try { datos = JSON.parse($('#fdMasJson').textContent); } catch (x) {}
    var acc = datos.map(function (d) { return { t: d[0], f: function () { location.href = d[1]; } }; });
    acc.push('-');
    acc.push({ t: vistaActual() === 'lista' ? 'Ver como íconos' : 'Ver como lista', f: function () { fijarVista(vistaActual() === 'lista' ? 'iconos' : 'lista'); } });
    var r = btnMas.getBoundingClientRect();
    menuMostrar(acc, r.right - 190, r.bottom + 4);
  });


  var btnVaciar = $('#fdVaciarPapelera');
  if (btnVaciar) btnVaciar.addEventListener('click', function () {
    var n = parseInt(btnVaciar.getAttribute('data-n') || '0', 10);
    var txt = n === 1
      ? 'Se va a borrar definitivamente 1 elemento de la papelera. Esto no se puede deshacer.'
      : 'Se van a borrar definitivamente ' + n + ' elementos de la papelera. Esto no se puede deshacer.';
    txt += ' Los documentos y carpetas que no están en la papelera no se tocan.';
    pedir({ titulo: 'Vaciar papelera', texto: txt, ok: 'Vaciar papelera', peligro: true }).then(function (v) {
      if (!v) return;
      var fd = new FormData();
      fd.append('accion', 'vaciar_papelera');
      fd.append('alcance', btnVaciar.getAttribute('data-alcance') || 'empresa');
      fd.append('e', btnVaciar.getAttribute('data-e') || '');
      btnVaciar.disabled = true;
      post(fd).then(recargar).catch(function (e) { toast(e.message); btnVaciar.disabled = false; });
    });
  });

  /* ---------- Elegir de una lista (usa el diálogo genérico) ---------- */
  function elegir(titulo, texto, opciones, okTxt) {
    var lab = document.getElementById('dlgGenL');
    var sel = document.getElementById('dlgGenSel');
    if (!sel) {
      sel = document.createElement('select');
      sel.id = 'dlgGenSel';
      sel.style.width = '100%';
      sel.style.margin = '8px 0';
      lab.parentNode.insertBefore(sel, lab);
    }
    sel.innerHTML = '';
    opciones.forEach(function (o, i) {
      var op = document.createElement('option');
      op.value = String(i); op.textContent = o.label;
      sel.appendChild(op);
    });
    return pedir({ titulo: titulo, texto: texto, ok: okTxt || 'Aceptar', mantenerSel: true }).then(function (v) {
      sel.hidden = true; sel.style.display = 'none';
      if (!v) return null;
      return opciones[parseInt(sel.value, 10)] || null;
    });
  }

  /* ---------- Checklist del trámite ---------- */
  var ck = $('#faCk'), filesReq = $('#filesReq'), reqActual = null;
  var E_ACT = B.getAttribute('data-e') || '', C_ACT = B.getAttribute('data-c') || '';
  function ckMarcar(req, op, doc, datos) {
    var fd = new FormData();
    fd.append('accion', 'checklist_marcar');
    fd.append('e', E_ACT); fd.append('c', C_ACT);
    fd.append('req', req); fd.append('op', op);
    if (doc) fd.append('doc', doc);
    if (datos) {
      fd.append('nombre', datos.nombre || '');
      fd.append('correo', datos.correo || '');
      fd.append('telefono', datos.telefono || '');
    }
    return post(fd).then(recargar).catch(function (e) { toast(e.message); });
  }
  function pedirContacto(li, nombreReq) {
    return new Promise(function (resolve) {
      var d = document.getElementById('dlgContacto');
      if (!d || !d.showModal) { resolve(null); return; }
      var f = document.getElementById('dlgContactoForm');
      var p = document.getElementById('dlgContactoP');
      if (p) p.textContent = nombreReq || '';
      var iN = document.getElementById('ckNom'), iC = document.getElementById('ckCorreo'), iT = document.getElementById('ckTel');
      if (iN) iN.value = li.getAttribute('data-nombre-c') || '';
      if (iC) iC.value = li.getAttribute('data-correo') || '';
      if (iT) iT.value = li.getAttribute('data-telefono') || '';
      var done = false;
      function fin(v) { if (done) return; done = true; if (d.open) d.close(); resolve(v); }
      f.onsubmit = function (e) {
        e.preventDefault();
        var datos = { nombre: (iN && iN.value || '').trim(), correo: (iC && iC.value || '').trim(), telefono: (iT && iT.value || '').trim() };
        if (!datos.nombre || !datos.correo || !datos.telefono) { toast('Llena nombre, correo y teléfono.'); return; }
        fin(datos);
      };
      d.addEventListener('close', function onC() { d.removeEventListener('close', onC); fin(null); });
      d.showModal();
      if (iN) iN.focus();
    });
  }
  if (filesReq) filesReq.addEventListener('change', function () {
    if (!reqActual || !filesReq.files.length) return;
    subir(filesReq.files, { e: E_ACT, c: reqActual.carpeta, req: reqActual.req });
  });
  if (ck) ck.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-ck]');
    if (!b) return;
    var li = b.closest('li[data-req]');
    if (!li) return;
    var req = li.getAttribute('data-req'), nombre = li.getAttribute('data-nombre') || '', op = b.getAttribute('data-ck');
    if (!PUEDE) { toast(SIN_PERMISO); return; }
    if (op === 'subir') {
      reqActual = { req: req, carpeta: li.getAttribute('data-carpeta-c') || '' };
      if (filesReq) { filesReq.value = ''; filesReq.click(); }
      return;
    }
    if (op === 'na') {
      pedir({ titulo: 'Marcar «No aplica»', texto: '«' + nombre + '» quedará en gris con tu nombre y la fecha. Se puede deshacer con «Sí aplica».', ok: 'No aplica' }).then(function (v) { if (v) ckMarcar(req, 'na'); });
      return;
    }
    if (op === 'aplica') { ckMarcar(req, 'aplica'); return; }
    if (op === 'quitar') {
      pedir({ titulo: 'Quitar documento del requisito', texto: 'El documento no se borra; sólo deja de contar para «' + nombre + '».', ok: 'Quitar' }).then(function (v) { if (v) ckMarcar(req, 'quitar'); });
      return;
    }
    if (op === 'contacto') {
      pedirContacto(li, nombre).then(function (datos) { if (datos) ckMarcar(req, 'contacto', '', datos); });
      return;
    }
    if (op === 'asociar') {
      fetch(API + '?' + new URLSearchParams({ accion: 'docs_tramite', e: E_ACT, c: C_ACT }).toString(), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j.ok) throw new Error(j.error || 'Error');
          var docs = j.docs || [];
          if (!docs.length) { toast('Este trámite todavía no tiene documentos. Usa «Subir» en la fila del requisito.'); return; }
          var pref = (li.getAttribute('data-carpeta-c') || '') + '/';
          docs.sort(function (a, b) { return (b.doc.indexOf(pref) === 0) - (a.doc.indexOf(pref) === 0); });
          return elegir('Asociar documento', 'Elige el documento de este trámite que cumple «' + nombre + '».', docs, 'Asociar').then(function (o) {
            if (o) ckMarcar(req, 'asociar', o.doc);
          });
        }).catch(function (e) { toast(e.message); });
    }
  });

  /* ---------- Notas ---------- */
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-nota-ocultar]');
    if (!b) return;
    pedir({ titulo: 'Quitar nota', texto: 'La nota deja de mostrarse (queda guardada en el servidor y en la bitácora).', ok: 'Quitar', peligro: true }).then(function (v) {
      if (!v) return;
      var fd = new FormData(); fd.append('accion', 'nota_ocultar'); fd.append('e', E_ACT); fd.append('id', b.getAttribute('data-nota-ocultar'));
      b.disabled = true;
      post(fd).then(recargar).catch(function (e) { toast(e.message); b.disabled = false; });
    });
  });

  /* ---------- Editor de requisitos (administrador) ---------- */
  var ckEd = $('#faCkEdit');
  if (ckEd && ckEd.getAttribute('data-edita') === '1') {
    var tpl = $('#faCkFila');
    ckEd.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-ck-agregar],[data-ck-quitar],[data-ck-mover]');
      if (!b) return;
      if (b.hasAttribute('data-ck-agregar')) {
        var tb = $('tbody', b.closest('.fa-cktipo'));
        tb.appendChild(tpl.content.cloneNode(true));
        var ins = tb.querySelectorAll('.ck-nom'); if (ins.length) ins[ins.length - 1].focus();
        return;
      }
      var tr = b.closest('tr');
      if (b.hasAttribute('data-ck-quitar')) { tr.parentNode.removeChild(tr); return; }
      var d = parseInt(b.getAttribute('data-ck-mover'), 10);
      if (d < 0 && tr.previousElementSibling) tr.parentNode.insertBefore(tr, tr.previousElementSibling);
      if (d > 0 && tr.nextElementSibling) tr.parentNode.insertBefore(tr.nextElementSibling, tr);
    });
    var bG = $('#faCkGuardar');
    if (bG) bG.addEventListener('click', function () {
      var tipos = {};
      $$('.fa-cktipo', ckEd).forEach(function (sec) {
        var l = [];
        $$('tbody tr', sec).forEach(function (tr) {
          var nom = ($('.ck-nom', tr).value || '').trim();
          if (!nom) return;
          var tipoSel = $('.ck-tipo', tr);
          l.push({ id: tr.getAttribute('data-id') || '', nombre: nom, carpeta: $('.ck-car', tr).value, ejemplo: $('.ck-ejc', tr).checked, tipo: tipoSel && tipoSel.value ? tipoSel.value : 'archivo' });
        });
        var descEl = $('.ck-desc', sec);
        tipos[sec.getAttribute('data-tipo')] = { descripcion: descEl ? (descEl.value || '').trim() : '', requisitos: l };
      });
      var fd = new FormData(); fd.append('accion', 'guardar_checklists'); fd.append('tipos', JSON.stringify(tipos));
      bG.disabled = true;
      post(fd).then(function () { toast('Requisitos guardados.'); setTimeout(recargar, 900); }).catch(function (e) { toast(e.message); bG.disabled = false; });
    });
  }

  /* ---------- Papelera y calendario ---------- */
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-restaurar],[data-restaurar-carpeta],[data-borrar-definitivo],[data-evento-borrar]');
    if (!b) return;
    var fd;
    if (b.hasAttribute('data-borrar-definitivo')) {
      var nom = b.getAttribute('data-nombre') || 'este elemento';
      pedir({ titulo: 'Borrar definitivo', texto: '«' + nom + '» se borrará de la papelera para siempre. Esto no se puede deshacer. Lo que no está en la papelera no se toca.', ok: 'Borrar definitivo', peligro: true }).then(function (v) {
        if (!v) return;
        fd = new FormData();
        fd.append('accion', 'borrar_definitivo');
        fd.append('clase', b.getAttribute('data-clase') || 'documento');
        fd.append('marca', b.getAttribute('data-marca') || '');
        fd.append('e', b.getAttribute('data-e') || '');
        b.disabled = true;
        post(fd).then(recargar).catch(function (e) { toast(e.message); b.disabled = false; });
      });
    } else if (b.hasAttribute('data-restaurar-carpeta')) {
      fd = new FormData(); fd.append('accion', 'restaurar_carpeta'); fd.append('marca', b.getAttribute('data-restaurar-carpeta'));
      b.disabled = true;
      post(fd).then(recargar).catch(function (e) { toast(e.message); b.disabled = false; });
    } else if (b.hasAttribute('data-restaurar')) {
      fd = new FormData(); fd.append('accion', 'restaurar'); fd.append('e', b.getAttribute('data-e')); fd.append('marca', b.getAttribute('data-restaurar'));
      b.disabled = true;
      post(fd).then(recargar).catch(function (e) { toast(e.message); b.disabled = false; });
    } else {
      pedir({ titulo: 'Quitar evento', texto: '¿Quitar este evento del calendario?', ok: 'Quitar', peligro: true }).then(function (v) {
        if (!v) return;
        fd = new FormData(); fd.append('accion', 'evento_borrar'); fd.append('e', b.getAttribute('data-e')); fd.append('id', b.getAttribute('data-evento-borrar'));
        b.disabled = true;
        post(fd).then(recargar).catch(function (e) { toast(e.message); b.disabled = false; });
      });
    }
  });
})();
