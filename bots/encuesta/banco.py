# -*- coding: utf-8 -*-
"""Encuesta por banco de preguntas (opción múltiple, rotación y métricas).

Se activa con el interruptor de /etc/fasim-bot/encuesta_banco.json -> "modo": "banco".
Con "modo": "clasico" el bot sigue con el flujo de 4 preguntas abiertas de siempre.
Los mensajes a trabajadores se firman con config["remitente"] y nunca mencionan a la federación.
"""
import json
import logging
import os
import random
import re
import sys
import threading
from datetime import datetime, timezone

import requests

log = logging.getLogger("fasim-bot.banco")

BASE = os.path.dirname(os.path.abspath(__file__))
BANCO_PATH = os.environ.get("BANCO_PREGUNTAS_PATH", os.path.join(BASE, "preguntas_banco.json"))
CONFIG_PATH = os.environ.get("BANCO_CONFIG_PATH", "/etc/fasim-bot/encuesta_banco.json")

DEFAULT_CONFIG = {
    "modo": "clasico",                 # "banco" = flujo nuevo; "clasico" = flujo anterior
    "remitente": "Sindicato de Trabajadores de Servicios",
    "n_preguntas": 4,
    "ofrecer_mas": True,
    "n_extra": 3,
    "seguimientos": True,
    "campana": "general",
    "temas_desactivados": [],          # p. ej. ["Comedor"] si la empresa no tiene comedor
    "preguntas_desactivadas": [],      # ids, p. ej. ["C4"]
    "cierre_extra": "",                # PENDIENTE: beneficios, teléfono y correo oficiales
    "min_respuestas_ganadora": 30,
    "chats_por_linea": True,           # cada línea de la granja = conversación propia (aplica también al modo clásico)
    "ofrecer_repetir": True,           # si ya contestó por otra línea: "¿Le gustaría volver a responderla?"
    "link_grupo": "",                  # enlace del grupo del sindicato para el botón "Unirme al grupo" (vacío = no se ofrece)
}

OTRO_TITULO = "Otro / agregar detalle"
SEXOS = [("sx_mujer", "Mujer"), ("sx_hombre", "Hombre"), ("sx_otro", "Otro")]
ACKS = ["Gracias.", "Entendido, gracias.", "Muy bien, lo anoto.", "Gracias por su respuesta."]

_cfg = {"mtime": None, "data": dict(DEFAULT_CONFIG)}
_bank = {"mtime": None, "data": None}
_init = {"done": False}
_init_lock = threading.Lock()


# ---------------------------------------------------------------- utilidades
def A():
    """Módulo principal del bot (app.py) ya cargado."""
    return sys.modules.get("app") or sys.modules["__main__"]


def now():
    return datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S")


def _secs(a, b):
    try:
        fa = datetime.strptime(a, "%Y-%m-%d %H:%M:%S")
        fb = datetime.strptime(b, "%Y-%m-%d %H:%M:%S")
        return int((fb - fa).total_seconds())
    except Exception:
        return None


def config():
    try:
        m = os.path.getmtime(CONFIG_PATH)
        if m != _cfg["mtime"]:
            with open(CONFIG_PATH, encoding="utf-8") as f:
                d = json.load(f)
            data = dict(DEFAULT_CONFIG)
            if isinstance(d, dict):
                data.update(d)
            _cfg.update(mtime=m, data=data)
            if _init["done"]:
                threading.Thread(target=sync_preguntas, daemon=True).start()
    except FileNotFoundError:
        data = dict(DEFAULT_CONFIG)
        if os.environ.get("ENCUESTA_MODO"):
            data["modo"] = os.environ["ENCUESTA_MODO"].strip()
        _cfg.update(mtime=None, data=data)
    except Exception:
        log.exception("config banco ilegible; se usa la anterior")
    return _cfg["data"]


def activo():
    try:
        return str(config().get("modo", "clasico")).strip().lower() == "banco"
    except Exception:
        return False


def banco():
    m = os.path.getmtime(BANCO_PATH)
    if m != _bank["mtime"]:
        with open(BANCO_PATH, encoding="utf-8") as f:
            d = json.load(f)
        qs = d["preguntas"] if isinstance(d, dict) else d
        _bank.update(mtime=m, data={q["id"]: q for q in qs})
    return _bank["data"]


def remitente():
    return str(config().get("remitente") or DEFAULT_CONFIG["remitente"]).strip()


def db():
    return A().db()


def norm(s):
    return A().norm(s)


# ---------------------------------------------------------------- base de datos
def init_db():
    with _init_lock:
        if _init["done"]:
            return
        with db() as c:
            # una conversación = par (número del trabajador + línea). "clave" es lo que va en encuestas.telefono
            c.execute("""CREATE TABLE IF NOT EXISTS chats (
                clave TEXT PRIMARY KEY, wa_id TEXT NOT NULL, phone_number_id TEXT NOT NULL, numero_linea TEXT,
                origen TEXT, creado TEXT, ultimo_in TEXT, ultimo_out TEXT, plantillas INTEGER NOT NULL DEFAULT 0)""")
            c.execute("CREATE UNIQUE INDEX IF NOT EXISTS idx_chats_par ON chats(wa_id, phone_number_id)")
            # base de contactos: una fila por número, con los últimos datos que dio
            c.execute("""CREATE TABLE IF NOT EXISTS contactos (
                wa_id TEXT PRIMARY KEY, nombre_completo TEXT, empresa TEXT, sexo TEXT, perfil_whatsapp TEXT,
                origen TEXT, primera TEXT, ultima TEXT, actualizado TEXT)""")
            c.execute("""CREATE TABLE IF NOT EXISTS intentos (
                clave TEXT NOT NULL, intento INTEGER NOT NULL, wa_id TEXT, phone_number_id TEXT, numero_linea TEXT,
                modo TEXT, inicio TEXT, fin TEXT, completada INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (clave, intento))""")
            c.execute("CREATE INDEX IF NOT EXISTS idx_intentos_wa ON intentos(wa_id)")
            c.execute("""CREATE TABLE IF NOT EXISTS participantes (
                telefono TEXT PRIMARY KEY, wa_id TEXT, nombre_completo TEXT, empresa TEXT, sexo TEXT,
                campana TEXT, numero_linea TEXT, phone_number_id TEXT,
                fecha_registro TEXT, fecha_actualizacion TEXT)""")
            c.execute("""CREATE TABLE IF NOT EXISTS respuestas (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                telefono TEXT NOT NULL, intento INTEGER NOT NULL DEFAULT 1, campana TEXT,
                posicion INTEGER, pregunta_id TEXT NOT NULL, tema TEXT,
                extra INTEGER NOT NULL DEFAULT 0, es_seguimiento INTEGER NOT NULL DEFAULT 0, padre_id INTEGER,
                enviada_en TEXT, wamid_out TEXT, entregado_en TEXT, leido_en TEXT,
                respondida_en TEXT, opcion_id TEXT, opcion_titulo TEXT, dolor INTEGER,
                via TEXT, detalle TEXT, omitida INTEGER NOT NULL DEFAULT 0, segundos INTEGER,
                pidio_asesor_despues INTEGER NOT NULL DEFAULT 0, numero_linea TEXT, wa_id TEXT)""")
            c.execute("CREATE INDEX IF NOT EXISTS idx_resp_tel ON respuestas(telefono)")
            c.execute("CREATE INDEX IF NOT EXISTS idx_resp_preg ON respuestas(pregunta_id)")
            c.execute("CREATE INDEX IF NOT EXISTS idx_resp_wamid ON respuestas(wamid_out)")
            c.execute("""CREATE TABLE IF NOT EXISTS wa_status (
                wamid TEXT, status TEXT, fecha TEXT, telefono TEXT, error TEXT,
                PRIMARY KEY (wamid, status))""")
            c.execute("""CREATE TABLE IF NOT EXISTS banco_preguntas (
                id TEXT PRIMARY KEY, tema TEXT, texto TEXT, opciones TEXT, seguimiento TEXT,
                sensible INTEGER, activa INTEGER, actualizada TEXT)""")
            for tabla, nuevas in (("participantes", (("wa_id", "TEXT"),)), ("respuestas", (("wa_id", "TEXT"),)),
                                  ("intentos", (("resumen", "TEXT"), ("incumplimiento", "INTEGER"), ("resumen_via", "TEXT"),
                                                ("eleccion", "TEXT"), ("eleccion_en", "TEXT")))):
                cols = {r[1] for r in c.execute("PRAGMA table_info(%s)" % tabla)}
                for col, ddl in nuevas:
                    if col not in cols:
                        c.execute("ALTER TABLE %s ADD COLUMN %s %s" % (tabla, col, ddl))
            cols = {r[1] for r in c.execute("PRAGMA table_info(encuestas)")}
            for col, ddl in (("banco_fase", "TEXT"), ("banco_intento", "INTEGER NOT NULL DEFAULT 0"),
                             ("banco_plan", "TEXT"), ("banco_actual", "INTEGER"), ("campana", "TEXT"),
                             ("wa_id", "TEXT"), ("oferta_repetir", "INTEGER NOT NULL DEFAULT 0"), ("datos_pendiente", "TEXT"),
                             ("cierre_eleccion", "TEXT")):
                if col not in cols:
                    c.execute("ALTER TABLE encuestas ADD COLUMN %s %s" % (col, ddl))
            # historial previo: cada conversación vieja queda ligada a la línea que tenía (clave = número)
            c.execute("""INSERT OR IGNORE INTO chats(clave,wa_id,phone_number_id,numero_linea,origen,creado,ultimo_in)
                         SELECT e.telefono, e.telefono, e.phone_number_id, e.numero_linea, 'historial',
                                COALESCE(e.fecha_inicio, e.fecha_ultima), e.fecha_ultima
                         FROM encuestas e
                         WHERE e.phone_number_id IS NOT NULL AND e.phone_number_id<>'' AND length(e.telefono) <= 15
                           AND NOT EXISTS (SELECT 1 FROM chats h WHERE h.clave=e.telefono)""")
            c.execute("""INSERT OR IGNORE INTO contactos(wa_id,perfil_whatsapp,origen,primera,ultima)
                         SELECT e.telefono, NULLIF(e.nombre,'~'), 'historial', COALESCE(e.fecha_inicio, e.fecha_ultima), e.fecha_ultima
                         FROM encuestas e WHERE length(e.telefono) <= 15""")
        _init["done"] = True
    sync_preguntas()


