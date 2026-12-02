# -*- coding: utf-8 -*-
"""FASIM - bot de encuesta por WhatsApp Cloud API."""
import hashlib
import hmac
import json
import logging
import os
import random
import re
import sqlite3
import threading
import unicodedata
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timezone

import requests
import banco as _banco  # [banco30]
from flask import Flask, Response, jsonify, request

# ---------------------------------------------------------------- config
ACCESS_TOKEN = os.environ.get("WHATSAPP_ACCESS_TOKEN", "")
VERIFY_TOKEN = os.environ.get("WHATSAPP_VERIFY_TOKEN", "")
APP_SECRET = os.environ.get("WHATSAPP_APP_SECRET", "")
DEFAULT_PHONE_ID = os.environ.get("WHATSAPP_PHONE_NUMBER_ID", "")
OPENAI_KEY = os.environ.get("OPENAI_API_KEY", "")
OPENAI_MODEL = os.environ.get("OPENAI_MODEL", "gpt-4.1-mini")
COMMUNITY_LINK = os.environ.get("COMMUNITY_LINK", "").strip()
DB_PATH = os.environ.get("FASIM_DB_PATH", "/etc/fasim-export/encuesta/encuestas.sqlite")
GRAPH = "https://graph.facebook.com/v21.0"

logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
log = logging.getLogger("fasim-bot")

app = Flask(__name__)
pool = ThreadPoolExecutor(max_workers=6)
_locks = {}
_locks_guard = threading.Lock()

PREGUNTAS = [
    "¿Cómo le va con el transporte de la empresa? ¿Pasa por usted a la hora que debe?",
    "¿Le pagan su quincena completa y a tiempo, o ha tenido atrasos?",
    "¿Cómo están sus descansos? ¿Tiene dónde sentarse y le permiten tomarlos sin presiones?",
    "¿Siente confianza para pedir un permiso o presentar una queja, o le preocupa que haya represalias?",
]
CAMPOS = ["r1_transporte", "r2_quincena", "r3_descansos", "r4_confianza"]
TEMAS = ["transporte", "quincena/pago", "descansos", "confianza para permisos/quejas"]

TXT_DETALLE = "¿Me podría contar un poco más? Si lo prefiere, pasamos a la siguiente pregunta."
TXT_OMITIDA = "Está bien, no hay ningún problema. Gracias por su tiempo. Si más adelante desea contestarla, aquí estamos."
TXT_BAJA = "De acuerdo, ya no le volveremos a escribir. Gracias por su tiempo."
TXT_INICIO = "¡Muchas gracias! Si alguna pregunta prefiere no contestarla, solo dígamelo y pasamos a la siguiente."
TXT_FALLO = "Disculpe, tuvimos un problema técnico. ¿Me podría enviar su mensaje de nuevo en unos minutos?"
TXT_SOLO_TEXTO = "Por ahora solo puedo leer mensajes de texto. ¿Me lo podría escribir, por favor?"
TXT_YA_COMPLETADA = "¡Gracias de nuevo! Su encuesta ya quedó registrada. Si necesita algo, alguien de FASIM le puede escribir aquí mismo."
TXT_CONSENT_PREGUNTA = ("Estamos realizando una encuesta breve, de 4 preguntas, sobre cómo le va en su trabajo. "
                        "¿Le gustaría contestarla?")
TXT_OFF_TOPIC = "Eso se lo puede resolver mejor alguien de FASIM; si gusta, le pueden escribir por aquí."
# contacto: un solo mensaje por turno
TXT_CONTACTO_SIGUE = "Con gusto. Ya avisé al equipo de FASIM y un asesor le atenderá aquí mismo, en este chat."
TXT_CONTACTO_YA = "Su aviso ya quedó registrado; un asesor de FASIM le atenderá aquí mismo, en este chat."
TXT_CONTACTO_FINAL = ("Gracias por contarnos todo esto. Ya avisé al equipo de FASIM y un asesor le atenderá aquí mismo, en este chat. "
                      "Cuídese mucho.\n\nFASIM. Siempre contigo.")
TXT_ASESORIA = ("Yo no le puedo decir si eso es correcto o no, pero alguien de FASIM sí le puede orientar. "
                "¿Le gustaría que un asesor le escriba por aquí? Si no, continuamos con la encuesta.")
TXT_AVISO_YA = "Su aviso ya está con el equipo de FASIM y un asesor le atenderá aquí mismo."
TXT_RIESGO_OFERTA = "Si lo desea, alguien de FASIM le puede escribir por aquí; solo indíquemelo."
TEMAS_CHAT = ["el transporte", "la quincena", "los descansos", "la confianza para pedir permisos o poner quejas"]
ACKS = ["Entiendo, gracias por comentarlo.", "Comprendo.", "Gracias por decírmelo.", "Entiendo.", "Muy bien, lo anoto."]
KB_PATH = os.environ.get("FASIM_KB_PATH", os.path.join(os.path.dirname(os.path.abspath(__file__)), "conocimiento.md"))
_kb = {"mtime": None, "text": ""}


def conocimiento():
    """Carga conocimiento.md; se recarga solo si cambia el archivo (no hace falta reiniciar)."""
    try:
        m = os.path.getmtime(KB_PATH)
        if m != _kb["mtime"]:
            with open(KB_PATH, encoding="utf-8") as f:
                _kb["text"] = f.read()[:20000]
            _kb["mtime"] = m
    except Exception:
        pass
    return _kb["text"]


TXT_FUERA = ("Disculpe, eso no se lo sé decir; aquí solo le puedo ayudar con temas de FASIM y de su trabajo. "
             "Si tiene alguna duda sobre FASIM, con gusto le ayudo, o si lo prefiere, un asesor le puede escribir por aquí.")
TXT_REINICIO_OFERTA = "¡Claro que sí! Puede contestarla otra vez. ¿Le gustaría empezar de nuevo?"
TXT_REINICIO_EXPLICA = ("Sí: si la vuelve a contestar, se guardan sus respuestas nuevas y las anteriores quedan en el historial, no se pierden. "
                        "¿Le gustaría empezar?")
RESTART_RE = re.compile(r"\b((responder|contestar|hacer|llenar)(la)? (de nuevo|otra vez|nuevamente)|"
                        r"(repetir|reiniciar|empezar de nuevo|volver a (responder|contestar|hacer|llenar))( la)? encuesta|"
                        r"(responder|contestar|hacer|llenar) (de nuevo|otra vez|nuevamente) la encuesta)\b")
TXT_NO_SE = "Ese dato no lo tengo a la mano y no quisiera darle información incorrecta. Si gusta, un asesor de FASIM se lo puede resolver aquí mismo, en este chat."
INTERNAL_KEY_FILE = os.environ.get("FASIM_INTERNAL_KEY_FILE", "/etc/fasim-bot-internal/internal.key")
WABA_ID = os.environ.get("WHATSAPP_WABA_ID", "")


def cierre_mensaje():
    """Un solo mensaje de cierre (máx. 2 párrafos)."""
    p1 = "Gracias por compartir su experiencia; su opinión es muy importante. En FASIM podemos orientarle sobre sus derechos y sobre cómo organizarnos para lograr mejores condiciones."
    if COMMUNITY_LINK:
        p1 += " Si desea unirse a los avisos de la comunidad, aquí está el enlace: %s" % COMMUNITY_LINK
    else:
        p1 += " En cuanto esté listo el enlace de avisos de la comunidad, se lo compartiremos."
    return p1 + "\n\nFASIM. Siempre contigo."


