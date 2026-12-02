# -*- coding: utf-8 -*-
"""Importa Cemex Transporte.zip al Archivo v3 (PTU/RIT separados, CCT integral, antecedentes opcionales)."""
from __future__ import annotations

import json
import os
import re
import shutil
import unicodedata
from datetime import datetime, timedelta
from pathlib import Path

SRC_ROOT = Path("/tmp/cemex-transporte-src/Cemex Transporte")
BASE = Path("/var/lib/fasim-panel/archivo")
DOCS = BASE / "docs" / "cemex-transporte"
EST_PATH = BASE / "estructura.json"
EX_PATH = BASE / "extras.json"
ALLOWED = {"pdf", "doc", "docx", "xls", "xlsx", "csv", "jpg", "jpeg", "png", "gif", "webp", "heic", "heif", "pptx"}
SKIP_NAMES = {".DS_Store", "Thumbs.db", ".localized"}
NOW = (datetime.utcnow() - timedelta(hours=6)).strftime("%Y-%m-%d %H:%M:%S")
CREADOR = "sergio.resendez@fasim.com.mx"
CREADOR_NOM = "Sergio Resendez"
UID = GID = 33  # www-data

UNITS = [
    ("Nacional", "Nacional", "revision-integral"),
    ("Huichapan,Hidalgo", "Huichapan", "revision-integral-2"),
]
TRAMITE_SUBS = [
    "contratos-convenios",
    "resoluciones-positivas",
    "fotografias",
    "constancia-representatividad",
    "documentos-consulta",
]
CCT = "contratos-convenios/cct-integral"


def slugify(s: str) -> str:
    s = unicodedata.normalize("NFKD", s)
    s = "".join(c for c in s if not unicodedata.combining(c))
    s = s.lower()
    s = re.sub(r"[^a-z0-9]+", "-", s).strip("-")
    return s[:60] or "x"


def norm(s: str) -> str:
    s = unicodedata.normalize("NFKD", s)
    s = "".join(c for c in s if not unicodedata.combining(c))
    return s.lower()


def find_child(parent: Path, *needles: str):
    if not parent or not parent.is_dir():
        return None
    kids = list(parent.iterdir())
    for n in needles:
        nn = norm(n)
        for k in kids:
            if norm(k.name) == nn:
                return k
    for n in needles:
        nn = norm(n)
        for k in kids:
            if norm(k.name).startswith(nn) or nn in norm(k.name):
                return k
    return None


def mkdir(p: Path) -> None:
    p.mkdir(parents=True, exist_ok=True)
    os.chown(str(p), UID, GID)
    os.chmod(str(p), 0o750)


def copy_into(src: Path, dest_dir: Path, rename=None):
    if not src.is_file():
        return None
    if src.name in SKIP_NAMES or src.name.startswith("._"):
        return None
    ext = src.suffix.lower().lstrip(".")
    if ext == "jpeg":
        ext = "jpg"
    if ext not in ALLOWED:
        return None
    mkdir(dest_dir)
    name = (rename or src.name).strip()
    dest = dest_dir / name
    if dest.exists():
        stem, e = os.path.splitext(name)
        i = 2
        while True:
            cand = dest_dir / ("%s (%d)%s" % (stem, i, e))
            if not cand.exists():
                dest = cand
                break
            i += 1
    shutil.copy2(str(src), str(dest))
    os.chown(str(dest), UID, GID)
    os.chmod(str(dest), 0o640)
    return dest


def prefer_non_compressed(files):
    names = {f.name for f in files}
    out = []
    for f in files:
        n = f.name
        if "_compressed" in n.lower():
            base = re.sub(r"_compressed", "", n, flags=re.I)
            if any(x.name == base for x in files) or base in names:
                continue
        out.append(f)
    return out


def walk_files(d: Path):
    if not d or not d.is_dir():
        return []
    out = []
    for p in d.rglob("*"):
        if p.is_file() and p.name not in SKIP_NAMES and not p.name.startswith("._"):
            out.append(p)
    return prefer_non_compressed(out)


def classify_subir(name: str) -> str:
    n = norm(name)
    if "tabulador" in n:
        return CCT
    if n.startswith("contrato") or "contrato" in n:
        return CCT
    if "convenio" in n:
        return CCT
    if "resolucion" in n or n.startswith("antecedente"):
        return "resoluciones-positivas"
    if "evidencia" in n and "convocatoria" in n:
        return "fotografias"
    if "foto" in n and "consulta" in n:
        return "fotografias"
    return "documentos-consulta"


