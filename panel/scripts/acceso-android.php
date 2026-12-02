<?php
declare(strict_types=1);
$lib = dirname(__DIR__) . '/lib';
require_once $lib . '/calendario.php';

function fasim_acc_h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fasim_acc_404(string $msg = 'Enlace no válido. Pida uno nuevo en el panel (Calendario, Personas y accesos).'): void {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: private, no-store');
    $h = fasim_acc_h($msg);
    echo "<!doctype html><html lang='es'><head><meta charset='utf-8'><meta name='viewport' content='width=device-width, initial-scale=1'><meta name='robots' content='noindex,nofollow'><title>Enlace no válido</title></head><body style='font-family:system-ui,sans-serif;padding:24px'><p>{$h}</p></body></html>\n";
    exit;
}

$uri = (string)($_SERVER['REQUEST_URI'] ?? '');
if (!preg_match('~^/calendario-acceso/([a-f0-9]{32,64})(?:\.mobileconfig)?(?:\?.*)?$~', $uri, $m)) {
    fasim_acc_404();
}
$token = $m[1];
$quierePerfil = (bool)preg_match('~\.mobileconfig(?:\?.*)?$~', $uri) || (string)($_GET['perfil'] ?? '') === '1';

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'HEAD') {
    try {
        fasim_cal_ctl(['stat-acceso', $token]);
        header('Content-Type: ' . ($quierePerfil ? 'application/x-apple-aspen-config' : 'text/html; charset=utf-8'));
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: private, no-store');
        exit;
    } catch (Throwable $e) {
        http_response_code(404);
        header('X-Robots-Tag: noindex, nofollow');
        exit;
    }
}

try {
    $r = fasim_cal_ctl(['stat-acceso', $token]);
} catch (Throwable $e) {
    fasim_acc_404();
}

if ($quierePerfil) {
    if (!preg_match('/^OK valid=1 user=([a-z][a-z0-9._-]{1,31})\s*$/m', $r['text'], $um)) {
        fasim_acc_404();
    }
    $user = $um[1];
    try {
        $mc = fasim_cal_ctl(['mobileconfig', $user]);
        $xml = fasim_cal_plist_puro($mc['text']);
        $fn = 'FASIM-calendario-' . $user . '.mobileconfig';
        fasim_cal_enviar_mobileconfig($xml, $fn);
    } catch (Throwable $e) {
        error_log('fasim-calendario acceso android perfil: fallo al generar (sin detalle de secretos)');
        fasim_acc_404('No se pudo generar el perfil de iPhone. Pida uno nuevo en el panel.');
    }
}

try {
    $datos = fasim_cal_ctl(['emit-acceso', $token]);
    $info = fasim_cal_parse_acceso($datos['text']);
} catch (Throwable $e) {
    fasim_acc_404();
}

$user = $info['user'];
$nombre = $info['nombre'];
$pw = $info['password'];
$servidor = 'https://fasim.com.mx/caldav/';
$perfilUrl = 'https://fasim.com.mx/calendario-acceso/' . $token . '.mobileconfig';

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');