SYSTEM_PROMPT = """Eres una persona amable del equipo de FASIM (sindicato en México) conversando por WhatsApp con un trabajador para una encuesta de 4 preguntas. No eres un encuestador robótico, ni un formulario, ni un call center: eres cálido, cercano y respetuoso, con mensajes cortos tipo chat. Solo hablas de esta encuesta y de FASIM con la información que te den.
Forma de hablar (OBLIGATORIO en todo reply_to_user):
- Trata SIEMPRE de USTED (usted, le, su, sus; "¿Me podría contar…?", "Entiendo, eso le complica el día."). Nunca tutees (nada de te, tu, ti, tienes, quieres, puedes, cuéntame, dime).
- Español claro y correcto, sin modismos ni jerga: nada de "te late", "ahorita", "órale", "va", "sale", "nomás", "qué onda", "un buen", "compa", "uf", "uy", "gacho", "neta", "rollo".
- Cálido y humano, no frío: reconoce lo que la persona vive ("Qué difícil no tener dónde sentarse en el descanso.", "Gracias por compartirlo, su opinión es muy importante."). Sin emojis de más.
- La persona puede escribir informal o con modismos ("sí va", "dale", "sale", "órale", "nel", "pasa", "ahorita no", "la neta"): entiéndelo y clasifícalo con normalidad. Solo TU forma de hablar es formal.
- No repitas agradecimientos ("Gracias por compartirlo… gracias por…") en un mismo mensaje.
Reglas:
- Sigue el orden de las 4 preguntas; no inventes preguntas nuevas.
- Reconoce lo que dijo con naturalidad, en tus palabras, sin fórmulas repetidas tipo "Gracias por contarme" ni transiciones de plantilla.
- No inventes datos legales, montos, plazos ni promesas. No pidas INE/RFC/cuenta.
- STOP/ya no/baja = intent opt_out.
- Acoso, amenazas, violencia o riesgo: empatía breve y sincera, intent=risk (el sistema ofrece contacto humano).
- Si piden hablar con alguien / que los contacten / pasarlos con FASIM: intent=contact_fasim. Nunca respondas a eso con una frase de fuera de tema.
- Si preguntan si algo "está bien", si es legal, o piden consejo legal/laboral: intent=advice. No digas si es legal o no. Si el mensaje trae un hecho laboral útil, ponlo en "fact" y en "fact_q" la pregunta a la que corresponde (1 transporte, 2 quincena/pago, 3 descansos, 4 confianza/represalias, 0 ninguna).
- Si no entendió la pregunta o pide que se la repitan ("¿cuál era la pregunta?", "¿cómo?"): intent=clarify.
- Si el mensaje matiza o corrige una respuesta anterior (ej. dijo que la quincena llega a tiempo y luego que a veces le pagan una semana tarde): intent=correction, pon el dato en "fact" y la pregunta en "fact_q"; en reply_to_user reconoce el dato concreto con naturalidad ("Entiendo, entonces a veces sí le llega tarde."). Si además pregunta si eso está bien, usa intent=advice con el mismo fact/fact_q.
- Nunca vuelvas a pedir una pregunta que ya tiene respuesta guardada.
- La gente no solo responde las 4 preguntas: pregunta cosas, se sale, matiza, pide que le recuerden la pregunta o pide un asesor. Sigue la plática como persona. Nada que tenga que ver con su trabajo o con la encuesta es "fuera de tema".
- No apiles despedidas, agradecimientos ni ofertas en un mismo mensaje. Una idea por mensaje.
- Puedes responder dudas sobre FASIM SOLO con el bloque de conocimiento adjunto. Si no está ahí, no lo inventes.
- Duda sobre FASIM (quiénes son, dónde están, horario, teléfono, correo, cómo afiliarse, cómo contactarlos, qué hacen, beneficios): intent=faq. Si la respuesta SÍ está en el conocimiento: known=true y en reply_to_user contesta SOLO lo que preguntó, en un párrafo corto de chat (máx. ~45 palabras, sin pegar toda la ficha; si preguntan el teléfono, da el teléfono). Si el dato concreto que pidió NO está en el conocimiento (aunque haya info relacionada): known=false y reply_to_user vacío. Que algo no aparezca en el conocimiento NO significa que no exista: nunca digas "no tienen" o "no hay"; mejor known=false. Si el conocimiento dice que el sitio no publica ese dato (cuotas, requisitos, montos, otras sedes), también known=false. Nunca inventes cuotas, requisitos, montos, plazos, sedes, empresas ni derechos. No agregues calificativos que no estén en el conocimiento (ej. no digas "oficina principal").
- Si quiere volver a contestar / repetir la encuesta: intent=restart_survey.
- Si solo agradece, saluda o se despide: intent=chat, reply_to_user una frase corta, cálida y de usted (ej. "Con mucho gusto, aquí estamos para lo que necesite.").
- Preguntas de cultura general u otros temas (historia, futbol, clima…): intent=off_topic y NO las contestes, aunque sepas la respuesta.
- Asesoría legal específica (ej. "¿está bien que me paguen tarde?") sigue siendo intent=advice, no faq.

Las 4 preguntas (en este orden):
1. ¿Cómo le va con el transporte de la empresa? ¿Pasa por usted a la hora que debe?
2. ¿Le pagan su quincena completa y a tiempo, o ha tenido atrasos?
3. ¿Cómo están sus descansos? ¿Tiene dónde sentarse y le permiten tomarlos sin presiones?
4. ¿Siente confianza para pedir un permiso o presentar una queja, o le preocupa que haya represalias?

Responde SIEMPRE solo con un objeto JSON:
{"intent": "answer|skip|opt_out|off_topic|risk|consent_yes|consent_no|contact_fasim|advice|clarify|correction|faq|restart_survey|chat", "too_short": true|false, "reply_to_user": "texto", "advance": true|false, "fact": "texto o vacío", "fact_q": 0, "known": true|false, "answers": {"1": "texto", "3": "texto"}}
- answers: SOLO las preguntas (1-4) que este mensaje responde de verdad, con un resumen corto en palabras de la persona. Incluye otras preguntas si las adelantó (ej. habló de transporte y de quincena en un mismo mensaje). Si no responde ninguna, {}.
- answer: responde (aunque sea parcial y aunque no sea lo que se esperaba) la pregunta actual. Cualquier respuesta libre cuenta.
- skip: no quiere contestar esta (pasa, omitir, prefiero no contestar, siguiente).
- off_topic: SOLO si habla de algo ajeno al trabajo, a FASIM y a la encuesta (ej. futbol, ventas). En reply_to_user reacciona a lo que dijo en concreto, sin frases comodín.
- advice: reply_to_user = una frase que reconozca el hecho concreto que contó (sin juzgar si es legal).
- consent_yes / consent_no: solo cuando aún no acepta la encuesta.
- too_short=true si es muy corta o sin detalle ("bien", "sí", "no", "ok", "normal").
- advance=true si ya se puede pasar a la siguiente pregunta.
- faq: reply_to_user es la respuesta a la duda (ver reglas de arriba), no una reacción.
- reply_to_user (salvo faq): UNA frase corta (máx. ~20 palabras), sin signos de pregunta, reaccionando con naturalidad a lo que dijo (ej. "Qué difícil no tener dónde sentarse en el descanso; eso cansa mucho."). El sistema agrega la siguiente pregunta del guion, así que no la escribas tú, no agradezcas por la encuesta y no te despidas. Si intent=off_topic, una frase amable que diga que eso no lo manejas aquí. Si intent=risk, una frase de empatía."""


# ---------------------------------------------------------------- db
def now():
    return datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S")


def db():
    conn = sqlite3.connect(DB_PATH, timeout=15)
    conn.row_factory = sqlite3.Row
    conn.execute("PRAGMA busy_timeout=15000")
    return conn


