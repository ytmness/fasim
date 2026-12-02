#!/bin/bash
# Corrige "Perfil no válido" en iOS. Respaldo previo. No imprime secretos ni tokens.
set -euo pipefail
export PATH=/usr/local/sbin:/usr/sbin:/usr/bin:/bin
KIT=/root/fasim-calendario-kit
STAMP=$(TZ=America/Monterrey date +%Y%m%d-%H%M)
RB=/root/fasim-respaldo-${STAMP}-calendario-perfil-valido
PANEL=/var/www/fasim-panel

[ "$(id -u)" = 0 ]
mkdir -p "$RB/panel" "$RB/nginx" && chmod 700 "$RB"
cp -a "$PANEL/lib/calendario.php" "$RB/panel/"
cp -a "$PANEL/docroot/panel/calendario/index.php" "$RB/panel/"
cp -a "$PANEL/docroot/panel/assets/calendario.js" "$RB/panel/"
cp -a "$PANEL/scripts/descargar-perfil.php" "$RB/panel/" 2>/dev/null || true
cp -a /usr/local/sbin/fasim-caldav-ctl "$RB/"
cp -a /etc/nginx/snippets/fasim-caldav-perfil.conf "$RB/nginx/" 2>/dev/null || true
echo "respaldo: $RB"

install -m 755 "$KIT/bin/fasim-caldav-ctl" /usr/local/sbin/fasim-caldav-ctl
install -m 644 -o www-data -g www-data "$KIT/panel/lib/calendario.php" "$PANEL/lib/calendario.php"
install -m 644 -o www-data -g www-data "$KIT/panel/docroot/panel/calendario/index.php" "$PANEL/docroot/panel/calendario/index.php"
install -m 644 -o www-data -g www-data "$KIT/panel/docroot/panel/assets/calendario.js" "$PANEL/docroot/panel/assets/calendario.js"
install -d -o root -g www-data -m 750 "$PANEL/scripts"
install -m 644 -o root -g www-data "$KIT/panel/scripts/descargar-perfil.php" "$PANEL/scripts/descargar-perfil.php"
install -m 644 "$KIT/nginx/fasim-caldav-perfil.conf" /etc/nginx/snippets/fasim-caldav-perfil.conf
nginx -t
systemctl reload nginx

php -l "$PANEL/lib/calendario.php" >/dev/null
php -l "$PANEL/docroot/panel/calendario/index.php" >/dev/null
php -l "$PANEL/docroot/panel/calendario/perfil.php" >/dev/null
php -l "$PANEL/scripts/descargar-perfil.php" >/dev/null
bash -n /usr/local/sbin/fasim-caldav-ctl

redact() { sed -E 's/[a-f0-9]{32,64}/TOKEN/g'; }

echo "== servicios =="
systemctl is-active --quiet nginx radicale fasim-bot
curl -s -o /dev/null -w "bot %{http_code}\n" http://127.0.0.1:8091/health

echo "== perfil mínimo generado por ctl (sin imprimir secretos) =="
fasim-caldav-ctl mobileconfig prueba > /tmp/mc-min.mobileconfig
python3 - <<'PY'
import pathlib, re, plistlib
body = pathlib.Path("/tmp/mc-min.mobileconfig").read_bytes()
assert body.startswith(b"<?xml version=\"1.0\" encoding=\"UTF-8\"?>")
assert b"<!DOCTYPE plist PUBLIC \"-//Apple//DTD PLIST 1.0//EN\"" in body
assert not body.startswith(b"\xef\xbb\xbf")
assert b"\r" not in body
ctrl = [b for b in body if b < 32 and b not in (9, 10)]
assert not ctrl, "control chars"
body.decode("utf-8")
data = plistlib.loads(body)
assert data.get("PayloadType") == "Configuration"
assert data.get("PayloadVersion") == 1 and isinstance(data.get("PayloadVersion"), int)
assert data.get("PayloadDisplayName")
assert data.get("PayloadIdentifier")
uuid_re = re.compile(r"^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$")
assert uuid_re.fullmatch(data.get("PayloadUUID") or "")
assert isinstance(data.get("PayloadContent"), list) and len(data["PayloadContent"]) == 1
acc = data["PayloadContent"][0]
assert isinstance(acc, dict)
assert acc.get("PayloadType") == "com.apple.caldav.account"
assert acc.get("PayloadVersion") == 1 and isinstance(acc.get("PayloadVersion"), int)
assert acc.get("PayloadDisplayName")
assert acc.get("PayloadIdentifier")
assert uuid_re.fullmatch(acc.get("PayloadUUID") or "")
assert acc.get("CalDAVHostName") == "fasim.com.mx"
assert "://" not in acc["CalDAVHostName"] and "/" not in acc["CalDAVHostName"]
assert acc.get("CalDAVUseSSL") is True
assert acc.get("CalDAVPort") == 443 and isinstance(acc.get("CalDAVPort"), int)
assert acc.get("CalDAVPrincipalURL") == "https://fasim.com.mx/caldav/shared/"
assert acc.get("CalDAVUsername") == "prueba"
assert acc.get("CalDAVAccountDescription") == "FASIM"
pw = acc.get("CalDAVPassword") or ""
assert isinstance(pw, str) and len(pw) >= 16
# no unknown risky types
for k, v in acc.items():
    assert k in {
        "CalDAVAccountDescription","CalDAVHostName","CalDAVPassword","CalDAVPort",
        "CalDAVPrincipalURL","CalDAVUseSSL","CalDAVUsername","PayloadDisplayName",
        "PayloadIdentifier","PayloadType","PayloadUUID","PayloadVersion",
    }, k