def sync_preguntas():
    """Copia el banco a la BD para que el panel lea textos y opciones."""
    try:
        b = banco()
        cfg = config()
        off_t = set(cfg.get("temas_desactivados") or [])
        off_q = set(cfg.get("preguntas_desactivadas") or [])
        with db() as c:
            for q in b.values():
                act = 0 if (q["tema"] in off_t or q["id"] in off_q) else 1
                c.execute("""INSERT INTO banco_preguntas(id,tema,texto,opciones,seguimiento,sensible,activa,actualizada)
                             VALUES(?,?,?,?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET tema=excluded.tema, texto=excluded.texto,
                             opciones=excluded.opciones, seguimiento=excluded.seguimiento, sensible=excluded.sensible,
                             activa=excluded.activa, actualizada=excluded.actualizada""",
                          (q["id"], q["tema"], q["texto"], json.dumps(q["opciones"], ensure_ascii=False),
                           json.dumps(q.get("seguimiento"), ensure_ascii=False) if q.get("seguimiento") else None,
                           1 if q.get("sensible") else 0, act, now()))
        with db() as c:
            c.execute("CREATE TABLE IF NOT EXISTS banco_config (k TEXT PRIMARY KEY, v TEXT)")
            for k in ("modo", "remitente", "n_preguntas", "n_extra", "ofrecer_mas", "seguimientos", "campana",
                      "temas_desactivados", "preguntas_desactivadas", "min_respuestas_ganadora",
                      "chats_por_linea", "ofrecer_repetir", "link_grupo"):
                c.execute("INSERT OR REPLACE INTO banco_config(k,v) VALUES(?,?)", (k, json.dumps(cfg.get(k), ensure_ascii=False)))
    except Exception:
        log.exception("no se pudo sincronizar el banco")


def _row(tel):
    with db() as c:
        r = c.execute("SELECT * FROM encuestas WHERE telefono=?", (tel,)).fetchone()
    return dict(r) if r else {}


def _resp(rid):
    with db() as c:
        r = c.execute("SELECT * FROM respuestas WHERE id=?", (rid,)).fetchone()
    return dict(r) if r else None


def _upd_resp(rid, **campos):
    if not campos:
        return
    ks = list(campos)
    with db() as c:
        c.execute("UPDATE respuestas SET " + ", ".join("%s=?" % k for k in ks) + " WHERE id=?",
                  [campos[k] for k in ks] + [rid])


def _participante(tel):
    with db() as c:
        r = c.execute("SELECT * FROM participantes WHERE telefono=?", (tel,)).fetchone()
    return dict(r) if r else {}


def _set_participante(tel, row, **campos):
    p = _participante(tel)
    wa = wa_de(tel)
    with db() as c:
        if not p:
            c.execute("""INSERT INTO participantes(telefono,wa_id,campana,numero_linea,phone_number_id,fecha_registro,fecha_actualizacion)
                         VALUES(?,?,?,?,?,?,?)""", (tel, wa, config().get("campana"), row.get("numero_linea"),
                                                    row.get("phone_number_id"), now(), now()))
        if campos:
            # la base de contactos guarda lo último que dio la persona (por número, para el panel; el bot no lo reutiliza)
            c.execute("INSERT OR IGNORE INTO contactos(wa_id,origen,primera,ultima) VALUES(?,?,?,?)", (wa, "entrante", now(), now()))
            c.execute("UPDATE contactos SET " + ", ".join("%s=?" % k for k in campos) + ", actualizado=? WHERE wa_id=?",
                      [campos[k] for k in campos] + [now(), wa])
        if campos:
            campos["fecha_actualizacion"] = now()
            ks = list(campos)
            c.execute("UPDATE participantes SET " + ", ".join("%s=?" % k for k in ks) + " WHERE telefono=?",
                      [campos[k] for k in ks] + [tel])


# ---------------------------------------------------------------- conversaciones por línea
# Cada conversación es el par (número del trabajador, phone_number_id de la línea). La "clave" del par es lo
# que se guarda en encuestas.telefono / mensajes.telefono, así cada línea de la granja tiene su propio estado.
# - Chats viejos (antes del parche) conservan su clave = número, para la línea con la que estaban.
# - Chats nuevos: clave = número + "00" + phone_number_id (solo dígitos, como espera la Granja).
# wa_post traduce la clave al número real antes de mandar (destino()).
def _digitos(s):
    return re.sub(r"\D", "", str(s or ""))


def clave_chat(wa_id, pnid, linea=None, origen="entrante", campo_fecha="ultimo_in"):
    wa_id = _digitos(wa_id)
    pnid = str(pnid or getattr(A(), "DEFAULT_PHONE_ID", "") or "")
    if not wa_id:
        return wa_id
    init_db()
    with db() as c:
        r = c.execute("SELECT clave FROM chats WHERE wa_id=? AND phone_number_id=?", (wa_id, pnid)).fetchone()
        if r:
            sets = "%s=?, numero_linea=COALESCE(?,numero_linea)" % campo_fecha if campo_fecha else "numero_linea=COALESCE(?,numero_linea)"
            vals = ([now()] if campo_fecha else []) + [linea, r["clave"]]
            c.execute("UPDATE chats SET " + sets + " WHERE clave=?", vals)
            return r["clave"]
        clave = None
        leg = c.execute("SELECT phone_number_id FROM encuestas WHERE telefono=?", (wa_id,)).fetchone()
        ocupado = c.execute("SELECT 1 FROM chats WHERE clave=?", (wa_id,)).fetchone()
        if leg is not None and not ocupado and (leg["phone_number_id"] or pnid) == pnid:
            clave = wa_id  # conversación anterior al parche con esta misma línea: se conserva
        if not clave:
            clave = wa_id + "00" + (_digitos(pnid) or "0")
        c.execute("""INSERT OR IGNORE INTO chats(clave,wa_id,phone_number_id,numero_linea,origen,creado,%s)
                     VALUES(?,?,?,?,?,?,?)""" % (campo_fecha or "ultimo_in"),
                  (clave, wa_id, pnid, linea, origen, now(), now() if campo_fecha else None))
        r = c.execute("SELECT clave FROM chats WHERE wa_id=? AND phone_number_id=?", (wa_id, pnid)).fetchone()
        return r["clave"] if r else clave


def wa_de(clave):
    """Número real de WhatsApp de una clave de conversación."""
    if not clave:
        return clave
    try:
        with db() as c:
            r = c.execute("SELECT wa_id FROM chats WHERE clave=?", (clave,)).fetchone()
        if r:
            return r["wa_id"]
    except Exception:
        log.exception("wa_de")
    return clave


def destino(payload):
    """Para wa_post: cambia la clave de conversación por el número real en "to"."""
    try:
        to = payload.get("to") if isinstance(payload, dict) else None
        if to:
            wa = wa_de(str(to))
            with db() as c:
                c.execute("UPDATE chats SET ultimo_out=? WHERE clave=?", (now(), str(to)))
            if wa and wa != to:
                payload = dict(payload, to=wa)
    except Exception:
        log.exception("destino")
    return payload


def _toca_contacto(wa_id, perfil=None, origen="entrante"):
    with db() as c:
        c.execute("INSERT OR IGNORE INTO contactos(wa_id,origen,primera,ultima) VALUES(?,?,?,?)", (wa_id, origen, now(), now()))
        c.execute("UPDATE contactos SET ultima=?, perfil_whatsapp=COALESCE(?,perfil_whatsapp) WHERE wa_id=?", (now(), perfil, wa_id))


def _si(v):
    return str(v).strip().lower() not in ("0", "false", "no", "off", "none", "")


def preparar(msg, contacts, metadata):
    """Al inicio de handle(), en ambos modos: cambia msg["from"] (número) por la clave del par número+línea."""
    try:
        wa = msg.get("from")
        if not wa or not _si(config().get("chats_por_linea", True)):
            return msg, contacts
        metadata = metadata or {}
        pnid = metadata.get("phone_number_id") or getattr(A(), "DEFAULT_PHONE_ID", "")
        clave = clave_chat(wa, pnid, metadata.get("display_phone_number"))
        perfil = None
        cts = []
        for ct in contacts or []:
            ct = dict(ct)
            if ct.get("wa_id") == wa:
                perfil = (ct.get("profile") or {}).get("name")
                ct["wa_id"] = clave
            cts.append(ct)
        _toca_contacto(_digitos(wa), perfil)
        if clave != wa:
            with db() as c:
                c.execute("UPDATE encuestas SET wa_id=? WHERE telefono=? AND wa_id IS NULL", (_digitos(wa), clave))
        m = dict(msg, **{"from": clave})
        return m, cts
    except Exception:
        log.exception("preparar chat por línea")
        return msg, contacts


def asegurar_salida_plantilla(wamid, wa_id, pnid, linea=None, fecha=None):
    """Si Meta avisa un estado de un wamid que no está en mensajes (plantilla enviada
    fuera de send_text, p.ej. por la API), crea la fila en encuestas y un mensaje
    saliente placeholder para que la Granja lo liste. No manda nada."""
    if not wamid:
        return None
    wa_id = _digitos(wa_id)
    pnid = str(pnid or getattr(A(), "DEFAULT_PHONE_ID", "") or "")
    fecha = fecha or now()
    clave = clave_chat(wa_id, pnid, linea, origen="plantilla", campo_fecha="ultimo_out")
    with db() as c:
        nombre = None
        try:
            ct = c.execute("SELECT nombre_completo FROM contactos WHERE wa_id=?", (wa_id,)).fetchone()
            if ct and ct["nombre_completo"]:
                nombre = ct["nombre_completo"]
        except Exception:
            pass
        existe_enc = c.execute("SELECT 1 FROM encuestas WHERE telefono=?", (clave,)).fetchone()
        if not existe_enc:
            cols = {r[1] for r in c.execute("PRAGMA table_info(encuestas)")}
            fields = ["telefono", "nombre", "estado", "fecha_ultima"]
            vals = [clave, nombre or "~", "pendiente", fecha]
            if "fecha_inicio" in cols:
                fields.append("fecha_inicio")
                vals.append(fecha)
            if "numero_linea" in cols:
                fields.append("numero_linea")
                vals.append(linea)
            if "phone_number_id" in cols:
                fields.append("phone_number_id")
                vals.append(pnid)
            if "wa_id" in cols:
                fields.append("wa_id")
                vals.append(wa_id)
            c.execute("INSERT INTO encuestas(%s) VALUES(%s)" % (
                ",".join(fields), ",".join("?" * len(fields))), vals)
        existe_msg = c.execute("SELECT 1 FROM mensajes WHERE wamid=?", (wamid,)).fetchone()
        if not existe_msg:
            msg_cols = {r[1] for r in c.execute("PRAGMA table_info(mensajes)")}
            texto = "[Plantilla enviada]"
            if "autor" in msg_cols:
                c.execute("INSERT OR IGNORE INTO mensajes(wamid,telefono,direccion,tipo,texto,fecha,autor) VALUES(?,?,?,?,?,?,?)",
                          (wamid, clave, "out", "template", texto, fecha, "bot"))
            else:
                c.execute("INSERT OR IGNORE INTO mensajes(wamid,telefono,direccion,tipo,texto,fecha) VALUES(?,?,?,?,?,?)",
                          (wamid, clave, "out", "template", texto, fecha))
            c.execute("UPDATE encuestas SET fecha_ultima=? WHERE telefono=?", (fecha, clave))
    return clave