$hNombre = fasim_acc_h($nombre);
$hUser = fasim_acc_h($user);
$hPw = fasim_acc_h($pw);
$hSrv = fasim_acc_h($servidor);
$hPerfil = fasim_acc_h($perfilUrl);
unset($pw, $info, $datos);
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Calendario FASIM para Android</title>
  <style>
    :root { --rojo: #E11E2E; --tinta: #1a1a1a; --suave: #5b5b5b; --fondo: #f6f3f0; --card: #fff; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: var(--fondo); color: var(--tinta); line-height: 1.45; }
    main { max-width: 32rem; margin: 0 auto; padding: 1.25rem 1rem 2.5rem; }
    .marca { color: var(--rojo); font-weight: 700; letter-spacing: .02em; font-size: .8rem; text-transform: uppercase; }
    h1 { font-size: 1.45rem; margin: .25rem 0 0.6rem; }
    .intro { color: var(--suave); margin: 0 0 1rem; }
    .card { background: var(--card); border-radius: 14px; padding: 1rem 1rem 1.1rem; box-shadow: 0 1px 4px rgba(0,0,0,.06); margin: 0 0 1rem; }
    label { display: block; font-size: .8rem; color: var(--suave); margin-bottom: .2rem; }
    .fila { display: flex; gap: .5rem; align-items: stretch; margin-bottom: .75rem; }
    .fila:last-child { margin-bottom: 0; }
    .valor { flex: 1; background: #f3f1ee; border-radius: 8px; padding: .65rem .7rem; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .95rem; word-break: break-all; }
    button.copiar { border: 0; background: var(--rojo); color: #fff; border-radius: 8px; padding: 0 .9rem; font-weight: 600; cursor: pointer; }
    button.copiar.ok { background: #1f7a3f; }
    ol { margin: .4rem 0 0; padding-left: 1.2rem; }
    li { margin: 0 0 .35rem; }
    .nota { font-size: .92rem; color: var(--suave); }
    a { color: var(--rojo); }
    .aviso { font-size: .82rem; color: var(--suave); margin-top: 1rem; }
  </style>
</head>
<body>
  <main>
    <p class="marca">FASIM</p>
    <h1>Calendario FASIM para Android</h1>
    <p class="intro">Hola<?= $hNombre !== '' ? ', ' . $hNombre : '' ?>. Estos datos son para configurar el calendario en un celular <strong>Android</strong> con la app DAVx⁵.</p>

    <div class="card">
      <div class="fila">
        <div style="flex:1">
          <label>URL del servidor</label>
          <div class="valor" id="vUrl"><?= $hSrv ?></div>
        </div>
        <button type="button" class="copiar" data-copy="vUrl">Copiar</button>
      </div>
      <div class="fila">
        <div style="flex:1">
          <label>Usuario</label>
          <div class="valor" id="vUser"><?= $hUser ?></div>
        </div>
        <button type="button" class="copiar" data-copy="vUser">Copiar</button>
      </div>
      <div class="fila">
        <div style="flex:1">
          <label>Contraseña</label>
          <div class="valor" id="vPass"><?= $hPw ?></div>
        </div>
        <button type="button" class="copiar" data-copy="vPass">Copiar</button>
      </div>
    </div>

    <div class="card">
      <strong>Pasos en Android</strong>
      <ol>
        <li>Instale <strong>DAVx⁵</strong> desde Play Store o, si la quiere gratis, desde F-Droid.</li>
        <li>Ábrala, toque el <strong>+</strong> y elija <strong>Iniciar sesión con URL y nombre de usuario</strong>.</li>
        <li>Pegue la URL, su usuario y su contraseña, y toque <strong>Iniciar sesión</strong> y luego <strong>Crear cuenta</strong>.</li>
        <li>En la pestaña <strong>CalDAV</strong>, active <strong>Federación FASIM</strong> y permita el acceso al calendario y a la batería si se lo pide.</li>
      </ol>
    </div>

    <p class="nota">Si tiene <strong>iPhone</strong>, no necesita estos datos: <a href="<?= $hPerfil ?>">descargue aquí su perfil de iPhone</a> y ábralo en Safari.</p>
    <p class="aviso">Este enlace de Android no vence. Si cree que alguien más lo vio, pida uno nuevo y el anterior dejará de servir.</p>
  </main>
  <script>
    document.querySelectorAll("button.copiar").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var el = document.getElementById(btn.getAttribute("data-copy"));
        var text = el ? (el.textContent || "").trim() : "";
        if (!text) return;
        var ok = function () { btn.textContent = "Copiado"; btn.classList.add("ok"); setTimeout(function () { btn.textContent = "Copiar"; btn.classList.remove("ok"); }, 1500); };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(ok, function () {});
        }
      });
    });
  </script>
</body>
</html>
