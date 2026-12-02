#!/bin/bash
# Links de acceso Android (no vencen). Regenera contraseñas excepto titular, prueba y demo.
# No imprime contraseñas ni tokens completos.
set -euo pipefail
export PATH=/usr/local/sbin:/usr/sbin:/usr/bin:/bin
export TZ=America/Monterrey
KIT=/root/fasim-calendario-kit
STAMP=$(date +%Y%m%d-%H%M)
RB=/root/fasim-respaldo-${STAMP}-accesos-android
PANEL=/var/www/fasim-panel
NGINX_SITE=/etc/nginx/sites-available/fasim
OUTDIR=/root/fasim-caldav-accesos

[ "$(id -u)" = 0 ]
mkdir -p "$RB/panel" "$RB/nginx" "$RB/bin" "$RB/etc" && chmod 700 "$RB"
cp -a /usr/local/sbin/fasim-caldav-ctl "$RB/bin/"
cp -a "$PANEL/lib/calendario.php" "$RB/panel/"
cp -a "$PANEL/docroot/panel/calendario/index.php" "$RB/panel/"
cp -a "$PANEL/docroot/panel/calendario/api.php" "$RB/panel/"
cp -a "$PANEL/docroot/panel/assets/calendario.js" "$RB/panel/"
cp -a "$PANEL/docroot/panel/assets/calendario.css" "$RB/panel/"
cp -a "$NGINX_SITE" "$RB/nginx/fasim"
cp -a /etc/nginx/snippets/fasim-caldav-perfil.conf "$RB/nginx/" 2>/dev/null || true
cp -a /etc/fasim-caldav/usuarios.json "$RB/etc/"
cp -a /etc/fasim-caldav/rights "$RB/etc/"
# Copia de secretos (root-only). No se saca del VPS en este script.
if [ -d /etc/fasim-caldav/secrets ]; then
  mkdir -p "$RB/etc/secrets" && chmod 700 "$RB/etc/secrets"
  cp -a /etc/fasim-caldav/secrets/. "$RB/etc/secrets/"
  chmod 700 "$RB/etc/secrets"
fi
echo "respaldo: $RB"

install -m 755 "$KIT/bin/fasim-caldav-ctl" /usr/local/sbin/fasim-caldav-ctl
install -m 644 -o www-data -g www-data "$KIT/panel/lib/calendario.php" "$PANEL/lib/calendario.php"
install -m 644 -o www-data -g www-data "$KIT/panel/docroot/panel/calendario/index.php" "$PANEL/docroot/panel/calendario/index.php"
install -m 644 -o www-data -g www-data "$KIT/panel/docroot/panel/calendario/api.php" "$PANEL/docroot/panel/calendario/api.php"
install -m 644 -o www-data -g www-data "$KIT/panel/docroot/panel/assets/calendario.js" "$PANEL/docroot/panel/assets/calendario.js"
install -m 644 -o www-data -g www-data "$KIT/panel/docroot/panel/assets/calendario.css" "$PANEL/docroot/panel/assets/calendario.css"
install -d -o root -g www-data -m 750 "$PANEL/scripts"
install -m 644 -o root -g www-data "$KIT/panel/scripts/acceso-android.php" "$PANEL/scripts/acceso-android.php"
install -m 644 "$KIT/nginx/fasim-caldav-acceso.conf" /etc/nginx/snippets/fasim-caldav-acceso.conf

if ! grep -q 'snippets/fasim-caldav-acceso.conf' "$NGINX_SITE"; then
  python3 - "$NGINX_SITE" <<'PY'
import sys
path = sys.argv[1]
text = open(path, encoding="utf-8").read()
needle = "    include snippets/fasim-caldav-perfil.conf;"
if needle not in text:
    sys.stderr.write("no encuentro include fasim-caldav-perfil.conf\n")
    sys.exit(1)
text = text.replace(needle, needle + "\n    include snippets/fasim-caldav-acceso.conf;", 1)
open(path, "w", encoding="utf-8").write(text)
PY
fi
nginx -t
systemctl reload nginx

