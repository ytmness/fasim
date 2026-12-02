#!/bin/bash
set -euo pipefail
command -v sqlite3 >/dev/null || apt-get install -y sqlite3
PASS_FILE=/root/.fasim_confirmaciones_pass
test -f "$PASS_FILE"
PASS=$(tr -d '\r\n' < "$PASS_FILE")
USER=fasim
HOST=fasim.com.mx
RESOLVE=(--resolve "${HOST}:443:127.0.0.1")

echo "GET form..."
code=$(curl -sk "${RESOLVE[@]}" -o /tmp/voto_form.html -w '%{http_code}' "https://${HOST}/votacion/")
echo "form_http=$code"
test "$code" = "200"
grep -q 'Detalle de fin de año' /tmp/voto_form.html
grep -q 'Número de nómina' /tmp/voto_form.html
grep -q 'Correo electrónico' /tmp/voto_form.html

echo "GET panel (expect 401)..."
code=$(curl -sk "${RESOLVE[@]}" -o /dev/null -w '%{http_code}' "https://${HOST}/votacion-resultados/")
echo "panel_noauth=$code"
test "$code" = "401"

echo "GET panel with auth..."
code=$(curl -sk "${RESOLVE[@]}" -u "${USER}:${PASS}" -o /tmp/voto_panel.html -w '%{http_code}' "https://${HOST}/votacion-resultados/")
echo "panel_auth=$code"
test "$code" = "200"

rm -f /tmp/voto_cj
curl -sk "${RESOLVE[@]}" -c /tmp/voto_cj -o /tmp/voto_form2.html "https://${HOST}/votacion/" >/dev/null
csrf=$(python3 - <<'PY'
import re
html=open('/tmp/voto_form2.html').read()
m=re.search(r'id="csrf" value="([^"]+)"', html)
print(m.group(1) if m else '')
PY
)
test -n "$csrf"

echo "POST test vote..."
resp=$(curl -sk "${RESOLVE[@]}" -b /tmp/voto_cj -c /tmp/voto_cj \
  -H 'Content-Type: application/json' \
  -d "{\"nombre\":\"PRUEBA SISTEMAS\",\"nomina\":\"TEST-999\",\"telefono\":\"81 0000 0000\",\"correo\":\"prueba.sistemas@fasim.test\",\"opcion\":\"regalo\",\"csrf\":\"${csrf}\"}" \
  "https://${HOST}/votacion/votar.php")
echo "vote_resp=$resp"
echo "$resp" | grep -q '"ok":true'

VID=$(python3 -c "import json,sys; print(json.loads(sys.argv[1])['id'])" "$resp")

echo "Check panel API..."
api=$(curl -sk "${RESOLVE[@]}" -u "${USER}:${PASS}" "https://${HOST}/votacion-resultados/datos.php")
echo "$api" | grep -q 'PRUEBA SISTEMAS'
echo "$api" | grep -q 'TEST-999'
echo "$api" | grep -q 'prueba.sistemas@fasim.test'
echo "$api" | grep -q '8100000000'

sqlite3 /etc/fasim-export/votacion/votos.sqlite ".dump" > /root/bak_voto_prueba.sql
sqlite3 /etc/fasim-export/votacion/votos.sqlite "DELETE FROM votos WHERE id=${VID};"
sqlite3 /etc/fasim-export/votacion/votos.sqlite "DELETE FROM votos WHERE nombre_norm LIKE '%prueba sistemas%';"
left=$(sqlite3 /etc/fasim-export/votacion/votos.sqlite "SELECT COUNT(*) FROM votos;")
echo "votos_restantes=$left"
test "$left" = "0"

api2=$(curl -sk "${RESOLVE[@]}" -u "${USER}:${PASS}" "https://${HOST}/votacion-resultados/datos.php")
echo "$api2" | grep -q '"total":0'

echo "TEST_OK"