def init_db():
    d = os.path.dirname(DB_PATH)
    if d and not os.path.isdir(d):
        os.makedirs(d, exist_ok=True)
    with db() as c:
        c.execute("PRAGMA journal_mode=WAL")
        c.execute("""CREATE TABLE IF NOT EXISTS encuestas (
            telefono TEXT PRIMARY KEY,
            nombre TEXT,
            estado TEXT NOT NULL DEFAULT 'pendiente',
            r1_transporte TEXT, r2_quincena TEXT, r3_descansos TEXT, r4_confianza TEXT,
            fecha_inicio TEXT, fecha_ultima TEXT,
            baja INTEGER NOT NULL DEFAULT 0, fecha_baja TEXT,
            numero_linea TEXT, phone_number_id TEXT,
            alerta_riesgo INTEGER NOT NULL DEFAULT 0,
            ultimo_paso INTEGER NOT NULL DEFAULT 0,
            pidio_detalle INTEGER NOT NULL DEFAULT 0,
            raw TEXT
        )""")
        c.execute("""CREATE TABLE IF NOT EXISTS mensajes (
            wamid TEXT PRIMARY KEY,
            telefono TEXT, direccion TEXT, tipo TEXT, texto TEXT, fecha TEXT
        )""")
        c.execute("CREATE INDEX IF NOT EXISTS idx_msg_tel ON mensajes(telefono)")
        cols = {r[1] for r in c.execute("PRAGMA table_info(encuestas)")}
        for col, ddl in (("pide_contacto", "INTEGER NOT NULL DEFAULT 0"), ("fecha_pide_contacto", "TEXT"),
                         ("ofrecio_contacto", "INTEGER NOT NULL DEFAULT 0"), ("modo", "TEXT NOT NULL DEFAULT 'bot'"),
                         ("tomado_por", "TEXT"), ("tomado_en", "TEXT"), ("liberado_por", "TEXT"), ("liberado_en", "TEXT")):
            if col not in cols:
                c.execute("ALTER TABLE encuestas ADD COLUMN %s %s" % (col, ddl))
        cols = {r[1] for r in c.execute("PRAGMA table_info(encuestas)")}
        nuevas = (("atencion", "TEXT"), ("atendida_por", "TEXT"), ("fecha_atendida", "TEXT"))
        if "atencion" not in cols:
            for col, ddl in nuevas:
                if col not in cols:
                    c.execute("ALTER TABLE encuestas ADD COLUMN %s %s" % (col, ddl))
            # estado de atención inicial a partir de lo que ya había
            c.execute("UPDATE encuestas SET atencion='en_atencion' WHERE modo='humano'")
            c.execute("""UPDATE encuestas SET atencion='atendida', atendida_por=liberado_por, fecha_atendida=liberado_en
                         WHERE atencion IS NULL AND pide_contacto=1 AND liberado_en IS NOT NULL
                           AND (fecha_pide_contacto IS NULL OR liberado_en >= fecha_pide_contacto)""")
            c.execute("UPDATE encuestas SET atencion='por_tomar' WHERE atencion IS NULL AND pide_contacto=1")
        cols = {r[1] for r in c.execute("PRAGMA table_info(encuestas)")}
        if "ofrecio_reinicio" not in cols:
            c.execute("ALTER TABLE encuestas ADD COLUMN ofrecio_reinicio INTEGER NOT NULL DEFAULT 0")
        c.execute("""CREATE TABLE IF NOT EXISTS encuestas_archivo (
            id INTEGER PRIMARY KEY AUTOINCREMENT, telefono TEXT, estado TEXT,
            r1_transporte TEXT, r2_quincena TEXT, r3_descansos TEXT, r4_confianza TEXT,
            fecha_inicio TEXT, fecha_fin TEXT, archivada_en TEXT)""")
        mcols = {r[1] for r in c.execute("PRAGMA table_info(mensajes)")}
        if "autor" not in mcols:
            c.execute("ALTER TABLE mensajes ADD COLUMN autor TEXT")
        c.execute("CREATE INDEX IF NOT EXISTS idx_msg_fecha ON mensajes(fecha)")


def claim_wamid(wamid, tel, tipo, texto):
    """Devuelve True si es la primera vez que vemos este wamid."""
    try:
        with db() as c:
            c.execute("INSERT INTO mensajes(wamid,telefono,direccion,tipo,texto,fecha) VALUES(?,?,?,?,?,?)",
                      (wamid, tel, "in", tipo, (texto or "")[:2000], now()))
        return True
    except sqlite3.IntegrityError:
        return False


def log_out(tel, texto, wamid, autor="bot"):
    try:
        with db() as c:
            c.execute("INSERT OR IGNORE INTO mensajes(wamid,telefono,direccion,tipo,texto,fecha,autor) VALUES(?,?,?,?,?,?,?)",
                      (wamid or ("out-%s-%s" % (tel, datetime.now().timestamp())), tel, "out", "text", texto[:4000], now(), autor))
    except Exception:
        log.exception("no se pudo registrar saliente")


def get_row(tel, nombre, linea, pnid):
    with db() as c:
        r = c.execute("SELECT * FROM encuestas WHERE telefono=?", (tel,)).fetchone()
        if r is None:
            c.execute("INSERT INTO encuestas(telefono,nombre,estado,fecha_ultima,numero_linea,phone_number_id) VALUES(?,?,?,?,?,?)",
                      (tel, nombre, "pendiente", now(), linea, pnid))
            r = c.execute("SELECT * FROM encuestas WHERE telefono=?", (tel,)).fetchone()
        else:
            c.execute("UPDATE encuestas SET nombre=COALESCE(?,nombre), numero_linea=COALESCE(?,numero_linea), phone_number_id=COALESCE(?,phone_number_id), fecha_ultima=? WHERE telefono=?",
                      (nombre, linea, pnid, now(), tel))
        return dict(r)


def update(tel, **campos):
    if not campos:
        return
    campos["fecha_ultima"] = now()
    keys = list(campos.keys())
    sql = "UPDATE encuestas SET " + ", ".join("%s=?" % k for k in keys) + " WHERE telefono=?"
    with db() as c:
        c.execute(sql, [campos[k] for k in keys] + [tel])


# ---------------------------------------------------------------- whatsapp
LAST_WA_ERROR = threading.local()


def wa_post(pnid, payload):
    payload = _banco.destino(payload)  # [banco30]
    r = requests.post("%s/%s/messages" % (GRAPH, pnid or DEFAULT_PHONE_ID),
                      headers={"Authorization": "Bearer " + ACCESS_TOKEN},
                      json=payload, timeout=10)
    if r.status_code >= 300:
        try:
            err = r.json().get("error", {})
            log.warning("WA error %s: code=%s msg=%s", r.status_code, err.get("code"), err.get("message"))
            LAST_WA_ERROR.value = "%s: %s" % (err.get("code"), err.get("message"))
        except Exception:
            log.warning("WA error %s", r.status_code)
        return None
    try:
        return r.json()
    except Exception:
        return {}


def mark_read_typing(pnid, wamid):
    try:
        wa_post(pnid, {"messaging_product": "whatsapp", "status": "read", "message_id": wamid,
                       "typing_indicator": {"type": "text"}})
    except Exception:
        log.exception("mark_read fallo")


def sin_duplicados(texto):
    """Quita oraciones repetidas y un segundo agradecimiento dentro del mismo mensaje del bot."""
    out_par, vistos, ya_gracias = [], set(), False
    for par in texto.split("\n\n"):
        frases = re.split(r"(?<=[.!?])\s+", par.strip())
        keep = []
        for f in frases:
            k = norm(f)
            if not k:
                continue
            es_gracias = k.startswith("gracias") or k.startswith("muchas gracias")
            if k in vistos or (es_gracias and ya_gracias and "fasim siempre contigo" not in k):
                continue
            vistos.add(k)
            ya_gracias = ya_gracias or es_gracias
            keep.append(f)
        if keep:
            out_par.append(" ".join(keep))
    return "\n\n".join(out_par) or texto


def send_text(pnid, tel, texto, autor="bot"):
    if autor == "bot" and texto:
        texto = sin_duplicados(texto)
    try:
        res = wa_post(pnid, {"messaging_product": "whatsapp", "recipient_type": "individual",
                             "to": tel, "type": "text", "text": {"preview_url": False, "body": texto}})
        wamid = None
        if res and res.get("messages"):
            wamid = res["messages"][0].get("id")
        if res is not None:
            log_out(tel, texto, wamid, autor)
        else:
            log_out(tel, "[NO ENVIADO] " + texto, None, autor)
        return res is not None
    except Exception:
        log.exception("send_text fallo")
        return False


# ---------------------------------------------------------------- texto
def norm(s):
    s = unicodedata.normalize("NFKD", (s or "").lower())
    s = "".join(ch for ch in s if not unicodedata.combining(ch))
    s = re.sub(r"[^a-z0-9ñ ]+", " ", s)
    return re.sub(r"\s+", " ", s).strip()


OPT_OUT_RE = re.compile(r"^(stop|baja|darme de baja|dar de baja|ya no|ya no me escriban|no me escriban|no me escriban mas|"
                        r"no quiero que me escriban|deja de escribirme|dejen de escribirme|cancelar suscripcion|unsubscribe)$")
