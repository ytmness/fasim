<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/lib/bootstrap.php';
require_once dirname(__DIR__, 3) . '/lib/sidebar.php';
require_once dirname(__DIR__, 3) . '/lib/becas.php';
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
$now = fasim_panel_now();
?><!DOCTYPE html>
<html lang="es-MX">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Rifa de becas · Panel FASIM</title>
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="/panel/assets/panel.css?v=20261124s">
<link rel="stylesheet" href="/panel/assets/becas.css?v=20261111a">
</head>
<body>
<?php fasim_panel_shell_open('becas'); ?>
<header class="topbar">
      <button type="button" class="menu-toggle" id="menuBtn" aria-label="Abrir menú">☰</button>
      <div>
        <h1>Rifa de becas</h1>
        <p class="sub">Registros del formulario del QR · <span class="live" id="live">cargando</span></p>
      </div>
      <div class="spacer"></div>
      <a class="btn btn-rojo" href="/panel/becas/export.php">Descargar Excel</a>
    </header>
    <main class="content">
      <section class="bc-stats">
        <div class="stat accent"><p class="lbl">Total registros</p><p class="num" id="n-total">–</p></div>
        <div class="stat"><p class="lbl">Hoy</p><p class="num" id="n-hoy">–</p></div>
        <div class="stat"><p class="lbl">Empresas</p><p class="num" id="n-emp">–</p></div>
        <div class="stat"><p class="lbl">Ciudades</p><p class="num" id="n-cd">–</p></div>
      </section>
      <div class="bc-link">
        <div class="linkbox"><code id="formLink"><?= fasim_panel_h(FASIM_PANEL_BECAS_FORM) ?></code><button type="button" class="btn btn-ghost" id="copyBtn">Copiar</button></div>
        <a class="btn btn-ghost" href="<?= fasim_panel_h(FASIM_PANEL_BECAS_FORM) ?>" target="_blank" rel="noopener">Abrir formulario</a>
      </div>
      <div class="bc-tools">
        <input type="search" id="q" placeholder="Buscar nombre, empresa, celular o ciudad…" autocomplete="off">
      </div>
      <div class="card bc-table">
        <table>
          <thead><tr><th>#</th><th>Nombre</th><th>Empresa</th><th>Celular</th><th>Ciudad</th><th>Fecha y hora</th></tr></thead>
          <tbody id="tbody"><tr><td colspan="6" class="bc-empty">Cargando…</td></tr></tbody>
        </table>
      </div>
      <div class="bc-meta"><span id="meta">–</span><span>Se actualiza cada 10 s</span></div>
    </main>
  </div>
</div>
<div class="toast" id="toast"></div>
<script src="/panel/assets/becas.js?v=20261111a"></script>
<?php fasim_panel_sidebar_script(); ?>
</body>
</html>
