# FASIM — estructura, despliegue y rutas del VPS

Copia de producción, actualizada el **2 de diciembre de 2026**. El calendario web ya incluye el arreglo de ese día: borrar eventos cuyo href trae `%40` y arrastrar para cambiar la fecha (assets `?v=20261202a`).

Repositorio: https://github.com/ytmness/fasim (rama `main`).

## Árbol

```
.                          Sitio público (index.html, fonts/, img/, video/,
                           confirmacion/, confirma-tu-asistencia/)
                           En el VPS: /var/www/fasim
                           nginx: root de fasim.com.mx

panel/                     Panel unificado
  lib/                     /var/www/fasim-panel/lib
  docroot/panel/           /var/www/fasim-panel/docroot/panel
                           (archivo, calendario, drive, granja, becas, …)
  docroot/panel-login/     Login Zoho  →  /panel-login
  scripts/                 perfiles CalDAV / acceso Android
  votacion/                /var/www/fasim-votacion  (formulario público y resultados)
  becas-publico/           /var/www/fasim-becas
  confirmaciones/          /var/www/fasim-export (solo código)

bots/encuesta/             Bot de encuesta WhatsApp
                           /var/www/fasim-bot-encuesta (sin venv)

calendario/                Radicale, nginx CalDAV, fasim-caldav-ctl
                           Config en /etc/fasim-caldav (sin secretos)

correo/                    Descargador de perfiles de correo Apple
                           /var/www/fasim-correo (plantilla; sin perfiles reales)

deploy/                    Snippets nginx, pool PHP-FPM, unidades systemd,
                           scripts de despliegue, ejemplos de variables de entorno
docs/                      Esta guía
```

Cada carpeta grande trae un `ORIGEN.txt` con la ruta exacta en el VPS.

## Cómo se publica el sitio

El docroot público es `/var/www/fasim`. Para actualizar el sitio:

1. Respaldar `/var/www/fasim` (copiar, no borrar).
2. Copiar `index.html`, `fonts/`, `img/`, `video/` y las carpetas `confirmacion/` y `confirma-tu-asistencia/` al docroot.
3. No hace falta recargar nginx si solo cambian archivos estáticos.

`ABRIR-AQUI.txt` explica cómo previsualizar el sitio en local (abrir `index.html` junto a `img`, `fonts` y `video`).

## Cómo se despliega el panel

En el VPS el código vive en `/var/www/fasim-panel/` (`lib/`, `docroot/panel/`, `docroot/panel-login/`, `scripts/`). PHP 7.4, pool `fasim` (ver `deploy/php/fasim.conf`), recarga con `systemctl reload php7.4-fpm`.

Práctica usada en cambios recientes:

1. Respaldo en `/root/fasim-respaldo-<fecha-hora>-<tema>/` con un `REVERTIR.sh` que por defecto solo simula y aplica con `--ejecutar`.
2. Instalación atómica: copiar a `destino.fv2tmp`, `chown`/`chmod --reference`, `mv -f`.
3. No tocar nginx ni extraer tarboles en `/root`.
4. Confirmar al final `ls -ld /root` = `drwx------ root root`.

El nginx del dominio está en `deploy/nginx/fasim.com.mx.conf` y los snippets en `deploy/nginx/snippets/` (referencian `auth_basic_user_file`; el archivo htpasswd **no** está en git).

Login Zoho: credenciales en `/etc/fasim-panel/zoho.env` (ver `deploy/env-examples/zoho.env.example`). Lista de usuarios permitidos en `/etc/fasim-panel/zoho-usuarios.txt` (no se versiona).

## Bot de encuesta WhatsApp

- Código: `bots/encuesta/` → `/var/www/fasim-bot-encuesta/`
- Servicio: `deploy/systemd/fasim-bot.service` (gunicorn en `127.0.0.1:8091`, usuario `fasimbot`)
- Webhook: `deploy/nginx/snippets/fasim-bot.conf` (sin auth_basic; Meta debe llegar directo)
- Entorno: `/etc/fasim-bot/bot.env` — plantilla en `deploy/env-examples/bot.env.example`
- Clave interna panel↔bot: `/etc/fasim-bot-internal/internal.key` (no git)
- Crear el `venv` en el servidor con `requirements.txt` y no versionarlo

## Calendario (CalDAV + panel web)