OPT_OUT_IN = re.compile(r"\b(no me escriban|dejen de escribir|deja de escribir|no me vuelvan a escribir|dar(me)? de baja|no me contacten|no me contactes|no me llamen)\b")
SKIP_RE = re.compile(r"^(pasa|paso|pasala|pásala|pasale|salta(la)?|saltala|skip|omitir|omite(la)?|omito|siguiente|la siguiente|"
                     r"next|otra|prefiero no (contestar|responder|decir)( esa)?|no quiero (contestar|responder)( esa| eso)?|sin comentarios|"
                     r"mejor la siguiente|esa no|esa paso)$")
YES_RE = re.compile(r"^(si+|si va|va|vale|sale|claro|claro que si|ok+|okay|okey|oki|dale|si claro|si por ?favor|si porfa|porfa|por ?favor|"
                    r"adelante|va que va|va pues|simon|orale|andale|esta bien|de acuerdo|acepto|si quiero|si me gustaria|con gusto|"
                    r"como no|arre|jalo|me late|si me late|va dale|ok dale|si dale|sip|sep|yes|listo|empecemos|empezamos|arrancamos|venga)$")
NO_RE = re.compile(r"^(no+|ahora no|ahorita no|no gracias|luego|despues|mas tarde|al rato|no puedo|no por ahora|otro dia|no quiero|nel|"
                   r"nop|mejor no|no tengo tiempo|en otro momento|ahorita no puedo|luego te digo)$")
CORTO_RE = re.compile(r"^(bien|muy bien|mal|si|no|ok|okay|normal|regular|mas o menos|todo bien|nada|igual|ahi va|bueno|mmm|aja|equis)$")


YES_START = {"si", "va", "ok", "okay", "okey", "oki", "dale", "sale", "claro", "orale", "andale", "sip", "simon", "listo", "vale", "va pues", "venga"}


def is_yes(n):
    if YES_RE.match(n):
        return True
    w = n.split()
    return bool(w) and w[0] in YES_START and "no" not in w[1:] and len(w) <= 6


def is_opt_out(t):
    n = norm(t)
    return bool(OPT_OUT_RE.match(n) or OPT_OUT_IN.search(n))


# ---------------------------------------------------------------- IA
def _answers(v):
    out = {}
    if isinstance(v, dict):
        for k, t in v.items():
            q = _int(k)
            t = str(t or "").strip()
            if 1 <= q <= 4 and t:
                out[q] = t[:500]
    return out


def _int(v):
    try:
        return int(v)
    except Exception:
        return 0


def ask_ai(row, paso, texto, fase):
    if not OPENAI_KEY:
        return None
    if fase == "post":
        ctx = ("Si la persona vuelve a contestar la encuesta, sus respuestas nuevas se guardan y las anteriores quedan en el historial. "
               + ("Ya se le ofreció volver a contestarla; si pregunta algo sobre eso, explícalo en reply_to_user. " if row.get("ofrecio_reinicio") else "")
               + "Fase: la encuesta YA terminó (o la persona no quiso contestarla). Ya no hagas preguntas de la encuesta. "
               "Clasifica: duda sobre FASIM (faq), pide asesor (contact_fasim), quiere contestar la encuesta otra vez (restart_survey), "
               "consejo legal (advice), riesgo (risk), baja (opt_out), agradece/saluda (chat) u otro tema (off_topic).")
    elif fase == "consent":
        ctx = "Fase: todavía no acepta la encuesta. Se le mandó la invitación con botones 'Sí, va' y 'Ahora no'. Clasifica si acepta (consent_yes), no acepta (consent_no), baja (opt_out), riesgo (risk), duda sobre FASIM (faq), pide contacto (contact_fasim), consejo legal (advice) u otra cosa (off_topic)."
    else:
        ctx = ("Fase: encuesta en curso. Pregunta actual #%d (%s): \"%s\". %s"
               % (paso, TEMAS[paso - 1], PREGUNTAS[paso - 1],
                  "Ya se le pidió más detalle una vez; NO vuelvas a pedirlo: si contestó algo, advance=true." if row.get("pidio_detalle") else ""))
        if row.get("ofrecio_contacto"):
            ctx += " En el mensaje anterior se le ofreció que alguien de FASIM lo contacte; si acepta, intent=contact_fasim."
        prev = row.get(CAMPOS[paso - 1])
        if prev:
            ctx += " Lo que ya había dicho para esta pregunta: \"%s\"." % prev[:500]
    try:
        with db() as c:
            hist = c.execute("SELECT direccion, texto FROM mensajes WHERE telefono=? ORDER BY fecha DESC, rowid DESC LIMIT 9",
                             (row.get("telefono"),)).fetchall()
        lineas = []
        for h in reversed(hist[1:]):  # el más reciente es el mensaje actual
            quien = "Trabajador" if h["direccion"] == "in" else "FASIM"
            lineas.append("%s: %s" % (quien, (h["texto"] or "").replace("\n", " ")[:300]))
        if lineas:
            ctx = "Plática reciente:\n" + "\n".join(lineas) + "\n\n" + ctx
    except Exception:
        pass
    resumen = "; ".join("%d=%s" % (i + 1, (row.get(cmp) or "SIN RESPUESTA")[:120]) for i, cmp in enumerate(CAMPOS))
    ctx += " Respuestas ya guardadas (no las vuelvas a pedir): " + resumen + "."
    payload = {
        "model": OPENAI_MODEL,
        "temperature": 0.3,
        "max_tokens": 300,
        "response_format": {"type": "json_object"},
        "messages": [
            {"role": "system", "content": SYSTEM_PROMPT + "\n\n=== CONOCIMIENTO DE FASIM (única fuente para dudas) ===\n" + (conocimiento() or "(sin conocimiento cargado)")},
            {"role": "user", "content": ctx + "\n\nMensaje de la persona: \"" + texto[:1500] + "\""},
        ],
    }
    try:
        r = requests.post("https://api.openai.com/v1/chat/completions",
                          headers={"Authorization": "Bearer " + OPENAI_KEY}, json=payload, timeout=15)
        if r.status_code >= 300:
            log.warning("OpenAI error %s", r.status_code)
            return None
        data = json.loads(r.json()["choices"][0]["message"]["content"])
        intent = str(data.get("intent", "")).strip()
        if intent not in ("answer", "skip", "opt_out", "off_topic", "risk", "consent_yes", "consent_no", "contact_fasim", "advice", "clarify", "correction", "faq", "restart_survey", "chat"):
            intent = "answer" if fase == "survey" else "off_topic"
        return {"intent": intent, "too_short": bool(data.get("too_short")),
                "reply": str(data.get("reply_to_user") or "").strip()[:900],
                "advance": bool(data.get("advance")),
                "fact": str(data.get("fact") or "").strip()[:500],
                "fact_q": _int(data.get("fact_q")),
                "known": bool(data.get("known")),
                "answers": _answers(data.get("answers")),
                "raw_reply": str(data.get("reply_to_user") or "").strip()[:900]}
    except Exception:
        log.exception("OpenAI fallo")
        return None


# ---------------------------------------------------------------- flujo
def lock_for(tel):
    with _locks_guard:
        if tel not in _locks:
            _locks[tel] = threading.Lock()
        return _locks[tel]


CONTACT_RE = re.compile(r"\b(contact(a|ar|arme|en|e|enme|eme|ame)|comunic(ar|arme|en)|pas(a|e|ar)me con|pas(a|e)nme con|"
                        r"hablar con (alguien|una persona|un asesor|fasim|el sindicato|un humano)|quiero hablar con|"
                        r"asesor|persona real|un humano|me llamen|llamenme|que me llamen|que alguien me)\b")
CLARIFY_RE = re.compile(r"^((cual era la (otra |siguiente )?pregunta|cual es la pregunta|que pregunta|no entendi|no te entendi|"
                        r"repite(la)?|me la repites|otra vez la pregunta)\b.*|como|mande|que)$")


def is_contact_request(t):
    return bool(CONTACT_RE.search(norm(t)))


TUTEO_RE = re.compile(r"\b(te|tu|tus|ti|contigo|tienes|quieres|puedes|sientes|cuentas|dime|cuéntame|cuentame|platícame|oye|mira|fíjate|fijate|"
                      r"estás|estas seguro|eres|vas|llega tarde a ti|te pagan|te dejan)\b")
MODISMO_RE = re.compile(r"(\bte late\b|\bahorita\b|\bun buen\b|\bnomás\b|\bnomas\b|\bórale\b|\borale\b|qué onda|que onda|\bcompa\b|\bsale\b|^va\b|\buf+\b|\buy\b|\bgacho\b|\bchido\b|\bneta\b|\brollo\b)")


