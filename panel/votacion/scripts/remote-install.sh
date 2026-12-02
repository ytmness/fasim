#!/bin/bash
set -euo pipefail
STAMP=$(TZ=America/Monterrey date +%Y%m%d-%H%M)
RB="/root/fasim-rollback-${STAMP}-votacion"
PKG=/tmp/fasim-votacion-deploy.tgz
test -f "$PKG"
mkdir -p "$RB"
echo "Rollback: $RB  (Monterrey stamp)"

NGX_SITE=$(grep -Rll 'server_name.*fasim.com.mx' /etc/nginx/sites-enabled /etc/nginx/conf.d 2>/dev/null | head -1 || true)
if [[ -z "${NGX_SITE:-}" ]]; then
  NGX_SITE=$(grep -Rll 'fasim.com.mx' /etc/nginx/sites-enabled /etc/nginx/conf.d 2>/dev/null | head -1 || true)
fi
echo "Nginx site: ${NGX_SITE:-}"
test -n "${NGX_SITE:-}"
cp -a "$NGX_SITE" "$RB/nginx-site.bak"

HTPASS=$(awk '/auth_basic_user_file/{print $2; exit}' "$NGX_SITE" | tr -d ';')
if [[ -z "${HTPASS:-}" ]]; then
  HTPASS=$(grep -R "auth_basic_user_file" /etc/nginx/ 2>/dev/null | head -1 | awk '{print $2}' | tr -d ';')
fi
echo "htpasswd: ${HTPASS:-}"
test -n "${HTPASS:-}" && test -f "$HTPASS"

PHP_SOCK=""
for s in /run/php/php8.3-fpm.sock /run/php/php8.2-fpm.sock /run/php/php8.1-fpm.sock /run/php/php8.0-fpm.sock /run/php/php7.4-fpm.sock /run/php/php-fpm.sock; do
  [[ -S "$s" ]] && PHP_SOCK=$s && break
done
echo "PHP: ${PHP_SOCK:-}"
test -n "$PHP_SOCK"

# Backup previous app if any
if [[ -d /var/www/fasim-votacion ]]; then
  tar -czf "$RB/fasim-votacion-prev.tgz" -C /var/www fasim-votacion || true
fi

rm -rf /var/www/fasim-votacion
mkdir -p /var/www/fasim-votacion
tar -xzf "$PKG" -C /var/www/fasim-votacion
# Expected: lib.php, etc/, docroot/, scripts/
chown -R www-data:www-data /var/www/fasim-votacion
find /var/www/fasim-votacion -type d -exec chmod 755 {} \;
find /var/www/fasim-votacion -type f -exec chmod 644 {} \;

mkdir -p /etc/fasim-export/votacion
export DEBIAN_FRONTEND=noninteractive
php -m | grep -qi pdo_sqlite || apt-get install -y php7.4-sqlite3
command -v sqlite3 >/dev/null || apt-get install -y sqlite3
php /var/www/fasim-votacion/scripts/init-db.php
if [[ ! -f /etc/fasim-export/votacion/secret ]]; then
  openssl rand -hex 32 > /etc/fasim-export/votacion/secret
fi
chown -R root:www-data /etc/fasim-export/votacion
chmod 770 /etc/fasim-export/votacion
chmod 660 /etc/fasim-export/votacion/votos.sqlite
chmod 640 /etc/fasim-export/votacion/secret

INC=/etc/nginx/snippets/fasim-votacion.conf
cat > "$INC" << EOF
location = /votacion { return 301 /votacion/; }
location ^~ /votacion/ {
    root /var/www/fasim-votacion/docroot;
    index index.php;
    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_param SCRIPT_FILENAME \$request_filename;
        fastcgi_pass unix:${PHP_SOCK};
    }
}
location = /votacion-resultados { return 301 /votacion-resultados/; }
location ^~ /votacion-resultados/ {
    root /var/www/fasim-votacion/docroot;
    index index.html;
    auth_basic "FASIM confirmaciones";
    auth_basic_user_file ${HTPASS};
    location ~ \.php\$ {
        auth_basic "FASIM confirmaciones";
        auth_basic_user_file ${HTPASS};
        include snippets/fastcgi-php.conf;
        fastcgi_param SCRIPT_FILENAME \$request_filename;
        fastcgi_pass unix:${PHP_SOCK};
    }
}
EOF
cp -a "$INC" "$RB/fasim-votacion.conf"

python3 - <<PY
from pathlib import Path
path = Path("$NGX_SITE")
text = path.read_text()
inc = "    include snippets/fasim-votacion.conf;\\n"
if "fasim-votacion.conf" in text:
    print("include already present")
else:
    # Insert before the closing brace of the server block that mentions fasim.com.mx
    import re
    m = re.search(r"(server\\s*\\{(?:(?!server\\s*\\{).)*?server_name[^;]*fasim\\.com\\.mx[^;]*;(?:(?!server\\s*\\{).)*?)(\\n\\})", text, re.S)
    if m:
        text = text[:m.end(1)] + "\\n" + inc + text[m.start(2):]
    else:
        idx = text.rfind("}")
        text = text[:idx] + inc + text[idx:]
    path.write_text(text)
    print("include inserted into", path)
PY

nginx -t
systemctl reload nginx

echo "=== HTTP checks (local) ==="
# Prefer curl to public host via localhost
code_form=$(curl -sk -o /dev/null -w '%{http_code}' --resolve fasim.com.mx:443:127.0.0.1 https://fasim.com.mx/votacion/ || echo fail)
code_panel=$(curl -sk -o /dev/null -w '%{http_code}' --resolve fasim.com.mx:443:127.0.0.1 https://fasim.com.mx/votacion-resultados/ || echo fail)
echo "form=$code_form panel=$code_panel (panel should be 401)"

echo "INSTALL_OK rb=$RB"
