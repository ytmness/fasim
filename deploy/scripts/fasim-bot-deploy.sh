#!/bin/bash
set -euo pipefail
UP=/root/fasim-bot-upload
chmod 600 $UP/bot.env
RB=/root/fasim-rollback-$(date +%Y%m%d-%H%M)-bot
mkdir -p $RB && chmod 700 $RB
tar czf $RB/etc-nginx.tgz -C / etc/nginx
cp -a /etc/nginx/sites-available/fasim $RB/fasim.site
ls /etc/systemd/system | grep -i fasim > $RB/systemd-fasim-units.txt || true
cat > $RB/README.txt <<R
Rollback bot FASIM ($(date -u))
1) cp $RB/fasim.site /etc/nginx/sites-available/fasim
2) rm -f /etc/nginx/snippets/fasim-bot.conf
3) nginx -t && systemctl reload nginx
4) systemctl disable --now fasim-bot; rm -f /etc/systemd/system/fasim-bot.service; systemctl daemon-reload
Nuevos (no existian antes): /var/www/fasim-bot-encuesta, /etc/fasim-bot, /etc/fasim-export/encuesta
Respaldo completo de /etc/nginx: $RB/etc-nginx.tgz
R
echo "ROLLBACK=$RB"

id fasimbot >/dev/null 2>&1 || useradd --system --no-create-home --home-dir /var/www/fasim-bot-encuesta --shell /usr/sbin/nologin fasimbot
mkdir -p /var/www/fasim-bot-encuesta /etc/fasim-bot /etc/fasim-export/encuesta
tar xzf $UP/fasim-bot.tgz -C /var/www/fasim-bot-encuesta
install -m 600 -o fasimbot -g fasimbot $UP/bot.env /etc/fasim-bot/bot.env
chown root:fasimbot /etc/fasim-bot && chmod 750 /etc/fasim-bot
rm -f $UP/bot.env
# acceso de fasimbot a /etc/fasim-export (root:www-data 750)
if command -v setfacl >/dev/null; then setfacl -m u:fasimbot:x /etc/fasim-export; else usermod -aG www-data fasimbot; fi
chown fasimbot:www-data /etc/fasim-export/encuesta && chmod 2770 /etc/fasim-export/encuesta
cd /var/www/fasim-bot-encuesta
[ -d venv ] || python3 -m venv venv
venv/bin/pip install -q --upgrade pip >/dev/null 2>&1 || true
venv/bin/pip install -q -r requirements.txt
chown -R root:fasimbot /var/www/fasim-bot-encuesta && chmod -R g+rX,o-rwx /var/www/fasim-bot-encuesta
install -m 644 fasim-bot.service /etc/systemd/system/fasim-bot.service
systemctl daemon-reload
systemctl enable --now fasim-bot
sleep 3
systemctl is-active fasim-bot
curl -s -o /dev/null -w "health %{http_code}\n" http://127.0.0.1:8091/health
# nginx
install -m 644 fasim-bot-nginx.conf /etc/nginx/snippets/fasim-bot.conf
if ! grep -q 'snippets/fasim-bot.conf' /etc/nginx/sites-available/fasim; then
  sed -i 's#^\(\s*\)include snippets/fasim-panel.conf;#\1include snippets/fasim-panel.conf;\n\1include snippets/fasim-bot.conf;#' /etc/nginx/sites-available/fasim
fi
grep -n 'fasim-bot.conf' /etc/nginx/sites-available/fasim
if nginx -t 2>&1; then systemctl reload nginx && echo "NGINX_RELOADED"; else
  echo "NGINX_TEST_FAILED - restaurando"; cp -a $RB/fasim.site /etc/nginx/sites-available/fasim; rm -f /etc/nginx/snippets/fasim-bot.conf; nginx -t; fi
