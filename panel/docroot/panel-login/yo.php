<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/lib/zoho_auth.php';
require_once __DIR__ . '/_layout.php';
$yo = fasim_sesion_usuario();
if (!$yo) { header('Location: /panel-login/', true, 302); exit; }
fasim_login_cabecera('Sesión iniciada');
?>
      <div class="marca-movil"><svg class="logo" viewBox="0 0 672.98 212.56" role="img" aria-label="FASIM"><use href="#logo-fasim"></use></svg></div>
      <p class="eyebrow">Sesión iniciada · prueba</p>
      <h1>Hola<?= $yo['nombre'] !== '' ? ', ' . fasim_zoho_h($yo['nombre']) : '' ?></h1>
      <dl class="datos">
        <dt>Correo</dt><dd><?= fasim_zoho_h($yo['email']) ?></dd>
        <dt>Usuario del panel</dt><dd><?= fasim_zoho_h($yo['usuario']) ?></dd>
        <dt>Rol</dt><dd><?= fasim_zoho_h($yo['rol']) ?></dd>
      </dl>
      <div class="aviso info">Modo de prueba: el panel todavía pide su contraseña actual. Cuando se apruebe, esta sesión abrirá el panel directo.</div>
      <a class="btn btn-rojo" href="/panel/">Ir al panel</a>
      <form method="post" action="/panel-login/salir.php"><button class="alterno boton-link" type="submit">Cerrar sesión</button></form>
<?php
fasim_login_pie();