def registrar_envio_plantilla(wa_id, pnid, linea=None, nombre=None, empresa=None, origen="plantilla"):
    """Registra un número al que se le mandó plantilla (aunque no conteste). No manda nada."""
    wa_id = _digitos(wa_id)
    if not wa_id:
        return None
    clave = clave_chat(wa_id, pnid, linea, origen=origen, campo_fecha="ultimo_out")
    with db() as c:
        c.execute("UPDATE chats SET plantillas=plantillas+1 WHERE clave=?", (clave,))
        c.execute("INSERT OR IGNORE INTO contactos(wa_id,origen,primera,ultima) VALUES(?,?,?,?)", (wa_id, origen, now(), now()))
        if nombre:
            c.execute("UPDATE contactos SET nombre_completo=COALESCE(nombre_completo,?) WHERE wa_id=?", (nombre, wa_id))
        if empresa:
            c.execute("UPDATE contactos SET empresa=COALESCE(empresa,?) WHERE wa_id=?", (empresa, wa_id))
    return clave


def completadas(wa_id, excluir_clave=None):
    """Veces que este número completó la encuesta (banco o clásica, incluye intentos archivados) en otras conversaciones."""
    wa_id = _digitos(wa_id)
    ex = excluir_clave or ""
    total = 0
    with db() as c:
        claves = "(SELECT clave FROM chats WHERE wa_id=?)"
        total += c.execute("SELECT COUNT(*) FROM intentos WHERE wa_id=? AND clave<>? AND completada=1", (wa_id, ex)).fetchone()[0]
        total += c.execute("""SELECT COUNT(*) FROM encuestas WHERE telefono<>? AND estado='completada'
                              AND COALESCE(banco_intento,0)=0 AND (telefono=? OR telefono IN %s)""" % claves,
                           (ex, wa_id, wa_id)).fetchone()[0]
        try:
            total += c.execute("""SELECT COUNT(*) FROM encuestas_archivo WHERE telefono<>? AND estado='completada'
                                  AND (telefono=? OR telefono IN %s)""" % claves, (ex, wa_id, wa_id)).fetchone()[0]
        except Exception:
            pass  # sin tabla de archivo
    return total


T_REPETIR = "Tenemos registro de que ya respondió esta encuesta. ¿Le gustaría volver a responderla?"
T_REPETIR_NO = "De acuerdo, muchas gracias por su tiempo. Su respuesta anterior ya está registrada. Que tenga muy buen día."
BOTONES_REPETIR = [("rep_si", "Sí, responder"), ("rep_no", "No, gracias")]


def oferta_repetir_clasico(msg, contacts, metadata):
    """Modo clásico: en una conversación nueva de alguien que ya completó por otra línea, pregunta si quiere repetir.
    Devuelve True si ya atendió el mensaje (el flujo clásico no debe procesarlo)."""
    app = A()
    tel = msg.get("from")
    wamid = msg.get("id")
    if not tel or not wamid or not _si(config().get("ofrecer_repetir", True)):
        return False
    try:
        init_db()
        with db() as c:
            r = c.execute("SELECT estado, baja, modo, oferta_repetir FROM encuestas WHERE telefono=?", (tel,)).fetchone()
            ya_escribio = c.execute("SELECT COUNT(*) FROM mensajes WHERE telefono=? AND direccion='out'", (tel,)).fetchone()[0]
        r = dict(r) if r else {}
        if r.get("baja") or r.get("modo") == "humano":
            return False
        tipo, texto, bid = _texto_y_boton(msg)
        of = int(r.get("oferta_repetir") or 0)
        if of == 1:
            n = norm(texto or "")
            if bid == "rep_si" or (not bid and app.is_yes(n)):
                app.update(tel, oferta_repetir=2)
                return False  # el flujo clásico recibe el "Sí" y arranca la encuesta normal
            if bid == "rep_no" or (not bid and app.NO_RE.match(n)):
                if not app.claim_wamid(wamid, tel, tipo, texto):
                    return True
                with app.lock_for(tel):
                    app.update(tel, oferta_repetir=2, estado="omitida")
                    app.mark_read_typing(metadata.get("phone_number_id") or app.DEFAULT_PHONE_ID, wamid)
                    send_text(metadata.get("phone_number_id") or app.DEFAULT_PHONE_ID, tel, T_REPETIR_NO)
                return True
            return False
        if of or (r and (r.get("estado") != "pendiente" or ya_escribio)):
            return False
        if completadas(wa_de(tel), tel) <= 0:
            return False
        if not app.claim_wamid(wamid, tel, tipo, texto):
            return True
        pnid = metadata.get("phone_number_id") or app.DEFAULT_PHONE_ID
        nombre = None
        for ct in contacts or []:
            if ct.get("wa_id") == tel:
                nombre = (ct.get("profile") or {}).get("name")
        with app.lock_for(tel):
            app.get_row(tel, nombre, metadata.get("display_phone_number"), pnid)
            app.update(tel, oferta_repetir=1)
            app.mark_read_typing(pnid, wamid)
            send_buttons(pnid, tel, T_REPETIR, BOTONES_REPETIR)
        return True
    except Exception:
        log.exception("oferta repetir clásico")
        return False


# ---------------------------------------------------------------- envío
def _log_out(tel, texto, wamid):
    A().log_out(tel, texto, wamid, "bot")


def send_text(pnid, tel, texto):
    return A().send_text(pnid, tel, texto)


def _send_interactive(pnid, tel, interactive, texto_log):
    app = A()
    try:
        res = app.wa_post(pnid, {"messaging_product": "whatsapp", "recipient_type": "individual",
                                 "to": tel, "type": "interactive", "interactive": interactive})
    except Exception:
        log.exception("envío interactivo falló")
        res = None
    wamid = None
    if res and res.get("messages"):
        wamid = res["messages"][0].get("id")
    _log_out(tel, texto_log if res is not None else "[NO ENVIADO] " + texto_log, wamid)
    return wamid if res is not None else False


def send_buttons(pnid, tel, body, botones):
    """botones: [(id, titulo<=20)] máx. 3."""
    inter = {"type": "button", "body": {"text": body[:1024]},
             "action": {"buttons": [{"type": "reply", "reply": {"id": i[:256], "title": t[:20]}} for i, t in botones[:3]]}}
    return _send_interactive(pnid, tel, inter, body + "\n[Botones: " + " · ".join(t for _, t in botones) + "]")


def send_list(pnid, tel, body, seccion, filas, footer=None):
    """filas: [(id, titulo<=24, descripcion<=72 o None)] máx. 10."""
    rows = []
    for i, t, d in filas[:10]:
        r = {"id": i[:200], "title": t[:24]}
        if d:
            r["description"] = d[:72]
        rows.append(r)
    inter = {"type": "list", "body": {"text": body[:1024]},
             "action": {"button": "Elegir respuesta", "sections": [{"title": (seccion or "Opciones")[:24], "rows": rows}]}}
    if footer:
        inter["footer"] = {"text": footer[:60]}
    return _send_interactive(pnid, tel, inter, body + "\n[Opciones: " + " · ".join(t for _, t, _ in filas) + "]")


# ---------------------------------------------------------------- rotación
def _conteo_envios():
    with db() as c:
        rows = c.execute("""SELECT pregunta_id, COUNT(*) n FROM respuestas
                            WHERE es_seguimiento=0 GROUP BY pregunta_id""").fetchall()
    return {r["pregunta_id"]: r["n"] for r in rows}


def elegir_preguntas(n, excluir=(), temas_usados=(), rnd=random):
    """Menos enviadas primero (con azar en empates), máx. 1 por tema; las sensibles nunca en la primera posición."""
    cfg = config()
    b = banco()
    off_t = set(cfg.get("temas_desactivados") or [])
    off_q = set(cfg.get("preguntas_desactivadas") or [])
    cnt = _conteo_envios()
    cands = [q for q in b.values() if q["id"] not in excluir and q["id"] not in off_q and q["tema"] not in off_t]
    cands.sort(key=lambda q: (cnt.get(q["id"], 0), rnd.random()))
    elegidas, temas = [], set(temas_usados)
    for q in cands:
        if len(elegidas) >= n:
            break
        if q["tema"] in temas:
            continue
        elegidas.append(q)
        temas.add(q["tema"])
    if len(elegidas) < n:  # pocos temas activos: se permite repetir tema
        for q in cands:
            if len(elegidas) >= n:
                break
            if q not in elegidas:
                elegidas.append(q)
    rnd.shuffle(elegidas)
    if not temas_usados and elegidas and elegidas[0].get("sensible"):
        for i, q in enumerate(elegidas):
            if not q.get("sensible"):
                elegidas[0], elegidas[i] = elegidas[i], elegidas[0]
                break
    return [q["id"] for q in elegidas]


# ---------------------------------------------------------------- textos
def t_saludo(n):
    return ("¡Hola! Le saluda el %s. Estamos haciendo una encuesta muy breve, de %d preguntas, sobre cómo le va en su trabajo. "
            "Solo hay que elegir una opción. ¿Le gustaría contestarla?" % (remitente(), n))