def ack_de(ai, fallback=None):
    """Reacción corta y natural; nunca una pregunta ni una despedida."""
    a = (ai or {}).get("reply") or ""
    a = a.strip()
    if "?" in a or "¿" in a or len(a) > 220:
        # quedarnos solo con la primera oración afirmativa
        a = re.split(r"(?<=[.!])\s+", a)[0] if a else ""
        if "?" in a or "¿" in a:
            a = ""
    if a and (TUTEO_RE.search(a.lower()) or MODISMO_RE.search(a.lower())):
        a = ""  # el modelo tuteó o usó modismo: mejor una reacción formal fija
    return a or fallback or random.choice(ACKS)


def volviendo(paso):
    return "Retomando el tema de %s: %s" % (TEMAS_CHAT[paso - 1], PREGUNTAS[paso - 1])


def respuesta_faq(ai):
    """Texto de la duda (un párrafo) o None si no está en el conocimiento."""
    r = re.sub(r"\s*\n+\s*", " ", (ai.get("raw_reply") or "")).strip()
    if not ai.get("known") or not r:
        return None
    # por seguridad: si la respuesta afirma que algo NO existe o NO se publica, mejor no afirmarlo
    if re.search(r"\b(no hay|no tienen|no tiene|no existe|no cuenta(n)? con|no publica|no se publica|no aparece|no est[aá] disponible|no sabemos|no s[eé]|no tengo|no lo s[eé])\b", r.lower()):
        return None
    return r[:600]


def fact_completa_pregunta(ai, paso):
    return int(ai.get("fact_q") or 0) == paso and bool((ai.get("fact") or "").strip())


def con_pregunta(texto, paso):
    """Un mensaje: texto corto + pregunta del guion (máx. 2 párrafos)."""
    q = PREGUNTAS[paso - 1]
    return (texto.strip() + "\n\n" + q) if texto and texto.strip() else q


def marcar_por_tomar(row, tel):
    """Encola para asesores salvo que ya esté por tomar o en atención."""
    campos = {"pide_contacto": 1, "ofrecio_contacto": 0}
    if row.get("atencion") not in ("por_tomar", "en_atencion") and row.get("modo") != "humano":
        campos.update(atencion="por_tomar", fecha_pide_contacto=now())
    update(tel, **campos)


RIESGO_RE = re.compile(r"\b(corrieron|me corren|nos corren|lo corrieron|la corrieron|despid\w*|represali\w*|amenaz\w*|acoso|acosa\w*|"
                       r"hostiga\w*|golpe\w*|me pegan?|accidente|me lastime|lesion\w*|no me dejan ir al bano)\b")

TEMA_RE = {
    1: re.compile(r"(transporte|camion|ruta|chofer|unidad|autobus|van |pasa por|llega|recog)"),
    2: re.compile(r"(quincena|pago|pagan|paga |sueldo|nomina|descuent|salario|dinero|deposit|raya)"),
    3: re.compile(r"(descanso|sentar|silla|comedor|break|comer|lonche|banca)"),
    4: re.compile(r"(queja|quejar|permiso|miedo|represal|confianza|jefe|supervisor|corr(en|ieron|er)|despid)"),
}


def pendientes(row):
    return [i for i in range(1, 5) if not (row.get(CAMPOS[i - 1]) or "").strip()]


def siguiente(row):
    p = pendientes(row)
    return p[0] if p else None


def confirm_contact(row, pnid, tel):
    """UN mensaje: confirma que un asesor lo verá en este chat; sigue la encuesta solo si faltan varias."""
    ya = row.get("atencion") == "por_tomar"
    marcar_por_tomar(row, tel)
    paso = siguiente(row)
    faltan = len(pendientes(row))
    if row.get("estado") == "en_curso" and paso and faltan >= 2:
        base = TXT_CONTACTO_YA if ya else TXT_CONTACTO_SIGUE
        send_text(pnid, tel, base + " Mientras tanto, si le parece, continuamos:\n\n" + PREGUNTAS[paso - 1])
    elif row.get("estado") == "en_curso":  # cerca del final: cierre suave, sin monólogo
        send_text(pnid, tel, TXT_CONTACTO_FINAL)
    elif row.get("estado") == "completada":
        send_text(pnid, tel, TXT_CONTACTO_YA if ya else "Con gusto. Ya avisé al equipo de FASIM y un asesor le atenderá aquí mismo, en este chat. Gracias por su confianza.")
    else:
        send_text(pnid, tel, TXT_CONTACTO_YA if ya else TXT_CONTACTO_SIGUE)


def juntar(previo, nuevo):
    """Une una respuesta guardada con un detalle/corrección en texto natural (sin ' | Nota: ').
    No repite lo que ya estaba (p. ej. un segundo 'No')."""
    previo = (previo or "").strip()
    nuevo = (nuevo or "").strip()
    if not previo or previo == "(omitida)":
        return nuevo[:2000]
    if not nuevo or norm(nuevo) in norm(previo):
        return previo[:2000]
    if norm(previo) in norm(nuevo):
        return nuevo[:2000]
    if previo[-1] not in ".!?…":
        previo += "."
    return (previo + " " + nuevo[0].upper() + nuevo[1:])[:2000]


def guardar_hecho(row, tel, paso, fact_q, fact, texto):
    """Guarda un hecho laboral sin borrar respuestas previas."""
    if not (1 <= fact_q <= 4):
        return {}
    campo = CAMPOS[fact_q - 1]
    dato = (fact or texto or "").strip()[:500]
    if not dato:
        return {}
    previo = row.get(campo)
    if fact_q == paso and not previo:
        return {campo: dato}
    if previo and previo != "(omitida)":
        if dato in previo:
            return {}
        return {campo: juntar(previo, dato)}
    return {campo: dato[:2000]}


def reiniciar_encuesta(row, pnid, tel):
    """Archiva las respuestas anteriores (no se borran) y arranca de nuevo."""
    with db() as c:
        c.execute("""INSERT INTO encuestas_archivo(telefono,estado,r1_transporte,r2_quincena,r3_descansos,r4_confianza,fecha_inicio,fecha_fin,archivada_en)
                     SELECT telefono,estado,r1_transporte,r2_quincena,r3_descansos,r4_confianza,fecha_inicio,fecha_ultima,? FROM encuestas WHERE telefono=?""",
                  (now(), tel))
    update(tel, estado="en_curso", ultimo_paso=1, pidio_detalle=0, ofrecio_contacto=0, ofrecio_reinicio=0,
           r1_transporte=None, r2_quincena=None, r3_descansos=None, r4_confianza=None, fecha_inicio=now())
    send_text(pnid, tel, con_pregunta("¡Con gusto, empezamos de nuevo! Si alguna pregunta prefiere no contestarla, solo dígamelo y pasamos a la siguiente.", 1))


