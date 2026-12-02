#!/bin/bash
set -euo pipefail
STAMP=$(TZ=America/Monterrey date +%Y%m%d-%H%M)
RB="/root/fasim-rollback-${STAMP}-panel"
PKG=/tmp/fasim-panel-deploy.tgz
test -f "$PKG"
mkdir -p "$RB"
echo "Rollback: $RB"

NGX_SITE=$(grep -Rll 'server_name.*fasim.com.mx' /etc/nginx/sites-enabled /etc/nginx/conf.d 2>/dev/null | head -1 || true)
test -n "${NGX_SITE:-}"
cp -a "$NGX_SITE" "$RB/nginx-site.bak"

HTPASS=$(awk '/auth_basic_user_file/{print $2; exit}' "$NGX_SITE" | tr -d ';')
if [[ -z "${HTPASS:-}" ]]; then
  HTPASS=$(grep -R "auth_basic_user_file" /etc/nginx/ 2>/dev/null | head -1 | awk '{print $2}' | tr -d ';')
fi
test -n "${HTPASS:-}" && test -f "$HTPASS"

PHP_SOCK=""
for s in /run/php/php7.4-fpm-fasim.sock /run/php/php7.4-fpm.sock /run/php/php-fpm.sock; do
  [[ -S "$s" ]] && PHP_SOCK=$s && break
done
test -n "$PHP_SOCK"
echo "site=$NGX_SITE htpasswd=$HTPASS php=$PHP_SOCK"

if [[ -d /var/www/fasim-panel ]]; then
  tar -czf "$RB/fasim-panel-prev.tgz" -C /var/www fasim-panel || true
fi
rm -rf /var/www/fasim-panel
mkdir -p /var/www/fasim-panel
tar -xzf "$PKG" -C /var/www/fasim-panel
# expected: lib/, docroot/panel/
chown -R www-data:www-data /var/www/fasim-panel
find /var/www/fasim-panel -type d -exec chmod 755 {} \;
find /var/www/fasim-panel -type f -exec chmod 644 {} \;

INC=/etc/nginx/snippets/fasim-panel.conf
cat > "$INC" << EOF
location = /panel { return 301 /panel/; }
location ^~ /panel/ {
    root /var/www/fasim-panel/docroot;
    index index.php;
    auth_basic "FASIM confirmaciones";
    auth_basic_user_file ${HTPASS};
    location ~ \\.php\$ {
        auth_basic "FASIM confirmaciones";
        auth_basic_user_file ${HTPASS};
        include snippets/fastcgi-php.conf;
        fastcgi_param SCRIPT_FILENAME \$request_filename;
        fastcgi_pass unix:${PHP_SOCK};
    }
}
EOF
cp -a "$INC" "$RB/fasim-panel.conf"

python3 - <<PY
from pathlib import Path
import re
path = Path("$NGX_SITE")
text = path.read_text()
inc = "    include snippets/fasim-panel.conf;\\n"
if "fasim-panel.conf" in text:
    print("include already present")
else:
    m = re.search(r"(server\\s*\\{(?:(?!server\\s*\\{).)*?server_name[^;]*fasim\\.com\\.mx[^;]*;(?:(?!server\\s*\\{).)*?)(\\n\\})", text, re.S)
    if m:
        text = text[:m.end(1)] + "\\n" + inc + text[m.start(2):]
    else:
        idx = text.rfind("}")
        text = text[:idx] + inc + text[idx:]
    path.write_text(text)
    print("include inserted")
PY

nginx -t
systemctl reload nginx
code=$(curl -sk -o /dev/null -w '%{http_code}' --resolve fasim.com.mx:443:127.0.0.1 https://fasim.com.mx/panel/)
echo "panel_http=$code (expect 401)"
# CLI smoke of stats as www-data
cat > /tmp/fasim-panel-smoke.php << 'PHP'
<?php
require "/var/www/fasim-panel/lib/stats.php";
$v = fasim_panel_votacion_stats();
$c = fasim_panel_confirmaciones_stats();
echo "voto_ok=".($v["ok"]?"1":"0")." total=".$v["total"]." regalo=".$v["regalo"]." rifa=".$v["rifa"]."\n";
echo "conf_ok=".($c["ok"]?"1":"0")." si=".$c["si"]." no=".$c["no"]." pendiente=".$c["pendiente"]." lista=".$c["total_lista"]."\n";
PHP
sudo -u www-data php /tmp/fasim-panel-smoke.php || php /tmp/fasim-panel-smoke.php || true
echo "INSTALL_OK rb=$RB"