T_PIDE_NOMBRE = "¡Muchas gracias! Antes de empezar le pedimos tres datos. ¿Cuál es su nombre completo?"
T_NOMBRE_MAL = "Para continuar necesitamos su nombre completo (nombre y apellido). ¿Me lo podría escribir, por favor?"
T_EMPRESA_MAL = "Para continuar necesitamos el nombre de la empresa donde trabaja. ¿Me lo podría escribir, por favor?"
T_SEXO = "Por último, indíquenos su sexo, por favor."
T_SEXO_MAL = "Para continuar, elija una de las opciones, por favor."
T_OTRO = "Claro, escríbalo con sus palabras, por favor."
T_OMITIDA = "Está bien, no hay ningún problema. Gracias por su tiempo. Si más adelante desea contestarla, solo escríbanos."
T_BAJA = "De acuerdo, ya no le volveremos a escribir. Gracias por su tiempo."
T_SOLO_TEXTO = "Por ahora solo puedo leer mensajes de texto. ¿Me lo podría escribir, por favor?"
T_ASESOR = "Con gusto. Ya avisamos al equipo y un asesor le atenderá aquí mismo, en este chat."
T_ASESOR_YA = "Su aviso ya quedó registrado; un asesor le atenderá aquí mismo, en este chat."
T_RIESGO = "Lamento mucho lo que nos cuenta. Si lo desea, un asesor del sindicato le puede escribir por aquí; solo indíquenoslo."
T_DUDA = "Esa duda se la puede resolver mejor un asesor del sindicato. ¿Le gustaría que le escriba por aquí?"
T_YA = "Su encuesta ya quedó registrada, ¡muchas gracias! Si necesita hablar con un asesor, escriba «asesor»."
T_NO_GRACIAS = "De acuerdo, no hay problema. Aquí estamos si más adelante necesita algo."
T_NO_GRACIAS_SIGUE = "De acuerdo, no hay problema. Continuamos entonces."


def t_cierre(tel, malas):
    p = _participante(tel)
    nom = (p.get("nombre_completo") or "").split()
    saludo = (", " + nom[0]) if nom else ""
    txt = "Muchas gracias por su tiempo%s. Sus respuestas nos ayudan a conocer cómo están las condiciones de trabajo." % saludo
    extra = str(config().get("cierre_extra") or "").strip()
    if extra:
        txt += "\n\n" + extra
    return txt


# ---------------------------------------------------------------- interpretación de texto libre
SKIP_RE = re.compile(r"^(pasa|paso|pasala|siguiente|la siguiente|otra|omitir|omite|saltar|saltala|skip|next|"
                     r"prefiero no (contestar|responder|decir)( esa)?|no quiero (contestar|responder)( esa| eso)?|esa no|esa paso)$")
NUM_RE = re.compile(r"^(?:opcion )?(\d{1,2})$")


def _opciones(q, seguimiento=False):
    if seguimiento:
        return q["seguimiento"]["opciones"]
    return q["opciones"]


def match_opcion(texto, opciones):
    """Coincidencia directa por número o por título. Devuelve (opcion, detalle) o (None, None)."""
    n = norm(texto)
    if not n:
        return None, None
    m = NUM_RE.match(n)
    if m:
        k = int(m.group(1))
        if 1 <= k <= len(opciones):
            return opciones[k - 1], None
    best = None
    for o in opciones:
        t = norm(o["titulo"])
        if o["titulo"] == OTRO_TITULO:
            if n in ("otro", "otra", "otro agregar detalle", "agregar detalle"):
                return o, None
            continue
        if n == t:
            return o, None
        if n.startswith(t + " ") and (best is None or len(t) > len(norm(best["titulo"]))):
            best = o
    if best:
        return best, texto.strip()
    return None, None


def ai_opcion(q, texto, seguimiento=False):
    """IA solo para acomodar texto libre a una opción. None si no hay IA o falla."""
    app = A()
    key = getattr(app, "OPENAI_KEY", "")
    if not key:
        return None
    ops = _opciones(q, seguimiento)
    preg = q["seguimiento"]["texto"] if seguimiento else q["texto"]
    lista = "\n".join("%s = %s" % (o["id"], o["titulo"]) for o in ops)
    prompt = ("Un trabajador contesta una encuesta por WhatsApp. Pregunta: \"%s\"\nOpciones:\n%s\n\n"
              "Mensaje del trabajador: \"%s\"\n\nResponde SOLO JSON: {\"intent\": \"answer|skip|opt_out|contacto|riesgo|duda\", "
              "\"opcion_id\": \"<id de la opción que mejor corresponde, o el id de 'Otro' si no corresponde a ninguna>\"}. "
              "intent=skip si no quiere contestar; opt_out si pide que ya no le escriban; contacto si pide hablar con una persona o asesor; "
              "riesgo si habla de despido, amenazas, acoso, golpes o accidente; duda si hace una pregunta en vez de contestar."
              % (preg, lista, texto[:800]))
    try:
        r = requests.post("https://api.openai.com/v1/chat/completions",
                          headers={"Authorization": "Bearer " + key},
                          json={"model": getattr(app, "OPENAI_MODEL", "gpt-4.1-mini"), "temperature": 0,
                                "max_tokens": 80, "response_format": {"type": "json_object"},
                                "messages": [{"role": "user", "content": prompt}]}, timeout=12)
        if r.status_code >= 300:
            log.warning("OpenAI banco error %s", r.status_code)
            return None
        d = json.loads(r.json()["choices"][0]["message"]["content"])
        intent = str(d.get("intent") or "answer")
        oid = str(d.get("opcion_id") or "")
        op = next((o for o in ops if o["id"] == oid), None)
        return {"intent": intent, "opcion": op}
    except Exception:
        log.exception("OpenAI banco falló")
        return None


# ---------------------------------------------------------------- datos personales en texto libre
T_PIDE_DATOS = ("¡Muchas gracias! Antes de empezar, ¿me comparte su nombre completo y la empresa donde trabaja? "
                "Puede escribirlo todo junto o en mensajes separados.")
T_DATOS_MAL = ("Para continuar necesitamos su nombre completo y la empresa donde trabaja. "
               "Por ejemplo: «María López Pérez, Hotel Central».")
T_PIDE_EMPRESA = "Gracias, %s. ¿En qué empresa trabaja?"
T_PIDE_NOMBRE_SOLO = "Gracias. ¿Me comparte su nombre completo (nombre y apellido)?"
T_APELLIDO = "Gracias. ¿Me comparte también sus apellidos, por favor?"
BOTONES_DUDA = [("dd_nombre", "Es mi nombre"), ("dd_empresa", "Es la empresa")]

LETRAS = "A-Za-zÁÉÍÓÚÜÑáéíóúüñ"
EMPRESA_RE = re.compile(r"\b(s\.?\s?a\.?|s\.?\s?de\s?r\.?\s?l\.?|de c\.?\s?v\.?|sapi|inc|llc|corp\w*|grupo|hotel\w*|casino\w*|"
                        r"maquila\w*|planta|industria\w*|servicios|restaurante?s?|tienda\w*|walmart|oxxo|soriana|"
                        r"cinepolis|cinemex|limpieza|seguridad|outsourcing|empresa|compania|fabrica|motel|bar|club)\b", re.I)
PRE_NOMBRE = re.compile(r"^(?:hola[,!. ]*)?(?:buen[oa]s? \w+[,!. ]*)?(?:me llamo|mi nombre es|mi nombre completo es|soy|nombre\s*:)\s*", re.I)
PAT_EMPRESA = re.compile(r"(?:^|[\s,;.])(?:y\s+)?(?:trabajo en|trabajo para|laboro en|estoy en|empresa\s*(?:es|:)?|"
                         r"de la empresa|en la empresa|mi empresa es|la empresa es)\s+(.+)$", re.I)
SEXO_PAT = [("Mujer", re.compile(r"\b(mujer|femenino|dama)\b", re.I)),
            ("Hombre", re.compile(r"\b(hombre|masculino|varon|varón|caballero)\b", re.I))]


def _limpia(t, n=120):
    t = re.sub(r"\s+", " ", str(t or "")).strip(" ,;:-\n\t")
    if t.endswith(".") and not re.search(r"\b[A-Za-z]\.$", t):  # conserva «S.A. de C.V.»
        t = t.rstrip(". ")
    return t[:n]


def _titulo_nombre(t):
    t = re.sub(r"[^%s' .-]" % LETRAS, " ", t)
    t = _limpia(t, 80)
    return " ".join(w[:1].upper() + w[1:].lower() if w.islower() or w.isupper() else w for w in t.split())


def _palabras_nombre(t):
    return [w for w in re.sub(r"[^%s' -]" % LETRAS, " ", t or "").split() if len(w) >= 2]


def _parece_nombre(t):
    w = _palabras_nombre(t)
    return (2 <= len(w) <= 6 and not re.search(r"\d", t) and not EMPRESA_RE.search(t)
            and len(re.sub(r"[%s' .-]" % LETRAS, "", t)) == 0)


def _sexo_de_texto(t):
    for val, rx in SEXO_PAT:
        if rx.search(t or ""):
            return val
    return None


def _quita_sexo(t):
    for _, rx in SEXO_PAT:
        t = rx.sub(" ", t)
    t = re.sub(r"\b(sexo|soy)\s*[:]?\s*$", " ", t, flags=re.I)
    return _limpia(t)


def extraer_datos_heur(texto, falta):
    """Reglas sin IA. Devuelve dict con nombre_completo, empresa, sexo, dudoso (texto que no se sabe qué es)."""
    out = {"nombre_completo": None, "empresa": None, "sexo": _sexo_de_texto(texto), "dudoso": None}
    t = texto.strip()
    lineas = {}
    for ln in re.split(r"[\n;]+", t):
        m = re.match(r"\s*(nombre(?: completo)?|empresa|sexo)\s*[:=]\s*(.+)", ln, re.I)
        if m:
            lineas[norm(m.group(1)).split()[0]] = m.group(2)
    if lineas:
        if lineas.get("nombre"):
            out["nombre_completo"] = lineas["nombre"]
        if lineas.get("empresa"):
            out["empresa"] = lineas["empresa"]
        return out
    m = PAT_EMPRESA.search(t)
    if m:
        out["empresa"] = _quita_sexo(m.group(1))
        t = t[:m.start()]
    explicito = bool(PRE_NOMBRE.match(t))
    t = PRE_NOMBRE.sub("", t)
    partes = [p for p in (_quita_sexo(x) for x in re.split(r"[,\n|/]+|\s+-\s+", t)) if p and len(norm(p)) >= 2]
    if explicito and partes:
        out["nombre_completo"] = partes.pop(0)
    pend = [k for k in ("nombre_completo", "empresa") if k in falta and not out[k]]
    if len(partes) >= 2:
        for k in pend:
            if partes:
                out[k] = partes.pop(0)
        return out
    if len(partes) == 1:
        p = partes[0]
        if out["nombre_completo"] and not out["empresa"] and "empresa" in falta:
            out["empresa"] = p
        elif "nombre_completo" in pend and "empresa" in pend:
            if _parece_nombre(p):
                out["nombre_completo"] = p
            elif EMPRESA_RE.search(p) or re.search(r"\d", p) or (p.isupper() and len(p.split()) == 1):
                out["empresa"] = p
            else:
                out["dudoso"] = p
        elif "empresa" in pend:
            out["empresa"] = p
        elif "nombre_completo" in pend:
            if _parece_nombre(p) or not EMPRESA_RE.search(p):
                out["nombre_completo"] = p
    return out