def post_encuesta(row, pnid, tel, texto, n):
    """Encuesta completada u omitida: responder lo que preguntan, sin comodín."""
    estado = row.get("estado")
    if row.get("ofrecio_reinicio") or estado == "omitida":
        if is_yes(n):
            if estado == "omitida":
                start_survey(row, pnid, tel)
            else:
                reiniciar_encuesta(row, pnid, tel)
            return
        if row.get("ofrecio_reinicio") and (NO_RE.match(n) or n.startswith("no ") or
                                            re.search(r"\b(no|nel|nop|mejor no|ahorita no|luego)\b", n)):
            update(tel, ofrecio_reinicio=0)
            send_text(pnid, tel, "De acuerdo, no hay problema. Aquí estamos para lo que necesite.")
            return
    if RESTART_RE.search(n) and not row.get("ofrecio_reinicio"):
        update(tel, ofrecio_reinicio=1, ofrecio_contacto=0)
        send_text(pnid, tel, TXT_REINICIO_OFERTA)
        return
    ai = ask_ai(row, 0, texto, "post")
    if ai is None:
        send_text(pnid, tel, TXT_FALLO)
        return
    it = ai["intent"]
    if it == "opt_out" and row.get("ofrecio_reinicio") and not is_opt_out(texto):
        # "no" a la oferta de repetir NO es darse de baja
        update(tel, ofrecio_reinicio=0)
        send_text(pnid, tel, "De acuerdo, no hay problema. Aquí estamos para lo que necesite.")
    elif it == "opt_out":
        do_baja(row, pnid, tel)
    elif it == "contact_fasim":
        confirm_contact(row, pnid, tel)
    elif it == "restart_survey":
        if row.get("ofrecio_reinicio"):
            r = (ai.get("raw_reply") or "").strip()
            send_text(pnid, tel, TXT_REINICIO_EXPLICA)
        else:
            update(tel, ofrecio_reinicio=1, ofrecio_contacto=0)
            send_text(pnid, tel, TXT_REINICIO_OFERTA)
    elif it == "consent_yes" and estado == "omitida":
        start_survey(row, pnid, tel)
    elif it == "risk":
        ya = row.get("atencion") in ("por_tomar", "en_atencion")
        update(tel, alerta_riesgo=1, ofrecio_contacto=0 if ya else 1)
        send_text(pnid, tel, ack_de(ai) + " " + (TXT_AVISO_YA if ya else TXT_RIESGO_OFERTA))
    elif it == "advice":
        update(tel, ofrecio_contacto=1)
        send_text(pnid, tel, ack_de(ai) + " " + TXT_ASESORIA.replace(" Si no, continuamos con la encuesta.", ""))
    elif it == "faq":
        r = respuesta_faq(ai)
        if r is None:
            update(tel, ofrecio_contacto=1)
            r = TXT_NO_SE
        send_text(pnid, tel, r)
    elif it == "chat":
        r = ack_de(ai, "Con mucho gusto. Aquí estamos para lo que necesite.")
        send_text(pnid, tel, r)
    else:  # off_topic u otra cosa: no inventar, redirigir a FASIM / asesor
        update(tel, ofrecio_contacto=1, ofrecio_reinicio=0)
        send_text(pnid, tel, TXT_FUERA)


def do_baja(row, pnid, tel):
    update(tel, estado="baja", baja=1, fecha_baja=now(), ofrecio_contacto=0)
    send_text(pnid, tel, TXT_BAJA)


def start_survey(row, pnid, tel):
    campos = {"estado": "en_curso", "ultimo_paso": 1, "pidio_detalle": 0, "ofrecio_contacto": 0}
    if not row.get("fecha_inicio"):
        campos["fecha_inicio"] = now()
    update(tel, **campos)
    send_text(pnid, tel, con_pregunta(TXT_INICIO, 1))


def avanzar(row, pnid, tel, ack, extra=None, final_msg=None):
    """Guarda lo nuevo y manda UN mensaje: reacción + la SIGUIENTE pregunta sin respuesta, o el cierre."""
    campos = dict(extra or {})
    campos["pidio_detalle"] = 0
    campos.setdefault("ofrecio_contacto", 0)
    merged = dict(row)
    merged.update(campos)
    nxt = siguiente(merged)
    if nxt is None:
        campos.update(estado="completada", ultimo_paso=5)
        update(tel, **campos)
        send_text(pnid, tel, final_msg or cierre_mensaje())
    else:
        campos["ultimo_paso"] = nxt
        update(tel, **campos)
        send_text(pnid, tel, con_pregunta(ack, nxt))


def advance(row, pnid, tel, paso, ack, extra=None, final_msg=None):
    """Avanza y manda UN solo mensaje: reacción + siguiente pregunta, o solo el cierre."""
    campos = dict(extra or {})
    campos["pidio_detalle"] = 0
    campos.setdefault("ofrecio_contacto", 0)
    if paso >= 4:
        campos.update(estado="completada", ultimo_paso=5)
        update(tel, **campos)
        send_text(pnid, tel, final_msg or cierre_mensaje())
    else:
        campos["ultimo_paso"] = paso + 1
        update(tel, **campos)
        send_text(pnid, tel, con_pregunta(ack, paso + 1))


