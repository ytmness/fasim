<?php
declare(strict_types=1);
/* Mi drive: hojas de cálculo (Univer, Apache-2.0). Guarda JSON limpio en el drive del usuario; abre .xlsx/.csv sin modificarlos. */
require_once dirname(__DIR__, 3) . '/lib/drive_office.php';
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');

$u = md_usuario();
if (!$u) { header('Location: /panel/drive/'); exit; }
$cfg = null;
try {
    $cfg = md_abrir_office($u, md_base($u), (string)($_GET['r'] ?? ''), 'hoja');
} catch (Throwable $e) {
    http_response_code(404);
}
$V = '20261201p';
$sub = $cfg ? ('Mi drive' . ($cfg['carpeta'] !== '' ? ' › ' . str_replace('/', ' › ', $cfg['carpeta']) : '')) : '';
?><!DOCTYPE html>
<html lang="es-MX">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title><?= md_h($cfg ? $cfg['titulo'] : 'Hoja no encontrada') ?> · Mi drive · Panel FASIM</title>
<link rel="stylesheet" href="/panel/assets/drive-office.css?v=<?= $V ?>">
<?php if ($cfg): ?>
<link rel="stylesheet" href="/panel/assets/hojas/hojas.css?v=<?= $V ?>">
<?php endif; ?>
</head>
<body class="mh-pag">
<?php if (!$cfg): ?>
<p class="mh-404">No se encontró esa hoja de cálculo en tu drive. <a href="/panel/drive/">Volver a Mi drive</a></p>
<?php else: ?>
<header class="mh-top">
  <a class="mh-back" href="<?= md_h($cfg['volver']) ?>" title="Volver a Mi drive" aria-label="Volver a Mi drive">‹</a>
  <span class="mh-ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26"><rect x="3" y="2" width="18" height="20" rx="2.5" fill="#1E8E3E"/><path d="M7 7h10M7 11h10M7 15h10M12 7v11" stroke="#fff" stroke-width="1.6"/></svg></span>
  <div class="mh-tit">
    <input id="mhTitulo" value="<?= md_h($cfg['titulo']) ?>" maxlength="120" aria-label="Nombre de la hoja de cálculo" spellcheck="false">
    <span class="mh-sub"><?= md_h($sub) ?></span>
  </div>
  <span class="mh-estado ok" id="mhEstado" aria-live="polite">Cargando…</span>
  <div class="mh-esp"></div>
  <div class="mh-menu">
    <button type="button" class="mh-btn" data-menu="mhMenuGraf" title="Insertar gráfica con los datos seleccionados">📊<span> Gráfica</span> ▾</button>
    <div class="mh-pop" id="mhMenuGraf" hidden>
      <p class="mh-nota">Selecciona los datos con encabezados (1.ª columna = etiquetas). La gráfica se inserta como imagen.</p>
      <button type="button" data-graf="bar">Columnas</button>
      <button type="button" data-graf="barh">Barras horizontales</button>
      <button type="button" data-graf="line">Líneas</button>
      <button type="button" data-graf="area">Área</button>
      <button type="button" data-graf="pie">Pastel</button>
      <button type="button" data-graf="doughnut">Dona</button>
    </div>
  </div>
  <div class="mh-menu">
    <button type="button" class="mh-btn" data-menu="mhMenuArch" title="Descargar, exportar o imprimir">⬇<span> Descargar</span> ▾</button>
    <div class="mh-pop mh-der" id="mhMenuArch" hidden>
      <button type="button" data-acc="xlsx">Excel (.xlsx)</button>
      <button type="button" data-acc="csv">CSV (hoja actual)</button>
      <button type="button" data-acc="copia">Guardar copia .xlsx en Mi drive</button>
      <button type="button" data-acc="imprimir">Imprimir / PDF (hoja actual)</button>
    </div>
  </div>
  <button type="button" class="mh-btn mh-rojo" id="mhGuardar">Guardar</button>
</header>
<div class="mh-aviso" id="mhAviso" hidden></div>
<main class="mh-hoja" id="mhHoja"><div class="mh-carga"><i></i>Cargando la hoja de cálculo…</div></main>
<div class="mh-toast" id="mhToast" role="status"></div>
<script type="application/json" id="mdHoja"><?= md_json_script($cfg) ?></script>
<script type="module" src="/panel/assets/hojas/hojas.js?v=<?= $V ?>"></script>
<script src="/panel/assets/drive-hoja.js?v=<?= $V ?>"></script>
<?php endif; ?>
</body>
</html>