def extraer_datos_ia(texto, falta, pregunta):
    app = A()
    key = getattr(app, "OPENAI_KEY", "")
    if not key:
        return None
    prompt = ("Un trabajador contesta por WhatsApp. Le pedimos: \"%s\". Faltan estos datos: %s.\n"
              "Mensaje: \"%s\"\n\nExtrae SOLO lo que el mensaje dice. Responde SOLO JSON: "
              "{\"nombre_completo\": str|null, \"empresa\": str|null, \"sexo\": \"Mujer\"|\"Hombre\"|\"Otro\"|null, "
              "\"dudoso\": str|null}. nombre_completo = nombre de la persona con apellidos tal como lo escribió; "
              "empresa = donde trabaja (sin palabras como 'trabajo en'); dudoso = si escribió algo que no se sabe si es "
              "su nombre o la empresa, ponlo ahí y deja ese campo en null. No inventes nada."
              % (pregunta, ", ".join(falta) or "ninguno", texto[:500]))
    try:
        r = requests.post("https://api.openai.com/v1/chat/completions",
                          headers={"Authorization": "Bearer " + key},
                          json={"model": getattr(app, "OPENAI_MODEL", "gpt-4.1-mini"), "temperature": 0,
                                "max_tokens": 120, "response_format": {"type": "json_object"},
                                "messages": [{"role": "user", "content": prompt}]}, timeout=12)
        if r.status_code >= 300:
            log.warning("OpenAI datos error %s", r.status_code)
            return None
        d = json.loads(r.json()["choices"][0]["message"]["content"])
        out = {k: (_limpia(d.get(k)) or None) if isinstance(d.get(k), str) else None
               for k in ("nombre_completo", "empresa", "sexo", "dudoso")}
        if out["sexo"] not in ("Mujer", "Hombre", "Otro"):
            out["sexo"] = None
        return out
    except Exception:
        log.exception("OpenAI datos falló")
        return None


def _faltan(p):
    return [k for k in ("nombre_completo", "empresa", "sexo") if not (p.get(k) or "").strip()]


def _pedir_lo_que_falta(row, pnid, tel, aviso=None):
    """Pide solo lo que falta; si ya está todo, arranca las preguntas con una confirmación breve."""
    p = _participante(tel)
    f = _faltan(p)
    pre = (aviso + " ") if aviso else ""
    if "nombre_completo" in f and "empresa" in f:
        A().update(tel, banco_fase="datos")
        send_text(pnid, tel, pre + T_DATOS_MAL)
    elif "empresa" in f:
        A().update(tel, banco_fase="datos")
        send_text(pnid, tel, pre + T_PIDE_EMPRESA % (p.get("nombre_completo") or "").split()[0])
    elif "nombre_completo" in f:
        A().update(tel, banco_fase="datos")
        send_text(pnid, tel, pre + T_PIDE_NOMBRE_SOLO)
    elif "sexo" in f:
        A().update(tel, banco_fase="sexo")
        send_buttons(pnid, tel, pre + T_SEXO, SEXOS)
    else:
        conf = "Gracias, %s. Anoté: %s, de %s." % (p["nombre_completo"].split()[0], p["nombre_completo"], p["empresa"])
        iniciar_preguntas(_row(tel), pnid, tel, conf)


def procesar_datos(row, pnid, tel, texto, bid):
    """Fase "datos": acepta nombre y empresa en un mensaje o en varios; la IA extrae y solo se pide lo que falte."""
    app = A()
    p = _participante(tel)
    pend = row.get("datos_pendiente")
    if pend and bid in ("dd_nombre", "dd_empresa"):
        app.update(tel, datos_pendiente=None)
        if bid == "dd_empresa":
            _set_participante(tel, row, empresa=_limpia(pend))
            _pedir_lo_que_falta(_row(tel), pnid, tel)
        elif len(_palabras_nombre(pend)) >= 2:
            _set_participante(tel, row, nombre_completo=_titulo_nombre(pend))
            _pedir_lo_que_falta(_row(tel), pnid, tel)
        else:
            app.update(tel, datos_pendiente="nombre:" + _titulo_nombre(pend))
            send_text(pnid, tel, T_APELLIDO)
        return
    if pend and pend.startswith("nombre:") and not bid:
        # pidió apellidos de un nombre de una sola palabra
        ap = _titulo_nombre(texto)
        if ap and not app.NO_RE.match(norm(texto)):
            app.update(tel, datos_pendiente=None)
            _set_participante(tel, row, nombre_completo=_limpia(pend[7:] + " " + ap, 80))
            _pedir_lo_que_falta(_row(tel), pnid, tel)
            return
    if bid or app.is_yes(norm(texto)) or app.NO_RE.match(norm(texto)) or SKIP_RE.match(norm(texto)) or len(texto) > 300:
        _pedir_lo_que_falta(row, pnid, tel)
        return
    f = _faltan(p)
    preg = {"nombre_completo": "nombre completo", "empresa": "empresa donde trabaja", "sexo": "sexo"}
    d = extraer_datos_ia(texto, [preg[k] for k in f], "nombre completo y empresa") or extraer_datos_heur(texto, f)
    cambios = {}
    if d.get("nombre_completo"):
        nom = _titulo_nombre(d["nombre_completo"])
        if len(_palabras_nombre(nom)) >= 2 and ("nombre_completo" in f or PRE_NOMBRE.match(texto.strip())):
            cambios["nombre_completo"] = nom
        elif len(_palabras_nombre(nom)) == 1 and "nombre_completo" in f:
            d["dudoso"] = d.get("dudoso") or nom
    if d.get("empresa") and ("empresa" in f or PAT_EMPRESA.search(texto)):
        emp = _limpia(d["empresa"])
        if len(norm(emp)) >= 2:
            cambios["empresa"] = emp
    if d.get("sexo") and "sexo" in f:
        cambios["sexo"] = d["sexo"]
    if cambios:
        _set_participante(tel, row, **cambios)
    dud = _limpia(d.get("dudoso") or "")
    if dud and not (dud in cambios.values()):
        p2 = _participante(tel)
        if not p2.get("nombre_completo") and not p2.get("empresa"):
            app.update(tel, datos_pendiente=dud, banco_fase="datos")
            send_buttons(pnid, tel, "Solo para confirmar: «%s» ¿es su nombre o el nombre de la empresa?" % dud[:80], BOTONES_DUDA)
            return
        if not p2.get("nombre_completo"):  # ya tiene empresa: una sola palabra sería el nombre
            app.update(tel, datos_pendiente="nombre:" + _titulo_nombre(dud), banco_fase="datos")
            send_text(pnid, tel, T_APELLIDO)
            return
        if not p2.get("empresa"):
            _set_participante(tel, row, empresa=dud)
    _pedir_lo_que_falta(_row(tel), pnid, tel, None if cambios or dud else "Disculpe, no le entendí bien.")


# ---------------------------------------------------------------- flujo
def _plan(row):
    try:
        return json.loads(row.get("banco_plan") or "[]")
    except Exception:
        return []


def _n():
    try:
        return max(1, min(10, int(config().get("n_preguntas") or 4)))
    except Exception:
        return 4


def enviar_pregunta(row, pnid, tel, pid, posicion, extra=0, intro=None):
    q = banco()[pid]
    plan = _plan(row)
    total = len(plan)
    with db() as c:
        cur = c.execute("""INSERT INTO respuestas(telefono,intento,campana,posicion,pregunta_id,tema,extra,enviada_en,numero_linea,wa_id)
                           VALUES(?,?,?,?,?,?,?,?,?,?)""",
                        (tel, row.get("banco_intento") or 1, row.get("campana") or config().get("campana"), posicion,
                         pid, q["tema"], extra, now(), row.get("numero_linea"), wa_de(tel)))
        rid = cur.lastrowid
    cab = ("Pregunta %d de %d" % (posicion, total)) if total else ""
    body = "\n\n".join(x for x in (intro, cab + "\n" + q["texto"] if cab else q["texto"]) if x)
    filas = [("r%d:%s" % (rid, o["id"]), o["titulo"], "Escríbalo con sus palabras" if o["titulo"] == OTRO_TITULO else None)
             for o in q["opciones"]]
    wamid = send_list(pnid, tel, body, q["tema"], filas, footer="También puede escribir su respuesta.")
    _upd_resp(rid, wamid_out=wamid or None)
    A().update(tel, banco_actual=rid, banco_fase="pregunta")
    return rid


def enviar_seguimiento(row, pnid, tel, padre):
    q = banco()[padre["pregunta_id"]]
    s = q["seguimiento"]
    with db() as c:
        cur = c.execute("""INSERT INTO respuestas(telefono,intento,campana,posicion,pregunta_id,tema,extra,es_seguimiento,padre_id,enviada_en,numero_linea,wa_id)
                           VALUES(?,?,?,?,?,?,?,?,?,?,?,?)""",
                        (tel, padre["intento"], padre["campana"], padre["posicion"], q["id"] + ".s", q["tema"],
                         padre["extra"], 1, padre["id"], now(), row.get("numero_linea"), padre.get("wa_id")))
        rid = cur.lastrowid
    filas = [("r%d:%s" % (rid, o["id"]), o["titulo"], "Escríbalo con sus palabras" if o["titulo"] == OTRO_TITULO else None)
             for o in s["opciones"]]
    wamid = send_list(pnid, tel, s["texto"], q["tema"], filas, footer="También puede escribir su respuesta.")
    _upd_resp(rid, wamid_out=wamid or None)
    A().update(tel, banco_actual=rid, banco_fase="pregunta")
    return rid