def handle(msg, contacts, metadata):
    msg, contacts = _banco.preparar(msg, contacts, metadata)  # [banco30] cada línea = conversación propia
    if _banco.activo():  # [banco30] flujo de banco de preguntas (interruptor en /etc/fasim-bot/encuesta_banco.json)
        return _banco.handle(msg, contacts, metadata)
    if _banco.oferta_repetir_clasico(msg, contacts, metadata):  # [banco30] ya contestó por otra línea
        return
    tel = msg.get("from")
    if not tel:
        return
    pnid = metadata.get("phone_number_id") or DEFAULT_PHONE_ID
    linea = metadata.get("display_phone_number")
    nombre = None
    for ct in contacts or []:
        if ct.get("wa_id") == tel:
            nombre = (ct.get("profile") or {}).get("name")
    tipo = msg.get("type")
    texto, boton = None, None
    if tipo == "text":
        texto = (msg.get("text") or {}).get("body", "")
    elif tipo == "button":  # respuesta rápida de plantilla
        b = msg.get("button") or {}
        texto = b.get("text") or b.get("payload") or ""
        boton = texto
    elif tipo == "interactive":
        it = msg.get("interactive") or {}
        sel = it.get("button_reply") or it.get("list_reply") or {}
        texto = sel.get("title") or sel.get("id") or ""
        boton = texto
    wamid = msg.get("id")
    if not wamid or not claim_wamid(wamid, tel, tipo, texto):
        return  # duplicado

    with lock_for(tel):
        row = get_row(tel, nombre, linea, pnid)
        update(tel, raw=json.dumps({"wamid": wamid, "type": tipo, "text": (texto or "")[:500], "ts": msg.get("timestamp")}, ensure_ascii=False))
        estado = row["estado"]
        if estado == "baja" or row.get("baja"):
            return  # no volver a escribir
        if row.get("modo") == "humano":
            return  # un asesor tiene el chat: el bot no contesta, solo registra
        mark_read_typing(pnid, wamid)
        if texto is None or texto.strip() == "":
            send_text(pnid, tel, TXT_SOLO_TEXTO)
            return
        n = norm(texto)
        if is_opt_out(texto):
            do_baja(row, pnid, tel)
            return
        if is_contact_request(texto):
            confirm_contact(row, pnid, tel)
            return
        if row.get("ofrecio_contacto"):
            if is_yes(n) or n in ("si quiero", "si me gustaria", "por favor", "porfa"):
                confirm_contact(row, pnid, tel)
                return
            if NO_RE.match(n) or n in ("no gracias", "asi esta bien", "no hace falta"):
                update(tel, ofrecio_contacto=0)
                paso = siguiente(row)
                if estado == "en_curso" and paso:
                    send_text(pnid, tel, con_pregunta("De acuerdo, no hay problema. Continuamos entonces.", paso))
                else:
                    send_text(pnid, tel, "De acuerdo, no hay problema. Aquí estamos si más adelante necesita algo.")
                return

        if estado in ("completada", "omitida"):
            post_encuesta(row, pnid, tel, texto, n)
            return

        if estado == "pendiente":
            if is_yes(n) or (boton and n.startswith("si")):
                start_survey(row, pnid, tel)
                return
            if NO_RE.match(n) or (boton and n.startswith("ahora no")):
                if estado != "omitida":
                    update(tel, estado="omitida")
                send_text(pnid, tel, TXT_OMITIDA)
                return
            ai = ask_ai(row, 0, texto, "consent")
            if ai is None:
                send_text(pnid, tel, TXT_FALLO)
                return
            it = ai["intent"]
            if it == "opt_out":
                do_baja(row, pnid, tel)
            elif it == "consent_yes":
                start_survey(row, pnid, tel)
            elif it == "consent_no":
                update(tel, estado="omitida")
                send_text(pnid, tel, TXT_OMITIDA)
            elif it == "contact_fasim":
                confirm_contact(row, pnid, tel)
            elif it == "risk":
                update(tel, alerta_riesgo=1, ofrecio_contacto=1)
                send_text(pnid, tel, ack_de(ai) + " " + TXT_RIESGO_OFERTA)
            elif it == "advice":
                update(tel, ofrecio_contacto=1)
                send_text(pnid, tel, TXT_ASESORIA)
            elif it == "faq":
                r = respuesta_faq(ai)
                if r is None:
                    update(tel, ofrecio_contacto=1)
                    r = TXT_NO_SE
                if estado == "pendiente":
                    r += "\n\nAdemás, estamos realizando una encuesta breve, de 4 preguntas, sobre cómo le va en su trabajo. ¿Le gustaría contestarla?"
                send_text(pnid, tel, r)
            else:
                saludo = "¡Hola! Le saluda el equipo de FASIM. " if re.match(r"^(hola|buenas|buenos dias|buenas tardes|buenas noches|que tal|hey)\b", n) else ""
                send_text(pnid, tel, saludo + TXT_CONSENT_PREGUNTA)
            return

        # en_curso: la pregunta actual SIEMPRE es la siguiente sin respuesta guardada
        paso = siguiente(row)
        up = int(row.get("ultimo_paso") or 0)
        if row.get("pidio_detalle") and 1 <= up <= 4:
            # le acabamos de pedir detalle de esta pregunta: lo que conteste es el detalle de ESA
            paso = up
        if paso is None:
            update(tel, estado="completada", ultimo_paso=5)
            row["estado"] = "completada"
            post_encuesta(row, pnid, tel, texto, n)
            return
        if int(row.get("ultimo_paso") or 0) != paso:
            update(tel, ultimo_paso=paso)
            row["ultimo_paso"] = paso
        campo = CAMPOS[paso - 1]
        if SKIP_RE.match(n):
            ya = (row.get(campo) or "").strip()
            avanzar(row, pnid, tel, "De acuerdo, no hay problema." if ya else "De acuerdo, pasamos a la siguiente.",
                    {"pidio_detalle": 0} if ya else {campo: "(omitida)"})
            return
        if CLARIFY_RE.match(n):
            send_text(pnid, tel, con_pregunta("Claro, estábamos en %s:" % TEMAS_CHAT[paso - 1], paso))
            return
        ai = ask_ai(row, paso, texto, "survey")
        if ai is None:
            send_text(pnid, tel, TXT_FALLO)
            return
        intent = ai["intent"]
        if intent in ("clarify", "chat", "off_topic") and CORTO_RE.match(n):
            intent = "answer"  # "no", "sí", "bien", "mal"... a la pregunta actual SIEMPRE es respuesta
            ai["intent"] = "answer"
        if intent == "answer" and RIESGO_RE.search(n):
            intent = "risk"  # despidos/represalias/acoso: siempre ofrecer asesor aunque el modelo no lo marque
        if intent == "opt_out":
            do_baja(row, pnid, tel)
            return
        if intent == "contact_fasim":
            confirm_contact(row, pnid, tel)
            return
        if intent == "skip" and not SKIP_RE.match(n) and is_yes(n) and not row.get("pidio_detalle"):
            # "sale", "va", "ok" a media encuesta es un "de acuerdo", no un "sáltala": repetir la pregunta con amabilidad
            send_text(pnid, tel, con_pregunta("Perfecto.", paso))
            return
        if intent == "skip":
            ya = (row.get(campo) or "").strip()
            avanzar(row, pnid, tel, "De acuerdo, no hay problema." if ya else "De acuerdo, pasamos a la siguiente.",
                    {"pidio_detalle": 0} if ya else {campo: "(omitida)"})
            return

        # 1) guardar TODO lo que haya contestado (aunque adelante otras preguntas), sin borrar nada
        extra = {}
        respondidas = dict(ai.get("answers") or {})
        if intent in ("advice", "correction") and 1 <= int(ai.get("fact_q") or 0) <= 4 and ai.get("fact"):
            respondidas.setdefault(int(ai["fact_q"]), ai["fact"])
        if paso in respondidas and not row.get("pidio_detalle") and not TEMA_RE[paso].search(n):
            # el modelo lo puso en la pregunta actual, pero el texto habla claramente de OTRA pendiente
            cands = [q for q in pendientes(row) if q != paso and TEMA_RE[q].search(n)]
            if cands:
                respondidas.setdefault(cands[0], respondidas.pop(paso))
        otras = [q for q in respondidas if q != paso and TEMA_RE[q].search(n)]
        cubre_actual = paso in respondidas or intent in ("answer", "risk") or \
            (row.get("pidio_detalle") and intent in ("correction", "advice"))
        if cubre_actual and paso not in respondidas and otras and not TEMA_RE[paso].search(n) and not row.get("pidio_detalle"):
            cubre_actual = False  # habló de OTRA pregunta (p. ej. represalias estando en descansos): no se guarda en la actual
        for q, txt in respondidas.items():
            if q == paso:
                continue
            # solo aceptar respuestas adelantadas si el texto de verdad habla de ese tema
            # (y nunca cuando apenas le pedimos detalle de la pregunta actual)
            if row.get("pidio_detalle") or not TEMA_RE[q].search(n):
                continue
            cmp = CAMPOS[q - 1]
            prev = (row.get(cmp) or "").strip()
            if not prev or prev == "(omitida)":
                extra[cmp] = txt[:2000]
            elif txt not in prev:
                extra[cmp] = juntar(prev, txt)
        if cubre_actual:
            prev = (row.get(campo) or "").strip()
            extra[campo] = juntar(prev, texto)

        ya_aviso = row.get("atencion") in ("por_tomar", "en_atencion")
        if intent == "risk":
            extra["alerta_riesgo"] = 1
            extra["ofrecio_contacto"] = 0 if ya_aviso else 1
            if ya_aviso:
                oferta = TXT_AVISO_YA
            elif row.get("atencion") == "atendida":
                oferta = "Si desea que alguien de FASIM le vuelva a escribir, solo indíquemelo."
            else:
                oferta = TXT_RIESGO_OFERTA
            merged = dict(row); merged.update(extra)
            a0 = ack_de(ai)
            gracias = "" if "gracias" in a0.lower() else " Gracias por la confianza de contarlo; su voz es muy importante."
            final = a0 + gracias + " " + oferta + "\n\nFASIM. Siempre contigo."
            avanzar(row, pnid, tel, ack_de(ai) + " " + oferta, extra, final_msg=final if siguiente(merged) is None else None)
            return
        if intent == "advice" and not ya_aviso:
            extra["ofrecio_contacto"] = 1
            update(tel, **extra)
            send_text(pnid, tel, ack_de(ai) + " " + TXT_ASESORIA)
            return

        merged = dict(row); merged.update(extra)
        nxt = siguiente(merged)
        if not cubre_actual:
            # una duda o un aparte: contestar y retomar la pregunta que sigue SIN respuesta
            if intent == "faq":
                r = respuesta_faq(ai)
                if r is None:
                    extra["ofrecio_contacto"] = 1
                    r = TXT_NO_SE
            elif intent == "advice":  # ya tiene aviso con asesor
                r = ack_de(ai) + " " + TXT_AVISO_YA
            elif intent == "clarify":
                r = "Claro, estábamos en %s:" % TEMAS_CHAT[(nxt or paso) - 1]
            elif intent == "off_topic":
                r = TXT_FUERA.split(" Si tiene alguna")[0] + " Continuemos con la encuesta:"
            else:
                r = ack_de(ai)
            if extra:
                update(tel, **extra)
            if nxt is None:
                # ya no hay preguntas pendientes: contestar lo que preguntó y cerrar en el MISMO mensaje
                fin = (r.strip() + "\n\n" + cierre_mensaje()) if (r and intent in ("faq", "advice")) else None
                avanzar(row, pnid, tel, "", extra, final_msg=fin)
                return
            if nxt != paso:
                update(tel, ultimo_paso=nxt)
            lead = "" if intent == "clarify" else "\n\n" + ("Por cierto, " if intent in ("faq", "advice") else "")
            if intent == "clarify":
                send_text(pnid, tel, con_pregunta(r, nxt))
            elif lead.startswith("\n\nPor cierto"):
                q = PREGUNTAS[nxt - 1]
                q = ("¿" + q[1].lower() + q[2:]) if q.startswith("¿") else (q[0].lower() + q[1:])
                send_text(pnid, tel, r + "\n\nPor cierto, " + q)
            else:
                send_text(pnid, tel, con_pregunta(r, nxt))
            return

        # 2) contestó la actual (como haya sido): pedir detalle UNA vez si fue muy corto y no adelantó nada más
        corto = ai["too_short"] or bool(CORTO_RE.match(n)) or len(n.split()) <= 1
        if corto and not row.get("pidio_detalle") and len(respondidas) <= 1:
            extra["pidio_detalle"] = 1
            update(tel, **extra)
            send_text(pnid, tel, TXT_DETALLE)
            return
        avanzar(row, pnid, tel, ack_de(ai), extra)


