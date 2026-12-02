<?php
declare(strict_types=1);
/* Mi drive: editor de documentos (TipTap, portado del editor tipo Word de Thrive). Guarda HTML limpio en el drive del usuario. */
require_once dirname(__DIR__, 3) . '/lib/bootstrap.php';
require_once dirname(__DIR__, 3) . '/lib/sidebar.php';
require_once dirname(__DIR__, 3) . '/lib/drive.php';
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$u = md_usuario();
if (!$u) { header('Location: /panel/drive/'); exit; }
$R = (string)($_GET['r'] ?? '');
$doc = null;
try {
    $base = md_base($u);
    $abs = md_abs($base, $R, 'file');
    if (md_ext($abs) !== MD_DOC_EXT) throw new MdError('No es un documento.');
    $R = md_rel(md_segmentos($R));
    $segs = explode('/', $R);
    $nombre = array_pop($segs);
    $carpeta = md_rel($segs);
    $doc = [
        'r' => $R,
        'html' => md_html_limpio((string)file_get_contents($abs)),
        'version' => md_doc_version($abs),
        'titulo' => md_base_nombre($nombre),
        'carpeta' => $carpeta,
        'volver' => md_url($carpeta),
        'descargar' => '/panel/drive/descargar.php?' . http_build_query(['r' => $R], '', '&', PHP_QUERY_RFC3986),
    ];
    $token = md_csrf($u);
} catch (Throwable $e) {
    http_response_code(404);
}
?><!DOCTYPE html>
<html lang="es-MX">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= md_h($doc ? $doc['titulo'] : 'Documento no encontrado') ?> · Mi drive · Panel FASIM</title>
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="/panel/assets/panel.css?v=20261124s">
<link rel="stylesheet" href="/panel/assets/drive.css?v=20261201p">
<link rel="stylesheet" href="/panel/assets/drive-editor.css?v=20261201a">
</head>
<body class="md-editor-page" data-token="<?= md_h($doc ? $token : '') ?>">
<?php fasim_panel_shell_open('drive'); ?>
<header class="topbar md-ed-top">
      <button type="button" class="menu-toggle" id="menuBtn" aria-label="Abrir menú">☰</button>
      <a class="md-ed-back" href="<?= md_h($doc ? $doc['volver'] : '/panel/drive/') ?>" title="Volver a la carpeta" aria-label="Volver">‹</a>
      <div class="fa-top-tit">
        <h1 id="mdEdTitulo"><?= md_h($doc ? $doc['titulo'] : 'Documento no encontrado') ?></h1>
        <p class="sub"><?= md_h($doc ? ('Mi drive' . ($doc['carpeta'] !== '' ? ' › ' . str_replace('/', ' › ', $doc['carpeta']) : '')) : 'Mi drive') ?></p>
      </div>
      <div class="spacer"></div>
<?php if ($doc): ?>
      <span class="md-ed-estado" id="mdEdEstado" aria-live="polite">Guardado</span>
      <a class="btn btn-ghost md-ed-dl" href="<?= md_h($doc['descargar']) ?>" title="Descargar como página HTML">Descargar</a>
      <button type="button" class="btn btn-ghost" id="mdEdPrint" title="Imprimir o guardar como PDF">Imprimir / PDF</button>
      <button type="button" class="btn btn-rojo" id="mdEdGuardar">Guardar</button>
<?php endif; ?>
    </header>
    <main class="md-ed-main">
<?php if (!$doc): ?>
      <div class="content"><div class="fa-aviso err">No se encontró ese documento en tu drive. <a href="/panel/drive/">Volver a Mi drive</a></div></div>
<?php else: ?>
      <div id="mdEditor"></div>
      <script type="application/json" id="mdDoc"><?= json_encode($doc, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?php endif; ?>
    </main>
<?php fasim_panel_shell_close(); ?>
<div class="toast" id="toast"></div>
<?php if ($doc): ?>
<script src="/panel/assets/drive-editor.js?v=20261201a"></script>
<script src="/panel/assets/drive-doc.js?v=20261201a"></script>
<?php endif; ?>
<?php fasim_panel_sidebar_script(); ?>
</body>
</html>