bash -n /usr/local/sbin/fasim-caldav-ctl
php -l "$PANEL/lib/calendario.php" >/dev/null
php -l "$PANEL/docroot/panel/calendario/index.php" >/dev/null
php -l "$PANEL/docroot/panel/calendario/api.php" >/dev/null
php -l "$PANEL/scripts/acceso-android.php" >/dev/null

redact() {
  python3 -c '
import sys,re
s=sys.stdin.read()
s=re.sub(r"[a-f0-9]{32,64}","TOKEN",s)
# no imprimir posibles contraseñas palabra-palabra-palabra-99
s=re.sub(r"\b[a-z]{4,7}-[a-z]{4,7}-[a-z]{4,7}-\d{2}\b","PW",s)
sys.stdout.write(s)
'
}

echo "== regenerar contraseñas (excepto titular, prueba, demo) =="
python3 - <<'PY'
import json, subprocess, sys
meta=json.load(open("/etc/fasim-caldav/usuarios.json",encoding="utf-8"))
skip={"titular","prueba","demo"}
done=[]
for u in meta.get("usuarios") or []:
    user=u.get("user") or ""
    if not user or user in skip:
        continue
    r=subprocess.run(["/usr/local/sbin/fasim-caldav-ctl","reset",user],stdout=subprocess.PIPE,stderr=subprocess.PIPE)
    if r.returncode!=0:
        sys.stderr.write("fallo reset de usuario (sin detalle)\n")
        sys.exit(1)
    done.append(user)
print("reset_ok", len(done), " ".join(done))
print("sin_reset titular prueba demo")
PY