print("plist_minimo_ok utf8 doctype uuid types pass_len=%d body_len=%d" % (len(pw), len(body)))
PY

echo "== crea enlace de prueba (sin imprimir token) =="
OUT=$(fasim-caldav-ctl make-download prueba)
python3 -c '
import sys,re,os
s=sys.stdin.read()
m=re.search(r"OK token=([a-f0-9]+) exp=(\d+)", s)
if not m:
    sys.stderr.write("no token\n"); sys.exit(1)
open("/tmp/fasim-mc-token","w").write(m.group(1))
print("token_len", len(m.group(1)), "exp_ok", int(m.group(2))>0)
' <<<"$OUT"
TOK=$(cat /tmp/fasim-mc-token)
URL="https://fasim.com.mx/calendario-perfil/${TOK}.mobileconfig"

echo "== HEAD no debe invalidar el enlace =="
curl -skI "$URL" | redact
code=$(curl -sk -o /dev/null -w '%{http_code}' -I "$URL")
echo "HEAD http $code"
[ "$code" = "200" ]

echo "== GET 1 =="
curl -sk -D /tmp/mc-hdr -o /tmp/mc-body "$URL"
python3 - <<'PY'
import pathlib, re, plistlib
hdr = pathlib.Path("/tmp/mc-hdr").read_text(errors="replace")
body = pathlib.Path("/tmp/mc-body").read_bytes()
for line in hdr.splitlines():
    low = line.lower()
    if low.startswith(("set-cookie", "authorization", "www-authenticate")):
        continue
    print("H:", re.sub(r"[a-f0-9]{32,64}", "TOKEN", line))
cl = ct = ce = cd = cc = None
for line in hdr.splitlines():
    low, _, val = line.partition(":")
    low, val = low.lower(), val.strip()
    if low == "content-length":
        cl = int(val)
    elif low == "content-type":
        ct = val
    elif low == "content-encoding":
        ce = val
    elif low == "content-disposition":
        cd = val
    elif low == "cache-control":
        cc = val
assert ct == "application/x-apple-aspen-config", ct
assert cl == len(body), (cl, len(body))
assert not ce, ce
assert cd and "filename=" in cd and ".mobileconfig" in cd and "inline" in cd, cd
assert cc and "max-age=900" in cc and "no-store" not in cc, cc
data = plistlib.loads(body)
acc = data["PayloadContent"][0]
assert acc["PayloadType"] == "com.apple.caldav.account"
assert acc["CalDAVUseSSL"] is True
assert acc["CalDAVPort"] == 443
pw = acc.get("CalDAVPassword") or ""
print("get1_ok body_len=%d pass_len=%d" % (len(body), len(pw)))
PY

echo "== GET 2 y GET 3 (Safari prefetch / re-fetch; deben seguir 200) =="
c2=$(curl -sk -o /tmp/mc-body2 -w '%{http_code}' "$URL")
c3=$(curl -sk -o /tmp/mc-body3 -w '%{http_code}' "$URL")
echo "GET2 $c2 GET3 $c3"
[ "$c2" = "200" ] && [ "$c3" = "200" ]
cmp -s /tmp/mc-body /tmp/mc-body2 && cmp -s /tmp/mc-body /tmp/mc-body3
echo "cuerpos_identicos_ok"

echo "== token inventado =="
code=$(curl -sk -o /dev/null -w '%{http_code}' https://fasim.com.mx/calendario-perfil/ffffffffffffffffffffffffffffffffffffffff.mobileconfig || true)
echo "token inventado: $code"
[ "$code" = "404" ]

rm -f /tmp/fasim-mc-token /tmp/mc-hdr /tmp/mc-body /tmp/mc-body2 /tmp/mc-body3 /tmp/mc-min.mobileconfig
echo "DEPLOY_OK respaldo=$RB"
