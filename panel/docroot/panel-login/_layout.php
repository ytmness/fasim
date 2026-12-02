<?php
declare(strict_types=1);
function fasim_login_cabecera(string $titulo): void {
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
    ?><!DOCTYPE html>
<html lang="es-MX">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#E11E2E">
<title><?= fasim_zoho_h($titulo) ?> · Panel FASIM</title>
<link rel="stylesheet" href="/panel-login/login.css?v=20261201a">
</head>
<body>
<?php
    $sprite = '/var/www/fasim-panel/docroot/panel/assets/logo-sprite.svg.html';
    if (is_readable($sprite)) readfile($sprite);
    ?>
<div class="pagina">
  <aside class="hero">
    <div class="hero-in">
      <svg class="logo" viewBox="0 0 672.98 212.56" role="img" aria-label="FASIM"><use href="#logo-fasim"></use></svg>
      <h2>Panel interno</h2>
      <p>Votaciones, confirmaciones, granja, becas y calendario en un solo lugar.</p>
    </div>
    <p class="hero-pie">Federación Autónoma del Sindicalismo Independiente en México · uso exclusivo del personal</p>
  </aside>
  <main class="lado">
    <section class="tarjeta">
<?php
}

function fasim_login_pie(): void {
    ?>
    </section>
    <p class="legal">¿Problemas para entrar? Escribe al administrador del panel.</p>
  </main>
</div>
</body>
</html>
<?php
}

function fasim_login_icono_zoho(): string {
    // Ícono neutro de sobre/correo (no se usa el logotipo registrado de Zoho).
    return '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M4 7l8 6 8-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
}
