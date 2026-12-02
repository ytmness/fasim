#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""Registra en la base de contactos números a los que se les mandó (o se les va a mandar) plantilla.
No manda ningún mensaje. Uso (en el VPS, como root):
  python3 contactos_importar.py ARCHIVO.csv --linea PHONE_NUMBER_ID [--numero-linea "52 81 ..."] [--db RUTA]
El CSV lleva encabezado con al menos "numero" (o "telefono"); opcionales "nombre" y "empresa".
Los números se guardan solo con dígitos (p. ej. 5218112345678)."""
import argparse
import csv
import os
import sqlite3
import sys
import types

BASE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, BASE)

ap = argparse.ArgumentParser()
ap.add_argument("csv")
ap.add_argument("--linea", required=True, help="phone_number_id de la línea que mandó la plantilla")
ap.add_argument("--numero-linea", default=None)
ap.add_argument("--db", default=os.environ.get("FASIM_DB_PATH", "/etc/fasim-export/encuesta/encuestas.sqlite"))
a = ap.parse_args()

stub = types.ModuleType("app")


def _db():
    c = sqlite3.connect(a.db, timeout=15)
    c.row_factory = sqlite3.Row
    c.execute("PRAGMA busy_timeout=15000")
    return c


stub.db = _db
stub.DEFAULT_PHONE_ID = a.linea
stub.norm = lambda s: (s or "").lower().strip()
sys.modules["app"] = stub
import banco  # noqa: E402

n = 0
with open(a.csv, encoding="utf-8-sig", newline="") as f:
    for r in csv.DictReader(f):
        r = {(k or "").strip().lower(): (v or "").strip() for k, v in r.items()}
        num = r.get("numero") or r.get("número") or r.get("telefono") or r.get("teléfono") or ""
        if not banco._digitos(num):
            continue
        banco.registrar_envio_plantilla(num, a.linea, a.numero_linea, r.get("nombre") or None, r.get("empresa") or None,
                                        origen="importado")
        n += 1
print("contactos registrados:", n)
