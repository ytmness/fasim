<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/lib/bootstrap.php';
require_once dirname(__DIR__, 3) . '/lib/sidebar.php';
require_once dirname(__DIR__, 3) . '/lib/drive.php';
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$u = md_usuario();
$error = '';
$vista = (string)($_GET['vista'] ?? '') === 'papelera' ? 'papelera' : 'drive';
$R = (string)($_GET['r'] ?? '');
$items = $pap = $raiz = [];
$uso = 0;
$token = '';
if ($u) {
    try {
        $base = md_base($u);
        try { md_abs($base, $R, 'dir'); } catch (MdError $e) { $error = 'Esa carpeta no existe en tu drive.'; $R = ''; }
        $R = md_rel(md_segmentos($R));
        if ($vista === 'papelera') $pap = md_papelera($u); else $items = md_listar($base, $R);
        $raiz = md_carpetas_raiz($base);
        $uso = md_uso($u);
        $token = md_csrf($u);
    } catch (Throwable $e) {
        error_log('fasim-drive index: ' . $e->getMessage());
        $error = 'No se pudo abrir tu drive. Intenta de nuevo en un momento.';
    }
}
$segs = $R === '' ? [] : explode('/', $R);
$migas = [['Mi drive', md_url('')]];
$acc = [];
foreach ($segs as $s) { $acc[] = $s; $migas[] = [$s, md_url(implode('/', $acc))]; }
if ($vista === 'papelera') $migas = [['Mi drive', md_url('')], ['Papelera', '']];
$padre = count($migas) > 1 ? $migas[count($migas) - 2][1] : md_url('');
$pct = MD_CUOTA > 0 ? min(100, $uso / MD_CUOTA * 100) : 0;
$titulo = $vista === 'papelera' ? 'Papelera' : ($segs ? end($segs) : 'Mi drive');