def add_extra(extras, e, c, nombre):
    for x in extras:
        if x.get("e") == e and x.get("c") == c:
            return
    extras.append(
        {
            "e": e,
            "c": c,
            "nombre": nombre,
            "creado": NOW,
            "creador": CREADOR,
            "creador_nombre": CREADOR_NOM,
        }
    )


def main():
    if not SRC_ROOT.is_dir():
        raise SystemExit("Falta extract en %s" % SRC_ROOT)

    if DOCS.exists():
        shutil.rmtree(DOCS)
    mkdir(DOCS)

    for sec in ["1-antecedentes", "2-contratos", "3-ptu", "5-minutas"]:
        mkdir(DOCS / sec)
    mkdir(DOCS / "2-contratos" / "2026")

    est = json.loads(EST_PATH.read_text())
    ex = json.loads(EX_PATH.read_text()) if EX_PATH.exists() else {"carpetas": []}
    ex.setdefault("carpetas", [])
    est["empresas"] = [e for e in est["empresas"] if e.get("slug") != "cemex-transporte"]
    ex["carpetas"] = [c for c in ex["carpetas"] if c.get("e") != "cemex-transporte"]

    ante_act = set()
    tramites = []
    copied = 0
    skipped = 0

    for unit_dir_name, unit_label, tid in UNITS:
        unit = find_child(SRC_ROOT, unit_dir_name)
        if not unit:
            raise SystemExit("Missing unit " + unit_dir_name)

        tc = "2-contratos/2026/" + tid
        tdir = DOCS / "2-contratos" / "2026" / tid
        for sub in TRAMITE_SUBS:
            mkdir(tdir / sub)
        mkdir(tdir / "contratos-convenios" / "cct-integral")
        mkdir(tdir / "contratos-convenios" / "cct-salarial")
        mkdir(tdir / "contratos-convenios" / "cct-inicial")

        found = {}

        def put(src: Path, rel_sub: str):
            nonlocal copied, skipped
            dest = copy_into(src, tdir.joinpath(*rel_sub.split("/")))
            if dest is None:
                skipped += 1
                return None
            copied += 1
            return dest

        def rel_of(dest: Path) -> str:
            return str(dest.relative_to(DOCS))

        ant = find_child(unit, "Antecedentes")
        for f in walk_files(ant) if ant else []:
            d = copy_into(f, DOCS / "1-antecedentes" / "contratos-anteriores")
            if d:
                copied += 1
                ante_act.add("contratos-anteriores")
            else:
                skipped += 1

        rev = find_child(unit, "Revision Salarial e Integral", "Revisión Salarial e Integral")
        if rev:
            for folder, dest_rel in [
                ("Contratos", CCT),
                ("Convenios", CCT),
                ("Tabulador", CCT),
                ("Resolucion Deposito", "resoluciones-positivas"),
                ("Resoluciones Deposito", "resoluciones-positivas"),
                ("Pliego Petitorio", "documentos-consulta"),
            ]:
                fd = find_child(rev, folder)
                for f in walk_files(fd) if fd else []:
                    put(f, dest_rel)

            cl = find_child(rev, "Constancia Legitimacion", "Constancia Legitimación")
            for f in walk_files(cl) if cl else []:
                d = copy_into(f, DOCS / "1-antecedentes" / "constancia-legitimacion")
                if d:
                    copied += 1
                    ante_act.add("constancia-legitimacion")
                else:
                    skipped += 1

            for f in rev.iterdir():
                if f.is_file():
                    put(f, "documentos-consulta")

        pap = find_child(unit, "Papeleria", "Papelería")
        if pap:
            pe = find_child(pap, "Papeleria Empresa", "Papelería Empresa")
            for f in walk_files(pe) if pe else []:
                dest = put(f, "documentos-consulta")
                if dest:
                    nn = norm(f.name)
                    if "ine" in nn:
                        found.setdefault("ine-representante-legal", rel_of(dest))
                    if "poder" in nn:
                        found.setdefault("poder-representante-legal", rel_of(dest))

            psc = find_child(pap, "Papeleria Subir CCT", "Papelería Subir CCT")
            for f in walk_files(psc) if psc else []:
                put(f, CCT)

            pc = find_child(pap, "Papeleria Consulta", "Papelería Consulta")
            y2026 = find_child(pc, "2026") if pc else None
            if y2026:
                subir = find_child(y2026, "Papeleria Subir al Centro", "Papelería Subir al Centro")
                for f in walk_files(subir) if subir else []:
                    dest_rel = classify_subir(f.name)
                    dest = put(f, dest_rel)
                    if not dest:
                        continue
                    nn = norm(f.name)
                    r = rel_of(dest)
                    if "tabulador" in nn and f.suffix.lower() == ".pdf":
                        found.setdefault("tabulador-pdf", r)
                    elif "tabulador" in nn and f.suffix.lower() in (".xlsx", ".xls"):
                        found.setdefault("tabulador-excel", r)
                    elif "contrato" in nn and "compressed" not in nn and f.suffix.lower() == ".pdf":
                        if "2026" in nn or "contrato-firmado" not in found:
                            found["contrato-firmado"] = r
                    elif (
                        "convenio" in nn
                        and "prevencion" not in nn
                        and f.suffix.lower() == ".pdf"
                        and "compressed" not in nn
                    ):
                        found.setdefault("convenio-firmado", r)
                    elif nn.startswith("antecedente") or ("resolucion" in nn and "2025" in nn):
                        found.setdefault("antecedente-resolucion", r)
                    elif "padron" in nn and f.suffix.lower() in (".xlsx", ".xls"):
                        found.setdefault("padron-excel", r)
                    elif "padron" in nn and f.suffix.lower() == ".pdf":
                        found.setdefault("padron-pdf", r)
                    elif "convocatoria" in nn and f.suffix.lower() == ".pdf" and "evidencia" not in nn:
                        found.setdefault("convocatoria-pdf", r)
                    elif "evidencia" in nn and "convocatoria" in nn:
                        found.setdefault("evidencia-convocatoria", r)
                    elif "comprobante" in nn and "domicilio" in nn and "compressed" not in nn:
                        found.setdefault("comprobante-domicilio", r)

                vot = find_child(y2026, "Papeleria Votacion Consulta", "Papelería Votacion Consulta")
                if vot:
                    extra_c = tc + "/documentos-consulta/votacion-consulta"
                    mkdir(DOCS.joinpath(*extra_c.split("/")))
                    add_extra(ex["carpetas"], "cemex-transporte", extra_c, "Votación consulta")
                    for f in walk_files(vot):
                        put(f, "documentos-consulta/votacion-consulta")

                res = find_child(y2026, "Papeleria Resultados", "Papelería Resultados")
                if res:
                    extra_c = tc + "/documentos-consulta/resultados-consulta"
                    mkdir(DOCS.joinpath(*extra_c.split("/")))
                    add_extra(ex["carpetas"], "cemex-transporte", extra_c, "Resultados consulta")
                    for f in walk_files(res):
                        nn = norm(f.name)
                        if "foto" in nn:
                            put(f, "fotografias")
                        else:
                            dest = put(f, "documentos-consulta/resultados-consulta")
                            if dest and "padron" in nn and f.suffix.lower() == ".pdf":
                                found.setdefault("padron-pdf", rel_of(dest))

        minu = find_child(unit, "Minutas,Oficios y Reglamentos", "Minutas")
        if minu:
            extra_c = "5-minutas/" + slugify(unit_label)
            mkdir(DOCS.joinpath(*extra_c.split("/")))
            add_extra(ex["carpetas"], "cemex-transporte", extra_c, "Minutas · " + unit_label)
            for f in walk_files(minu):
                d = copy_into(f, DOCS.joinpath(*extra_c.split("/")))
                if d:
                    copied += 1
                else:
                    skipped += 1

        ptu = find_child(unit, "PTU")
        ptu_files = walk_files(ptu) if ptu else []
        if ptu_files:
            extra_c = "3-ptu/" + slugify(unit_label)
            mkdir(DOCS.joinpath(*extra_c.split("/")))
            add_extra(ex["carpetas"], "cemex-transporte", extra_c, unit_label)
            for f in ptu_files:
                d = copy_into(f, DOCS.joinpath(*extra_c.split("/")))
                if d:
                    copied += 1
                else:
                    skipped += 1

        cct_dir = tdir / "contratos-convenios" / "cct-integral"
        if cct_dir.is_dir():
            for f in sorted(cct_dir.iterdir()):
                if not f.is_file():
                    continue
                nn = norm(f.name)
                r = rel_of(f)
                if "tabulador" in nn and f.suffix.lower() == ".pdf":
                    found.setdefault("tabulador-pdf", r)
                if "tabulador" in nn and f.suffix.lower() in (".xlsx", ".xls"):
                    found.setdefault("tabulador-excel", r)
                if "contrato" in nn and f.suffix.lower() == ".pdf" and "prevencion" not in nn:
                    if "2026" in nn or "contrato-firmado" not in found:
                        found["contrato-firmado"] = r
                if "convenio" in nn and "integral" in nn and f.suffix.lower() == ".pdf" and "prevencion" not in nn:
                    found.setdefault("convenio-firmado", r)

        reso_dir = tdir / "resoluciones-positivas"
        if reso_dir.is_dir():
            for f in sorted(reso_dir.iterdir()):
                if f.is_file() and ("2025" in f.name or "antecedente" in norm(f.name)):
                    found.setdefault("antecedente-resolucion", rel_of(f))
            if "antecedente-resolucion" not in found:
                for f in sorted(reso_dir.iterdir()):
                    if f.is_file() and f.suffix.lower() == ".pdf":
                        found["antecedente-resolucion"] = rel_of(f)
                        break

        sello = {"por": CREADOR, "nombre": CREADOR_NOM, "fecha": NOW}
        reqs = [
            "poder-representante-legal",
            "ine-representante-legal",
            "comprobante-domicilio",
            "csf-apertura",
            "tabulador-pdf",
            "tabulador-excel",
            "padron-excel",
            "padron-pdf",
            "contacto-empresa",
            "contrato-firmado",
            "convenio-firmado",
            "antecedente-resolucion",
            "convocatoria-pdf",
            "evidencia-convocatoria",
        ]
        checklist = {}
        for rid in reqs:
            if rid in found:
                checklist[rid] = {"doc": found[rid], **sello}
            elif rid in ("csf-apertura", "contacto-empresa"):
                checklist[rid] = {"na": True, **sello}

        tramites.append(
            {
                "id": tid,
                "tipo": "revision-integral",
                "anio": 2026,
                "nombre": unit_label,
                "creado": NOW,
                "creador": CREADOR,
                "creador_nombre": CREADOR_NOM,
                "checklist": checklist,
            }
        )

    for k in list(ante_act):
        mkdir(DOCS / "1-antecedentes" / k)

    empresa = {
        "slug": "cemex-transporte",
        "nombre": "Cemex Transporte",
        "alias": "CEMEX Transportes, Cemex Transportes Nacional, Huichapan",
        "creado": NOW,
        "creado_por": CREADOR,
        "tramites": tramites,
        "anios_extra": [],
        "antecedentes_subs": sorted(ante_act),
        "estructura": 3,
        "no_aplica": {
            "4-rit": {"por": CREADOR, "nombre": CREADOR_NOM, "fecha": NOW},
        },
    }

    est["empresas"].append(empresa)
    est["empresas"].sort(key=lambda x: x.get("nombre", "").lower())
    EST_PATH.write_text(json.dumps(est, ensure_ascii=False, indent=2) + "\n")
    EX_PATH.write_text(json.dumps(ex, ensure_ascii=False, indent=2) + "\n")
    os.chown(str(EST_PATH), UID, GID)
    os.chmod(str(EST_PATH), 0o640)
    os.chown(str(EX_PATH), UID, GID)
    os.chmod(str(EX_PATH), 0o640)

    for p in [DOCS] + list(DOCS.rglob("*")):
        try:
            os.chown(str(p), UID, GID)
            os.chmod(str(p), 0o750 if p.is_dir() else 0o640)
        except OSError:
            pass

    print("OK cemex-transporte")
    print("antecedentes", sorted(ante_act))
    print("copied", copied, "skipped", skipped)
    print("tramites", [(t["id"], t["nombre"], len(t["checklist"])) for t in tramites])
    for t in tramites:
        print("==", t["id"], t["nombre"])
        for k, v in t["checklist"].items():
            print(" ", k, "=>", v.get("doc") if isinstance(v, dict) and "doc" in v else v)
    nfiles = sum(1 for p in DOCS.rglob("*") if p.is_file())
    print("total files on disk", nfiles)
    print("sections", sorted(p.name for p in DOCS.iterdir() if p.is_dir()))


if __name__ == "__main__":
    main()