- Cliente web: `panel/docroot/panel/calendario/` y `panel/lib/calendario.php`
- Radicale en localhost (`127.0.0.1:5232`); nginx publica `https://fasim.com.mx/caldav/`
- Config versionada: `calendario/radicale/config`
- Permisos: usar `calendario/radicale/rights.example`. El `rights` real lo genera `fasim-caldav-ctl` desde `usuarios.json` y **no** se sube (contiene las cuentas reales).
- Secretos que nunca van a git: `/etc/fasim-caldav/panel.secret`, `users.htpasswd`, `usuarios.json`, `secrets/`, `accesos/`, `downloads/`
- Plantillas: `usuarios.json.example`, `users.htpasswd.example`
- Borrar acepta hrefs CalDAV con `%40` (UID `…@fasim.com.mx`). Arrastrar un evento a otro día (vista mes o semana) usa la acción API `mover`. Assets: `calendario.js` / `calendario.css` `?v=20261202a`. Respaldo en el VPS: `/root/fasim-respaldo-20261202-1852-calendario-fix/`.

## Correo (perfiles Apple)

Código en `correo/public/` (`/var/www/fasim-correo/public`). Los `.mobileconfig` reales y `private/mapa.json` no se versionan. Ver `correo/README.txt` y `correo/mapa.json.example`.

## Variables de entorno y archivos secretos

| Qué | Dónde en el VPS | Ejemplo en el repo |
| --- | --- | --- |
| Zoho OAuth | `/etc/fasim-panel/zoho.env` | `deploy/env-examples/zoho.env.example` |
| Bot WhatsApp / OpenAI | `/etc/fasim-bot/bot.env` | `deploy/env-examples/bot.env.example` |
| Clave interna del bot | `/etc/fasim-bot-internal/internal.key` | (generar en el servidor) |
| HMAC votación / becas | `/etc/fasim-export/*/secret` | (generar en el servidor) |
| CalDAV panel.secret | `/etc/fasim-caldav/panel.secret` | — |
| htpasswd Radicale | `/etc/fasim-caldav/users.htpasswd` | `calendario/radicale/users.htpasswd.example` |
| htpasswd confirmaciones | `/etc/nginx/fasim-confirmaciones.htpasswd` | — |
| Clave HMAC de Mi Drive | datos de usuario bajo `/var/lib/…` | — |

Nunca commitear valores reales. El `.gitignore` bloquea `*.env`, `*.secret`, `*.htpasswd`, `*.clave`, `zoho.env`, `usuarios.json`, `rights`, perfiles `.mobileconfig` y bases SQLite.

## Qué no está en este repositorio (a propósito)

- Contraseñas, tokens, App Secret de Meta, `zoho.env`, `panel.secret`, htpasswd, claves HMAC, `internal.key`
- Datos de `/var/lib/fasim-panel` (Archivo, bitácora, titulares) y de `/var/lib/radicale`
- Perfiles Apple por usuario y `mapa.json` real
- `/etc/fasim-export/*.sqlite`, `invitados.json`
- WordPress de algunas rutas (`/var/www/fasim-wp`, ~307 MB, `wp-config.php` con secretos)
- Respaldos `/root/fasim-respaldo-*`, `node_modules`, `venv`, logs
- Scripts genéricos ajenos al panel (`deploy-ubuntu.sh`, setup de WP)

## Archivos grandes (con motivo)

| Archivo | Tamaño | Motivo |
| --- | --- | --- |
| `video/hero.mp4` | ~8.6 MB | Video de portada del sitio (ya estaba en el repo) |
| `video/hero.webm` | ~7.4 MB | Ídem, para navegadores que prefieren webm |
| `panel/docroot/panel/assets/hojas/hojas.js` | ~8.5 MB | Editor de hojas de Mi Drive (producción) |
| `panel/docroot/panel/assets/presentaciones/pres.js` | ~3.0 MB | Editor de presentaciones |
| `…/presentaciones/codigo-fuente-pptist-fasim.tar.gz` | ~4.2 MB | Código fuente del editor; el panel lo ofrece para descargar |

Nada de esto es un secreto; son assets del producto.

## PHP

El código del panel está escrito para **PHP 7.4** (sin `match`, `str_contains` ni nullsafe). No subir el requisito de versión sin probar en el VPS.