function md_svg(string $id, string $cls = ''): string {
    return '<svg class="' . $cls . '" aria-hidden="true" focusable="false"><use href="#' . $id . '"></use></svg>';
}
function md_item_html(array $it): string {
    $esCarpeta = $it['tipo'] === 'carpeta';
    $ruta = $it['ruta'];
    $abrir = $esCarpeta ? md_url($ruta)
        : (md_url_editor($ruta) ?? '/panel/drive/descargar.php?' . http_build_query(['r' => $ruta, 'ver' => in_array($it['ext'], ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'], true) ? '1' : null], '', '&', PHP_QUERY_RFC3986));
    $nativo = in_array($it['tipo'], ['doc', 'hoja', 'pres'], true);
    $dl = $esCarpeta ? '' : '/panel/drive/descargar.php?' . http_build_query(['r' => $ruta], '', '&', PHP_QUERY_RFC3986);
    $nombreVisible = $nativo ? md_base_nombre($it['nombre']) : $it['nombre'];
    $sub = $esCarpeta ? ($it['n'] === 0 ? 'vacía' : ($it['n'] === 1 ? '1 elemento' : $it['n'] . ' elementos')) : md_tam($it['bytes']);
    $tipo = $esCarpeta ? 'Carpeta' : $it['etiqueta'];
    $a = ' data-kind="' . ($esCarpeta ? 'folder' : ($nativo ? $it['tipo'] : 'file')) . '" data-ruta="' . md_h($ruta) . '"'
       . ' data-name="' . md_h($it['nombre']) . '" data-open="' . md_h($abrir) . '" data-dl="' . md_h($dl) . '"';
    return '<div class="fd-item ' . ($esCarpeta ? 'is-folder' : 'is-file') . '" role="button" tabindex="0" aria-label="' . md_h($nombreVisible) . '"' . $a . '>'
        . '<div class="fd-ico">' . md_svg($esCarpeta ? 'fd-folder' : $it['icono'], 'fd-svg') . '</div>'
        . '<div class="fd-name"><span>' . md_h($nombreVisible) . '</span><small class="fd-sub">' . md_h($sub) . '</small></div>'
        . '<div class="fd-col fd-tipo">' . md_h($tipo . ($esCarpeta ? '' : ' · ' . md_tam($it['bytes']))) . '</div>'
        . '<div class="fd-col fd-mod">' . md_h(md_fecha($it['mtime'])) . '</div>'
        . '<div class="fd-col fd-tit">' . md_h($esCarpeta ? $sub : '—') . '</div>'
        . '<button type="button" class="fd-more" aria-label="Más acciones" tabindex="-1">' . md_svg('i-dots') . '</button>'
        . '</div>';
}
?><!DOCTYPE html>
<html lang="es-MX" data-vista="iconos">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= md_h($titulo) ?> · Mi drive · Panel FASIM</title>
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="/panel/assets/panel.css?v=20261124s">
<link rel="stylesheet" href="/panel/assets/drive.css?v=20261201q">
<script>try{var v=localStorage.getItem('md_vista');if(v==='lista'||v==='iconos')document.documentElement.setAttribute('data-vista',v);var s=localStorage.getItem('md_lateral');if(s==='0')document.documentElement.setAttribute('data-lateral','0');}catch(e){}</script>
</head>
<body data-token="<?= md_h($token) ?>" data-max="<?= MD_MAX_BYTES ?>" data-r="<?= md_h($R) ?>" data-vista="<?= md_h($vista) ?>" data-padre="<?= md_h($padre) ?>" data-cuota="<?= MD_CUOTA ?>" data-uso="<?= (int)$uso ?>">
<?php fasim_panel_shell_open('drive'); ?>
<header class="topbar">
      <button type="button" class="menu-toggle" id="menuBtn" aria-label="Abrir menú">☰</button>
      <div class="fa-top-tit">
        <h1><?= md_h($titulo) ?></h1>
        <p class="sub">Tu espacio personal · sólo tú lo ves · aparte del Archivo</p>
      </div>
      <div class="spacer"></div>
<?php if ($u): ?>
      <div class="fa-yo" title="<?= md_h($u['email']) ?>"><span><?= md_h($u['nombre']) ?></span><small>Mi drive</small></div>
<?php endif; ?>
    </header>
    <main class="content fa fd-main md-main">
      <svg class="fd-sprite" width="0" height="0" aria-hidden="true" focusable="false"><defs>
        <linearGradient id="fdgA" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#C9192A"/><stop offset="1" stop-color="#B8121F"/></linearGradient>
        <linearGradient id="fdgB" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#E9323F"/><stop offset="1" stop-color="#E11E2E"/></linearGradient>
        <linearGradient id="fdgP" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#eceef1"/></linearGradient>
        <symbol id="fd-folder" viewBox="0 0 96 80">
          <path d="M6 14a6 6 0 0 1 6-6h21.2a6 6 0 0 1 4.5 2l4.6 5.2a2 2 0 0 0 1.5.7H84a6 6 0 0 1 6 6v46a6 6 0 0 1-6 6H12a6 6 0 0 1-6-6z" fill="url(#fdgA)"/>
          <path d="M6 28a6 6 0 0 1 6-6h72a6 6 0 0 1 6 6v40a6 6 0 0 1-6 6H12a6 6 0 0 1-6-6z" fill="url(#fdgB)"/>
          <path d="M12.5 22.5h71a5.5 5.5 0 0 1 5.5 5.5" fill="none" stroke="#fff" stroke-opacity=".55" stroke-width="1.2"/>
        </symbol>
        <symbol id="fd-pdf" viewBox="0 0 64 80"><path d="M8 4a4 4 0 0 1 4-4h28l16 16v60a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4z" fill="url(#fdgP)" stroke="#c9ced6"/><path d="M40 0v12a4 4 0 0 0 4 4h12z" fill="#dfe3e9" stroke="#c9ced6"/><rect x="8" y="42" width="40" height="18" rx="3" fill="#d93a3a"/><text x="28" y="55.2" text-anchor="middle" font-family="Inter,Arial,sans-serif" font-weight="700" font-size="11" fill="#fff">PDF</text></symbol>
        <symbol id="fd-doc" viewBox="0 0 64 80"><path d="M8 4a4 4 0 0 1 4-4h28l16 16v60a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4z" fill="url(#fdgP)" stroke="#c9ced6"/><path d="M40 0v12a4 4 0 0 0 4 4h12z" fill="#dfe3e9" stroke="#c9ced6"/><rect x="8" y="42" width="40" height="18" rx="3" fill="#2b6cc4"/><text x="28" y="55.2" text-anchor="middle" font-family="Inter,Arial,sans-serif" font-weight="700" font-size="11" fill="#fff">DOC</text></symbol>
        <symbol id="fd-xls" viewBox="0 0 64 80"><path d="M8 4a4 4 0 0 1 4-4h28l16 16v60a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4z" fill="url(#fdgP)" stroke="#c9ced6"/><path d="M40 0v12a4 4 0 0 0 4 4h12z" fill="#dfe3e9" stroke="#c9ced6"/><rect x="8" y="42" width="40" height="18" rx="3" fill="#1f8a4c"/><text x="28" y="55.2" text-anchor="middle" font-family="Inter,Arial,sans-serif" font-weight="700" font-size="11" fill="#fff">XLS</text></symbol>
        <symbol id="fd-img" viewBox="0 0 64 80"><path d="M8 4a4 4 0 0 1 4-4h28l16 16v60a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4z" fill="url(#fdgP)" stroke="#c9ced6"/><path d="M40 0v12a4 4 0 0 0 4 4h12z" fill="#dfe3e9" stroke="#c9ced6"/><rect x="14" y="30" width="36" height="30" rx="3" fill="#cfe8fb"/><circle cx="25" cy="39" r="4" fill="#fff"/><path d="M14 56l12-12 8 8 6-6 10 10v4a3 3 0 0 1-3 3H17a3 3 0 0 1-3-3z" fill="#5aa6e8"/></symbol>
        <symbol id="fd-file" viewBox="0 0 64 80"><path d="M8 4a4 4 0 0 1 4-4h28l16 16v60a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4z" fill="url(#fdgP)" stroke="#c9ced6"/><path d="M40 0v12a4 4 0 0 0 4 4h12z" fill="#dfe3e9" stroke="#c9ced6"/><path d="M16 34h32M16 42h32M16 50h20" stroke="#b6bcc6" stroke-width="2.5" stroke-linecap="round"/></symbol>
        <symbol id="i-side" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="3" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M9.5 5v14" stroke="currentColor" stroke-width="1.8"/></symbol>
        <symbol id="i-back" viewBox="0 0 24 24"><path d="M14.5 6l-6 6 6 6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="i-fwd" viewBox="0 0 24 24"><path d="M9.5 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="i-grid" viewBox="0 0 24 24"><g fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="4" width="7" height="7" rx="1.6"/><rect x="13" y="4" width="7" height="7" rx="1.6"/><rect x="4" y="13" width="7" height="7" rx="1.6"/><rect x="13" y="13" width="7" height="7" rx="1.6"/></g></symbol>
        <symbol id="i-list" viewBox="0 0 24 24"><path d="M9 7h11M9 12h11M9 17h11" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/><circle cx="5" cy="7" r="1.2" fill="currentColor"/><circle cx="5" cy="12" r="1.2" fill="currentColor"/><circle cx="5" cy="17" r="1.2" fill="currentColor"/></symbol>
        <symbol id="i-up" viewBox="0 0 24 24"><path d="M12 16V5m0 0l-4 4m4-4l4 4M5 15v3a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-3" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="i-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"/></symbol>
        <symbol id="i-dots" viewBox="0 0 24 24"><circle cx="5.5" cy="12" r="1.8" fill="currentColor"/><circle cx="12" cy="12" r="1.8" fill="currentColor"/><circle cx="18.5" cy="12" r="1.8" fill="currentColor"/></symbol>
        <symbol id="i-chev" viewBox="0 0 24 24"><path d="M9 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="i-list2" viewBox="0 0 24 24"><path d="M5 4h14a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8 9h8M8 13h8M8 17h5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></symbol>
        <symbol id="fd-fdoc" viewBox="0 0 64 80"><path d="M8 4a4 4 0 0 1 4-4h28l16 16v60a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4z" fill="url(#fdgP)" stroke="#c9ced6"/><path d="M40 0v12a4 4 0 0 0 4 4h12z" fill="#dfe3e9" stroke="#c9ced6"/><path d="M16 26h26M16 32h32M16 38h28" stroke="#b6bcc6" stroke-width="2.2" stroke-linecap="round"/><rect x="8" y="46" width="40" height="18" rx="3" fill="#E11E2E"/><text x="28" y="59.2" text-anchor="middle" font-family="Inter,Arial,sans-serif" font-weight="700" font-size="10" fill="#fff">DOC</text></symbol>
        <symbol id="fd-fsheet" viewBox="0 0 64 80"><path d="M8 4a4 4 0 0 1 4-4h28l16 16v60a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4z" fill="url(#fdgP)" stroke="#c9ced6"/><path d="M40 0v12a4 4 0 0 0 4 4h12z" fill="#dfe3e9" stroke="#c9ced6"/><path d="M15 22h34v18H15zM15 28h34M15 34h34M26 22v18M37 22v18" fill="none" stroke="#9fb8a8" stroke-width="1.6"/><rect x="8" y="46" width="40" height="18" rx="3" fill="#1E8E3E"/><text x="28" y="59.2" text-anchor="middle" font-family="Inter,Arial,sans-serif" font-weight="700" font-size="10" fill="#fff">HOJA</text></symbol>
        <symbol id="fd-fslide" viewBox="0 0 64 80"><path d="M8 4a4 4 0 0 1 4-4h28l16 16v60a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4z" fill="url(#fdgP)" stroke="#c9ced6"/><path d="M40 0v12a4 4 0 0 0 4 4h12z" fill="#dfe3e9" stroke="#c9ced6"/><rect x="15" y="22" width="34" height="19" rx="2" fill="none" stroke="#e0a77a" stroke-width="1.8"/><path d="M20 28h16M20 33h22" stroke="#e0a77a" stroke-width="1.8" stroke-linecap="round"/><rect x="8" y="46" width="40" height="18" rx="3" fill="#E8710A"/><text x="28" y="59.2" text-anchor="middle" font-family="Inter,Arial,sans-serif" font-weight="700" font-size="10" fill="#fff">DIAP</text></symbol>
        <symbol id="fd-ppt" viewBox="0 0 64 80"><path d="M8 4a4 4 0 0 1 4-4h28l16 16v60a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4z" fill="url(#fdgP)" stroke="#c9ced6"/><path d="M40 0v12a4 4 0 0 0 4 4h12z" fill="#dfe3e9" stroke="#c9ced6"/><rect x="8" y="42" width="40" height="18" rx="3" fill="#d2691e"/><text x="28" y="55.2" text-anchor="middle" font-family="Inter,Arial,sans-serif" font-weight="700" font-size="11" fill="#fff">PPT</text></symbol>
        <symbol id="fd-trash" viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="i-newdoc" viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M14 3v5h5M12 11v6M9 14h6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></symbol>
        <symbol id="i-newfolder" viewBox="0 0 24 24"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M12 10v6M9 13h6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></symbol>
        <symbol id="i-home" viewBox="0 0 24 24"><path d="M4 11l8-7 8 7v8a1 1 0 0 1-1 1h-4v-6H9v6H5a1 1 0 0 1-1-1z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></symbol>
      </defs></svg>
<?php if (!$u): ?>
      <section class="md-login">
        <?= md_svg('fd-folder', 'md-login-ico') ?>
        <h2>Mi drive es personal</h2>
        <p>Para abrir tu drive entra con tu cuenta <b>@fasim.com.mx</b> (Zoho). Cada persona ve sólo su propio drive; con la contraseña general del panel no hay drive.</p>
        <a class="btn btn-rojo" href="/panel-login/">Entrar con Zoho</a>
      </section>
<?php else: ?>
<?php if ($error !== ''): ?><div class="fa-aviso err"><?= md_h($error) ?></div><?php endif; ?>
      <section class="fd" id="fd">
        <div class="fd-toolbar">
          <button type="button" class="fd-tb" id="fdSideBtn" title="Mostrar u ocultar la barra lateral" aria-label="Barra lateral"><?= md_svg('i-side') ?></button>
          <div class="fd-navbtns">
            <button type="button" class="fd-tb" id="fdBack" title="Atrás" aria-label="Atrás"><?= md_svg('i-back') ?></button>
            <button type="button" class="fd-tb" id="fdFwd" title="Adelante" aria-label="Adelante"><?= md_svg('i-fwd') ?></button>
          </div>
          <nav class="fd-path" aria-label="Ruta">
            <?php foreach ($migas as $i => $m): ?>
              <?php if ($i) echo '<span class="sep">›</span>'; ?>
              <?php if ($m[1] !== '' && $i < count($migas) - 1): ?><a href="<?= md_h($m[1]) ?>"><?= $i === 0 ? md_svg('fd-folder', 'mini') : '' ?><?= md_h($m[0]) ?></a><?php else: ?><strong><?= $i === 0 ? md_svg('fd-folder', 'mini') : '' ?><?= md_h($m[0]) ?></strong><?php endif; ?>
            <?php endforeach; ?>
          </nav>
          <div class="fd-tools">
<?php if ($vista === 'drive'): ?>
            <button type="button" class="fd-tb txt" id="mdNuevaCarpeta" title="Nueva carpeta"><?= md_svg('i-newfolder') ?><span>Carpeta</span></button>
            <div class="fd-nuevo">
              <button type="button" class="fd-tb txt fd-nuevo-btn" id="mdNuevo" title="Crear documento, hoja de cálculo o presentación" aria-haspopup="true" aria-expanded="false"><?= md_svg('i-plus') ?><span>Nuevo</span></button>
              <div class="fd-nuevo-pop" id="mdNuevoPop" role="menu" hidden>
                <button type="button" role="menuitem" data-nuevo="doc"><?= md_svg('fd-fdoc', 'nv') ?><span><b>Documento</b><small>Texto con formato, como Word</small></span></button>
                <button type="button" role="menuitem" data-nuevo="hoja"><?= md_svg('fd-fsheet', 'nv') ?><span><b>Hoja de cálculo</b><small>Fórmulas, filtros y gráficas, como Excel</small></span></button>
                <button type="button" role="menuitem" data-nuevo="pres"><?= md_svg('fd-fslide', 'nv') ?><span><b>Presentación</b><small>Diapositivas, como PowerPoint</small></span></button>
              </div>
            </div>
            <button type="button" class="fd-tb txt" id="mdSubir" title="Subir archivos"><?= md_svg('i-up') ?><span>Subir</span></button>
<?php endif; ?>
            <div class="fd-seg" role="group" aria-label="Vista">
              <button type="button" class="fd-tb" data-vista="iconos" title="Ver como íconos" aria-label="Íconos"><?= md_svg('i-grid') ?></button>
              <button type="button" class="fd-tb" data-vista="lista" title="Ver como lista" aria-label="Lista"><?= md_svg('i-list') ?></button>
            </div>
          </div>
        </div>
        <div class="fd-body">
          <aside class="fd-side" id="fdSide" aria-label="Lugares">
            <p class="fd-side-h">Mi drive</p>
            <ul class="fd-tree">
              <li><div class="row<?= $vista === 'drive' && $R === '' ? ' cur' : '' ?>"><span class="chev ph"></span><a href="<?= md_h(md_url('')) ?>" data-drop-ruta=""><?= md_svg('fd-folder', 'mini') ?>Inicio</a></div></li>
<?php foreach ($raiz as $c): ?>
              <li><div class="row<?= $vista === 'drive' && ($R === $c || strpos($R, $c . '/') === 0) ? ' cur' : '' ?>"><span class="chev ph"></span><a href="<?= md_h(md_url($c)) ?>" data-drop-ruta="<?= md_h($c) ?>"><?= md_svg('fd-folder', 'mini') ?><?= md_h($c) ?></a></div></li>
<?php endforeach; ?>
            </ul>
            <p class="fd-side-h">Otros</p>
            <ul class="fd-tree">
              <li><div class="row<?= $vista === 'papelera' ? ' cur' : '' ?>"><span class="chev ph"></span><a href="<?= md_h(md_url('', ['vista' => 'papelera'])) ?>"><?= md_svg('fd-trash', 'mini md-trash') ?>Papelera</a></div></li>
            </ul>
            <div class="md-cuota" title="<?= md_h(md_tam($uso)) ?> de <?= md_h(md_tam(MD_CUOTA)) ?>">
              <p class="fd-side-h">Espacio</p>
              <div class="md-barra<?= $pct >= 90 ? ' alto' : '' ?>"><i style="width:<?= number_format(max($pct, $uso > 0 ? 0.8 : 0), 2, '.', '') ?>%"></i></div>
              <small><b id="mdUsoTxt"><?= md_h(md_tam($uso)) ?></b> de <?= md_h(md_tam(MD_CUOTA)) ?> usados</small>
            </div>
          </aside>
          <div class="fd-scrim" id="fdScrim"></div>
          <div class="fd-view" id="fdView">
<?php if ($vista === 'papelera'): ?>
            <div class="fd-info"><strong>Papelera</strong><span>Lo que mandas aquí sigue ocupando espacio hasta que lo elimines para siempre. Puedes restaurarlo a su carpeta.</span></div>
<?php if (!$pap): ?>
            <div class="fd-vacio"><?= md_svg('fd-trash', 'big md-trash-big') ?><p><b>La papelera está vacía.</b></p></div>
<?php else: ?>
            <div class="md-pap">
<?php foreach ($pap as $p): ?>
              <div class="md-pap-row" data-marca="<?= md_h($p['marca']) ?>" data-name="<?= md_h($p['nombre']) ?>">
                <span class="md-pap-ico"><?= md_svg($p['icono'], 'fd-svg') ?></span>
                <span class="md-pap-n"><b><?= md_h($p['tipo'] === 'archivo' && md_es_nativo($p['nombre']) ? md_base_nombre($p['nombre']) : $p['nombre']) ?></b><small>De: <?= md_h($p['origen'] === '' ? 'Mi drive' : 'Mi drive › ' . str_replace('/', ' › ', $p['origen'])) ?> · <?= md_h(md_tam($p['bytes'])) ?> · <?= md_h(md_fecha($p['mtime'])) ?></small></span>
                <button type="button" class="btn btn-ghost md-restaurar">Restaurar</button>
                <button type="button" class="btn md-eliminar">Eliminar</button>
              </div>
<?php endforeach; ?>
            </div>
<?php endif; ?>
<?php else: ?>
            <div class="fd-listhead"><span></span><span>Nombre</span><span>Tipo</span><span>Modificado</span><span>Contenido</span><span></span></div>
<?php if (!$items): ?>
            <div class="fd-vacio" id="mdVacio"><?= md_svg('fd-folder', 'big') ?><p><b><?= $R === '' ? 'Tu drive está vacío.' : 'Esta carpeta está vacía.' ?></b></p><p class="small">Arrastra archivos aquí, o usa <b>Subir</b>, <b>Carpeta</b> o <b>Nuevo</b> (documento, hoja de cálculo o presentación).</p></div>
<?php endif; ?>
            <div class="fd-items" id="fdItems">
<?php foreach ($items as $it) echo '              ' . md_item_html($it) . "\n"; ?>
            </div>
<?php endif; ?>
          </div>
        </div>
        <div class="fd-status"><span><?= $vista === 'papelera' ? count($pap) . ' en la papelera' : (count($items) === 1 ? '1 elemento' : count($items) . ' elementos') ?></span><span class="fd-status-r md-status-uso"><?= md_h(md_tam($uso)) ?> de <?= md_h(md_tam(MD_CUOTA)) ?> · privado</span></div>
        <input type="file" id="mdFile" multiple hidden accept="<?= md_h(md_accept_attr()) ?>">
      </section>
<?php endif; ?>
    </main>

<dialog class="fd-dlg" id="dlgGen">
  <form method="dialog" class="fd-form" id="dlgGenForm">
    <div class="fd-dlg-h"><h2 id="dlgGenT"></h2><button type="button" class="fd-x" data-cerrar aria-label="Cerrar">×</button></div>
    <div class="fd-dlg-b">
      <p class="desc" id="dlgGenP"></p>
      <label id="dlgGenL" hidden><input id="dlgGenI" maxlength="100" autocomplete="off"></label>
      <div class="fd-dlg-f"><button type="button" class="btn btn-ghost" data-cerrar>Cancelar</button><button type="submit" class="btn btn-rojo" id="dlgGenOk">Aceptar</button></div>
    </div>
  </form>
</dialog>
<div class="fd-menu" id="fdMenu" role="menu" hidden></div>
<?php fasim_panel_shell_close(); ?>
<div class="toast" id="toast"></div>
<script src="/panel/assets/drive.js?v=20261201p-sl"></script>
<?php fasim_panel_sidebar_script(); ?>
</body>
</html>
