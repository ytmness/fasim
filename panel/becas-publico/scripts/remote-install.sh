#!/bin/bash
set -euo pipefail
STAMP=$(TZ=America/Monterrey date +%Y%m%d-%H%M)
RB="/root/fasim-rollback-${STAMP}-becas"
PKG=/tmp/fasim-becas-deploy.tgz
test -f "$PKG"
mkdir -p "$RB"
echo "rollback=$RB"
NGX_SITE=$(grep -Rl 'snippets/fasim-votacion.conf' /etc/nginx/sites-enabled /etc/nginx/conf.d 2>/dev/null | head -1)
NGX_REAL=$(readlink -f "$NGX_SITE")
echo "nginx_site=$NGX_REAL"
cp -a "$NGX_REAL" "$RB/nginx-site.bak"
echo "$NGX_REAL" > "$RB/nginx-site.path"
[[ -f /etc/nginx/snippets/fasim-becas.conf ]] && cp -a /etc/nginx/snippets/fasim-becas.conf "$RB/" || true
[[ -d /var/www/fasim-becas ]] && tar -czf "$RB/fasim-becas-prev.tgz" -C /var/www fasim-becas || true
[[ -d /etc/fasim-export/becas ]] && tar -czf "$RB/fasim-export-becas-prev.tgz" -C /etc/fasim-export becas || true
cat > "$RB/ROLLBACK.sh" <<RBS
#!/bin/bash
# Revierte el despliegue de becas (no borra la base de registros)
set -e
cp -a "$RB/nginx-site.bak" "$NGX_REAL"
rm -f /etc/nginx/snippets/fasim-becas.conf
nginx -t && systemctl reload nginx
rm -rf /var/www/fasim-becas
echo rollback_ok
RBS
chmod 700 "$RB/ROLLBACK.sh"

SOCK=$(grep -o 'unix:[^;]*' /etc/nginx/snippets/fasim-votacion.conf | head -1 | sed 's/unix://')
test -S "$SOCK"
POOLUSER=$(grep -l "listen *= *$SOCK" /etc/php/*/fpm/pool.d/*.conf 2>/dev/null | head -1 | xargs -r awk -F= '/^user/{gsub(/ /,"",$2);print $2}')
POOLGROUP=$(grep -l "listen *= *$SOCK" /etc/php/*/fpm/pool.d/*.conf 2>/dev/null | head -1 | xargs -r awk -F= '/^group/{gsub(/ /,"",$2);print $2}')
POOLUSER=${POOLUSER:-www-data}; POOLGROUP=${POOLGROUP:-www-data}
echo "php_sock=$SOCK pool=$POOLUSER:$POOLGROUP"
echo "votacion_db_owner=$(stat -c '%U:%G %a' /etc/fasim-export/votacion /etc/fasim-export/votacion/votos.sqlite | tr '\n' ' ')"

rm -rf /var/www/fasim-becas
mkdir -p /var/www/fasim-becas
tar -xzf "$PKG" -C /var/www/fasim-becas
chown -R www-data:www-data /var/www/fasim-becas
find /var/www/fasim-becas -type d -exec chmod 755 {} \;
find /var/www/fasim-becas -type f -exec chmod 644 {} \;
for f in $(find /var/www/fasim-becas -name '*.php'); do php -l "$f" >/dev/null; done
echo php_lint_ok

mkdir -p /etc/fasim-export/becas
php /var/www/fasim-becas/scripts/init-db.php
[[ -f /etc/fasim-export/becas/secret ]] || openssl rand -hex 32 > /etc/fasim-export/becas/secret
chown -R root:"$POOLGROUP" /etc/fasim-export/becas
chmod 770 /etc/fasim-export/becas
chmod 660 /etc/fasim-export/becas/becas.sqlite
[[ -f /etc/fasim-export/becas/becas.sqlite-wal ]] && chmod 660 /etc/fasim-export/becas/becas.sqlite-wal /etc/fasim-export/becas/becas.sqlite-shm || true
chmod 640 /etc/fasim-export/becas/secret

HTP=$(awk '/auth_basic_user_file/{print $2; exit}' /etc/nginx/snippets/fasim-votacion.conf | tr -d ';')
test -f "$HTP"
cat > /etc/nginx/snippets/fasim-becas.conf <<NG
location = /becas { return 301 /becas/; }
location ^~ /becas/ {
    root /var/www/fasim-becas/docroot;
    index index.php;
    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_param SCRIPT_FILENAME \$request_filename;
        fastcgi_pass unix:${SOCK};
    }
}
location = /becas-registros { return 301 /becas-registros/; }
location ^~ /becas-registros/ {
    root /var/www/fasim-becas/docroot;
    index index.html;
    auth_basic "FASIM confirmaciones";
    auth_basic_user_file ${HTP};
    add_header X-Robots-Tag "noindex, nofollow" always;
    location ~ \.php\$ {
        auth_basic "FASIM confirmaciones";
        auth_basic_user_file ${HTP};
        include snippets/fastcgi-php.conf;
        fastcgi_param SCRIPT_FILENAME \$request_filename;
        fastcgi_pass unix:${SOCK};
    }
}
NG
if ! grep -q 'snippets/fasim-becas.conf' "$NGX_REAL"; then
  sed -i 's#^\(\s*\)include snippets/fasim-votacion.conf;#&\n\1include snippets/fasim-becas.conf;#' "$NGX_REAL"
fi
grep -n 'fasim-becas.conf' "$NGX_REAL"
if ! nginx -t 2>&1; then
  echo "nginx -t fallo, restaurando"; cp -a "$RB/nginx-site.bak" "$NGX_REAL"; rm -f /etc/nginx/snippets/fasim-becas.conf; nginx -t; exit 1
fi
systemctl reload nginx
R=(--resolve fasim.com.mx:443:127.0.0.1)
echo "form=$(curl -sk "${R[@]}" -o /dev/null -w '%{http_code}' https://fasim.com.mx/becas/) panel_noauth=$(curl -sk "${R[@]}" -o /dev/null -w '%{http_code}' https://fasim.com.mx/becas-registros/) votacion=$(curl -sk "${R[@]}" -o /dev/null -w '%{http_code}' https://fasim.com.mx/votacion/) home=$(curl -sk "${R[@]}" -o /dev/null -w '%{http_code}' https://fasim.com.mx/)"
echo INSTALL_OK
