<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/lib/bootstrap.php';
require_once dirname(__DIR__, 3) . '/lib/sidebar.php';
require_once dirname(__DIR__, 3) . '/lib/archivo.php';
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$yo = fa_identidad();
$empresas = fa_estructura()['empresas'];
$E = (string)($_GET['e'] ?? '');
$emp = $E !== '' ? fa_empresa($E) : null;
if (!$emp) $E = '';
$hoy = fa_ahora();
$A = (int)($_GET['a'] ?? $hoy->format('Y'));
if ($A < 2000 || $A > 2100) $A = (int)$hoy->format('Y');
$tipos = fa_tipos_evento();
$puede = $emp ? fa_puede_editar($E) : false;
$token = $yo['correo'] !== '' ? fa_csrf() : '';
$meses = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

$nombresEmp = [];
$nombresPlanta = [];
foreach ($empresas as $x) {
    $nombresEmp[$x['slug']] = $x['nombre'];
    /* Eventos de antes de la estructura v2 pueden traer planta: se muestra su nombre anterior. */
    foreach ((array)($x['plantas_v1'] ?? []) as $p) if (is_array($p) && isset($p['slug'])) $nombresPlanta[$x['slug'] . '/' . $p['slug']] = (string)($p['nombre'] ?? $p['slug']);
}

