<?php
declare(strict_types=1);
/* Mi drive: editor de presentaciones (PPTist, AGPL-3.0, traducido y adaptado para FASIM). Guarda JSON limpio en el drive del usuario. */
require_once dirname(__DIR__, 3) . '/lib/drive_office.php';
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');

$u = md_usuario();
if (!$u) { header('Location: /panel/drive/'); exit; }
$cfg = null;
try {
    $cfg = md_abrir_office($u, md_base($u), (string)($_GET['r'] ?? ''), 'pres');
    $cfg['fuente'] = '/panel/assets/presentaciones/codigo-fuente-pptist-fasim.tar.gz';
} catch (Throwable $e) {
    http_response_code(404);
}
$V = '20261201q';
?><!DOCTYPE html>
<html lang="es-MX">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex,nofollow">
<title><?= md_h($cfg ? $cfg['titulo'] : 'Presentación no encontrada') ?> · Mi drive · Panel FASIM</title>
<?php if ($cfg): ?>
<link rel="stylesheet" href="/panel/assets/presentaciones/pres.css?v=<?= $V ?>">
<style>
.fp-carga{position:fixed;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;font:14px system-ui,sans-serif;color:#E11E2E}
.fp-carga i{width:36px;height:36px;border:3px solid #E11E2E;border-top-color:transparent;border-radius:50%;animation:fpg .8s linear infinite;margin-bottom:16px}
@keyframes fpg{to{transform:rotate(360deg)}}
</style>
<?php endif; ?>
</head>
<body>
<?php if (!$cfg): ?>
<p style="font:15px system-ui,sans-serif;padding:40px">No se encontró esa presentación en tu drive. <a href="/panel/drive/">Volver a Mi drive</a></p>
<?php else: ?>
<div id="app"><div class="fp-carga"><i></i>Cargando la presentación…</div></div>
<script type="application/json" id="mdPres"><?= md_json_script($cfg) ?></script>
<script type="module" src="/panel/assets/presentaciones/pres.js?v=<?= $V ?>"></script>
<noscript>Este editor necesita JavaScript.</noscript>
<?php endif; ?>
</body>
</html>
