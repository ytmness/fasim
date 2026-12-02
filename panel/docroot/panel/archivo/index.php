<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/lib/bootstrap.php';
require_once dirname(__DIR__, 3) . '/lib/sidebar.php';
require_once dirname(__DIR__, 3) . '/lib/archivo.php';
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$yo = fa_identidad();
$E = (string)($_GET['e'] ?? '');
$C = trim((string)($_GET['c'] ?? ''), '/');
$vista = (string)($_GET['vista'] ?? '');
$error = '';
$emp = null; $nodo = null;
if ($E !== '') {
    $emp = fa_empresa($E);
    if (!$emp) { $error = 'Esa empresa no existe.'; $E = ''; $C = ''; }
}
if ($emp) {
    fa_preparar_empresa($E);
    $emp = fa_empresa($E) ?: $emp; /* refresca tras migrar antecedentes opcionales */
    $C = fa_c_alias_legacy($C);
    try { $nodo = fa_nodo($E, $C, $emp); }
    catch (Throwable $ex) { $error = 'Esa carpeta no existe (o ya no está en este lugar).'; $C = ''; $nodo = fa_nodo($E, '', $emp); }
}
if (!$emp) $C = '';

$puede = $emp ? fa_puede_editar($emp['slug']) : $yo['admin'];
$titular = $emp ? fa_titular($emp['slug']) : null;
$titNombre = function (?array $t): string { return $t ? ($t['nombre'] !== '' ? $t['nombre'] : $t['correo']) : ''; };
$anioActual = fa_anio_actual();
$tiposT = fa_tipos_tramite();
$secs = fa_secciones();

function fa_url(array $q): string {
    $q = array_filter($q, function ($v) { return $v !== '' && $v !== 0 && $v !== null; });
    return '/panel/archivo/' . ($q ? '?' . http_build_query($q) : '');
}
function fa_curl(string $e, string $c = ''): string { return fa_url(['e' => $e, 'c' => $c]); }
function fa_cj(string $c, string $k): string { return $c === '' ? $k : $c . '/' . $k; }

/* Nivel actual */
if (!$emp && $vista === 'papelera' && !empty($yo['admin'])) $nivel = 'papelera-global';
elseif (!$emp && $vista === 'checklists') $nivel = 'checklists';
elseif (!$emp) $nivel = 'root';
elseif ($vista === 'papelera' || $vista === 'bitacora') $nivel = $vista;
else $nivel = $nodo['tipo'];            // raiz | seccion | sub | anio | asub | tramite | tsub | extra
$esCarpetaDocs = $nodo && !in_array($nivel, ['papelera', 'bitacora'], true) && $nodo['archivos'];

/* Migas */
$migas = [['Archivo', fa_url([])]];
if ($nivel === 'checklists') $migas[] = ['Requisitos de trámites', ''];
if ($emp) {
    $migas[] = [$emp['nombre'], fa_curl($E)];
    if (!in_array($nivel, ['papelera', 'bitacora'], true)) foreach ($nodo['migas'] as [$nom, $cc]) $migas[] = [$nom, fa_curl($E, $cc)];
}
if ($vista === 'papelera' && $emp) $migas[] = ['Papelera', ''];
if ($vista === 'bitacora' && $emp) $migas[] = ['Bitácora', ''];

$titulo = $emp ? $emp['nombre'] : ($nivel === 'checklists' ? 'Requisitos de trámites' : 'Archivo');
$token = $yo['correo'] !== '' ? fa_csrf() : '';
$padreUrl = count($migas) > 1 ? $migas[count($migas) - 2][1] : fa_url([]);