def iniciar_preguntas(row, pnid, tel, confirmacion=None):
    intento = int(row.get("banco_intento") or 0) + 1
    plan = elegir_preguntas(_n())
    A().update(tel, estado="en_curso", banco_intento=intento, banco_plan=json.dumps(plan),
               campana=config().get("campana"), fecha_inicio=now() if intento > 1 else (row.get("fecha_inicio") or now()),
               datos_pendiente=None)
    with db() as c:
        c.execute("""INSERT OR REPLACE INTO intentos(clave,intento,wa_id,phone_number_id,numero_linea,modo,inicio,completada)
                     VALUES(?,?,?,?,?,?,?,0)""", (tel, intento, wa_de(tel), row.get("phone_number_id"), row.get("numero_linea"), "banco", now()))
    row = _row(tel)
    enviar_pregunta(row, pnid, tel, plan[0], 1,
                    intro=((confirmacion + "\n\n") if confirmacion else "") +
                    "Listo, empezamos. Si alguna pregunta prefiere no contestarla, escriba «siguiente».")


def _siguiente(row, pnid, tel, ack=None):
    """Manda la siguiente pregunta del plan, la oferta de más preguntas o el cierre."""
    plan = _plan(row)
    intento = row.get("banco_intento") or 1
    with db() as c:
        hechas = c.execute("""SELECT COUNT(*) FROM respuestas WHERE telefono=? AND intento=? AND es_seguimiento=0""",
                           (tel, intento)).fetchone()[0]
    if hechas < len(plan):
        extra = 1 if hechas >= _n() else 0
        enviar_pregunta(row, pnid, tel, plan[hechas], hechas + 1, extra=extra, intro=ack)
        return
    cfg = config()
    if cfg.get("ofrecer_mas") and len(plan) <= _n() and row.get("banco_fase") != "mas":
        k = int(cfg.get("n_extra") or 3)
        disponibles = elegir_preguntas(k, excluir=set(plan))
        if disponibles:
            A().update(tel, banco_fase="mas", banco_actual=None)
            body = ((ack + "\n\n") if ack else "") + ("Ya terminamos las %d preguntas, ¡muchas gracias! "
                                                     "¿Le gustaría contestar %d más? Son igual de rápidas." % (len(plan), len(disponibles)))
            send_buttons(pnid, tel, body, [("mas_si", "Sí, más preguntas"), ("mas_no", "No, gracias")])
            return
    cerrar(row, pnid, tel, ack)


# ---------------------------------------------------------------- cierre: resumen de lo que contó + opciones
PROBLEMA_RE = re.compile(r"\b(no me (pagan|pagaron|dan|dieron|respetan|deposit\w*)|no (pagan|nos pagan|dan|nos dan|respetan)|"
                         r"descuent\w*|me (quitan|quitaron|descontaron|rebajaron)|nunca (llega|pagan|dan)|incomplet\w*|"
                         r"sin (pagar|pago|descanso|prestaciones|seguro|imss)|no tengo (imss|seguro)|horas? extra[s]? (no|sin)|"
                         r"grit\w*|maltrat\w*|humill\w*|acos\w*|amenaz\w*|corr(en|ieron)|despid\w*|insegur\w*|peligr\w*|accident\w*)", re.I)
BOT_ASESOR, BOT_GRUPO, BOT_NO = "cierre_asesor", "cierre_grupo", "cierre_no"
T_GRUPO = "¡Con gusto! Este es el enlace para unirse al grupo del sindicato, ahí encontrará más información:\n%s"
T_GRUPO_SIN_LINK = "¡Con gusto! Un asesor le mandará por aquí la información para unirse al grupo del sindicato."
T_CIERRE_NO = "De acuerdo, muchas gracias por su tiempo. Si más adelante lo necesita, aquí estamos para apoyarle."


def link_grupo():
    v = str(config().get("link_grupo") or "").strip()
    if not v:
        v = str(getattr(A(), "COMMUNITY_LINK", "") or "").strip()
    return v if re.match(r"^https?://\S+$", v) else ""


def _respuestas_intento(tel, intento):
    with db() as c:
        rows = c.execute("""SELECT r.*, q.texto FROM respuestas r LEFT JOIN banco_preguntas q ON q.id = REPLACE(r.pregunta_id, '.s', '')
                            WHERE r.telefono=? AND r.intento=? ORDER BY r.id""", (tel, intento)).fetchall()
    out = []
    b = banco()
    for r in rows:
        r = dict(r)
        q = b.get(r["pregunta_id"].replace(".s", "")) or {}
        r["pregunta"] = (q.get("seguimiento") or {}).get("texto") if r["es_seguimiento"] else (q.get("texto") or r.get("texto"))
        out.append(r)
    return out


def _hay_problema_heur(resps):
    for r in resps:
        if r.get("omitida"):
            continue
        if (r.get("dolor") or 0) >= 1:
            return True
        det = r.get("detalle") or ""
        if det and (PROBLEMA_RE.search(det) or A().RIESGO_RE.search(norm(det))):
            return True
    return False


def _resumen_plantilla(resps, nombre):
    lineas = []
    for r in resps:
        if r.get("omitida") or not r.get("respondida_en"):
            continue
        preg = re.sub(r"^¿|\?$", "", (r.get("pregunta") or "").strip())
        resp = r.get("opcion_titulo") or ""
        if resp == OTRO_TITULO:
            resp = ""
        det = (r.get("detalle") or "").strip()
        val = resp + ((": «%s»" % det[:160]) if det and det != resp else "")
        if val.strip(": "):
            lineas.append("• %s: %s" % (preg[:90], val.strip(": ")))
    if not lineas:
        return "Gracias por su tiempo%s." % ((", " + nombre) if nombre else "")
    return "Gracias%s. Esto es lo que nos contó:\n%s" % ((", " + nombre) if nombre else "", "\n".join(lineas[:8]))


def resumen_ia(resps, nombre):
    """Redacta el resumen (sin inventar) y dice si hay incumplimiento. None si no hay IA o falla."""
    app = A()
    key = getattr(app, "OPENAI_KEY", "")
    if not key:
        return None
    datos = []
    for r in resps:
        if r.get("omitida") or not r.get("respondida_en"):
            continue
        datos.append({"pregunta": r.get("pregunta"), "respuesta": r.get("opcion_titulo"), "detalle_con_sus_palabras": r.get("detalle"),
                      "marca": {0: "bien", 1: "regular", 2: "mal"}.get(r.get("dolor"), "sin marca")})
    prompt = ("Eres el Sindicato de Trabajadores de Servicios y terminas una encuesta por WhatsApp con un trabajador. "
              "Escribe de USTED, cálido, claro y breve (máx. 550 caracteres), en español de México, sin guiones largos, sin emojis. "
              "1) Agradece%s y resume en 2 a 4 frases lo que contó, usando SOLO estas respuestas y detalles, sin inventar ni exagerar nada. "
              "2) Si alguna respuesta muestra que no le están cumpliendo (pagos, bonos, prestaciones, descansos, trato, seguridad, etc.), "
              "dilo con calidez y sin alarmismo y TERMINA con una frase que explique que un sindicato le ayuda a defender eso y a que se respeten sus derechos. "
              "Respeta el género con que la persona habla de sí misma en sus detalles (si escribe 'soy nuevo', es nuevo). "
              "Si un detalle aclara que no aplica (por ejemplo, es nuevo y aún no tiene bonos), NO lo cuentes como incumplimiento. "
              "No prometas resultados, no des cifras, no menciones ninguna otra organización, no hagas preguntas. "
              "Respuestas: %s\n\nResponde SOLO JSON: {\"resumen\": \"...\", \"incumplimiento\": true|false}"
              % ((" a " + nombre) if nombre else "", json.dumps(datos, ensure_ascii=False)[:3000]))
    try:
        r = requests.post("https://api.openai.com/v1/chat/completions",
                          headers={"Authorization": "Bearer " + key},
                          json={"model": getattr(app, "OPENAI_MODEL", "gpt-4.1-mini"), "temperature": 0.3,
                                "max_tokens": 400, "response_format": {"type": "json_object"},
                                "messages": [{"role": "user", "content": prompt}]}, timeout=15)
        if r.status_code >= 300:
            log.warning("OpenAI cierre error %s", r.status_code)
            return None
        d = json.loads(r.json()["choices"][0]["message"]["content"])
        txt = re.sub(r"[\u2014\u2013]", ",", str(d.get("resumen") or "")).strip()
        if not txt or len(txt) > 900 or re.search(r"fasim|primero la gente", txt, re.I):
            return None
        return {"resumen": txt, "incumplimiento": bool(d.get("incumplimiento"))}
    except Exception:
        log.exception("OpenAI cierre falló")
        return None


def _botones_cierre():
    b = [(BOT_ASESOR, "Hablar con asesor")]
    if link_grupo():
        b.append((BOT_GRUPO, "Unirme al grupo"))
    b.append((BOT_NO, "Ahora no"))
    return b


def cerrar(row, pnid, tel, ack=None):
    intento = row.get("banco_intento") or 1
    with db() as c:
        c.execute("UPDATE intentos SET completada=1, fin=? WHERE clave=? AND intento=?", (now(), tel, intento))
    resps = _respuestas_intento(tel, intento)
    nom = ((_participante(tel).get("nombre_completo") or "").split() or [""])[0]
    ia = resumen_ia(resps, nom)
    heur = _hay_problema_heur(resps)
    if ia:
        resumen, problema, via = ia["resumen"], ia["incumplimiento"] or any((r.get("dolor") or 0) >= 2 for r in resps), "ia"
        if problema and "sindicato" not in resumen.lower():
            resumen += " Para eso existe un sindicato: para ayudarle a defender sus derechos y que se respeten."
    else:
        resumen, problema, via = _resumen_plantilla(resps, nom), heur, "plantilla"
        if problema:
            resumen += ("\n\nPor lo que nos cuenta, hay cosas en su trabajo que no se están cumpliendo como deberían. "
                        "Para eso existe un sindicato: para ayudarle a defender sus derechos y que se respeten.")
    extra = str(config().get("cierre_extra") or "").strip()
    if extra:
        resumen += "\n\n" + extra
    with db() as c:
        c.execute("UPDATE intentos SET resumen=?, incumplimiento=?, resumen_via=? WHERE clave=? AND intento=?",
                  (resumen, 1 if problema else 0, via, tel, intento))
    A().update(tel, estado="completada", banco_fase="cierre_opcion", banco_actual=None, ofrecio_contacto=0)
    send_text(pnid, tel, resumen)  # el resumen ya agradece; no se antepone el "lo anoto"
    if problema:
        oferta = "¿Cómo le gustaría que le apoyemos?" if link_grupo() else "¿Le gustaría que un asesor del sindicato le oriente por aquí?"
    else:
        oferta = ("Si en algún momento lo necesita, el sindicato está para apoyarle. ¿Le gustaría hablar con un asesor o unirse al grupo?"
                  if link_grupo() else "Si en algún momento lo necesita, el sindicato está para apoyarle. ¿Le gustaría hablar con un asesor?")
    send_buttons(pnid, tel, oferta, _botones_cierre())