$eventos = [];
foreach (fa_eventos() as $ev) {
    if (!empty($ev['borrado']) || substr($ev['fecha'], 0, 4) !== (string)$A) continue;
    if ($E !== '' && $ev['empresa'] !== $E) continue;
    $ev['fuente'] = 'archivo';
    $eventos[] = $ev;
}
$compartido = ['ok' => true, 'error' => '', 'eventos' => []];
foreach ($E !== '' ? [$emp] : $empresas as $x) {
    $c = fa_eventos_compartidos($x, $A);
    if (!$c['ok']) { $compartido = $c; break; }
    foreach ($c['eventos'] as $ev) { $ev['empresa'] = $x['slug']; $ev['planta'] = ''; $eventos[] = $ev; }
}
usort($eventos, function ($a, $b) { return strcmp($a['fecha'], $b['fecha']); });
$porMes = array_fill(1, 12, []);
foreach ($eventos as $ev) $porMes[(int)substr($ev['fecha'], 5, 2)][] = $ev;
$conteo = array_fill_keys(array_keys($tipos), 0);
foreach ($eventos as $ev) $conteo[$ev['tipo']] = ($conteo[$ev['tipo']] ?? 0) + 1;
?><!DOCTYPE html>
<html lang="es-MX">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Calendario por empresa · Panel FASIM</title>
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="/panel/assets/panel.css?v=20261124s">
<link rel="stylesheet" href="/panel/assets/archivo.css?v=20261202q">
</head>
<body data-token="<?= fa_h($token) ?>">
<?php fasim_panel_shell_open('archivo-cal'); ?>
<header class="topbar">
      <button type="button" class="menu-toggle" id="menuBtn" aria-label="Abrir menú">☰</button>
      <div class="fa-top-tit">
        <h1>Calendario por empresa</h1>
        <p class="sub">Contratos, revisiones salariales e integrales, PTU y reglamentos del año</p>
      </div>
      <div class="spacer"></div>
      <a class="btn btn-ghost" href="/panel/calendario/">Calendario compartido</a>
    </header>
    <main class="content fa">
      <section class="fa-filtros">
        <div class="fa-tabs">
          <a class="<?= $E === '' ? 'on' : '' ?>" href="?<?= fa_h(http_build_query(['a' => $A])) ?>">Todas</a>
          <?php foreach ($empresas as $x): ?><a class="<?= $E === $x['slug'] ? 'on' : '' ?>" href="?<?= fa_h(http_build_query(['e' => $x['slug'], 'a' => $A])) ?>"><?= fa_h($x['nombre']) ?></a><?php endforeach; ?>
        </div>
        <div class="fa-anionav">
          <a class="btn btn-ghost" href="?<?= fa_h(http_build_query(array_filter(['e' => $E, 'a' => $A - 1]))) ?>" aria-label="Año anterior">‹</a>
          <strong><?= $A ?></strong>
          <a class="btn btn-ghost" href="?<?= fa_h(http_build_query(array_filter(['e' => $E, 'a' => $A + 1]))) ?>" aria-label="Año siguiente">›</a>
        </div>
      </section>

      <?php if ($emp): $t = fa_titular($E); ?>
      <section class="fa-titular">
        <div>
          <p class="eyebrow"><?= fa_h($emp['nombre']) ?> · <?= $A ?></p>
          <h2><?= $t ? 'Titular: ' . fa_h($t['nombre'] ?: $t['correo']) : 'Sin titular asignado' ?></h2>
          <p class="desc"><a href="/panel/archivo/?<?= fa_h(http_build_query(['e' => $E])) ?>">Ver documentos de <?= fa_h($emp['nombre']) ?> →</a></p>
        </div>
      </section>
      <?php endif; ?>

      <section class="fa-leyenda">
        <?php foreach ($tipos as $k => $n): ?><span class="fa-tipo t-<?= fa_h($k) ?>"><?= fa_h($n) ?> <b><?= (int)$conteo[$k] ?></b></span><?php endforeach; ?>
      </section>
      <?php if (!$compartido['ok']): ?><div class="fa-aviso"><?= fa_h($compartido['error']) ?> Se muestran sólo los eventos del Archivo.</div><?php endif; ?>

      <section class="fa-meses">
        <?php foreach ($porMes as $m => $evs): ?>
          <article class="fa-mes<?= ($A === (int)$hoy->format('Y') && $m === (int)$hoy->format('n')) ? ' hoy' : '' ?>">
            <h3><?= fa_h($meses[$m - 1]) ?></h3>
            <?php foreach ($evs as $ev): ?>
              <div class="fa-ev t-<?= fa_h($ev['tipo']) ?>">
                <span class="dia"><?= (int)substr($ev['fecha'], 8, 2) ?></span>
                <div>
                  <strong><?= fa_h($ev['titulo']) ?></strong>
                  <small><?= $E === '' ? fa_h($nombresEmp[$ev['empresa']] ?? $ev['empresa']) . ' · ' : '' ?><?= ($ev['planta'] ?? '') !== '' ? fa_h($nombresPlanta[$ev['empresa'] . '/' . $ev['planta']] ?? $ev['planta']) . ' · ' : '' ?><?= fa_h($tipos[$ev['tipo']] ?? '') ?><?= $ev['fuente'] === 'compartido' ? ' · <em>calendario compartido</em>' : '' ?></small>
                  <?php if (($ev['nota'] ?? '') !== ''): ?><small class="nota"><?= fa_h($ev['nota']) ?></small><?php endif; ?>
                </div>
                <?php if ($ev['fuente'] === 'archivo' && fa_puede_editar($ev['empresa'])): ?><button type="button" class="x" title="Quitar evento" data-evento-borrar="<?= fa_h($ev['id']) ?>" data-e="<?= fa_h($ev['empresa']) ?>">×</button><?php endif; ?>
              </div>
            <?php endforeach; ?>
            <?php if (!$evs): ?><p class="desc small">—</p><?php endif; ?>
          </article>
        <?php endforeach; ?>
      </section>

      <?php if ($emp && $puede): ?>
      <section class="card fa-form">
        <h2>Agregar evento a <?= fa_h($emp['nombre']) ?></h2>
        <form data-accion="evento_nuevo" class="fa-evform">
          <input type="hidden" name="e" value="<?= fa_h($E) ?>">
          <label>Fecha <input type="date" name="fecha" required value="<?= $A === (int)$hoy->format('Y') ? $hoy->format('Y-m-d') : $A . '-01-01' ?>"></label>
          <label>Tipo <select name="tipo"><?php foreach ($tipos as $k => $n): ?><option value="<?= fa_h($k) ?>"><?= fa_h($n) ?></option><?php endforeach; ?></select></label>
          <label class="ancho">Título <input name="titulo" maxlength="120" placeholder="Ej. Emplazamiento revisión salarial"></label>
          <label class="ancho">Nota <input name="nota" maxlength="300" placeholder="Opcional"></label>
          <button class="btn btn-rojo" type="submit">Agregar</button>
        </form>
      </section>
      <?php endif; ?>
      <p class="desc small fa-pie">Se muestran los eventos capturados aquí y, sólo de lectura, los del <a href="/panel/calendario/">calendario compartido</a> cuyo título o descripción mencionan a la empresa (o sus otros nombres). Los eventos capturados aquí no se mandan a los teléfonos.</p>
    </main>
<?php fasim_panel_shell_close(); ?>
<div class="toast" id="toast"></div>
<script src="/panel/assets/archivo.js?v=20261202q"></script>
<?php fasim_panel_sidebar_script(); ?>
</body>
</html>