/* ---------- Íconos y elementos ---------- */
function fa_ico_ext(string $ext): string {
    if ($ext === 'pdf') return 'fd-pdf';
    if ($ext === 'doc' || $ext === 'docx') return 'fd-doc';
    if ($ext === 'xls' || $ext === 'xlsx' || $ext === 'csv') return 'fd-xls';
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif'], true)) return 'fd-img';
    return 'fd-file';
}
function fa_svg(string $id, string $cls = ''): string {
    return '<svg class="' . $cls . '" aria-hidden="true" focusable="false"><use href="#' . $id . '"></use></svg>';
}
function fa_drop_attrs(array $d): string {
    $ok = !empty($d['ok']);
    return ' data-drop="' . ($ok ? 'ok' : 'no') . '"'
        . ' data-drop-aviso="' . fa_h((string)($d['aviso'] ?? '')) . '"'
        . ' data-e="' . fa_h((string)($d['e'] ?? '')) . '" data-c="' . fa_h((string)($d['c'] ?? '')) . '"'
        . ' data-puede-editar="' . (!empty($d['puede']) ? '1' : '0') . '"';
}
/* ¿Se pueden soltar documentos en la carpeta (e, c) de tipo $tipo? */
function fa_drop_meta(string $tipo, string $e, string $c = '', string $seccion = ''): array {
    $puede = $e !== '' && fa_puede_editar($e);
    $base = ['e' => $e, 'c' => $c, 'puede' => $puede];
    $secs = fa_secciones();
    if (in_array($tipo, ['sub', 'tsub', 'asub', 'extra'], true) || ($tipo === 'seccion' && !empty($secs[$seccion]['archivos']))) {
        return $base + ['ok' => true, 'aviso' => ''];
    }
    $avisos = [
        'empresa' => 'No se suben documentos en la raíz de la empresa. Abre una sección (por ejemplo «5. Minutas y oficios») y suelta el archivo ahí.',
        'seccion' => $seccion === '2-contratos'
            ? 'En «Contratos / Revisiones» primero abre el año; ahí están Resoluciones, Fotografías, Constancia y Documentos de consultas, y también los trámites.'
            : 'Esta sección no guarda documentos en su raíz. Ábrela y suelta el archivo en una de sus subcarpetas.',
        'anio' => 'Suelta el archivo en una subcarpeta del año (Resoluciones, Fotografías, Constancia o Documentos de consultas) o dentro de un trámite.',
        'tramite' => 'Suelta el archivo en una de las subcarpetas del trámite, o usa «Subir» en la fila del requisito.',
    ];
    return $base + ['ok' => false, 'aviso' => $avisos[$tipo] ?? 'Esta carpeta no admite documentos.'];
}
function fa_item_html(array $it): string {
    $a = ' data-kind="' . fa_h($it['kind']) . '" data-name="' . fa_h($it['name']) . '" data-open="' . fa_h($it['open']) . '"';
    if ($it['kind'] === 'file') {
        $a .= ' data-file="' . fa_h($it['file']) . '" data-dl="' . fa_h($it['dl']) . '" data-ver="' . ($it['ver'] ? '1' : '0') . '"';
    }
    if ($it['kind'] === 'folder') {
        $a .= ' data-tipo-carpeta="' . fa_h((string)($it['tipo_carpeta'] ?? '')) . '"';
        if (isset($it['c'])) $a .= ' data-c="' . fa_h((string)$it['c']) . '"';
        if (!empty($it['tipo_carpeta']) && $it['tipo_carpeta'] === 'extra') $a .= ' data-puede-extra="' . (!empty($it['puede_extra']) ? '1' : '0') . '"';
        if (!empty($it['drop']) && is_array($it['drop'])) $a .= fa_drop_attrs($it['drop']);
    }
    $clsExtra = (($it['tipo_carpeta'] ?? '') === 'extra') ? ' is-extra' : '';
    $clsExtra .= !empty($it['cls']) ? ' ' . $it['cls'] : '';
    $ico = !empty($it['thumb'])
        ? '<img class="fd-thumb" loading="lazy" decoding="async" alt="" src="' . fa_h($it['thumb']) . '" data-icono="' . fa_h($it['icon']) . '">'
        : fa_svg($it['icon'], 'fd-svg');
    $badge = !empty($it['badge']) ? '<span class="fa-badge" title="' . fa_h((string)($it['badge_t'] ?? '')) . '">' . fa_h((string)$it['badge']) . '</span>' : '';
    $ck = !empty($it['ck']) ? '<span class="fa-ckmini">' . $it['ck'] . '</span>' : '';
    return '<div class="fd-item ' . ($it['kind'] === 'folder' ? 'is-folder' : 'is-file') . $clsExtra . '" role="button" tabindex="0" aria-label="' . fa_h($it['name']) . '"' . $a . '>'
        . '<div class="fd-ico">' . $ico . $badge . '</div>'
        . '<div class="fd-name"><span>' . fa_h($it['name']) . '</span><small class="fd-sub">' . fa_h($it['sub']) . '</small>' . $ck . '</div>'
        . '<div class="fd-col fd-tipo">' . fa_h($it['tipo']) . '</div>'
        . '<div class="fd-col fd-mod">' . fa_h($it['mod']) . '</div>'
        . '<div class="fd-col fd-tit">' . fa_h($it['tit']) . '</div>'
        . '<button type="button" class="fd-more" aria-label="Más acciones" tabindex="-1">' . fa_svg('i-dots') . '</button>'
        . '</div>';
}
function fa_item_carpeta(string $nombre, string $href, string $dirAlmacen, string $tipoTxt, string $tipoCarpeta, string $tit, array $drop = [], string $c = ''): array {
    [$n, $m] = fa_conteo_rec($dirAlmacen);
    return ['kind' => 'folder', 'name' => $nombre, 'open' => $href, 'icon' => $tipoCarpeta === 'extra' ? 'fd-folder-extra' : 'fd-folder',
            'sub' => fa_n_elementos($n), 'tipo' => $tipoTxt . ' · ' . ($n === 0 ? 'vacía' : ($n === 1 ? '1 documento' : $n . ' documentos')),
            'tipo_carpeta' => $tipoCarpeta, 'c' => $c,
            'mod' => $n ? fa_fecha_mtime($m) : '—', 'tit' => $tit !== '' ? $tit : '—', 'n' => $n, 'drop' => $drop];
}
function fa_ck_html(array $st): string {
    if (!$st['total']) return '<i class="g">sin requisitos</i>';
    return '<i class="v" title="Subidos">' . (int)$st['verde'] . '</i><i class="r" title="Faltan">' . (int)$st['rojo'] . '</i>'
        . ($st['gris'] ? '<i class="g" title="No aplica">' . (int)$st['gris'] . '</i>' : '');
}
function fa_item_archivo(string $e, string $c, array $f): array {
    $u = '/panel/archivo/descargar.php?' . http_build_query(['e' => $e, 'c' => $c, 'f' => $f['nombre']]);
    $verOk = in_array($f['ext'], ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    $esImg = in_array($f['ext'], ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    return ['kind' => 'file', 'name' => $f['nombre'], 'file' => $f['nombre'], 'open' => $verOk ? $u . '&ver=1' : $u, 'dl' => $u, 'ver' => $verOk,
            'icon' => fa_ico_ext($f['ext']), 'thumb' => $esImg ? $u . '&ver=1&mini=1' : '',
            'sub' => fa_tam($f['bytes']), 'tipo' => $f['tipo'] . ' · ' . fa_tam($f['bytes']), 'mod' => fa_fecha_mtime($f['mtime']), 'tit' => '—'];
}
function fa_url_descarga(string $e, string $doc, bool $ver = false): string {
    return '/panel/archivo/descargar.php?' . http_build_query(['e' => $e, 'c' => fa_c_padre($doc), 'f' => basename($doc)] + ($ver ? ['ver' => 1] : []));
}

/* ---------- Elementos de la vista ---------- */
$items = [];
$titTxt = $emp ? ($titular ? $titNombre($titular) : 'Sin asignar') : '';
$notasNuevasPorEmp = [];
if ($nivel === 'root') {
    foreach (fa_estructura()['empresas'] as $x) {
        $t = fa_titular($x['slug']);
        $it = fa_item_carpeta($x['nombre'], fa_curl($x['slug']), fa_dir_empresa($x['slug']), 'Empresa', 'empresa', $t ? $titNombre($t) : 'Sin asignar', fa_drop_meta('empresa', $x['slug']));
        $nn = count(fa_notas_nuevas($x['slug'], $yo['correo']));
        if ($nn) { $it['badge'] = (string)$nn; $it['badge_t'] = $nn === 1 ? '1 nota nueva' : $nn . ' notas nuevas'; }
        $items[] = $it;
    }
} elseif ($emp && !in_array($nivel, ['papelera', 'bitacora'], true)) {
    $tiposTxt = ['seccion' => 'Sección', 'sub' => 'Subcarpeta', 'anio' => 'Año', 'asub' => 'Subcarpeta del año', 'tramite' => 'Trámite', 'tsub' => 'Subcarpeta'];
    foreach (fa_hijos_fijos($nodo) as [$k, $nom, $tipo, $desc]) {
        $cc = fa_cj($C, $k);
        $it = fa_item_carpeta($nom, fa_curl($E, $cc), fa_dir_empresa($E) . '/' . $cc, $tiposTxt[$tipo] ?? 'Carpeta', $tipo, $titTxt,
                              fa_drop_meta($tipo, $E, $cc, $tipo === 'seccion' ? $k : ''), $cc);
        if ($desc !== '' && $it['n'] === 0) $it['sub'] = $desc;
        if ($tipo === 'anio') {
            $ts = fa_tramites($emp, (int)$k);
            $it['sub'] = $ts ? (count($ts) === 1 ? '1 trámite' : count($ts) . ' trámites') . ' · ' . fa_n_elementos($it['n']) : 'Sin trámites';
            if ((int)$k > $anioActual) {
                $it['tipo'] = 'Año futuro · ' . $it['tipo'];
                $it['sub'] = 'Año futuro · ' . $it['sub'];
            }
        }
        if ($tipo === 'tramite') {
            $t = fa_tramite($emp, (int)$nodo['anio'], $k);
            $st = fa_checklist_estado($emp, $t);
            $it['ck'] = fa_ck_html($st);
            $it['sub'] = $st['total'] ? $st['verde'] . ' de ' . ($st['total'] - $st['gris']) . ' requisitos' : fa_n_elementos($it['n']);
            $it['tit'] = $t['creador_nombre'] ?? '—';
        }
        $items[] = $it;
    }
    if ($nodo['extras']) foreach (fa_extras_hijos($E, $C) as $xc) {
        $it = fa_item_carpeta($xc['nombre'], fa_curl($E, $xc['c']), fa_dir_empresa($E) . '/' . $xc['c'], 'Carpeta extra', 'extra',
                              $xc['creador_nombre'] !== '' ? $xc['creador_nombre'] : $xc['creador'], fa_drop_meta('extra', $E, $xc['c']), $xc['c']);
        $it['puede_extra'] = fa_puede_gestionar_extra($xc, $yo);
        $items[] = $it;
    }
    if ($nodo['archivos']) foreach (fa_listar($nodo['dir']) as $f) $items[] = fa_item_archivo($E, $C, $f);
}

/* Notas (al abrir la empresa) */
$notas = []; $nuevasIds = [];
if ($emp && $nivel === 'raiz') {
    $notas = fa_notas($E);
    $nuevasIds = fa_notas_nuevas($E, $yo['correo']);
    if ($yo['correo'] !== '') fa_marcar_visto($yo['correo'], $E);
}

/* Checklist del trámite */
$ck = null;
if ($emp && $nodo && $nodo['tramite'] && in_array($nivel, ['tramite', 'tsub'], true)) {
    $ck = fa_checklist_estado($emp, $nodo['tramite']);
}

$etiquetaNueva = ''; $accionNueva = '';
$extraActual = ($nivel === 'extra') ? $nodo['extra'] : null;
if ($nivel === 'root' && fa_puede_crear_empresa($yo)) { $etiquetaNueva = 'Nueva empresa'; $accionNueva = 'crear_empresa'; }
elseif ($nivel === 'anio' && $puede) { $etiquetaNueva = 'Nuevo trámite'; $accionNueva = 'crear_tramite'; }
elseif ($nivel === 'extra' && $extraActual && fa_puede_gestionar_extra($extraActual, $yo)) { $etiquetaNueva = 'Nueva subcarpeta'; $accionNueva = 'crear_extra'; }
elseif ($nodo && $nodo['extras'] && $nivel !== 'extra' && fa_puede_crear_extra($E, $yo)) { $etiquetaNueva = 'Carpeta extra'; $accionNueva = 'crear_extra'; }
$puedeAbrirAnio = $emp && $nivel === 'seccion' && $nodo['seccion'] === '2-contratos' && !empty($yo['admin']) && fa_via_es_zoho($yo);
$anteCat = fa_antecedentes_catalogo();
$anteActivas = $emp ? fa_antecedentes_subs($emp) : [];
$anteFaltan = [];
if ($emp && $nivel === 'seccion' && ($nodo['seccion'] ?? '') === '1-antecedentes' && $puede) {
    foreach ($anteCat as $ak => $anom) {
        if (!isset($anteActivas[$ak])) $anteFaltan[$ak] = $anom;
    }
}
$puedeAgregarAnte = $anteFaltan !== [];

$accionesEmpresa = $emp ? [
    ['Calendario', '/panel/archivo/calendario.php?' . http_build_query(['e' => $E])],
    ['Bitácora', fa_url(['e' => $E, 'vista' => 'bitacora'])],
    ['Papelera', fa_url(['e' => $E, 'vista' => 'papelera'])],
    ['Requisitos de trámites', fa_url(['vista' => 'checklists'])],
] : [['Calendario por empresa', '/panel/archivo/calendario.php'], ['Requisitos de trámites', fa_url(['vista' => 'checklists'])]];
if (!$emp && !empty($yo['admin'])) $accionesEmpresa[] = ['Papelera de carpetas', fa_url(['vista' => 'papelera'])];

/* Árbol lateral: todas las empresas con sus secciones; la empresa abierta, completa. */
$arbol = fa_estructura()['empresas'];
function fa_arbol_html(array $emp, string $c, string $tipo, string $nombre, ?string $C, string $nivelPag, int $prof): string {
    $e = $emp['slug'];
    /* $C === null: no es la empresa abierta (se pintan sus secciones, cerradas). */
    $abierto = $C !== null && ($c === '' || $C === $c || strpos($C . '/', $c . '/') === 0);
    $hijos = [];
    if ($abierto || $prof < 1) {
        try { $n = fa_nodo($e, $c, $emp); } catch (Throwable $ex) { return ''; }
        foreach (fa_hijos_fijos($n) as [$k, $nom, $t]) $hijos[] = [fa_cj($c, $k), $t, $nom];
        if ($n['extras']) foreach (fa_extras_hijos($e, $c) as $x) $hijos[] = [$x['c'], 'extra', $x['nombre']];
    } else {
        $hijos = null; // hay hijos pero no se pintan (se abre al navegar)
    }
    $tieneHijos = $hijos === null || count($hijos) > 0;
    if ($hijos === null) {
        try { $n = fa_nodo($e, $c, $emp); $tieneHijos = (bool)fa_hijos_fijos($n) || ($n['extras'] && fa_extras_hijos($e, $c)); } catch (Throwable $ex) { $tieneHijos = false; }
    }
    $cur = $C !== null && $C === $c && !in_array($nivelPag, ['papelera', 'bitacora'], true);
    $drop = fa_drop_meta($c === '' ? 'empresa' : $tipo, $e, $c, $tipo === 'seccion' ? $c : '');
    $ico = $tipo === 'extra' ? 'fd-folder-extra' : 'fd-folder';
    $s = '<li class="' . ($abierto && $hijos ? 'open' : '') . '"><div class="row' . ($cur ? ' cur' : '') . ($tipo === 'extra' ? ' is-extra' : '') . '"'
       . fa_drop_attrs($drop) . ' data-name="' . fa_h($nombre) . '" data-tipo-carpeta="' . fa_h($c === '' ? 'empresa' : $tipo) . '">'
       . ($tieneHijos ? '<button type="button" class="chev" aria-label="Abrir o cerrar ' . fa_h($nombre) . '">' . fa_svg('i-chev') . '</button>' : '<span class="chev ph"></span>')
       . '<a href="' . fa_h(fa_curl($e, $c)) . '">' . fa_svg($ico, 'mini') . fa_h($nombre) . '</a>';
    if ($c === '') {
        $nn = count(fa_notas_nuevas($e, fa_identidad()['correo']));
        if ($nn) $s .= '<span class="fa-badge sm" title="' . ($nn === 1 ? '1 nota nueva' : $nn . ' notas nuevas') . '">' . $nn . '</span>';
    }
    $s .= '</div>';
    if ($hijos) {
        $s .= '<ul>';
        foreach ($hijos as [$hc, $ht, $hn]) $s .= fa_arbol_html($emp, $hc, $ht, $hn, $C, $nivelPag, $prof + 1);
        $s .= '</ul>';
    }
    return $s . '</li>';
}

$subTit = 'Documentos del sindicato · Empresa › Sección › Año › Trámite';
$rolTxt = $yo['admin'] ? 'Administrador' : ($puede && $emp ? 'Titular' : 'Consulta');
?><!DOCTYPE html>
<html lang="es-MX" data-vista="iconos">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= fa_h($titulo) ?> · Archivo · Panel FASIM</title>
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="/panel/assets/panel.css?v=20261124s">
<link rel="stylesheet" href="/panel/assets/archivo.css?v=20261202t">
<script>try{var v=localStorage.getItem('fa_vista');if(v==='lista'||v==='iconos')document.documentElement.setAttribute('data-vista',v);var s=localStorage.getItem('fa_lateral');if(s==='0')document.documentElement.setAttribute('data-lateral','0');}catch(e){}</script>
</head>
<body data-token="<?= fa_h($token) ?>" data-max="<?= FA_MAX_BYTES ?>" data-puede="<?= $puede ? '1' : '0' ?>" data-admin="<?= $yo['admin'] ? '1' : '0' ?>" data-nivel="<?= fa_h($nivel) ?>" data-padre="<?= fa_h($padreUrl) ?>" data-titular="<?= fa_h($titNombre($titular)) ?>" data-e="<?= fa_h($E) ?>" data-c="<?= fa_h($C) ?>">
<?php fasim_panel_shell_open('archivo'); ?>
<header class="topbar">
      <button type="button" class="menu-toggle" id="menuBtn" aria-label="Abrir menú">☰</button>
      <div class="fa-top-tit">
        <h1><?= fa_h($titulo) ?></h1>
        <p class="sub"><?= fa_h($subTit) ?></p>
      </div>
      <div class="spacer"></div>
      <div class="fa-yo" title="<?= fa_h($yo['via']) ?>">
        <span><?= fa_h($yo['nombre']) ?></span>
        <small><?= fa_h($rolTxt) ?></small>
      </div>
    </header>
    <main class="content fa fd-main">
      <svg class="fd-sprite" width="0" height="0" aria-hidden="true" focusable="false"><defs>
        <linearGradient id="fdgA" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#C9192A"/><stop offset="1" stop-color="#B8121F"/></linearGradient>
        <linearGradient id="fdgB" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#E9323F"/><stop offset="1" stop-color="#E11E2E"/></linearGradient>
        <linearGradient id="fdgP" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#eceef1"/></linearGradient>
        <symbol id="fd-folder" viewBox="0 0 96 80">
          <path d="M6 14a6 6 0 0 1 6-6h21.2a6 6 0 0 1 4.5 2l4.6 5.2a2 2 0 0 0 1.5.7H84a6 6 0 0 1 6 6v46a6 6 0 0 1-6 6H12a6 6 0 0 1-6-6z" fill="url(#fdgA)"/>
          <path d="M6 28a6 6 0 0 1 6-6h72a6 6 0 0 1 6 6v40a6 6 0 0 1-6 6H12a6 6 0 0 1-6-6z" fill="url(#fdgB)"/>
          <path d="M12.5 22.5h71a5.5 5.5 0 0 1 5.5 5.5" fill="none" stroke="#fff" stroke-opacity=".55" stroke-width="1.2"/>
        </symbol>
        <symbol id="fd-folder-extra" viewBox="0 0 96 80">
          <path d="M6 14a6 6 0 0 1 6-6h21.2a6 6 0 0 1 4.5 2l4.6 5.2a2 2 0 0 0 1.5.7H84a6 6 0 0 1 6 6v46a6 6 0 0 1-6 6H12a6 6 0 0 1-6-6z" fill="url(#fdgA)"/>
          <path d="M6 28a6 6 0 0 1 6-6h72a6 6 0 0 1 6 6v40a6 6 0 0 1-6 6H12a6 6 0 0 1-6-6z" fill="url(#fdgB)"/>
          <path d="M12.5 22.5h71a5.5 5.5 0 0 1 5.5 5.5" fill="none" stroke="#fff" stroke-opacity=".55" stroke-width="1.2"/>
          <circle cx="78" cy="64" r="14" fill="#E11E2E"/>
          <path d="M78 56v16M70 64h16" fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round"/>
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
        <symbol id="i-trash" viewBox="0 0 24 24"><path d="M5 7h14M10 7V5h4v2M7 7l1 12a2 2 0 0 0 2 2h4a2 2 0 0 0 2-2l1-12M10 11v6M14 11v6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="i-list2" viewBox="0 0 24 24"><path d="M5 4h14a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1z" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8 9h8M8 13h8M8 17h5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></symbol>
      </defs></svg>

<?php if ($error !== ''): ?><div class="fa-aviso err"><?= fa_h($error) ?></div><?php endif; ?>
<?php if ($yo['correo'] === ''): ?><div class="fa-aviso">Puedes ver y descargar. Para subir documentos entra con tu correo de FASIM (login Zoho) o pide acceso al administrador.</div><?php endif; ?>

      <section class="fd" id="fd" data-hoja="<?= $esCarpetaDocs ? '1' : '0' ?>">
        <div class="fd-toolbar">
          <button type="button" class="fd-tb" id="fdSideBtn" title="Mostrar u ocultar la barra lateral" aria-label="Barra lateral"><?= fa_svg('i-side') ?></button>
          <div class="fd-navbtns">
            <button type="button" class="fd-tb" id="fdBack" title="Atrás" aria-label="Atrás"><?= fa_svg('i-back') ?></button>
            <button type="button" class="fd-tb" id="fdFwd" title="Adelante" aria-label="Adelante"><?= fa_svg('i-fwd') ?></button>
          </div>
          <nav class="fd-path" aria-label="Ruta">
            <?php foreach ($migas as $i => $m): ?>
              <?php if ($i) echo '<span class="sep">›</span>'; ?>
              <?php if ($m[1] !== '' && $i < count($migas) - 1): ?><a href="<?= fa_h($m[1]) ?>"><?= $i === 0 ? fa_svg('fd-folder', 'mini') : '' ?><?= fa_h($m[0]) ?></a><?php else: ?><strong><?= $i === 0 ? fa_svg('fd-folder', 'mini') : '' ?><?= fa_h($m[0]) ?></strong><?php endif; ?>
            <?php endforeach; ?>
          </nav>
          <div class="fd-tools">
            <div class="fd-seg" role="group" aria-label="Vista">
              <button type="button" class="fd-tb" data-vista="iconos" title="Ver como íconos" aria-label="Íconos"><?= fa_svg('i-grid') ?></button>
              <button type="button" class="fd-tb" data-vista="lista" title="Ver como lista" aria-label="Lista"><?= fa_svg('i-list') ?></button>
            </div>
            <?php if ($esCarpetaDocs && $puede): ?><button type="button" class="fd-tb txt" id="fdSubir" title="Subir documentos"><?= fa_svg('i-up') ?><span>Subir</span></button><?php endif; ?>
            <?php if ($puedeAgregarAnte): ?><button type="button" class="fd-tb txt" id="fdAnte"><?= fa_svg('i-plus') ?><span>Carpetas de antecedentes</span></button><?php endif; ?>
            <?php if ($etiquetaNueva !== ''): ?><button type="button" class="fd-tb txt" id="fdNueva"><?= fa_svg('i-plus') ?><span><?= fa_h($etiquetaNueva) ?></span></button><?php endif; ?>
            <?php if ($puedeAbrirAnio): ?><button type="button" class="fd-tb txt" id="fdAnio" title="Sólo el administrador; los años hasta <?= (int)$anioActual ?> aparecen solos"><?= fa_svg('i-plus') ?><span>Abrir año futuro</span></button><?php endif; ?>
            <?php if ($emp && $yo['admin'] && $nodo && in_array($nivel, ['extra', 'tramite'], true)): ?><button type="button" class="fd-tb txt fd-tb-peligro" id="fdBorrarCarpeta" data-e="<?= fa_h($E) ?>" data-c="<?= fa_h($nodo['c']) ?>" data-name="<?= fa_h($nodo['nombre']) ?>" data-tipo-carpeta="<?= fa_h($nivel) ?>" title="Manda esta carpeta (con todo lo que tiene) a la papelera; se puede restaurar. Sólo el administrador."><?= fa_svg('i-trash') ?><span>Eliminar carpeta</span></button><?php endif; ?>
            <button type="button" class="fd-tb txt" id="fdPend" title="Qué falta por subir"><?= fa_svg('i-list2') ?><span>Pendientes</span></button>
            <button type="button" class="fd-tb" id="fdMas" title="Más" aria-label="Más" aria-haspopup="menu"><?= fa_svg('i-dots') ?></button>
          </div>
        </div>

        <div class="fd-body">
          <aside class="fd-side" id="fdSide" aria-label="Empresas">
            <p class="fd-side-h">Favoritos</p>
            <ul class="fd-tree">
              <li><div class="row<?= $nivel === 'root' ? ' cur' : '' ?>"><span class="chev ph"></span><a href="<?= fa_h(fa_url([])) ?>"><?= fa_svg('fd-folder', 'mini') ?>Todas las empresas</a></div></li>
            </ul>
            <p class="fd-side-h">Empresas</p>
            <ul class="fd-tree">
              <?php foreach ($arbol as $x) echo fa_arbol_html($x, '', 'empresa', $x['nombre'], ($emp && $emp['slug'] === $x['slug']) ? $C : null, $nivel, 0), "\n"; ?>
              <?php if (!$arbol): ?><li><p class="fd-side-vacio">Sin empresas todavía</p></li><?php endif; ?>
            </ul>
          </aside>
          <div class="fd-scrim" id="fdScrim"></div>

          <section class="fd-view" id="fdView">
<?php if ($emp && $nivel !== 'papelera' && $nivel !== 'bitacora'): ?>
            <div class="fd-info">
              <span>Titular de <b><?= fa_h($emp['nombre']) ?></b>:</span>
              <?php if ($titular): ?>
                <strong><?= fa_h($titNombre($titular)) ?></strong> <a href="mailto:<?= fa_h($titular['correo']) ?>"><?= fa_h($titular['correo']) ?></a>
                <span class="fd-info-nota">Todos ven y descargan. El titular y el administrador suben y renombran. Sólo el administrador manda a la papelera o restaura.</span>
              <?php else: ?>
                <strong>Sin titular asignado</strong>
                <span class="fd-info-nota">Mientras no se asigne, sólo el administrador puede subir documentos. Quien crea una empresa con su correo de Zoho queda como titular automáticamente.</span>
              <?php endif; ?>
              <?php if ($yo['admin']): ?><button type="button" class="btn btn-ghost" id="fdTitularBtn">Cambiar titular</button><?php endif; ?>
            </div>
<?php endif; ?>

<?php if ($emp && ($nivel === 'raiz' || ($nivel === 'seccion' && in_array($nodo['seccion'], fa_secciones_opcionales(), true)))):
  $naEmp = fa_no_aplica_empresa($emp);
  $optSecs = $nivel === 'raiz' ? fa_secciones_opcionales() : [$nodo['seccion']];
  $ocultaAqui = $nivel === 'seccion' && !fa_seccion_activa($emp, $nodo['seccion']); ?>
            <div class="fa-opc<?= $ocultaAqui ? ' oculta' : '' ?>" id="faSeccionesOpc">
              <?php if ($ocultaAqui): ?>
              <p class="fa-opc-aviso"><b>Esta sección está en «No aplica» para <?= fa_h($emp['nombre']) ?>.</b> No aparece en la carpeta de la empresa ni cuenta en el avance. Lo que tiene se conserva tal cual y reaparece al ponerla en «Aplica».</p>
              <?php else: ?>
              <span class="fa-opc-t">¿Aplica a esta empresa?</span>
              <?php endif; ?>
              <ul class="fa-opc-l">
              <?php foreach ($optSecs as $okS):
                $act = fa_seccion_activa($emp, $okS);
                [$nOk] = fa_conteo_rec(fa_dir_empresa($E) . '/' . $okS);
                $naI = $naEmp[$okS] ?? null; ?>
                <li class="<?= $act ? 'si' : 'no' ?>">
                  <span class="fa-luz <?= $act ? ($nOk ? 'verde' : 'rojo') : 'gris' ?>" aria-hidden="true"></span>
                  <b><?= fa_h($secs[$okS]['nombre']) ?></b>
                  <span class="desc small"><?= $act ? 'Aplica' : 'No aplica' ?><?= $nOk ? ' · ' . fa_h(fa_n_elementos($nOk)) : '' ?><?= (!$act && $naI) ? ' · ' . fa_h(($naI['nombre'] ?? '') ?: ($naI['por'] ?? '')) . ', ' . fa_h(substr((string)($naI['fecha'] ?? ''), 0, 10)) : '' ?></span>
                  <?php if ($yo['admin']): ?><button type="button" class="btn btn-ghost sm" data-pend-na="<?= $act ? 'na' : 'aplica' ?>" data-recargar="1" data-e="<?= fa_h($E) ?>" data-c="<?= fa_h($okS) ?>" data-nombre="<?= fa_h($secs[$okS]['nombre']) ?>" data-n="<?= (int)$nOk ?>"><?= $act ? 'Marcar «No aplica»' : 'Marcar «Aplica»' ?></button><?php else: ?><span class="desc small">(lo cambia el administrador)</span><?php endif; ?>
                </li>
              <?php endforeach; ?>
              </ul>
            </div>
<?php endif; ?>

<?php if ($emp && $nivel === 'raiz'): $puedeNota = fa_puede_notas($E, $yo); ?>
            <div class="fa-notas" id="faNotas">
              <div class="fa-notas-h">
                <h2>Notas y observaciones<?php if ($nuevasIds): ?> <span class="fa-badge"><?= count($nuevasIds) ?> <?= count($nuevasIds) === 1 ? 'nueva' : 'nuevas' ?></span><?php endif; ?></h2>
                <span class="desc small"><?= count($notas) === 1 ? '1 nota' : count($notas) . ' notas' ?> · las escriben el titular y el administrador</span>
              </div>
              <?php if ($puedeNota): ?>
              <form class="fa-nota-form" data-accion="nota_nueva">
                <input type="hidden" name="e" value="<?= fa_h($E) ?>">
                <textarea name="texto" rows="2" maxlength="<?= FA_NOTA_MAX ?>" required placeholder="Ej. Se abrirán 4 farmacias más en enero"></textarea>
                <button type="submit" class="btn btn-rojo">Agregar nota</button>
              </form>
              <?php endif; ?>
              <ul class="fa-notas-l">
                <?php foreach ($notas as $nt): $nueva = in_array($nt['id'], $nuevasIds, true); ?>
                <li class="<?= $nueva ? 'nueva' : '' ?>">
                  <div class="fa-nota-meta"><b><?= fa_h(($nt['nombre'] ?? '') ?: ($nt['correo'] ?? '')) ?></b> · <time><?= fa_h(substr((string)$nt['fecha'], 0, 16)) ?></time><?php if ($nueva): ?> <span class="fa-badge sm">nueva</span><?php endif; ?>
                    <?php if ($yo['admin']): ?><button type="button" class="fa-nota-x" data-nota-ocultar="<?= fa_h($nt['id']) ?>" title="Quitar nota (sólo administrador)">Quitar</button><?php endif; ?></div>
                  <p><?= nl2br(fa_h((string)$nt['texto'])) ?></p>
                </li>
                <?php endforeach; ?>
                <?php if (!$notas): ?><li class="vacia"><p class="desc small">Sin notas todavía.</p></li><?php endif; ?>
              </ul>
            </div>
<?php endif; ?>

<?php if ($emp && $nivel === 'seccion' && $nodo['seccion'] === '2-contratos'): ?>
            <p class="fa-ayuda">Los años de <?= FA_ANIO_INICIAL ?> a <?= (int)$anioActual ?> aparecen solos; el 1 de enero aparece el año nuevo. Lo de 2022 hacia atrás va en «1. Antecedentes de registro».<?= $puedeAbrirAnio ? ' Como administrador puedes abrir un año futuro.' : '' ?></p>
<?php elseif ($emp && $nivel === 'anio'): ?>
            <p class="fa-ayuda">Este año trae ya Resoluciones positivas, Fotografías, Constancia de representatividad y Documentos de consultas. Además puedes registrar trámites (Contrato inicial, Revisión integral, Revisión salarial o Reglamento interior), cada uno con sus subcarpetas y requisitos.<?= !$puede ? ' Sólo el titular o el administrador registran trámites.' : '' ?></p>
<?php endif; ?>

<?php if ($ck !== null): $t = $nodo['tramite']; $tcc = $nodo['tramite_c']; $votacion = fa_tipo_lleva_votacion((string)$t['tipo']); ?>
            <div class="fa-ck" id="faCk" data-tramite-c="<?= fa_h($tcc) ?>" data-tipo-tramite="<?= fa_h((string)$t['tipo']) ?>">
              <div class="fa-ck-h">
                <div>
                  <h2>Requisitos · <?= fa_h(fa_tramite_titulo($t)) ?> <?= (int)$t['anio'] ?></h2>
                  <?php if (($ck['descripcion'] ?? '') !== ''): ?><p class="desc small fa-ck-desc"><?= fa_h($ck['descripcion']) ?></p><?php endif; ?>
                  <p class="desc small"><?= $votacion ? 'Este tipo de trámite lleva votación (fotos, padrón y actas).' : 'Este tipo de trámite no lleva votación: no pide fotos, padrón ni actas.' ?>
                    <span class="fa-ck-res"><i class="v"><?= (int)$ck['verde'] ?> <?= (int)$ck['verde'] === 1 ? 'subido' : 'subidos' ?></i> <i class="r"><?= (int)$ck['rojo'] ?> <?= (int)$ck['rojo'] === 1 ? 'falta' : 'faltan' ?></i> <i class="g"><?= (int)$ck['gris'] ?> no aplica</i></span></p>
                </div>
                <div class="fa-ck-h-acc">
                  <?php if ($yo['admin']): ?><button type="button" class="btn btn-ghost" id="faAsisCkBtn">Preguntar qué aplica…</button><?php endif; ?>
                  <?php if ($yo['admin']): ?><a class="btn btn-ghost" href="<?= fa_h(fa_url(['vista' => 'checklists'])) ?>">Editar requisitos</a><?php endif; ?>
                </div>
              </div>
              <ul class="fa-ck-l">
              <?php foreach ($ck['filas'] as $q): $carpC = (string)$q['carpeta_c']; $esC = ($q['tipo'] ?? 'archivo') === 'contacto'; $dat = is_array($q['datos'] ?? null) ? $q['datos'] : ['nombre'=>'','correo'=>'','telefono'=>'']; ?>
                <li class="ck-<?= fa_h($q['estado']) ?>" data-req="<?= fa_h($q['id']) ?>" data-carpeta-c="<?= fa_h($carpC) ?>" data-nombre="<?= fa_h($q['nombre']) ?>" data-tipo="<?= $esC ? 'contacto' : 'archivo' ?>"<?php if ($esC): ?> data-nombre-c="<?= fa_h($dat['nombre']) ?>" data-correo="<?= fa_h($dat['correo']) ?>" data-telefono="<?= fa_h($dat['telefono']) ?>"<?php endif; ?>>
                  <span class="ck-dot" aria-label="<?= ['verde' => $esC ? 'Completo' : 'Subido', 'rojo' => 'Falta', 'gris' => 'No aplica'][$q['estado']] ?>"></span>
                  <div class="ck-txt">
                    <b><?= fa_h($q['nombre']) ?></b><?php if ($q['estado'] === 'gris'): ?> <span class="ck-na" title="No cuenta en el avance">No aplica</span><?php endif; ?><?php if (!empty($q['ejemplo'])): ?> <span class="ck-ej" title="Requisito de ejemplo: el administrador lo puede reemplazar">EJEMPLO</span><?php endif; ?>
                    <small>
                      <?php if ($esC): ?>
                        <?php if ($q['estado'] === 'verde' || !empty($q['datos_incompletos'])): ?>
                          <?= fa_h($dat['nombre']) ?><?= $dat['correo'] !== '' ? ' · ' . fa_h($dat['correo']) : '' ?><?= $dat['telefono'] !== '' ? ' · ' . fa_h($dat['telefono']) : '' ?>
                          <?php if ($q['por'] !== ''): ?> · <?= fa_h($q['por']) ?>, <?= fa_h(substr($q['fecha'], 0, 10)) ?><?php endif; ?>
                          <?php if ($q['estado'] === 'rojo' && !empty($q['datos_incompletos'])): ?> · faltan datos o el correo no es válido<?php endif; ?>
                        <?php else: ?>Datos de contacto (nombre, correo y teléfono)<?php endif; ?>
                        <?php if ($q['estado'] === 'gris' && !empty($q['seccion_na'])): ?> · No aplica: «<?= fa_h($q['carpeta_nombre']) ?>» está en «No aplica» para esta empresa<?php elseif ($q['estado'] === 'gris'): ?> · No aplica (<?= fa_h($q['por']) ?>, <?= fa_h(substr($q['fecha'], 0, 10)) ?>)<?php endif; ?>
                      <?php else: ?>
                      <?php if ($q['estado'] === 'verde'): $dDoc = dirname($q['doc']); $lDoc = fa_ruta_legible($E, $q['doc'], $tcc); $lDoc = (string)preg_replace('/ › [^›]*$/u', '', $lDoc); ?><a href="<?= fa_h(fa_curl($E, $dDoc)) ?>"><?= fa_h($lDoc) ?></a><?php else: ?><a href="<?= fa_h(fa_curl($E, $carpC)) ?>"><?= fa_h($q['carpeta_nombre']) ?></a><?php endif; ?>
                      <?php if ($q['estado'] === 'verde'): ?> · <a href="<?= fa_h(fa_url_descarga($E, $q['doc'], true)) ?>" target="_blank" rel="noopener"><?= fa_h($q['doc_nombre']) ?></a><?php endif; ?>
                      <?php if ($q['estado'] === 'gris' && !empty($q['seccion_na'])): ?> · No aplica: «<?= fa_h($q['carpeta_nombre']) ?>» está en «No aplica» para esta empresa<?php elseif ($q['estado'] === 'gris'): ?> · No aplica (<?= fa_h($q['por']) ?>, <?= fa_h(substr($q['fecha'], 0, 10)) ?>)<?php endif; ?>
                      <?php if ($q['estado'] === 'rojo' && $q['doc_perdido']): ?> · el documento asociado ya no está (¿se mandó a la papelera?)<?php endif; ?>
                      <?php if ($q['estado'] === 'rojo' && $q['sin_asociar']): ?> · hay <?= (int)$q['sin_asociar'] ?> documento<?= $q['sin_asociar'] === 1 ? '' : 's' ?> en esa carpeta sin asociar<?php endif; ?>
                      <?php endif; ?>
                    </small>
                  </div>
                  <?php if ($puede): ?>
                  <div class="ck-acc">
                    <?php if ($esC): ?>
                      <?php if ($q['estado'] === 'rojo'): ?>
                        <button type="button" class="btn btn-ghost sm" data-ck="contacto"><?= !empty($q['datos_incompletos']) ? 'Editar datos' : 'Capturar datos' ?></button>
                        <?php if ($yo['admin']): ?><button type="button" class="btn btn-ghost sm" data-ck="na">No aplica</button><?php endif; ?>
                      <?php elseif ($q['estado'] === 'verde'): ?>
                        <button type="button" class="btn btn-ghost sm" data-ck="contacto">Editar datos</button>
                      <?php else: ?>
                        <?php if ($yo['admin']): ?><button type="button" class="btn btn-ghost sm" data-ck="aplica">Sí aplica</button><?php else: ?><span class="desc small">Sólo el administrador lo cambia</span><?php endif; ?>
                      <?php endif; ?>
                    <?php elseif ($q['estado'] === 'rojo'): ?>
                      <button type="button" class="btn btn-ghost sm" data-ck="subir">Subir</button>
                      <button type="button" class="btn btn-ghost sm" data-ck="asociar">Asociar…</button>
                      <?php if ($yo['admin']): ?><button type="button" class="btn btn-ghost sm" data-ck="na">No aplica</button><?php endif; ?>
                    <?php elseif ($q['estado'] === 'verde'): ?>
                      <button type="button" class="btn btn-ghost sm" data-ck="asociar">Cambiar…</button>
                      <button type="button" class="btn btn-ghost sm" data-ck="quitar">Quitar</button>
                    <?php elseif (!empty($q['seccion_na'])): ?>
                      <span class="desc small">Se activa al poner la sección en «Aplica»</span>
                    <?php else: ?>
                      <?php if ($yo['admin']): ?><button type="button" class="btn btn-ghost sm" data-ck="aplica">Sí aplica</button><?php else: ?><span class="desc small">Sólo el administrador lo cambia</span><?php endif; ?>
                    <?php endif; ?>
                  </div>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
              <?php if (!$ck['filas']): ?><li class="vacia"><p class="desc small">Este tipo de trámite no tiene requisitos configurados.</p></li><?php endif; ?>
              </ul>
              <p class="desc small">Verde: hay un documento asociado («Subir» lo deja asociado solo) o los datos de contacto están completos. Rojo: falta. Gris: «No aplica» (sólo lo marca o lo quita el administrador); no cuenta en el avance, ni en lo subido ni en el total.</p>
              <?php if ($puede): ?><input type="file" id="filesReq" hidden accept="<?= fa_h(fa_accept_attr()) ?>"><?php endif; ?>
            </div>
<?php endif; ?>

<?php if ($nivel === 'checklists'):
    $cfg = fa_checklists(); $editaCk = !empty($yo['admin']) && fa_via_es_zoho($yo); $subsT = fa_req_carpetas(); ?>
            <div class="fd-panel fa-ckedit" id="faCkEdit" data-edita="<?= $editaCk ? '1' : '0' ?>">
              <div class="fa-ind-head"><h2>Requisitos por tipo de trámite</h2><?php if ($editaCk): ?><button type="button" class="btn btn-rojo" id="faCkGuardar">Guardar cambios</button><?php endif; ?></div>
              <p class="desc"><?= $editaCk ? 'Cambia, agrega, ordena o quita requisitos. Los marcados como EJEMPLO son de muestra: reemplázalos por los reales. El tipo «Datos de contacto» se llena con nombre, correo y teléfono (no con un archivo).' : 'Sólo el administrador puede cambiar esta lista.' ?><?= $cfg['actualizado'] !== '' ? ' Última modificación: ' . fa_h($cfg['actualizado']) . ' (' . fa_h($cfg['por']) . ').' : '' ?></p>
              <?php foreach ($cfg['tipos'] as $tk => $tp): ?>
              <section class="fa-cktipo" data-tipo="<?= fa_h($tk) ?>">
                <h3><?= fa_h($tp['nombre']) ?> <small><?= $tp['votacion'] ? 'lleva votación' : 'sin votación' ?></small></h3>
                <?php if ($editaCk): ?>
                  <label class="ck-desc-l">Descripción de esta lista <input class="ck-desc" maxlength="200" value="<?= fa_h($tp['descripcion'] ?? '') ?>" placeholder="Se muestra arriba de la lista en cada trámite de este tipo"></label>
                <?php elseif (($tp['descripcion'] ?? '') !== ''): ?>
                  <p class="desc small"><?= fa_h($tp['descripcion']) ?></p>
                <?php endif; ?>
                <div class="fa-tabla-wrap"><table class="fa-tabla">
                  <thead><tr><th>Requisito</th><th>Tipo</th><th>Subcarpeta</th><th>Ejemplo</th><?php if ($editaCk): ?><th></th><?php endif; ?></tr></thead>
                  <tbody>
                  <?php foreach ($tp['requisitos'] as $q): $qt = ($q['tipo'] ?? 'archivo') === 'contacto' ? 'contacto' : 'archivo'; ?>
                    <tr data-id="<?= fa_h($q['id']) ?>">
                      <?php if ($editaCk): ?>
                        <td><input class="ck-nom" maxlength="140" value="<?= fa_h($q['nombre']) ?>"></td>
                        <td><select class="ck-tipo"><option value="archivo"<?= $qt === 'archivo' ? ' selected' : '' ?>>Documento</option><option value="contacto"<?= $qt === 'contacto' ? ' selected' : '' ?>>Datos de contacto</option></select></td>
                        <td><select class="ck-car"><?php foreach ($subsT as $sk => $sn): ?><option value="<?= fa_h($sk) ?>"<?= $sk === $q['carpeta'] ? ' selected' : '' ?>><?= fa_h($sn) ?></option><?php endforeach; ?></select></td>
                        <td><label class="ck-ejl"><input type="checkbox" class="ck-ejc"<?= $q['ejemplo'] ? ' checked' : '' ?>> EJEMPLO</label></td>
                        <td class="ck-ops"><button type="button" class="btn btn-ghost sm" data-ck-mover="-1" aria-label="Subir">↑</button><button type="button" class="btn btn-ghost sm" data-ck-mover="1" aria-label="Bajar">↓</button><button type="button" class="btn btn-ghost sm" data-ck-quitar aria-label="Quitar">Quitar</button></td>
                      <?php else: ?>
                        <td><?= fa_h($q['nombre']) ?></td><td><?= $qt === 'contacto' ? 'Datos de contacto' : 'Documento' ?></td><td><?= $qt === 'contacto' ? '—' : fa_h($subsT[$q['carpeta']] ?? $q['carpeta']) ?></td><td><?= $q['ejemplo'] ? '<span class="ck-ej">EJEMPLO</span>' : '' ?></td>
                      <?php endif; ?>
                    </tr>
                  <?php endforeach; ?>
                  </tbody>
                </table></div>
                <?php if ($editaCk): ?><button type="button" class="btn btn-ghost" data-ck-agregar>+ Agregar requisito</button><?php endif; ?>
              </section>
              <?php endforeach; ?>
              <?php if ($editaCk): ?><template id="faCkFila"><tr data-id=""><td><input class="ck-nom" maxlength="140" value="" placeholder="Nombre del requisito"></td><td><select class="ck-tipo"><option value="archivo" selected>Documento</option><option value="contacto">Datos de contacto</option></select></td><td><select class="ck-car"><?php foreach ($subsT as $sk => $sn): ?><option value="<?= fa_h($sk) ?>"><?= fa_h($sn) ?></option><?php endforeach; ?></select></td><td><label class="ck-ejl"><input type="checkbox" class="ck-ejc"> EJEMPLO</label></td><td class="ck-ops"><button type="button" class="btn btn-ghost sm" data-ck-mover="-1" aria-label="Subir">↑</button><button type="button" class="btn btn-ghost sm" data-ck-mover="1" aria-label="Bajar">↓</button><button type="button" class="btn btn-ghost sm" data-ck-quitar aria-label="Quitar">Quitar</button></td></tr></template><?php endif; ?>
            </div>

<?php elseif ($nivel === 'papelera' || $nivel === 'papelera-global'):
    $cars = fa_papelera_carpetas($nivel === 'papelera-global' ? null : $emp['slug']);
    $its = $nivel === 'papelera-global' ? [] : fa_papelera($emp['slug']);
    $vivos = array_values(array_filter($its, function ($i) { return empty($i['restaurado']); }));
    $tituloPap = $nivel === 'papelera-global' ? 'Papelera de carpetas' : ('Papelera de ' . $emp['nombre']); ?>
            <div class="fd-panel">
              <div class="fa-ind-head">
                <h2><?= fa_h($tituloPap) ?></h2>
                <?php
                  $nVaciar = count($cars) + count($vivos);
                  if (fa_puede_vaciar_papelera($yo) && $nVaciar > 0):
                ?>
                  <button type="button" class="btn btn-ghost" id="fdVaciarPapelera" data-alcance="<?= $nivel === 'papelera-global' ? 'carpetas' : 'empresa' ?>" data-e="<?= fa_h($E) ?>" data-n="<?= (int)$nVaciar ?>">Vaciar papelera</button>
                <?php endif; ?>
              </div>
              <p class="desc">Lo que se manda a la papelera no se borra del servidor hasta que un administrador la vacía. Vaciar o borrar definitivo no se puede deshacer. Las secciones, años y subcarpetas fijas no se eliminan; ahí sólo se mandan documentos. Los trámites y las carpetas extra sí los puede mandar a la papelera el administrador.</p>
              <?php if ($cars): ?>
              <h3 class="fa-planta" style="margin-top:8px">Carpetas</h3>
              <div class="fa-tabla-wrap"><table class="fa-tabla">
                <thead><tr><th>Carpeta</th><th>Tipo</th><th>Estaba en</th><th>Lo quitó</th><th>Fecha</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($cars as $it): $tipoEt = ['empresa' => 'Empresa', 'tramite' => 'Trámite', 'extra' => 'Carpeta extra', 'planta' => 'Planta (anterior)', 'anio' => 'Año (anterior)'][$it['tipo'] ?? ''] ?? ($it['tipo'] ?? ''); ?>
                  <tr><td><?= fa_h($it['archivo'] ?? '') ?></td><td><?= fa_h($tipoEt) ?></td><td><code><?= fa_h($it['origen'] ?? '') ?></code></td><td><?= fa_h(($it['nombre'] ?? '') ?: ($it['borrado_por'] ?? '')) ?></td><td><?= fa_h($it['fecha'] ?? '') ?></td>
                  <td><?php if ($yo['admin']): ?><button class="btn btn-ghost" data-restaurar-carpeta="<?= fa_h($it['marca']) ?>">Restaurar</button><?php endif; ?><?php if (fa_puede_vaciar_papelera($yo)): ?> <button class="btn btn-ghost" data-borrar-definitivo="1" data-clase="carpeta" data-marca="<?= fa_h($it['marca']) ?>" data-nombre="<?= fa_h($it['archivo'] ?? '') ?>">Borrar definitivo</button><?php endif; ?></td></tr>
                <?php endforeach; ?>
                </tbody>
              </table></div>
              <?php endif; ?>
              <?php if ($nivel !== 'papelera-global'): ?>
              <h3 class="fa-planta" style="margin-top:16px">Documentos</h3>
              <div class="fa-tabla-wrap"><table class="fa-tabla">
                <thead><tr><th>Archivo</th><th>Estaba en</th><th>Lo quitó</th><th>Fecha</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($vivos as $it): ?>
                  <tr><td><?= fa_h($it['archivo']) ?></td><td><code><?= fa_h(isset($it['c']) ? fa_c_legible($E, (string)$it['c']) : (string)$it['origen']) ?></code></td><td><?= fa_h($it['nombre'] ?: $it['borrado_por']) ?></td><td><?= fa_h($it['fecha']) ?></td>
                  <td><?php if ($yo['admin']): ?><button class="btn btn-ghost" data-restaurar="<?= fa_h($it['marca']) ?>" data-e="<?= fa_h($E) ?>">Restaurar</button><?php endif; ?><?php if (fa_puede_vaciar_papelera($yo)): ?> <button class="btn btn-ghost" data-borrar-definitivo="1" data-clase="documento" data-e="<?= fa_h($E) ?>" data-marca="<?= fa_h($it['marca']) ?>" data-nombre="<?= fa_h($it['archivo']) ?>">Borrar definitivo</button><?php endif; ?></td></tr>
                <?php endforeach; ?>
                </tbody>
              </table></div>
              <?php endif; ?>
              <?php if (!$cars && !$vivos): ?><p class="desc">La papelera está vacía.</p><?php endif; ?>
            </div>

<?php elseif ($nivel === 'bitacora'):
    $log = fa_bitacora_leer($emp['slug'], 200);
    $nombresAccion = ['subir' => 'Subió', 'renombrar' => 'Renombró', 'papelera' => 'Mandó a papelera', 'restaurar' => 'Restauró',
                      'papelera_carpeta' => 'Mandó carpeta a papelera', 'restaurar_carpeta' => 'Restauró carpeta',
                      'vaciar_papelera' => 'Vació la papelera', 'borrar_definitivo' => 'Borró definitivo de la papelera',
                      'crear_empresa' => 'Creó empresa', 'crear_planta' => 'Creó planta', 'crear_anio' => 'Abrió año', 'abrir_anio' => 'Abrió año futuro',
                      'crear_tramite' => 'Registró trámite', 'renombrar_tramite' => 'Cambió descripción del trámite', 'checklist' => 'Marcó requisito',
                      'nota_nueva' => 'Escribió nota', 'nota_ocultar' => 'Quitó nota', 'migracion_v2' => 'Migración a estructura v2',
                      'crear_extra' => 'Creó carpeta extra', 'renombrar_extra' => 'Renombró carpeta extra', 'mover_extra' => 'Movió carpeta extra',
                      'activar_antecedentes' => 'Agregó carpetas de antecedentes',
                      'pendiente_na' => 'Cambió «No aplica» de carpeta', 'seccion_aplica' => 'Cambió «Aplica / No aplica» de PTU o RIT',
                      'migrar_estructura' => 'Migración a la estructura del pizarrón',
                      'cambiar_titular' => 'Cambió titular', 'evento_nuevo' => 'Agregó evento', 'evento_borrar' => 'Quitó evento']; ?>
            <div class="fd-panel">
              <h2>Bitácora de <?= fa_h($emp['nombre']) ?></h2>
              <div class="fa-tabla-wrap"><table class="fa-tabla">
                <thead><tr><th>Fecha</th><th>Quién</th><th>Qué</th><th>Ruta</th></tr></thead>
                <tbody>
                <?php foreach ($log as $l): ?>
                  <tr><td><?= fa_h($l['fecha']) ?></td><td><?= fa_h(($l['nombre'] ?? '') ?: $l['correo']) ?><br><small><?= fa_h($l['correo']) ?></small></td>
                  <td><?= fa_h($nombresAccion[$l['accion']] ?? $l['accion']) ?><?php if (!empty($l['detalle']['op'])): ?> <small>(<?= $l['detalle']['op'] === 'na' ? 'No aplica' : 'Aplica' ?>)</small><?php endif; ?><?php if (!empty($l['detalle']['antes'])): ?><br><small>antes: <?= fa_h((string)$l['detalle']['antes']) ?></small><?php endif; ?></td>
                  <td><code><?= fa_h($l['ruta']) ?></code></td></tr>
                <?php endforeach; ?>
                </tbody>
              </table></div>
              <?php if (!$log): ?><p class="desc">Sin movimientos todavía.</p><?php endif; ?>
            </div>

<?php else: ?>
            <?php if ($ck !== null && $nivel === 'tramite'): ?><h3 class="fa-subh">Carpetas del trámite</h3><?php endif; ?>
            <div class="fd-listhead" aria-hidden="true"><span></span><span>Nombre</span><span>Tipo / Documentos</span><span>Modificado</span><span>Titular</span><span></span></div>
            <div class="fd-items" id="fdItems">
              <?php foreach ($items as $it) echo fa_item_html($it), "\n"; ?>
            </div>
            <?php if (!$items): ?>
              <div class="fd-vacio">
                <?= fa_svg('fd-folder', 'big') ?>
                <?php if ($esCarpetaDocs): ?>
                  <p><b>Carpeta vacía</b></p>
                  <p class="desc"><?= $puede ? 'Arrastra documentos aquí o usa «Subir».' : 'Todavía nadie ha subido documentos aquí.' ?></p>
                <?php elseif ($nivel === 'anio'): ?>
                  <p><b>Sin trámites en <?= (int)$nodo['anio'] ?></b></p>
                  <p class="desc"><?= $puede ? 'Usa «Nuevo trámite» para registrar un contrato inicial, una revisión o un reglamento.' : 'El titular todavía no ha registrado trámites este año.' ?></p>
                <?php else: ?>
                  <p><b>Aquí no hay nada todavía</b></p>
                <?php endif; ?>
              </div>
            <?php endif; ?>
            <?php if ($esCarpetaDocs): ?>
              <script type="application/json" id="carpetaQ"><?= json_encode(['e' => $E, 'c' => $C], JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
              <?php if ($puede): ?><input type="file" id="files" multiple hidden accept="<?= fa_h(fa_accept_attr()) ?>"><?php endif; ?>
            <?php endif; ?>
            <div class="fd-dropov" id="fdDropOv" hidden><div><?= fa_svg('i-up', 'big') ?><strong id="fdDropTxt">Suelta para subir</strong><span>PDF, Word, Excel o imágenes · sin límite de tamaño por archivo · no se aceptan documentos repetidos en la empresa</span></div></div>
<?php endif; ?>
          </section>
        </div>

        <div class="fd-status">
          <span><?= in_array($nivel, ['papelera', 'bitacora', 'papelera-global', 'checklists'], true) ? '' : fa_h(count($items) === 1 ? '1 elemento' : count($items) . ' elementos') ?></span>
          <span class="fd-status-r">Entraste como <b><?= fa_h($yo['correo'] !== '' ? $yo['correo'] : ($yo['basic'] ?: 'invitado')) ?></b><?= $yo['via'] !== 'ninguna' ? ' · ' . fa_h(strpos($yo['via'], 'basic:') === 0 ? 'contraseña del panel' : 'Zoho') : '' ?> · documentos en el servidor, fuera de la web pública</span>
        </div>
        <div class="fd-prog" id="progreso" hidden><i></i><span></span></div>
      </section>
    </main>

<!-- Menú contextual -->
<div class="fd-menu" id="fdMenu" role="menu" hidden></div>

<!-- Asistente: ¿aplica este requisito? -->
<dialog class="fd-dlg" id="dlgAsistente">
  <div class="fd-dlg-h"><h2 id="faAsisT">Asistente</h2><button type="button" class="fd-x" data-cerrar aria-label="Cerrar">×</button></div>
  <div class="fd-dlg-b">
    <p class="fa-asis-paso" id="faAsisPaso"></p>
    <p class="desc" id="faAsisTxt"></p>
    <p class="fa-asis-nombre" id="faAsisNom" hidden></p>
    <label class="fa-asis-campo" id="faAsisCampo" hidden></label>
    <div class="fd-dlg-f fa-asis-acc" id="faAsisAcc"></div>
  </div>
</dialog>

<!-- Pendientes -->
<dialog class="fd-dlg wide" id="dlgPend">
  <div class="fd-dlg-h"><h2>¿Qué falta por subir?</h2><button type="button" class="fd-x" data-cerrar aria-label="Cerrar">×</button></div>
  <div class="fd-dlg-b fa-pend">
  <p class="fa-pend-leyenda" aria-label="Leyenda del semáforo">
    <span class="fa-luz verde" aria-hidden="true"></span> Empresa al 100%
    <span class="fa-luz amarillo" aria-hidden="true"></span> Más de la mitad
    <span class="fa-luz rojo" aria-hidden="true"></span> Mitad o menos
    <span class="fa-luz gris" aria-hidden="true"></span> No aplica (no cuenta)
  </p>
  <?php if ($yo['admin']): ?><p class="desc small">Como administrador puedes marcar «No aplica» en cada carpeta (aquí) y en cada requisito (dentro del trámite). Lo marcado no cuenta en el avance, ni en lo listo ni en el total. En «3. PTU» y «4. RIT», «No aplica» además oculta la carpeta en esa empresa (no se borra nada; reaparece igual con «Sí aplica»).</p><?php endif; ?>
  <?php
  /* Fila de Pendientes para una carpeta: verde con documentos, rojo vacía, gris «No aplica» (botón sólo para el admin). */
  $pendFila = function (string $xs, string $c, string $nombre, int $n, ?array $na) use ($yo): string {
      if ($na) { $luz = 'gris'; $txt = 'No aplica'; }
      else { $luz = $n ? 'verde' : 'rojo'; $txt = $n ? ($n === 1 ? '1 documento' : $n . ' documentos') : 'Vacía'; }
      $h = '<li class="fa-pend-li' . ($na ? ' na' : '') . '"><a class="fa-pend-row ' . $luz . '" href="' . fa_h(fa_curl($xs, $c)) . '"'
         . ($na ? ' title="' . fa_h('No aplica · ' . ($na['nombre'] ?? $na['por'] ?? '') . ', ' . substr((string)($na['fecha'] ?? ''), 0, 10) . ' · no cuenta en el avance') . '"' : '') . '>'
         . '<span class="fa-luz ' . $luz . '" aria-hidden="true"></span>'
         . '<span class="fa-pend-nombre">' . fa_h($nombre) . ($na ? ' <span class="ck-na">No aplica</span>' : '') . '</span>'
         . '<span class="fa-pend-estado">' . fa_h($txt) . '</span></a>';
      if (!empty($yo['admin'])) {
          $h .= '<button type="button" class="btn btn-ghost sm fa-pend-na" data-pend-na="' . ($na ? 'aplica' : 'na') . '" data-e="' . fa_h($xs) . '" data-c="' . fa_h($c) . '" data-nombre="' . fa_h($nombre) . '" data-n="' . $n . '">' . ($na ? 'Sí aplica' : 'No aplica') . '</button>';
      }
      return $h . '</li>';
  };
  $pendEmps = $emp ? [$emp] : $arbol;
  foreach ($pendEmps as $x):
    fa_preparar_empresa($x['slug']);
    $x = fa_empresa($x['slug']) ?: $x;
    $r = fa_resumen_empresa($x);
    $tx = fa_titular($x['slug']);
    $xs = $x['slug'];
    $nDocs = (int)$r['archivos'];
    $nTram = (int)$r['tramites'];
    $nRojos = (int)$r['rojos'];
    $sem = $r['semaforo'];
    $estadoEmp = (string)$sem['luz'];
    $estadoEmpTxt = (string)$sem['texto'] . ' (' . (int)$sem['pct'] . '%)';
  ?>
    <article class="fa-pend-emp">
      <header class="fa-pend-head">
        <div class="fa-pend-title">
          <span class="fa-luz <?= fa_h($estadoEmp) ?>" title="<?= fa_h($estadoEmpTxt) ?>" aria-hidden="true"></span>
          <div>
            <h3><a href="<?= fa_h(fa_curl($xs)) ?>"><?= fa_h($x['nombre']) ?></a></h3>
            <p class="fa-pend-titular"><?= $tx ? 'Titular: ' . fa_h($titNombre($tx)) : 'Sin titular asignado' ?> · <?= fa_h($estadoEmpTxt) ?></p>
          </div>
        </div>
        <ul class="fa-pend-kpis">
          <li><strong><?= $nDocs ?></strong><span><?= $nDocs === 1 ? 'documento' : 'documentos' ?></span></li>
          <li><strong><?= $nTram ?></strong><span><?= $nTram === 1 ? 'trámite' : 'trámites' ?></span></li>
          <li class="<?= $nRojos ? 'malo' : 'bien' ?>"><strong><?= $nRojos ?></strong><span><?= $nRojos === 1 ? 'requisito falta' : 'requisitos faltan' ?></span></li>
          <li class="<?= $estadoEmp === 'verde' ? 'bien' : ($estadoEmp === 'amarillo' ? '' : 'malo') ?>"><strong><?= (int)$sem['listos'] ?>/<?= (int)$sem['total'] ?></strong><span>avance</span></li>
        </ul>
      </header>

      <section class="fa-pend-sec">
        <h4>Carpetas generales</h4>
        <ul class="fa-pend-list">
          <?php foreach ($r['secciones'] as $s): if ($s['c'] === '1-antecedentes' || $s['c'] === '2-contratos') continue;
            echo $pendFila($xs, $s['c'], $secs[$s['c']]['corto'], (int)$s['n'], $s['na'] ?? null);
          endforeach; ?>
        </ul>
      </section>

      <section class="fa-pend-sec">
        <h4>Antecedentes de registro</h4>
        <ul class="fa-pend-list">
          <?php foreach ($r['antecedentes'] as $s) echo $pendFila($xs, $s['c'], $s['nombre'], (int)$s['n'], $s['na'] ?? null); ?>
          <?php if (!$r['antecedentes']): ?><li><p class="fa-pend-vacio">Sin carpetas de antecedentes activas</p></li><?php endif; ?>
        </ul>
      </section>

      <section class="fa-pend-sec">
        <h4>Contratos / Revisiones</h4>
        <?php foreach ($r['anios'] as $ra):
          $nT = count($ra['tramites']);
          $faltanAnio = 0; $okAnio = 0;
          foreach ($ra['tramites'] as $tr) { if ($tr['rojo']) $faltanAnio++; else $okAnio++; }
          $luzAnio = !$nT ? 'rojo' : ($faltanAnio ? ($okAnio ? 'amarillo' : 'rojo') : 'verde');
        ?>
          <div class="fa-pend-anio">
            <a class="fa-pend-anio-h" href="<?= fa_h(fa_curl($xs, '2-contratos/' . $ra['anio'])) ?>">
              <span class="fa-luz <?= $luzAnio ?>" aria-hidden="true"></span>
              <strong><?= (int)$ra['anio'] ?></strong>
              <span><?= $nT === 1 ? '1 trámite' : $nT . ' trámites' ?><?= $faltanAnio ? ' · ' . $faltanAnio . ' con requisitos pendientes' : ($nT ? ' · todos completos' : '') ?></span>
            </a>
            <?php if ($nT): ?>
              <ul class="fa-pend-list nested">
                <?php foreach ($ra['tramites'] as $tr):
                  $vr = (int)$tr['verde']; $rj = (int)$tr['rojo']; $gr = (int)$tr['gris'];
                  if ($rj === 0) { $luz = 'verde'; $txt = 'Completo'; }
                  elseif ($vr > 0) { $luz = 'amarillo'; $txt = 'En progreso · ' . $rj . ($rj === 1 ? ' falta' : ' faltan'); }
                  else { $luz = 'rojo'; $txt = $rj . ($rj === 1 ? ' requisito falta' : ' requisitos faltan'); }
                  $tip = $vr . ' subidos · ' . $rj . ' faltan · ' . $gr . ' no aplica';
                  if ($gr) $txt .= ' · ' . $gr . ' no aplica';
                ?>
                  <li>
                    <a class="fa-pend-row <?= $luz ?>" href="<?= fa_h(fa_curl($xs, $tr['c'])) ?>" title="<?= fa_h($tip) ?>">
                      <span class="fa-luz <?= $luz ?>" aria-hidden="true"></span>
                      <span class="fa-pend-nombre"><?= fa_h($tr['titulo']) ?></span>
                      <span class="fa-pend-estado"><?= fa_h($txt) ?></span>
                    </a>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php else: ?>
              <p class="fa-pend-vacio">Sin trámites registrados este año</p>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </section>
    </article>
  <?php endforeach; ?>
  <?php if (!$pendEmps): ?><p class="desc">Todavía no hay empresas.</p><?php endif; ?>
  </div>
</dialog>

<?php if ($etiquetaNueva !== ''): ?>
<dialog class="fd-dlg" id="dlgNueva">
  <div class="fd-dlg-h"><h2><?= fa_h($etiquetaNueva) ?></h2><button type="button" class="fd-x" data-cerrar aria-label="Cerrar">×</button></div>
  <form class="fd-dlg-b fd-form" data-accion="<?= fa_h($accionNueva) ?>">
    <?php if ($accionNueva === 'crear_empresa'): ?>
      <label>Nombre de la empresa <input name="nombre" required maxlength="60" placeholder="Ej. TNC" autocomplete="off"></label>
      <label>Otros nombres (opcional, separados por coma) <input name="alias" maxlength="120" autocomplete="off"></label>
      <fieldset class="fd-checks">
        <legend>Antecedentes de registro (elige las que apliquen)</legend>
        <?php foreach ($anteCat as $ak => $anom): ?>
          <label><input type="checkbox" name="antecedentes[]" value="<?= fa_h($ak) ?>"> <?= fa_h($anom) ?></label>
        <?php endforeach; ?>
      </fieldset>
      <p class="desc small">No se crean vacías: sólo las que marques. Después puedes agregar más desde Antecedentes. Si entras con Zoho, tú quedas como titular.</p>
    <?php elseif ($accionNueva === 'crear_tramite'): ?>
      <input type="hidden" name="e" value="<?= fa_h($E) ?>"><input type="hidden" name="anio" value="<?= (int)$nodo['anio'] ?>">
      <label>Tipo de trámite <select name="tipo" required><?php foreach ($tiposT as $tk => $tn): ?><option value="<?= fa_h($tk) ?>"><?= fa_h($tn) ?></option><?php endforeach; ?></select></label>
      <label>Descripción (opcional) <input name="nombre" maxlength="80" placeholder="Ej. Planta Irapuato, enero" autocomplete="off"></label>
      <p class="desc small">Se crean sus 5 subcarpetas (Contratos y/o convenios —con CCT inicial, CCT salarial y CCT integral—, Resoluciones positivas, Carpeta de fotografías, Constancia de representatividad, Documentos de consultas) y su lista de requisitos.</p>
    <?php else: ?>
      <input type="hidden" name="e" value="<?= fa_h($E) ?>"><input type="hidden" name="c" value="<?= fa_h($C) ?>">
      <label>Nombre <input name="nombre" required maxlength="80" placeholder="Ej. Cartas especiales" autocomplete="off"></label>
      <p class="desc small">Se crea dentro de «<?= fa_h($nodo['nombre']) ?>». Admite documentos y subcarpetas. <?= $yo['admin'] ? 'Tú o el titular pueden crearla; sólo el administrador la manda a la papelera.' : 'Tú puedes cambiarle el nombre, moverla o agregar subcarpetas. Sólo el administrador la manda a la papelera.' ?></p>
    <?php endif; ?>
    <div class="fd-dlg-f"><button type="button" class="btn btn-ghost" data-cerrar>Cancelar</button><button type="submit" class="btn btn-rojo">Crear</button></div>
  </form>
</dialog>
<?php endif; ?>

<?php if ($puedeAbrirAnio): ?>
<dialog class="fd-dlg" id="dlgAnio">
  <div class="fd-dlg-h"><h2>Abrir año futuro</h2><button type="button" class="fd-x" data-cerrar aria-label="Cerrar">×</button></div>
  <form class="fd-dlg-b fd-form" data-accion="abrir_anio">
    <input type="hidden" name="e" value="<?= fa_h($E) ?>">
    <label>Año <input name="anio" type="number" min="<?= (int)$anioActual + 1 ?>" max="<?= FA_ANIO_MAX ?>" required value="<?= (int)$anioActual + 1 ?>"></label>
    <p class="desc small">Los años de <?= FA_ANIO_INICIAL ?> a <?= (int)$anioActual ?> ya aparecen solos y el 1 de enero aparece el año nuevo. Esto sólo sirve para adelantar un año futuro.</p>
    <div class="fd-dlg-f"><button type="button" class="btn btn-ghost" data-cerrar>Cancelar</button><button type="submit" class="btn btn-rojo">Abrir año</button></div>
  </form>
</dialog>
<?php endif; ?>

<?php if ($puedeAgregarAnte): ?>
<dialog class="fd-dlg" id="dlgAnte">
  <div class="fd-dlg-h"><h2>Carpetas de antecedentes</h2><button type="button" class="fd-x" data-cerrar aria-label="Cerrar">×</button></div>
  <form class="fd-dlg-b fd-form" data-accion="activar_antecedentes">
    <input type="hidden" name="e" value="<?= fa_h($E) ?>">
    <fieldset class="fd-checks">
      <legend>Elige una o varias (opción múltiple)</legend>
      <?php foreach ($anteFaltan as $ak => $anom): ?>
        <label><input type="checkbox" name="antecedentes[]" value="<?= fa_h($ak) ?>"> <?= fa_h($anom) ?></label>
      <?php endforeach; ?>
    </fieldset>
    <p class="desc small">Sólo se crean las que marques. Las que ya existen no aparecen aquí.</p>
    <div class="fd-dlg-f"><button type="button" class="btn btn-ghost" data-cerrar>Cancelar</button><button type="submit" class="btn btn-rojo">Crear</button></div>
  </form>
</dialog>
<?php endif; ?>

<?php if ($emp && $yo['admin'] && !in_array($nivel, ['papelera', 'bitacora'], true)): ?>
<dialog class="fd-dlg" id="dlgTitular">
  <div class="fd-dlg-h"><h2>Titular de <?= fa_h($emp['nombre']) ?></h2><button type="button" class="fd-x" data-cerrar aria-label="Cerrar">×</button></div>
  <form class="fd-dlg-b fd-form" data-accion="cambiar_titular">
    <input type="hidden" name="e" value="<?= fa_h($E) ?>">
    <label>Correo @fasim.com.mx <input name="correo" type="email" value="<?= fa_h($titular['correo'] ?? '') ?>" placeholder="correo@fasim.com.mx" autocomplete="off"></label>
    <label>Nombre visible <input name="nombre" maxlength="80" value="<?= fa_h($titular['nombre'] ?? '') ?>" autocomplete="off"></label>
    <p class="desc small">El titular puede subir y renombrar documentos de esta empresa. Deja el correo vacío para dejarla sin titular.</p>
    <div class="fd-dlg-f"><button type="button" class="btn btn-ghost" data-cerrar>Cancelar</button><button type="submit" class="btn btn-rojo">Guardar</button></div>
  </form>
</dialog>
<?php endif; ?>
<!-- Diálogo genérico (renombrar / confirmar / elegir) -->
<dialog class="fd-dlg" id="dlgContacto">
  <form method="dialog" class="fd-form" id="dlgContactoForm">
    <div class="fd-dlg-h"><h2 id="dlgContactoT">Contacto de la empresa</h2><button type="button" class="fd-x" data-cerrar aria-label="Cerrar">×</button></div>
    <div class="fd-dlg-c">
      <p class="desc" id="dlgContactoP"></p>
      <label>Nombre <input id="ckNom" name="nombre" maxlength="120" required autocomplete="name"></label>
      <label>Correo <input id="ckCorreo" name="correo" type="email" maxlength="160" required autocomplete="email"></label>
      <label>Teléfono <input id="ckTel" name="telefono" maxlength="40" required autocomplete="tel" inputmode="tel" pattern="[0-9+()\-.\s]{7,40}" title="Al menos 7 dígitos; se permiten espacios, +, ( ) y guiones."></label>
    </div>
    <div class="fd-dlg-f"><button type="button" class="btn btn-ghost" data-cerrar>Cancelar</button><button type="submit" class="btn btn-rojo">Guardar</button></div>
  </form>
</dialog>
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

<?php fasim_panel_shell_close(); ?>
<div class="toast" id="toast"></div>
<script src="/panel/assets/archivo.js?v=20261202t"></script>
<?php fasim_panel_sidebar_script(); ?>
<script type="application/json" id="fdMasJson"><?= json_encode($accionesEmpresa, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<script type="application/json" id="faTiposTramiteJson"><?= json_encode($tiposT, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<script type="application/json" id="faAnioActualJson"><?= (int)$anioActual ?></script>
</body>
</html>