echo "== crear links de acceso Android (no vencen; sin prueba ni demo) =="
python3 - <<'PY'
import json, subprocess, sys
meta=json.load(open("/etc/fasim-caldav/usuarios.json",encoding="utf-8"))
skip={"prueba","demo"}
n=0
for u in meta.get("usuarios") or []:
    user=u.get("user") or ""
    if not user or user in skip:
        continue
    r=subprocess.run(["/usr/local/sbin/fasim-caldav-ctl","make-acceso",user],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
    if r.returncode!=0 or "OK token=" not in (r.stdout or ""):
        sys.stderr.write("fallo link de %s\n" % user)
        sys.exit(1)
    n+=1
print("links_ok", n)
PY

mkdir -p "$OUTDIR"
chmod 700 "$OUTDIR"
fasim-caldav-ctl export-accesos "$OUTDIR/accesos-calendario.csv"
# links.txt (sin contraseñas)
python3 - "$OUTDIR" <<'PY'
import json, os, re, subprocess, sys
out=sys.argv[1]
r=subprocess.run(["/usr/local/sbin/fasim-caldav-ctl","list-accesos"],stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
j=json.loads(r.stdout.strip().splitlines()[0])
lines=["# Links de acceso Android al calendario FASIM",
       "# No vencen. Se pueden revocar o regenerar desde el panel.",
       "# No incluyen contraseñas.",
       ""]
# orden estable por nombre
items=sorted(j.get("enlaces") or [], key=lambda x: ((x.get("nombre") or "").lower(), x.get("user") or ""))
for e in items:
    lines.append("Android | %s | %s | %s" % (e.get("nombre") or e.get("user"), e.get("user"), e.get("url")))
path=os.path.join(out,"links.txt")
tmp=path+".tmp"
open(tmp,"w",encoding="utf-8").write("\n".join(lines)+"\n")
os.chmod(tmp,0o600)
os.replace(tmp,path)
print("links_file_ok count=%d" % len(items))
# list names/users only
for e in items:
    print("persona:", e.get("nombre"), "usuario:", e.get("user"))
PY

# Quitar copias "once" para que nadie las imprima por accidente en el panel
rm -f /etc/fasim-caldav/once/*

echo "== prueba HTTP de un link (contraseña oculta) =="
python3 - <<'PY'
import json, os, re, ssl, subprocess, urllib.request
r=subprocess.run(["/usr/local/sbin/fasim-caldav-ctl","list-accesos"],stdout=subprocess.PIPE,text=True)
j=json.loads(r.stdout.strip().splitlines()[0])
# usar ejemplo si está, si no el primero que no sea titular
pick=None
for e in j.get("enlaces") or []:
    if e.get("user")=="ejemplo":
        pick=e
        break
if not pick:
    for e in j.get("enlaces") or []:
        if e.get("user")!="titular":
            pick=e
            break
assert pick, "no hay link de prueba"
url=pick["url"]
user=pick["user"]
ctx=ssl.create_default_context()
# GET 1
req=urllib.request.Request(url, method="GET")
with urllib.request.urlopen(req, context=ctx, timeout=20) as resp:
    status=resp.status
    body=resp.read().decode("utf-8","replace")
    ctype=resp.headers.get("Content-Type","")
# GET 2 (se puede abrir varias veces)
with urllib.request.urlopen(urllib.request.Request(url, method="GET"), context=ctx, timeout=20) as resp2:
    status2=resp2.status
    body2=resp2.read().decode("utf-8","replace")
# Comprobaciones sin imprimir el secreto
assert status==200 and status2==200, (status, status2)
assert "text/html" in ctype
assert "Calendario FASIM para Android" in body
assert "DAVx" in body
assert "https://fasim.com.mx/caldav/" in body
assert user in body
assert "perfil de iPhone" in body or "iPhone" in body
assert "no vence" in body.lower() or "no vence" in body
# hay una contraseña tipo palabra-palabra-palabra-99
m=re.search(r"\b([a-z]{4,7}-[a-z]{4,7}-[a-z]{4,7}-\d{2})\b", body)
assert m, "no se encontró el bloque de contraseña en la página"
assert m.group(1) not in ("", "---")
# no debe cambiar entre GET
m2=re.search(r"\b([a-z]{4,7}-[a-z]{4,7}-[a-z]{4,7}-\d{2})\b", body2)
assert m2 and m2.group(1)==m.group(1)
print("pagina_ok status=200 segundo_get=200 titulo=Android user=%s pass_len=%d url_host=fasim.com.mx/caldav/" % (user, len(m.group(1))))

# PROPFIND con esa cuenta, leyendo el secreto del archivo (sin imprimirlo)
pw=open("/etc/fasim-caldav/secrets/"+user,encoding="utf-8").read().rstrip("\r\n")
assert pw==m.group(1)
pm=urllib.request.HTTPPasswordMgrWithDefaultRealm()
pm.add_password(None, "https://fasim.com.mx/caldav/", user, pw)
opener=urllib.request.build_opener(urllib.request.HTTPBasicAuthHandler(pm), urllib.request.HTTPSHandler(context=ctx))
xml='''<?xml version="1.0" encoding="UTF-8"?>
<D:propfind xmlns:D="DAV:" xmlns:C="urn:ietf:params:xml:ns:caldav">
  <D:prop><D:current-user-principal/><C:calendar-home-set/><D:displayname/></D:prop>
</D:propfind>'''
req=urllib.request.Request("https://fasim.com.mx/caldav/"+user+"/", data=xml.encode(), method="PROPFIND")
req.add_header("Depth","1")
req.add_header("Content-Type","application/xml; charset=utf-8")
with opener.open(req, timeout=20) as resp:
    st=resp.status
    data=resp.read().decode("utf-8","replace")
assert st in (200,207), st
assert "/caldav/%s/" % user in data or user in data
assert "Federación FASIM" in data or "federacion" in data
print("propfind_ok status=%s user=%s federacion_visible=1" % (st, user))
PY

echo "== servicios =="
systemctl is-active --quiet nginx radicale fasim-bot
curl -s -o /dev/null -w "bot %{http_code}\n" http://127.0.0.1:8091/health
# csv perms
chmod 600 "$OUTDIR/accesos-calendario.csv" "$OUTDIR/links.txt"
# stats without secrets
python3 - <<'PY'
import csv,os
p="/root/fasim-caldav-accesos/accesos-calendario.csv"
# utf-8-sig
with open(p,encoding="utf-8-sig",newline="") as f:
    rows=list(csv.DictReader(f))
print("csv_ok rows=%d cols=%s mode=%s" % (len(rows), ",".join(rows[0].keys()) if rows else "", oct(os.stat(p).st_mode & 0o777)))
# never print password column
for r in rows:
    print("csv_persona:", r.get("nombre"), "usuario:", r.get("usuario"), "pass_len:", len(r.get("contraseña") or r.get("contrasena") or ""))
PY
echo "DEPLOY_OK respaldo=$RB out=$OUTDIR"
