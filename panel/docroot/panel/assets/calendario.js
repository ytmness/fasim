(function () {
  var root = document.querySelector(".cal");
  if (!root) return;

  function readJson(id, fallback) {
    var el = document.getElementById(id);
    if (!el) return fallback;
    try { return JSON.parse(el.textContent || "null") || fallback; } catch (e) { return fallback; }
  }
  var eventos = readJson("cal-eventos", []);
  var calendarios = readJson("cal-calendarios", []);
  var usuarios = readJson("cal-usuarios", []);
  var vista = root.getAttribute("data-vista") || "mes";
  var fecha = root.getAttribute("data-fecha");
  var hoy = root.getAttribute("data-hoy");
  var DIAS = ["Lun", "Mar", "Mié", "Jue", "Vie", "Sáb", "Dom"];

  function pad(n) { return n < 10 ? "0" + n : String(n); }
  function ymd(d) { return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()); }
  function parseLocal(s) {
    if (!s) return null;
    if (s.length === 10) return new Date(+s.slice(0, 4), +s.slice(5, 7) - 1, +s.slice(8, 10));
    var m = s.match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
    if (!m) return null;
    return new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], 0);
  }
  function toInput(d, allday) {
    if (!d) return "";
    var x = ymd(d);
    return allday ? x : x + "T" + pad(d.getHours()) + ":" + pad(d.getMinutes());
  }
  function evStart(ev) { return parseLocal(ev.inicio); }
  function evEnd(ev) { return parseLocal(ev.fin) || evStart(ev); }
  function sameDay(a, b) { return a && b && ymd(a) === ymd(b); }
  function overlapsDay(ev, day) {
    var a = evStart(ev), b = evEnd(ev);
    if (!a) return false;
    var start = new Date(day.getFullYear(), day.getMonth(), day.getDate());
    var end = new Date(start); end.setDate(end.getDate() + 1);
    var evEndEx = ev.todo_el_dia ? b : b;
    // all-day end is exclusive (already +1 day from server for DATE)
    return a < end && evEndEx > start;
  }
  function timeLabel(ev) {
    if (ev.todo_el_dia) return "Todo el día";
    var a = evStart(ev);
    return a ? pad(a.getHours()) + ":" + pad(a.getMinutes()) : "";
  }

  function api(action, data) {
    return fetch("/panel/calendario/api.php", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json", "Accept": "application/json" },
      body: JSON.stringify(Object.assign({ action: action }, data || {}))
    }).then(function (r) { return r.json().then(function (j) { if (!r.ok || !j.ok) throw new Error((j && j.error) || "No se pudo completar."); return j.data; }); });
  }

  /* tabs */
  root.querySelectorAll(".cal-tab").forEach(function (btn) {
    btn.addEventListener("click", function () {
      root.querySelectorAll(".cal-tab").forEach(function (b) { b.classList.toggle("active", b === btn); });
      root.querySelectorAll(".cal-pane").forEach(function (p) { p.classList.toggle("active", p.id === "tab-" + btn.getAttribute("data-tab")); });
    });
  });

  function renderMonth(board, cursor) {
    var first = new Date(cursor.getFullYear(), cursor.getMonth(), 1);
    var start = new Date(first);
    var dow = (first.getDay() + 6) % 7; // monday=0
    start.setDate(1 - dow);
    var html = "<table class='cal-month'><thead><tr>";
    DIAS.forEach(function (d) { html += "<th>" + d + "</th>"; });
    html += "</tr></thead><tbody>";
    var d = new Date(start);
    for (var w = 0; w < 6; w++) {
      html += "<tr>";
      for (var i = 0; i < 7; i++) {
        var key = ymd(d);
        var cls = [];
        if (d.getMonth() !== cursor.getMonth()) cls.push("out");
        if (key === hoy) cls.push("hoy");
        html += "<td data-dia='" + key + "' class='" + cls.join(" ") + "'><div class='cal-daynum'>" + d.getDate() + "</div>";
        eventos.filter(function (ev) { return overlapsDay(ev, d); }).slice(0, 4).forEach(function (ev) {
          html += "<span class='cal-pill" + evCls(ev) + "'" + evTitle(ev) + " data-uid='" + esc(ev.uid) + "' style='background:" + esc(ev.color || "#E11E2E") + "'>" +
            (ev.todo_el_dia ? "" : timeLabel(ev) + " ") + esc(ev.titulo) + "</span>";
        });
        html += "</td>";
        d.setDate(d.getDate() + 1);
      }
      html += "</tr>";
    }
    html += "</tbody></table>";
    board.innerHTML = html;
  }

  function renderWeek(board, cursor) {
    var dow = (cursor.getDay() + 6) % 7;
    var start = new Date(cursor.getFullYear(), cursor.getMonth(), cursor.getDate() - dow);
    var days = [];
    for (var i = 0; i < 7; i++) {
      var x = new Date(start); x.setDate(start.getDate() + i); days.push(x);
    }
    var html = "<div class='cal-week'><div class='cal-week-head'><div></div>";
    days.forEach(function (d) {
      html += "<div class='" + (ymd(d) === hoy ? "hoy" : "") + "'>" + DIAS[(d.getDay() + 6) % 7] + " " + d.getDate() + "</div>";
    });
    html += "</div><div class='cal-week-allday'><div class='cal-hour'>Día</div>";
    days.forEach(function (d) {
      html += "<div data-dia='" + ymd(d) + "' data-allday='1'>";
      eventos.filter(function (ev) { return ev.todo_el_dia && overlapsDay(ev, d); }).forEach(function (ev) {
        html += "<span class='cal-pill" + evCls(ev) + "'" + evTitle(ev) + " data-uid='" + esc(ev.uid) + "' style='background:" + esc(ev.color || "#E11E2E") + "'>" + esc(ev.titulo) + "</span>";
      });
      html += "</div>";
    });
    html += "</div>";
    for (var h = 7; h <= 21; h++) {
      html += "<div class='cal-hour'>" + pad(h) + ":00</div>";
      days.forEach(function (d) {
        html += "<div class='cal-slot' data-dia='" + ymd(d) + "' data-hora='" + h + "'>";
        eventos.filter(function (ev) {
          if (ev.todo_el_dia) return false;
          var a = evStart(ev);
          return a && sameDay(a, d) && a.getHours() === h;
        }).forEach(function (ev) {
          var a = evStart(ev), b = evEnd(ev);
          var mins = Math.max(30, (b - a) / 60000);
          html += "<div class='cal-ev" + evCls(ev) + "'" + evTitle(ev) + " data-uid='" + esc(ev.uid) + "' style='background:" + esc(ev.color || "#E11E2E") + ";top:" + (a.getMinutes() / 60 * 48) + "px;height:" + Math.min(mins / 60 * 48, 48 * 8) + "px'>" +
            timeLabel(ev) + " " + esc(ev.titulo) + "</div>";
        });
        html += "</div>";
      });
    }
    html += "</div>";
    board.innerHTML = html;
  }

  function puedeMover(ev) {
    return !!(ev && ev.href && ev.puede_editar !== false && !ev.recurrente);
  }
  function evCls(ev) {
    return puedeMover(ev) ? " cal-drag" : " cal-ro";
  }
  function evTitle(ev) {
    if (ev.puede_editar === false) return " title='Solo lectura'";
    if (ev.recurrente) return " title='Evento repetido: se edita en Calendario de Apple'";
    return "";
  }

  function esc(s) {
    return String(s == null ? "" : s)
      .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
  }

  function renderBoard() {
    var board = document.getElementById("calBoard");
    if (!board) return;
    var cursor = parseLocal(fecha + "T12:00:00");
    if (vista === "semana") renderWeek(board, cursor);
    else renderMonth(board, cursor);
  }

  /* modal */
  var modal = document.getElementById("calModal");
  var form = document.getElementById("formEvento");
  var btnBorrar = document.getElementById("btnBorrar");

  function fillCalSelect(sel, current) {
    sel.innerHTML = calendarios.map(function (c) {
      return "<option value='" + esc(c.id) + "'" + (c.id === current ? " selected" : "") + ">" + esc(c.nombre) + "</option>";
    }).join("");
  }

  function setDateInputs(allday) {
    var ini = form.elements.inicio, fin = form.elements.fin;
    ini.type = allday ? "date" : "datetime-local";
    fin.type = allday ? "date" : "datetime-local";
  }

  function openModal(ev, preset) {
    document.getElementById("modalTitulo").textContent = ev && ev.uid ? "Editar evento" : "Nuevo evento";
    form.reset();
    form.elements.uid.value = ev && ev.uid ? ev.uid : "";
    form.elements.href.value = ev && ev.href ? ev.href : "";
    fillCalSelect(form.elements.calendario, (ev && ev.calendario) || "federacion");
    var allday = ev ? !!ev.todo_el_dia : !!(preset && preset.todo_el_dia);
    form.elements.todo_el_dia.checked = allday;
    setDateInputs(allday);
    if (ev) {
      form.elements.titulo.value = ev.titulo || "";
      form.elements.lugar.value = ev.lugar || "";
      form.elements.descripcion.value = ev.descripcion || "";
      form.elements.recordatorio.value = ev.recordatorio != null ? String(ev.recordatorio) : "";
      var a = evStart(ev), b = evEnd(ev);
      if (allday && b) { var bx = new Date(b); bx.setDate(bx.getDate() - 1); b = bx; }
      form.elements.inicio.value = toInput(a, allday);
      form.elements.fin.value = toInput(b, allday);
    } else if (preset) {
      form.elements.inicio.value = preset.inicio;
      form.elements.fin.value = preset.fin;
      form.elements.recordatorio.value = "15";
    } else {
      var n = new Date();
      n.setMinutes(0, 0, 0);
      n.setHours(n.getHours() + 1);
      var m = new Date(n); m.setHours(m.getHours() + 1);
      form.elements.inicio.value = toInput(n, false);
      form.elements.fin.value = toInput(m, false);
      form.elements.recordatorio.value = "15";
    }
    var ro = !!(ev && ev.puede_editar === false);
    Array.prototype.forEach.call(form.querySelectorAll("input,select,textarea"), function (el) {
      if (el.type !== "hidden") el.disabled = ro;
    });
    var btnGuardar = form.querySelector('button[type="submit"]');
    if (btnGuardar) btnGuardar.hidden = ro;
    if (ro) document.getElementById("modalTitulo").textContent = "Evento (solo lectura)";
    btnBorrar.hidden = ro || !(ev && ev.href);
    modal.hidden = false;
    form.elements.titulo.focus();
  }

  function closeModal() { modal.hidden = true; }

  form.elements.todo_el_dia.addEventListener("change", function () {
    var a = form.elements.inicio.value, b = form.elements.fin.value;
    var da = parseLocal(a), db = parseLocal(b);
    setDateInputs(form.elements.todo_el_dia.checked);
    form.elements.inicio.value = toInput(da, form.elements.todo_el_dia.checked);
    form.elements.fin.value = toInput(db, form.elements.todo_el_dia.checked);
  });

  document.getElementById("btnCancelar").addEventListener("click", closeModal);
  modal.addEventListener("click", function (e) { if (e.target === modal) closeModal(); });
  document.getElementById("calNuevo").addEventListener("click", function () { openModal(null); });

  document.getElementById("calBoard").addEventListener("click", function (e) {
    var pill = e.target.closest("[data-uid]");
    if (pill) {
      var ev = eventos.filter(function (x) { return x.uid === pill.getAttribute("data-uid"); })[0];
      if (ev) openModal(ev);
      return;
    }
    var slot = e.target.closest("[data-dia]");
    if (!slot) return;
    var day = slot.getAttribute("data-dia");
    var hora = slot.getAttribute("data-hora");
    if (slot.getAttribute("data-allday") === "1" || (vista === "mes")) {
      if (hora == null && vista === "mes") {
        openModal(null, { inicio: day + "T09:00", fin: day + "T10:00" });
      } else if (slot.getAttribute("data-allday") === "1") {
        openModal(null, { inicio: day, fin: day, todo_el_dia: true });
      }
      return;
    }
    var h = parseInt(hora, 10);
    openModal(null, { inicio: day + "T" + pad(h) + ":00", fin: day + "T" + pad(h + 1) + ":00" });
  });

  form.addEventListener("submit", function (e) {
    e.preventDefault();
    var allday = form.elements.todo_el_dia.checked;
    var payload = {
      uid: form.elements.uid.value,
      href: form.elements.href.value,
      titulo: form.elements.titulo.value,
      calendario: form.elements.calendario.value,
      todo_el_dia: allday,
      inicio: form.elements.inicio.value,
      fin: form.elements.fin.value,
      lugar: form.elements.lugar.value,
      descripcion: form.elements.descripcion.value,
      recordatorio: form.elements.recordatorio.value
    };
    var btn = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    api("guardar", payload).then(function () {
      location.reload();
    }).catch(function (err) {
      alert(err.message);
      btn.disabled = false;
    });
  });

  btnBorrar.addEventListener("click", function () {
    if (!form.elements.href.value) return;
    if (!confirm("¿Borrar este evento? Se quitará también en los calendarios de Apple.")) return;
    api("borrar", { href: form.elements.href.value }).then(function () { location.reload(); })
      .catch(function (err) { toast(err.message, true); });
  });


  /* ---------- aviso corto ---------- */
  var toastEl = null, toastT = null;
  function toast(msg, mal) {
    if (!toastEl) {
      toastEl = document.createElement("div");
      toastEl.className = "cal-toast";
      toastEl.setAttribute("role", "status");
      document.body.appendChild(toastEl);
    }
    toastEl.textContent = msg;
    toastEl.className = "cal-toast on" + (mal ? " mal" : "");
    clearTimeout(toastT);
    toastT = setTimeout(function () { toastEl.className = "cal-toast"; }, mal ? 6000 : 2500);
  }

  /* ---------- arrastrar para cambiar de fecha (mouse y touch) ---------- */
  var drag = null;          // estado del arrastre en curso
  var ignorarClick = false; // evita abrir el modal justo después de soltar
  var tablero = document.getElementById("calBoard");

  function addDays(d, n) { var x = new Date(d.getFullYear(), d.getMonth(), d.getDate(), d.getHours(), d.getMinutes(), 0); x.setDate(x.getDate() + n); return x; }
  function dayDiff(a, b) { // días de calendario entre dos fechas (b - a)
    var A = Date.UTC(a.getFullYear(), a.getMonth(), a.getDate()), B = Date.UTC(b.getFullYear(), b.getMonth(), b.getDate());
    return Math.round((B - A) / 86400000);
  }
  function fmtInicio(d, todo) { return todo ? ymd(d) : ymd(d) + "T" + pad(d.getHours()) + ":" + pad(d.getMinutes()); }

  function limpiarDrag() {
    if (!drag) return;
    if (drag.ghost && drag.ghost.parentNode) drag.ghost.parentNode.removeChild(drag.ghost);
    if (drag.el) drag.el.classList.remove("cal-arrastrando");
    if (drag.over) drag.over.classList.remove("cal-drop");
    tablero.classList.remove("cal-dragging");
    document.body.classList.remove("cal-no-select");
    clearTimeout(drag.timer);
    drag = null;
  }

  /* Calcula el nuevo inicio (Date) según lo que hay bajo el puntero, o null si no es válido. */
  function destino(x, y) {
    var ev = drag.ev, a = evStart(ev), celda, nuevo;
    if (ev.todo_el_dia) {
      celda = document.elementFromPoint(x, y);
      celda = celda && celda.closest("[data-dia]");
      if (!celda) return null;
      if (vista === "semana" && celda.getAttribute("data-allday") !== "1") return null;
      var dd = dayDiff(parseLocal(drag.diaOrigen), parseLocal(celda.getAttribute("data-dia")));
      return { el: celda, inicio: addDays(a, dd) };
    }
    if (vista === "mes") {
      celda = document.elementFromPoint(x, y);
      celda = celda && celda.closest("td[data-dia]");
      if (!celda) return null;
      var d2 = dayDiff(parseLocal(drag.diaOrigen), parseLocal(celda.getAttribute("data-dia")));
      return { el: celda, inicio: addDays(a, d2) };
    }
    // semana, con hora: la hora sale de dónde queda el borde superior del evento
    var yTop = y - drag.grabY;
    celda = document.elementFromPoint(x, Math.max(0, yTop + 2));
    celda = celda && celda.closest(".cal-slot[data-hora]");
    if (!celda) return null;
    var r = celda.getBoundingClientRect();
    var min = Math.round(((yTop - r.top) / r.height) * 60 / 15) * 15;
    min = Math.max(0, Math.min(45, min));
    var f = parseLocal(celda.getAttribute("data-dia"));
    nuevo = new Date(f.getFullYear(), f.getMonth(), f.getDate(), parseInt(celda.getAttribute("data-hora"), 10), min, 0);
    return { el: celda, inicio: nuevo };
  }

  function moverGhost(x, y) {
    drag.ghost.style.left = (x - drag.grabX) + "px";
    drag.ghost.style.top = (y - drag.grabY) + "px";
    var t = destino(x, y);
    if (drag.over && (!t || drag.over !== t.el)) { drag.over.classList.remove("cal-drop"); drag.over = null; }
    drag.dest = t;
    if (t && drag.over !== t.el) { t.el.classList.add("cal-drop"); drag.over = t.el; }
  }

  function empezarDrag(x, y) {
    var r = drag.el.getBoundingClientRect();
    drag.grabX = drag.x0 - r.left; drag.grabY = drag.y0 - r.top; // desde dónde se agarró el evento
    var g = drag.el.cloneNode(true);
    g.className += " cal-ghost";
    g.style.width = r.width + "px"; g.style.height = Math.max(r.height, 20) + "px";
    g.style.position = "fixed"; g.style.margin = "0"; g.style.right = "auto"; g.style.bottom = "auto";
    document.body.appendChild(g);
    drag.ghost = g;
    drag.activo = true;
    drag.el.classList.add("cal-arrastrando");
    tablero.classList.add("cal-dragging");
    document.body.classList.add("cal-no-select");
    moverGhost(x, y);
  }

  function aplicarMovimiento(ev, nuevoInicio) {
    var viejo = { inicio: ev.inicio, fin: ev.fin };
    var a = evStart(ev), b = evEnd(ev), todo = !!ev.todo_el_dia;
    var nb;
    if (todo) nb = addDays(nuevoInicio, dayDiff(a, b));
    else nb = new Date(nuevoInicio.getTime() + (b.getTime() - a.getTime()));
    ev.inicio = fmtInicio(nuevoInicio, todo);
    ev.fin = fmtInicio(nb, todo);
    renderBoard();
    return viejo;
  }

  function soltar() {
    var d = drag, t = d && d.dest;
    var ev = d && d.ev;
    limpiarDrag();
    ignorarClick = true;
    setTimeout(function () { ignorarClick = false; }, 350);
    if (!ev || !t) { if (ev) toast(ev.todo_el_dia ? "Suelte el evento sobre un día." : "Suelte el evento sobre un día u hora.", true); return; }
    var a = evStart(ev);
    if (t.inicio.getTime() === a.getTime()) return; // mismo lugar
    var viejo = aplicarMovimiento(ev, t.inicio);
    api("mover", { href: ev.href, uid: ev.uid, inicio: fmtInicio(t.inicio, !!ev.todo_el_dia), todo_el_dia: !!ev.todo_el_dia })
      .then(function (d2) {
        var n = d2 && d2.evento;
        if (n) { ev.inicio = n.inicio; ev.fin = n.fin; ev.href = n.href || ev.href; renderBoard(); }
        toast("Evento movido al " + t.inicio.getDate() + "/" + pad(t.inicio.getMonth() + 1) + "/" + t.inicio.getFullYear() + ".");
      })
      .catch(function (err) {
        ev.inicio = viejo.inicio; ev.fin = viejo.fin; // revertir
        renderBoard();
        toast("No se pudo mover el evento: " + (err && err.message ? err.message : "error de conexión"), true);
      });
  }

  tablero.addEventListener("pointerdown", function (e) {
    if (e.button != null && e.button !== 0) return;
    var el = e.target.closest(".cal-drag");
    if (!el || drag) return;
    var uid = el.getAttribute("data-uid");
    var ev = eventos.filter(function (x) { return x.uid === uid; })[0];
    if (!puedeMover(ev)) return;
    var celda = el.closest("[data-dia]");
    drag = { el: el, ev: ev, id: e.pointerId, x0: e.clientX, y0: e.clientY, touch: e.pointerType === "touch" || e.pointerType === "pen",
             activo: false, diaOrigen: celda ? celda.getAttribute("data-dia") : ymd(evStart(ev)), dest: null, over: null };
    if (drag.touch) { // en touch se arrastra con pulsación larga para no estorbar al scroll
      drag.timer = setTimeout(function () { if (drag && !drag.activo) { empezarDrag(drag.x0, drag.y0); if (navigator.vibrate) { try { navigator.vibrate(15); } catch (x) {} } } }, 350);
    }
  });

  document.addEventListener("pointermove", function (e) {
    if (!drag || e.pointerId !== drag.id) return;
    if (!drag.activo) {
      var dx = e.clientX - drag.x0, dy = e.clientY - drag.y0;
      if (drag.touch) { if (Math.abs(dx) > 10 || Math.abs(dy) > 10) limpiarDrag(); return; } // se movió antes de la pulsación larga: es scroll
      if (Math.abs(dx) < 5 && Math.abs(dy) < 5) return;
      empezarDrag(e.clientX, e.clientY);
    }
    e.preventDefault();
    moverGhost(e.clientX, e.clientY);
  });
  document.addEventListener("touchmove", function (e) { if (drag && drag.activo) e.preventDefault(); }, { passive: false });
  document.addEventListener("pointerup", function (e) {
    if (!drag || e.pointerId !== drag.id) return;
    if (drag.activo) { moverGhost(e.clientX, e.clientY); soltar(); } else limpiarDrag();
  });
  document.addEventListener("pointercancel", function (e) { if (drag && e.pointerId === drag.id) limpiarDrag(); });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape" && drag) { limpiarDrag(); ignorarClick = true; setTimeout(function () { ignorarClick = false; }, 350); } });
  tablero.addEventListener("click", function (e) { if (ignorarClick) { e.stopPropagation(); e.preventDefault(); } }, true);
  tablero.addEventListener("dragstart", function (e) { e.preventDefault(); });
  tablero.addEventListener("contextmenu", function (e) { if (drag && drag.activo) e.preventDefault(); });

  /* personas */
  function permLabel(p) { return p === "edit" ? "Puede editar" : (p === "view" ? "Solo ver" : "—"); }

  function renderUsers() {
    var tb = document.querySelector("#tablaUsuarios tbody");
    if (!tb) return;
    if (!usuarios.length) {
      tb.innerHTML = "<tr><td colspan='4'>Aún no hay personas. Dé de alta la primera para enviarle su perfil.</td></tr>";
      return;
    }
    tb.innerHTML = usuarios.map(function (u) {
      var p = (u.calendarios && u.calendarios.federacion) || "view";
      return "<tr><td>" + esc(u.nombre || u.user) + "</td><td><code>" + esc(u.user) + "</code></td><td>" +
        "<select data-perm='" + esc(u.user) + "'><option value='edit'" + (p === "edit" ? " selected" : "") + ">Puede editar</option>" +
        "<option value='view'" + (p === "view" ? " selected" : "") + ">Solo ver</option></select></td><td class='cal-actions'>" +
        "<a href='/panel/calendario/perfil.php?user=" + encodeURIComponent(u.user) + "'>Descargar perfil</a> " +
        "<button type='button' data-enlace='" + esc(u.user) + "'>Link para el celular</button> " +
        "<button type='button' data-android='" + esc(u.user) + "'>Link de acceso Android</button> " +
        "<button type='button' data-revocar-android='" + esc(u.user) + "'>Revocar link Android</button> " +
        "<button type='button' data-reset='" + esc(u.user) + "'>Restablecer contraseña</button> " +
        "<button type='button' data-baja='" + esc(u.user) + "'>Quitar</button></td></tr>";
    }).join("");
  }

  function renderCals() {
    var ul = document.getElementById("listaCals");
    if (!ul) return;
    ul.innerHTML = calendarios.map(function (c) {
      return "<li><span class='cal-dot' style='background:" + esc(c.color || "#E11E2E") + "'></span><strong>" + esc(c.nombre) + "</strong> <code>" + esc(c.id) + "</code></li>";
    }).join("");
  }

  function showOnce(user, password) {
    var box = document.getElementById("altaOnce");
    box.hidden = false;
    box.innerHTML = "<p><strong>Usuario:</strong> <code id='onceUser'></code></p>" +
      "<p><strong>Contraseña (solo esta vez):</strong> <code id='oncePass'></code></p>" +
      "<p class='desc'>Entréguesela en privado o, mejor, descargue el perfil e instálelo en su Mac o iPhone. Al recargar esta página ya no se muestra.</p>" +
      "<p><a class='btn btn-rojo' href='/panel/calendario/perfil.php?user=" + encodeURIComponent(user) + "'>Descargar perfil de " + esc(user) + "</a> " +
      "<button type='button' class='btn btn-ghost' data-enlace='" + esc(user) + "'>Link para el celular</button> " +
      "<button type='button' class='btn btn-ghost' data-android='" + esc(user) + "'>Link de acceso Android</button></p>" +
      "<p class='desc'>En el iPhone ábralo con Safari, no con Chrome ni WhatsApp. En Android use el link de acceso Android; no vence.</p>";
    document.getElementById("onceUser").textContent = user;
    document.getElementById("oncePass").textContent = password;
  }

  renderBoard();
  renderUsers();
  renderCals();

  var formAlta = document.getElementById("formAlta");
  if (formAlta) formAlta.addEventListener("submit", function (e) {
    e.preventDefault();
    var fd = new FormData(formAlta);
    api("alta_usuario", { user: fd.get("user"), nombre: fd.get("nombre"), permiso: fd.get("permiso") })
      .then(function (d) {
        usuarios = (d.meta && d.meta.usuarios) || usuarios;
        renderUsers();
        showOnce(d.usuario, d.password);
        formAlta.reset();
      }).catch(function (err) { alert(err.message); });
  });

  var formCal = document.getElementById("formCal");
  if (formCal) formCal.addEventListener("submit", function (e) {
    e.preventDefault();
    var fd = new FormData(formCal);
    api("alta_calendario", { id: fd.get("id"), nombre: fd.get("nombre"), color: fd.get("color") })
      .then(function (d) {
        calendarios = (d.meta && d.meta.calendarios) || calendarios;
        usuarios = (d.meta && d.meta.usuarios) || usuarios;
        renderCals();
        renderUsers();
        fillCalSelect(form.elements.calendario, form.elements.calendario.value);
        formCal.reset();
      }).catch(function (err) { alert(err.message); });
  });

  document.getElementById("tablaUsuarios").addEventListener("change", function (e) {
    var sel = e.target.closest("select[data-perm]");
    if (!sel) return;
    api("set_permiso", { user: sel.getAttribute("data-perm"), calendario: "federacion", permiso: sel.value })
      .then(function (d) { usuarios = (d.meta && d.meta.usuarios) || usuarios; })
      .catch(function (err) { alert(err.message); });
  });
  function pedirEnlace(user) {
    fetch("/panel/calendario/perfil.php?user=" + encodeURIComponent(user) + "&enlace=1", { credentials: "same-origin", headers: { "Accept": "application/json" } })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok || !j.ok) throw new Error((j && j.error) || "No se pudo crear el enlace."); return j; }); })
      .then(function (d) {
        var box = document.getElementById("altaOnce");
        box.hidden = false;
        box.innerHTML = "<p><strong>Enlace para el celular</strong> (vence a las " + esc(d.expira) + ", hora de Monterrey; se puede abrir más de una vez):</p>" +
          "<p><a id='onceLink' href='" + esc(d.url) + "'>" + esc(d.url) + "</a></p>" +
          "<p class='desc'>Ábralo en Safari en el iPhone. Si lo manda por WhatsApp, pídale a la persona que lo copie y lo pegue en Safari.</p>";
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(d.url).then(function () {}, function () {});
        }
      })
      .catch(function (err) { alert(err.message); });
  }

  function mostrarLinkAndroid(d) {
    var box = document.getElementById("altaOnce");
    box.hidden = false;
    box.innerHTML = "<p><strong>Link de acceso Android</strong> para " + esc(d.nombre || d.usuario) + " (no vence; se puede abrir las veces que haga falta):</p>" +
      "<p><a id='onceLinkAndroid' href='" + esc(d.url) + "'>" + esc(d.url) + "</a></p>" +
      "<p class='desc'>Mándelo por privado. La persona abre la página «Calendario FASIM para Android», copia sus datos y los pega en DAVx⁵. Si tiene iPhone, en esa misma página hay un enlace a su perfil.</p>";
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(d.url).then(function () {}, function () {});
    }
  }
  function pedirLinkAndroid(user) {
    api("make_acceso", { user: user })
      .then(function (d) { mostrarLinkAndroid(d); })
      .catch(function (err) { alert(err.message); });
  }
  function mostrarTodosAndroid(enlaces) {
    var box = document.getElementById("listaLinksAndroid");
    if (!box) return;
    box.hidden = false;
    if (!enlaces || !enlaces.length) {
      box.innerHTML = "<p>No hay personas para generar links (no se incluyen usuarios de prueba).</p>";
      return;
    }
    var lines = enlaces.map(function (e) {
      return "Android | " + (e.nombre || e.usuario) + " | " + e.usuario + " | " + e.url;
    });
    box.innerHTML = "<p><strong>Links de acceso Android</strong> (no vencen, no incluyen contraseñas):</p>" +
      "<textarea id='txtLinksAndroid' readonly rows='" + Math.min(12, lines.length + 1) + "' style='width:100%;font-family:monospace;font-size:12px'>" + esc(lines.join("\\n")) + "</textarea>" +
      "<p><button type='button' class='btn btn-ghost' id='btnCopiarAndroid'>Copiar lista</button></p>";
    var btn = document.getElementById("btnCopiarAndroid");
    if (btn) btn.addEventListener("click", function () {
      var ta = document.getElementById("txtLinksAndroid");
      if (!ta) return;
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(ta.value).then(function () { btn.textContent = "Lista copiada"; }, function () {});
      } else {
        ta.select();
      }
    });
  }
  var btnTodos = document.getElementById("btnTodosAndroid");
  if (btnTodos) btnTodos.addEventListener("click", function () {
    if (!confirm("¿Generar un link de acceso Android para cada persona? Los links anteriores de Android se cancelan. No se incluyen usuarios de prueba.")) return;
    api("make_acceso_todos", {})
      .then(function (d) { mostrarTodosAndroid(d.enlaces || []); })
      .catch(function (err) { alert(err.message); });
  });

    document.getElementById("altaOnce").addEventListener("click", function (e) {
    var enlace = e.target.closest("[data-enlace]");
    if (enlace) pedirEnlace(enlace.getAttribute("data-enlace"));
    var andr = e.target.closest("[data-android]");
    if (andr) pedirLinkAndroid(andr.getAttribute("data-android"));
  });
  document.getElementById("tablaUsuarios").addEventListener("click", function (e) {
    var enlace = e.target.closest("[data-enlace]");
    if (enlace) { pedirEnlace(enlace.getAttribute("data-enlace")); return; }
    var andr = e.target.closest("[data-android]");
    if (andr) { pedirLinkAndroid(andr.getAttribute("data-android")); return; }
    var rev = e.target.closest("[data-revocar-android]");
    if (rev) {
      var ur = rev.getAttribute("data-revocar-android");
      if (!confirm("¿Cancelar el link de acceso Android de " + ur + "? El enlace anterior dejará de abrir.")) return;
      api("revoke_acceso", { user: ur }).then(function () { alert("El link de acceso Android de " + ur + " ya no funciona."); })
        .catch(function (err) { alert(err.message); });
      return;
    }
    var reset = e.target.closest("[data-reset]");
    var baja = e.target.closest("[data-baja]");
    if (reset) {
      var u = reset.getAttribute("data-reset");
      if (!confirm("¿Generar una contraseña nueva para " + u + "? La anterior dejará de servir y hay que volver a instalar el perfil.")) return;
      api("reset_password", { user: u }).then(function (d) { showOnce(d.usuario, d.password); })
        .catch(function (err) { alert(err.message); });
    }
    if (baja) {
      var u2 = baja.getAttribute("data-baja");
      if (!confirm("¿Quitar a " + u2 + "? Ya no podrá entrar al calendario desde su Mac o iPhone.")) return;
      api("baja_usuario", { user: u2 }).then(function (d) {
        usuarios = (d.meta && d.meta.usuarios) || usuarios;
        renderUsers();
        document.getElementById("altaOnce").hidden = true;
      }).catch(function (err) { alert(err.message); });
    }
  });
})();