def _guardar_eleccion(tel, row, eleccion):
    intento = row.get("banco_intento") or 1
    with db() as c:
        c.execute("UPDATE intentos SET eleccion=?, eleccion_en=? WHERE clave=? AND intento=?", (eleccion, now(), tel, intento))
    A().update(tel, cierre_eleccion=eleccion)


def cierre_opcion(row, pnid, tel, texto, bid):
    """Respuesta a los botones del cierre (asesor / grupo / ahora no). True si lo atendió."""
    app = A()
    n = norm(texto or "")
    quiere_grupo = bid == BOT_GRUPO or (not bid and re.search(r"\b(grupo|unirme|link|enlace|liga)\b", n))
    quiere_asesor = bid == BOT_ASESOR or (not bid and (re.search(r"\basesor\b", n) or app.is_contact_request(texto or "") or app.is_yes(n)))
    if quiere_grupo:
        _guardar_eleccion(tel, row, "grupo")
        app.update(tel, banco_fase="fin")
        lk = link_grupo()
        if lk:
            send_text(pnid, tel, T_GRUPO % lk)
        else:
            app.marcar_por_tomar(row, tel)
            send_text(pnid, tel, T_GRUPO_SIN_LINK)
        return True
    if quiere_asesor:
        _guardar_eleccion(tel, row, "asesor")
        app.update(tel, banco_fase="fin")
        pedir_asesor(_row(tel), pnid, tel)
        return True
    if bid == BOT_NO or (not bid and (app.NO_RE.match(n) or n in ("no gracias", "asi esta bien", "gracias"))):
        _guardar_eleccion(tel, row, "ahora_no")
        app.update(tel, banco_fase="fin")
        send_text(pnid, tel, T_CIERRE_NO + "\n\n" + remitente())
        return True
    send_buttons(pnid, tel, "Para terminar, elija una opción, por favor.", _botones_cierre())
    return True


def pedir_asesor(row, pnid, tel):
    ya = row.get("atencion") == "por_tomar"
    A().marcar_por_tomar(row, tel)
    rid = row.get("banco_actual")
    if rid:
        _upd_resp(rid, pidio_asesor_despues=1)
    else:
        with db() as c:
            c.execute("""UPDATE respuestas SET pidio_asesor_despues=1 WHERE id=(SELECT MAX(id) FROM respuestas WHERE telefono=?)""", (tel,))
    base = T_ASESOR_YA if ya else T_ASESOR
    if row.get("banco_fase") in ("oferta_asesor", "cierre_opcion"):
        if row.get("banco_fase") == "cierre_opcion":
            _guardar_eleccion(tel, row, "asesor")
        A().update(tel, banco_fase="fin")
    if row.get("banco_fase") == "pregunta" and rid:
        r = _resp(rid)
        if r and not r.get("respondida_en") and not r.get("omitida"):
            send_text(pnid, tel, base + " Mientras tanto, si gusta, seguimos con la encuesta; arriba está la pregunta pendiente.")
            return
    send_text(pnid, tel, base)


def registrar(row, pnid, tel, r, opcion, via, detalle=None, ack=True):
    """Guarda la respuesta de la fila r y avanza (seguimiento, siguiente pregunta o cierre)."""
    if opcion is not None and opcion["titulo"] == OTRO_TITULO and not detalle:
        _upd_resp(r["id"], opcion_id=opcion["id"], opcion_titulo=opcion["titulo"], via=via,
                  respondida_en=now(), segundos=_secs(r["enviada_en"], now()))
        A().update(tel, banco_fase="detalle")
        send_text(pnid, tel, T_OTRO)
        return
    campos = {"respondida_en": now(), "segundos": _secs(r["enviada_en"], now()), "via": via}
    if opcion is not None:
        campos.update(opcion_id=opcion["id"], opcion_titulo=opcion["titulo"], dolor=opcion.get("dolor"))
    else:
        campos.update(omitida=1)
    if detalle:
        campos["detalle"] = detalle[:2000]
    _upd_resp(r["id"], **campos)
    row = _row(tel)
    q = banco().get(r["pregunta_id"].replace(".s", ""))
    if (opcion is not None and not r["es_seguimiento"] and config().get("seguimientos") and q and q.get("seguimiento")
            and opcion.get("dolor") is not None and opcion["dolor"] >= int(q["seguimiento"].get("min_dolor", 1))):
        r2 = _resp(r["id"])
        enviar_seguimiento(row, pnid, tel, r2)
        return
    _siguiente(row, pnid, tel, random.choice(ACKS) if ack else None)


def _texto_y_boton(msg):
    tipo = msg.get("type")
    texto, bid = None, None
    if tipo == "text":
        texto = (msg.get("text") or {}).get("body", "")
    elif tipo == "button":
        b = msg.get("button") or {}
        texto = b.get("text") or b.get("payload") or ""
        bid = b.get("payload") or None
    elif tipo == "interactive":
        it = msg.get("interactive") or {}
        sel = it.get("button_reply") or it.get("list_reply") or {}
        texto = sel.get("title") or ""
        bid = sel.get("id") or None
    return tipo, texto, bid


def handle(msg, contacts, metadata):
    app = A()
    init_db()
    tel = msg.get("from")
    if not tel:
        return
    pnid = metadata.get("phone_number_id") or app.DEFAULT_PHONE_ID
    linea = metadata.get("display_phone_number")
    nombre = None
    for ct in contacts or []:
        if ct.get("wa_id") == tel:
            nombre = (ct.get("profile") or {}).get("name")
    tipo, texto, bid = _texto_y_boton(msg)
    wamid = msg.get("id")
    if not wamid or not app.claim_wamid(wamid, tel, tipo, texto):
        return
    with app.lock_for(tel):
        row = app.get_row(tel, nombre, linea, pnid)
        row = _row(tel)
        app.update(tel, raw=json.dumps({"wamid": wamid, "type": tipo, "text": (texto or "")[:500], "id": bid,
                                         "ts": msg.get("timestamp")}, ensure_ascii=False))
        if row.get("estado") == "baja" or row.get("baja"):
            return
        if row.get("modo") == "humano":
            return
        app.mark_read_typing(pnid, wamid)
        _flujo(row, pnid, tel, tipo, texto, bid)


T_REPETIR_MISMO = "¡Claro! ¿Quiere volver a responder la encuesta? Sus respuestas anteriores se conservan."
T_YA_OTRA = "Su respuesta anterior ya está registrada, ¡gracias! Si desea volver a responder la encuesta, escriba «responder»."
REPETIR_RE = re.compile(r"^(responder|contestar)$|\b(responder|contestar|hacer|llenar)(la)? (de nuevo|otra vez|nuevamente)\b|"
                        r"\bvolver a (responder|contestar)\b|\bquiero (responder|contestar)(la)?\b")


def _tuvo_plantilla(tel):
    try:
        with db() as c:
            r = c.execute("SELECT plantillas FROM chats WHERE clave=?", (tel,)).fetchone()
        return bool(r and r["plantillas"])
    except Exception:
        return False


def _empezar_datos(row, pnid, tel):
    _set_participante(tel, row)
    A().update(tel, banco_fase="datos", estado="en_curso", datos_pendiente=None)
    p = _participante(tel)
    if p.get("nombre_completo") or p.get("empresa"):  # ya los dio en ESTA misma conversación
        _pedir_lo_que_falta(_row(tel), pnid, tel)
        return
    send_text(pnid, tel, T_PIDE_DATOS)