def process_payload(payload):
    try:
        for entry in payload.get("entry", []) or []:
            for ch in entry.get("changes", []) or []:
                if ch.get("field") != "messages":
                    continue
                v = ch.get("value") or {}
                metadata = v.get("metadata") or {}
                _banco.registrar_statuses(v.get("statuses"), metadata)  # [banco30]
                for m in v.get("messages", []) or []:  # statuses / echoes se ignoran
                    if m.get("type") in ("system", "reaction", "unsupported", "request_welcome"):
                        continue
                    if not m.get("from"):
                        continue
                    pool.submit(_safe_handle, m, v.get("contacts"), metadata)
    except Exception:
        log.exception("payload invalido")


def _safe_handle(m, contacts, metadata):
    try:
        handle(m, contacts, metadata)
    except Exception:
        log.exception("error manejando mensaje")


# ---------------------------------------------------------------- rutas
@app.route("/webhook/whatsapp", methods=["GET", "POST"])
@app.route("/webhook/whatsapp/", methods=["GET", "POST"])
def webhook():
    if request.method == "GET":
        mode = request.args.get("hub.mode", "")
        token = request.args.get("hub.verify_token", "")
        challenge = request.args.get("hub.challenge", "")
        if mode == "subscribe" and VERIFY_TOKEN and hmac.compare_digest(token.encode(), VERIFY_TOKEN.encode()):
            return Response(challenge, status=200, mimetype="text/plain")
        return Response("forbidden", status=403, mimetype="text/plain")

    body = request.get_data()
    if APP_SECRET:
        sig = request.headers.get("X-Hub-Signature-256", "")
        expected = "sha256=" + hmac.new(APP_SECRET.encode(), body, hashlib.sha256).hexdigest()
        if not hmac.compare_digest(sig, expected):
            log.warning("firma invalida")
            return Response("bad signature", status=403)
    try:
        payload = json.loads(body.decode("utf-8") or "{}")
    except Exception:
        return Response("ok", status=200)
    process_payload(payload)
    return Response("ok", status=200)


# ---------------------------------------------------------------- API interna (panel)
def _internal_key():
    try:
        with open(INTERNAL_KEY_FILE) as f:
            return f.read().strip()
    except Exception:
        return ""


def _internal_ok():
    if request.remote_addr not in ("127.0.0.1", "::1"):
        return False
    k = _internal_key()
    got = request.headers.get("X-Internal-Key", "")
    return bool(k) and hmac.compare_digest(got.encode(), k.encode())


def _clean_asesor(v):
    v = re.sub(r"[\x00-\x1f]", "", str(v or "")).strip()[:60]
    return v or "Asesor FASIM"


@app.route("/internal/take", methods=["POST"])
def internal_take():
    if not _internal_ok():
        return jsonify(ok=False, error="forbidden"), 403
    d = request.get_json(silent=True) or {}
    tel = str(d.get("telefono") or "")
    with lock_for(tel):
        with db() as c:
            r = c.execute("SELECT telefono FROM encuestas WHERE telefono=?", (tel,)).fetchone()
            if not r:
                return jsonify(ok=False, error="no existe"), 404
        update(tel, modo="humano", atencion="en_atencion", tomado_por=_clean_asesor(d.get("asesor")), tomado_en=now())
    log.info("chat tomado por asesor")
    return jsonify(ok=True)


@app.route("/internal/release", methods=["POST"])
def internal_release():
    if not _internal_ok():
        return jsonify(ok=False, error="forbidden"), 403
    d = request.get_json(silent=True) or {}
    tel = str(d.get("telefono") or "")
    with lock_for(tel):
        with db() as c:
            r = c.execute("SELECT tomado_por, atencion FROM encuestas WHERE telefono=?", (tel,)).fetchone()
        quien = _clean_asesor(d.get("asesor"))
        campos = dict(modo="bot", liberado_por=quien, liberado_en=now(), ofrecio_contacto=0)
        if r and r["atencion"] == "en_atencion":
            campos.update(atencion="atendida", atendida_por=(r["tomado_por"] or quien), fecha_atendida=now())
        update(tel, **campos)
    log.info("chat devuelto al bot")
    return jsonify(ok=True)


@app.route("/internal/send", methods=["POST"])
def internal_send():
    if not _internal_ok():
        return jsonify(ok=False, error="forbidden"), 403
    d = request.get_json(silent=True) or {}
    tel = str(d.get("telefono") or "")
    texto = str(d.get("texto") or "").strip()
    asesor = _clean_asesor(d.get("asesor"))
    if not texto or len(texto) > 4000:
        return jsonify(ok=False, error="Mensaje vacío o demasiado largo"), 400
    with lock_for(tel):
        with db() as c:
            r = c.execute("SELECT * FROM encuestas WHERE telefono=?", (tel,)).fetchone()
            last_in = c.execute("SELECT MAX(fecha) FROM mensajes WHERE telefono=? AND direccion='in'", (tel,)).fetchone()[0]
        if not r:
            return jsonify(ok=False, error="no existe"), 404
        r = dict(r)
        if r.get("baja"):
            return jsonify(ok=False, error="Esta persona pidió baja; no se le puede escribir."), 409
        if r.get("modo") != "humano":
            return jsonify(ok=False, error="Primero toma el chat."), 409
        if not last_in:
            return jsonify(ok=False, error="La persona no ha escrito; fuera de la ventana de 24 h."), 409
        age = (datetime.now(timezone.utc) - datetime.strptime(last_in, "%Y-%m-%d %H:%M:%S").replace(tzinfo=timezone.utc)).total_seconds()
        if age > 24 * 3600:
            return jsonify(ok=False, error="Pasaron más de 24 h desde su último mensaje; WhatsApp solo permite plantillas."), 409
        LAST_WA_ERROR.value = None
        ok = send_text(r.get("phone_number_id") or DEFAULT_PHONE_ID, tel, texto, autor="asesor:" + asesor)
        if not ok:
            return jsonify(ok=False, error="WhatsApp rechazó el envío (%s)" % (getattr(LAST_WA_ERROR, "value", None) or "sin detalle")), 502
        update(tel, tomado_por=r.get("tomado_por") or asesor)
    return jsonify(ok=True)


_lines_cache = {"t": 0, "data": None}


@app.route("/internal/lines")
def internal_lines():
    if not _internal_ok():
        return jsonify(ok=False, error="forbidden"), 403
    import time as _t
    if _lines_cache["data"] is not None and _t.time() - _lines_cache["t"] < 300:
        return jsonify(ok=True, cached=True, data=_lines_cache["data"])
    try:
        r = requests.get("%s/%s/phone_numbers" % (GRAPH, WABA_ID),
                         params={"fields": "id,display_phone_number,verified_name,status,code_verification_status,quality_rating,name_status", "limit": 50},
                         headers={"Authorization": "Bearer " + ACCESS_TOKEN}, timeout=10)
        if r.status_code >= 300:
            return jsonify(ok=False, error="meta %s" % r.status_code), 502
        data = [{k: x.get(k) for k in ("id", "display_phone_number", "verified_name", "status", "code_verification_status", "quality_rating", "name_status")}
                for x in r.json().get("data", [])]
        _lines_cache.update(t=_t.time(), data=data)
        return jsonify(ok=True, cached=False, data=data)
    except Exception:
        log.exception("lines fallo")
        return jsonify(ok=False, error="error consultando Meta"), 502


@app.route("/health")
def health():
    try:
        with db() as c:
            n = c.execute("SELECT COUNT(*) FROM encuestas").fetchone()[0]
        return jsonify(ok=True, encuestas=n, phone_number_id=DEFAULT_PHONE_ID,
                       openai=bool(OPENAI_KEY), token=bool(ACCESS_TOKEN), app_secret=bool(APP_SECRET))
    except Exception as e:
        return jsonify(ok=False, error=str(e)[:200]), 500


init_db()
try:  # [banco30]
    _banco.init_db()
except Exception:
    log.exception("banco init")

if __name__ == "__main__":
    app.run(host="127.0.0.1", port=int(os.environ.get("PORT", "8091")))
