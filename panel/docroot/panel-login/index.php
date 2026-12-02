<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/lib/zoho_auth.php';
require_once __DIR__ . '/_layout.php';

$cfg = fasim_zoho_config();
$listo = fasim_zoho_configurado($cfg);
$yo = fasim_sesion_usuario();

$errores = [
    'estado'      => 'La sesión de inicio expiró o no es válida. Vuelve a intentarlo.',
    'cancelado'   => 'Cancelaste el inicio de sesión en Zoho.',
    'zoho'        => 'Zoho no pudo completar el inicio de sesión. Intenta de nuevo en un momento.',
    'token'       => 'No se pudo validar tu identidad con Zoho. Intenta de nuevo.',
    'dominio'     => 'Sólo se puede entrar con un correo empresarial @fasim.com.mx.',
    'verificado'  => 'Tu correo de Zoho aún no está verificado. Verifícalo y vuelve a intentar.',
    'sin-acceso'  => 'Tu correo todavía no tiene acceso al panel. Pide acceso al administrador.',
    'config'      => 'El inicio de sesión con Zoho aún no está configurado.',
];
$e = (string)($_GET['e'] ?? '');
$msg = $errores[$e] ?? '';
$correoMsg = '';
if ($e === 'sin-acceso' && isset($_SESSION['fasim_zoho_rechazado'])) {
    $correoMsg = (string)$_SESSION['fasim_zoho_rechazado'];
    unset($_SESSION['fasim_zoho_rechazado']);
}
$salio = isset($_GET['salio']);

fasim_login_cabecera('Iniciar sesión');
?>
      <div class="marca-movil"><svg class="logo" viewBox="0 0 672.98 212.56" role="img" aria-label="FASIM"><use href="#logo-fasim"></use></svg></div>
      <p class="eyebrow">Panel FASIM</p>
      <h1>Bienvenido</h1>
      <p class="sub">Entra con tu correo empresarial <strong>@fasim.com.mx</strong>.</p>

      <?php if ($salio): ?>
        <div class="aviso ok" role="status">Cerraste sesión correctamente.</div>
      <?php endif; ?>
      <?php if ($msg !== ''): ?>
        <div class="aviso <?= $e === 'sin-acceso' ? 'info' : 'error' ?>" role="alert">
          <?= fasim_zoho_h($msg) ?>
          <?php if ($correoMsg !== ''): ?><br><small>Correo: <?= fasim_zoho_h($correoMsg) ?></small><?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($yo): ?>
        <div class="aviso ok">Ya tienes sesión como <strong><?= fasim_zoho_h($yo['email']) ?></strong>.</div>
        <a class="btn btn-rojo" href="/panel-login/yo.php">Continuar</a>
      <?php elseif ($listo): ?>
        <a class="btn btn-zoho" href="/panel-login/entrar.php"><?= fasim_login_icono_zoho() ?><span>Iniciar sesión con Zoho</span></a>
      <?php else: ?>
        <span class="btn btn-zoho deshabilitado" aria-disabled="true"><?= fasim_login_icono_zoho() ?><span>Iniciar sesión con Zoho</span></span>
        <p class="pendiente">Configuración pendiente: falta registrar la app en Zoho.</p>
      <?php endif; ?>

      <div class="separador"><span>o</span></div>
      <form method="post" action="/panel/entrar-con-contrasena.php">
        <button class="alterno boton-link" type="submit">Entrar con usuario y contraseña</button>
      </form>
<?php
fasim_login_pie();