def _flujo(row, pnid, tel, tipo, texto, bid):
    app = A()
    if texto is None or (texto.strip() == "" and not bid):
        send_text(pnid, tel, T_SOLO_TEXTO)
        return
    n = norm(texto)
    fase = row.get("banco_fase")
    if app.is_opt_out(texto):
        app.update(tel, estado="baja", baja=1, fecha_baja=now(), ofrecio_contacto=0, banco_fase="baja")
        send_text(pnid, tel, T_BAJA)
        return
    if fase == "cierre_opcion" or (bid in (BOT_ASESOR, BOT_GRUPO, BOT_NO) and fase in ("fin", "cierre_opcion")):
        cierre_opcion(row, pnid, tel, texto, bid)
        return
    if bid in ("asesor_si",) or (not bid and app.is_contact_request(texto)):
        app.update(tel, ofrecio_contacto=0)
        pedir_asesor(_row(tel), pnid, tel)
        return
    en_pregunta = fase in ("pregunta", "detalle")
    if bid == "asesor_no" or (row.get("ofrecio_contacto") and not bid and not en_pregunta
                              and (app.NO_RE.match(n) or n in ("no gracias", "asi esta bien"))):
        app.update(tel, ofrecio_contacto=0)
        if fase in ("pregunta", "detalle"):
            send_text(pnid, tel, T_NO_GRACIAS_SIGUE + " La pregunta pendiente está arriba.")
        else:
            if fase == "oferta_asesor":
                app.update(tel, banco_fase="fin")
            send_text(pnid, tel, T_NO_GRACIAS + "\n\n" + remitente())
        return
    if row.get("ofrecio_contacto") and not bid and not en_pregunta and app.is_yes(n):
        app.update(tel, ofrecio_contacto=0)
        pedir_asesor(_row(tel), pnid, tel)
        return

    # ---- conversación nueva con alguien que ya completó por otra línea (sin revelar datos previos)
    if fase in (None, "") and _si(config().get("ofrecer_repetir", True)) and completadas(wa_de(tel), tel) > 0:
        app.update(tel, banco_fase="repetir")
        send_buttons(pnid, tel, T_REPETIR, BOTONES_REPETIR)
        return
    if fase in ("repetir", "repetir_no", "repetir_mismo"):
        si = bid == "rep_si" or (not bid and (app.is_yes(n) or bool(REPETIR_RE.search(n))))
        no = bid == "rep_no" or (not bid and bool(app.NO_RE.match(n)))
        if si and fase == "repetir_mismo":
            iniciar_preguntas(row, pnid, tel, "¡Muy bien! Sus respuestas anteriores se conservan.")
            return
        if si:
            _empezar_datos(row, pnid, tel)
            return
        if no and fase == "repetir_mismo":
            app.update(tel, banco_fase="fin")
            send_text(pnid, tel, T_NO_GRACIAS + "\n\n" + remitente())
            return
        if no:
            app.update(tel, estado="omitida", banco_fase="repetir_no")
            send_text(pnid, tel, T_REPETIR_NO)
            return
        if fase == "repetir_no":
            send_text(pnid, tel, T_YA_OTRA)
        else:
            send_buttons(pnid, tel, T_REPETIR if fase == "repetir" else T_REPETIR_MISMO, BOTONES_REPETIR)
        return

    # ---- sin empezar: invitación
    if fase in (None, "", "consent"):
        invito = fase == "consent" or _tuvo_plantilla(tel)  # ya se le preguntó (botones o plantilla)
        es_si = bid in ("b_si",) or (tipo == "button" and n.startswith("si")) or (invito and app.is_yes(n))
        es_no = bid in ("b_no",) or (tipo == "button" and n.startswith("ahora no")) or (invito and bool(app.NO_RE.match(n)))
        if es_si:
            _empezar_datos(row, pnid, tel)
            return
        if es_no:
            app.update(tel, estado="omitida", banco_fase="consent")
            send_text(pnid, tel, T_OMITIDA)
            return
        app.update(tel, banco_fase="consent")
        send_buttons(pnid, tel, t_saludo(_n()), [("b_si", "Sí, adelante"), ("b_no", "Ahora no")])
        return

    # ---- datos obligatorios (teclado abierto: todo junto o en varios mensajes)
    if fase in ("datos", "nombre", "empresa"):
        procesar_datos(row, pnid, tel, texto, bid)
        return
    if fase == "sexo":
        val = None
        if bid in dict(SEXOS):
            val = dict(SEXOS)[bid]
        elif n in ("mujer", "femenino", "f", "dama", "senora", "senorita"):
            val = "Mujer"
        elif n in ("hombre", "masculino", "m", "varon", "caballero", "senor"):
            val = "Hombre"
        elif n in ("otro", "otra", "no binario", "prefiero no decir"):
            val = "Otro"
        elif not bid:
            val = _sexo_de_texto(texto)
        if not val:
            send_buttons(pnid, tel, T_SEXO_MAL, SEXOS)
            return
        _set_participante(tel, row, sexo=val)
        _pedir_lo_que_falta(_row(tel), pnid, tel)
        return

    # ---- más preguntas
    if fase == "mas":
        if bid == "mas_si" or (not bid and app.is_yes(n)):
            plan = _plan(row)
            nuevas = elegir_preguntas(int(config().get("n_extra") or 3), excluir=set(plan))
            app.update(tel, banco_plan=json.dumps(plan + nuevas), banco_fase="pregunta")
            row = _row(tel)
            enviar_pregunta(row, pnid, tel, nuevas[0], len(plan) + 1, extra=1, intro="¡Gracias! Aquí va la siguiente.")
            return
        if bid == "mas_no" or (not bid and app.NO_RE.match(n)):
            cerrar(row, pnid, tel)
            return
        send_buttons(pnid, tel, "¿Le gustaría contestar unas preguntas más?", [("mas_si", "Sí, más preguntas"), ("mas_no", "No, gracias")])
        return

    # ---- detalle libre tras "Otro"
    if fase == "detalle":
        rid = row.get("banco_actual")
        r = _resp(rid) if rid else None
        if r and bid and bid.startswith("r%d:" % r["id"]):
            fase = "pregunta"  # eligió otra opción de la misma lista
        elif r:
            if SKIP_RE.match(n):
                _upd_resp(r["id"], detalle=None)
            else:
                _upd_resp(r["id"], detalle=texto.strip()[:2000])
                if app.RIESGO_RE.search(n):
                    app.update(tel, alerta_riesgo=1, ofrecio_contacto=1)
                    send_text(pnid, tel, T_RIESGO)
            app.update(tel, banco_fase="pregunta")
            _siguiente(_row(tel), pnid, tel, "Gracias por contarnos.")
            return

    # ---- pregunta en curso
    if fase == "pregunta":
        rid = row.get("banco_actual")
        r = _resp(rid) if rid else None
        if bid and bid.startswith("r") and ":" in bid:
            try:
                rid_b = int(bid[1:].split(":", 1)[0])
            except ValueError:
                rid_b = None
            rb = _resp(rid_b) if rid_b else None
            if rb and rb["telefono"] == tel:
                q = banco().get(rb["pregunta_id"].replace(".s", ""))
                ops = _opciones(q, bool(rb["es_seguimiento"])) if q else []
                op = next((o for o in ops if o["id"] == bid.split(":", 1)[1]), None)
                if op and r and rb["id"] == r["id"]:
                    registrar(row, pnid, tel, r, op, "lista")
                    return
                if op and rb.get("respondida_en"):  # cambió de opinión en una pregunta ya contestada
                    _upd_resp(rb["id"], opcion_id=op["id"], opcion_titulo=op["titulo"], dolor=op.get("dolor"))
                    send_text(pnid, tel, "Listo, ya corregí esa respuesta. La pregunta pendiente está arriba.")
                    return
        if not r:
            _siguiente(row, pnid, tel)
            return
        if SKIP_RE.match(n):
            registrar(row, pnid, tel, r, None, "texto", ack=False)
            return
        q = banco().get(r["pregunta_id"].replace(".s", ""))
        seg = bool(r["es_seguimiento"])
        ops = _opciones(q, seg)
        riesgo = bool(app.RIESGO_RE.search(n))
        op, det = match_opcion(texto, ops)
        via = "texto"
        if op is None:
            ai = ai_opcion(q, texto, seg)
            if ai:
                it = ai["intent"]
                if it == "opt_out":
                    app.update(tel, estado="baja", baja=1, fecha_baja=now(), ofrecio_contacto=0, banco_fase="baja")
                    send_text(pnid, tel, T_BAJA)
                    return
                if it == "contacto":
                    pedir_asesor(_row(tel), pnid, tel)
                    return
                if it == "skip":
                    registrar(row, pnid, tel, r, None, "texto_ia", ack=False)
                    return
                if it == "duda" and not riesgo:
                    app.update(tel, ofrecio_contacto=1)
                    send_text(pnid, tel, T_DUDA + " Si no, seguimos con la pregunta pendiente de arriba.")
                    return
                riesgo = riesgo or it == "riesgo"
                op = ai["opcion"]
                via = "texto_ia"
            if op is None:  # sin IA o sin coincidencia: se guarda como "Otro" con su texto
                op = next(o for o in ops if o["titulo"] == OTRO_TITULO)
                via = "texto_otro"
            det = texto.strip()
        if riesgo:
            app.update(tel, alerta_riesgo=1, ofrecio_contacto=1)
            send_text(pnid, tel, T_RIESGO)
        registrar(_row(tel), pnid, tel, r, op, via, detalle=det or (texto.strip() if op["titulo"] == OTRO_TITULO else None))
        return

    # ---- terminada (fin u oferta de asesor ya contestada)
    if REPETIR_RE.search(n) and row.get("estado") == "completada":
        app.update(tel, banco_fase="repetir_mismo")
        send_buttons(pnid, tel, T_REPETIR_MISMO, BOTONES_REPETIR)
        return
    if app.RIESGO_RE.search(n):
        app.update(tel, alerta_riesgo=1, ofrecio_contacto=1)
        send_text(pnid, tel, T_RIESGO)
        return
    send_text(pnid, tel, T_YA)


# ---------------------------------------------------------------- estados (entregado / leído)
PLANTILLA_CATS = ("marketing", "utility", "authentication", "marketing_lite", "business_initiated")


def registrar_statuses(statuses, metadata=None):
    """Guarda entregado/leído, registra plantillas en contactos/chats y deja un mensaje
    saliente en la Granja aunque el envío no haya pasado por send_text."""
    if not statuses:
        return
    metadata = metadata or {}
    try:
        init_db()
        nuevos = []
        salidas = []
        linea_meta = metadata.get("display_phone_number")
        pnid_meta = metadata.get("phone_number_id") or getattr(A(), "DEFAULT_PHONE_ID", "")
        with db() as c:
            for s in statuses:
                wid = s.get("id")
                st = s.get("status")
                if not wid or not st:
                    continue
                try:
                    f = datetime.fromtimestamp(int(s.get("timestamp")), timezone.utc).strftime("%Y-%m-%d %H:%M:%S")
                except Exception:
                    f = now()
                err = None
                if s.get("errors"):
                    e = s["errors"][0] or {}
                    err = ("%s %s" % (e.get("code"), e.get("title") or e.get("message") or ""))[:300]
                visto = c.execute("SELECT 1 FROM wa_status WHERE wamid=? LIMIT 1", (wid,)).fetchone()
                c.execute("INSERT OR IGNORE INTO wa_status(wamid,status,fecha,telefono,error) VALUES(?,?,?,?,?)",
                          (wid, st, f, s.get("recipient_id"), err))
                if st == "delivered":
                    c.execute("UPDATE respuestas SET entregado_en=COALESCE(entregado_en,?) WHERE wamid_out=?", (f, wid))
                elif st == "read":
                    c.execute("UPDATE respuestas SET leido_en=COALESCE(leido_en,?), entregado_en=COALESCE(entregado_en,?) WHERE wamid_out=?",
                              (f, f, wid))
                if s.get("recipient_id"):
                    salidas.append((wid, s["recipient_id"], pnid_meta, linea_meta, f))
                if not visto and s.get("recipient_id") and st != "failed":
                    cat = ((s.get("pricing") or {}).get("category")
                           or (((s.get("conversation") or {}).get("origin") or {}).get("type")) or "")
                    existe = c.execute("SELECT 1 FROM chats WHERE wa_id=? AND phone_number_id=?",
                                       (_digitos(s["recipient_id"]), pnid_meta)).fetchone()
                    if str(cat).lower() in PLANTILLA_CATS or not existe:
                        nuevos.append((s["recipient_id"], pnid_meta))
        for wa, pnid in nuevos:
            registrar_envio_plantilla(wa, pnid, linea_meta)
        # Un wamid puede traer varios estados en el mismo lote; una sola creación basta.
        vistos_w = set()
        for wid, wa, pnid, linea, f in salidas:
            if wid in vistos_w:
                continue
            vistos_w.add(wid)
            asegurar_salida_plantilla(wid, wa, pnid, linea, f)
    except Exception:
        log.exception("no se pudieron registrar estados")
