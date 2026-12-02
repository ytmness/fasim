<?php
declare(strict_types=1);
/*
 * Mi drive · hojas de cálculo (.fsheet, Univer) y presentaciones (.fslide, PPTist).
 * Se guardan como JSON limpio: se valida la estructura, se neutralizan enlaces peligrosos
 * y, en presentaciones, se limpia el HTML de los textos (allowlist).
 */
require_once __DIR__ . '/drive.php';

function md_office_tipo_de_ext(string $ext): ?string {
    if ($ext === MD_HOJA_EXT) return 'hoja';
    if ($ext === MD_PRES_EXT) return 'pres';
    return null;
}

function md_crear_office(array $u, string $base, string $rel, string $nombre, string $tipo): array {
    $ext = ['hoja' => MD_HOJA_EXT, 'pres' => MD_PRES_EXT, 'doc' => MD_DOC_EXT][$tipo] ?? null;
    if ($ext === null) throw new MdError('Tipo de archivo nuevo no válido.');
    $def = ['hoja' => 'Hoja de cálculo sin título', 'pres' => 'Presentación sin título', 'doc' => 'Documento sin título'][$tipo];
    $dir = md_abs($base, $rel, 'dir');
    $n = md_limpiar_nombre(trim($nombre) === '' ? $def : $nombre);
    $final = md_nombre_libre($dir, $n . '.' . $ext);
    md_cuota_ok($u, 0);
    if (file_put_contents($dir . '/' . $final, '', LOCK_EX) === false) throw new MdError('No se pudo crear el archivo.');
    @chmod($dir . '/' . $final, 0640);
    $ruta = ($rel === '' ? '' : trim($rel, '/') . '/') . $final;
    return ['ruta' => $ruta, 'version' => md_doc_version($dir . '/' . $final), 'abrir' => md_url_editor($ruta)];
}

/** true si la cadena es una URL con esquema peligroso (javascript:, vbscript:, data: que no sea imagen/audio/video). */
function md_url_peligrosa(string $s): bool {
    $t = strtolower((string)preg_replace('/[\x00-\x20\x7F]+/', '', $s));
    $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = strtolower((string)preg_replace('/[\x00-\x20\x7F]+/', '', $t));
    if (preg_match('~\A(javascript|vbscript|livescript|file|blob):~', $t)) return true;
    if (strpos($t, 'data:') === 0) {
        return !preg_match('~\Adata:(image/(png|jpe?g|gif|webp|bmp|svg\+xml)|video/[a-z0-9.+-]+|audio/[a-z0-9.+-]+|font/[a-z0-9.+-]+)[;,]~', $t);
    }
    return false;
}

/** Allowlist de HTML para textos de presentaciones (lo que produce el editor ProseMirror de PPTist). */
function md_html_limpio_pres(string $html): string {
    if (trim($html) === '' || strpos($html, '<') === false && strpos($html, '&') === false) return $html;
    $tags = ['p', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'del', 'sup', 'sub', 'code', 'blockquote', 'a',
             'ol', 'ul', 'li', 'br', 'div', 'mark', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'font'];
    $attrs = ['style', 'href', 'target', 'rel', 'title', 'data-indent', 'data-index', 'start', 'align', 'class', 'color', 'face', 'size'];
    $css = ['color', 'background-color', 'background', 'background-clip', '-webkit-background-clip', 'font-family', 'font-size',
            'font-weight', 'font-style', 'text-decoration', 'text-decoration-line', 'text-align', 'line-height', 'letter-spacing',
            'text-indent', 'list-style-type', 'vertical-align', 'padding-left', 'margin-left', 'margin-top', 'margin-bottom',
            'text-shadow', 'writing-mode', 'white-space', 'word-break'];
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="md-root">' . $html . '</div>', LIBXML_NONET | LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $root = $doc->getElementById('md-root');
    if (!$root) return '';
    $limpiar = function (DOMNode $n) use (&$limpiar, $tags, $attrs, $css) {
        for ($i = $n->childNodes->length - 1; $i >= 0; $i--) {
            $c = $n->childNodes->item($i);
            if ($c instanceof DOMText) continue;
            if (!($c instanceof DOMElement)) { $n->removeChild($c); continue; }
            $tag = strtolower($c->tagName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'link', 'meta',
                                'form', 'textarea', 'select', 'button', 'input', 'img', 'video', 'audio', 'source', 'base', 'frame', 'frameset'], true)) {
                $n->removeChild($c);
                continue;
            }
            $limpiar($c);
            if (!in_array($tag, $tags, true)) {
                while ($c->firstChild) $n->insertBefore($c->firstChild, $c);
                $n->removeChild($c);
                continue;
            }
            for ($j = $c->attributes->length - 1; $j >= 0; $j--) {
                $a = $c->attributes->item($j);
                $an = strtolower($a->nodeName);
                $v = (string)$a->nodeValue;
                if (!in_array($an, $attrs, true)) { $c->removeAttribute($a->nodeName); continue; }
                if ($an === 'href') {
                    if (md_url_peligrosa($v) || !preg_match('~\A(https?://|mailto:|#|/)~i', trim($v))) $c->removeAttribute('href');
                } elseif ($an === 'style') {
                    $ok = [];
                    foreach (explode(';', $v) as $decl) {
                        $kv = explode(':', $decl, 2);
                        if (count($kv) !== 2) continue;
                        $k = strtolower(trim($kv[0])); $val = trim($kv[1]);
                        if (!in_array($k, $css, true)) continue;
                        if (preg_match('/url\s*\(|expression|javascript:|behavior|binding|[<>\\\\{}]|@import/i', $val)) continue;
                        if (!preg_match('/\A[#a-zA-Z0-9 ,.\'"%()\-+]{1,300}\z/', $val)) continue;
                        $ok[] = $k . ': ' . $val;
                    }
                    if ($ok) $c->setAttribute('style', implode('; ', $ok)); else $c->removeAttribute('style');
                } elseif ($an === 'target') {
                    $c->setAttribute('target', '_blank');
                } elseif ($an === 'rel') {
                    $c->setAttribute('rel', 'noopener noreferrer nofollow');
                } elseif (in_array($an, ['class', 'data-indent', 'data-index', 'start', 'align', 'color', 'face', 'size'], true)) {
                    if (!preg_match('/\A[a-zA-Z0-9 _#,.\-]{0,80}\z/', $v)) $c->removeAttribute($a->nodeName);
                }
            }
        }
    };
    $limpiar($root);
    $out = '';
    foreach ($root->childNodes as $c) $out .= $doc->saveHTML($c);
    return $out;
}

/**
 * Recorre el JSON (decodificado como objetos, para conservar {} y claves numéricas) y neutraliza:
 * URLs peligrosas en claves de enlace, HTML de textos (presentaciones) y claves on*.
 */
function md_json_limpiar($v, string $tipo, string $clave = '', int $prof = 0) {
    if ($prof > 200) throw new MdError('El archivo tiene demasiados niveles.');
    static $urlKeys = ['src', 'url', 'href', 'link', 'target', 'payload', 'poster', 'source', 'uri', 'image'];
    if (is_object($v)) {
        $out = new stdClass();
        foreach (get_object_vars($v) as $k => $x) {
            $k = (string)$k;
            if (preg_match('/\Aon[a-z]+\z/i', $k) || strpos($k, '__proto__') !== false) continue;
            $out->{$k} = md_json_limpiar($x, $tipo, $k, $prof + 1);
        }
        return $out;
    }
    if (is_array($v)) {
        foreach ($v as $i => $x) $v[$i] = md_json_limpiar($x, $tipo, $clave, $prof + 1);
        return $v;
    }
    if (!is_string($v)) return $v;
    $k = strtolower($clave);
    if (in_array($k, $urlKeys, true) && md_url_peligrosa($v)) return '';
    if ($tipo === 'pres' && in_array($k, ['content', 'text', 'remark'], true)) return md_html_limpio_pres($v);
    // recursos de Univer: JSON dentro de una cadena
    if ($tipo === 'hoja' && $k === 'data' && $v !== '' && ($v[0] === '{' || $v[0] === '[')) {
        $d = json_decode($v, false, 256);
        if (is_object($d) || is_array($d)) return json_encode(md_json_limpiar($d, $tipo, '', $prof + 1), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }
    return $v;
}

function md_validar_office($d, string $tipo): void {
    if (!is_object($d)) throw new MdError('El contenido no es válido.');
    if ($tipo === 'hoja') {
        if (!isset($d->sheets) || !is_object($d->sheets) || !isset($d->sheetOrder) || !is_array($d->sheetOrder)) {
            throw new MdError('La hoja de cálculo no tiene un formato válido.');
        }
        $n = count(get_object_vars($d->sheets));
        if ($n < 1 || $n > 200) throw new MdError('La hoja de cálculo debe tener entre 1 y 200 hojas.');
        foreach (get_object_vars($d->sheets) as $sh) if (!is_object($sh)) throw new MdError('La hoja de cálculo no tiene un formato válido.');
    } else {
        if (!isset($d->slides) || !is_array($d->slides)) throw new MdError('La presentación no tiene un formato válido.');
        if (count($d->slides) > 1000) throw new MdError('Demasiadas diapositivas (máx. 1000).');
        foreach ($d->slides as $sl) if (!is_object($sl)) throw new MdError('La presentación no tiene un formato válido.');
    }
}

/** Guarda una hoja o presentación. Lanza MdError('CONFLICTO') si $version no coincide. */
function md_guardar_office(array $u, string $base, string $rel, string $json, string $version, bool $forzar = false): array {
    $abs = md_abs($base, $rel, 'file');
    clearstatcache(true, $abs);
    $tipo = md_office_tipo_de_ext(md_ext($abs));
    if ($tipo === null) throw new MdError('Este archivo no se edita aquí.');
    if (strlen($json) > md_office_max()) throw new MdError('Es demasiado grande para guardarlo desde el editor (máx. ' . md_tam(md_office_max()) . '). El archivo se puede subir y descargar sin límite.');
    md_cabe_en_disco(strlen($json));
    if (!$forzar && $version !== '' && !hash_equals(md_doc_version($abs), $version)) throw new MdError('CONFLICTO');
    if (!$forzar && $version === '' && (int)filesize($abs) > 0) throw new MdError('CONFLICTO');
    $d = json_decode($json, false, 512);
    md_validar_office($d, $tipo);
    $d = md_json_limpiar($d, $tipo);
    $d->_fasim = (object)['tipo' => $tipo, 'guardado' => md_ahora()->format(DATE_ATOM)];
    $limpio = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($limpio === false) throw new MdError('No se pudo guardar (contenido inválido).');
    unset($d);
    $extra = strlen($limpio) - (int)filesize($abs);
    if ($extra > 0) md_cuota_ok($u, $extra);
    $tmp = $abs . '.tmp-' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $limpio, LOCK_EX) === false) throw new MdError('No se pudo guardar.');
    @chmod($tmp, 0640);
    if (!@rename($tmp, $abs)) { @unlink($tmp); throw new MdError('No se pudo guardar.'); }
    clearstatcache(true, $abs);
    return ['version' => md_doc_version($abs), 'bytes' => strlen($limpio), 'mtime' => (int)filemtime($abs)];
}

/**
 * Datos para abrir un editor de hoja/presentación.
 * Nativo (.fsheet/.fslide) o importar (.xlsx/.csv -> hoja, .pptx -> presentación; el original no se modifica).
 */
function md_abrir_office(array $u, string $base, string $rel, string $tipoEditor): array {
    $abs = md_abs($base, $rel, 'file');
    $ext = md_ext($abs);
    $segs = md_segmentos($rel);
    $rel = md_rel($segs);
    $nombre = (string)end($segs);
    $carpeta = md_rel(array_slice($segs, 0, -1));
    $permitidos = $tipoEditor === 'hoja' ? [MD_HOJA_EXT, 'xlsx', 'csv'] : [MD_PRES_EXT, 'pptx'];
    if (!in_array($ext, $permitidos, true)) throw new MdError('Este archivo no se abre en este editor.');
    $nativo = md_office_tipo_de_ext($ext) !== null;
    $contenido = null;
    if ($nativo) {
        $raw = (string)file_get_contents($abs);
        if ($raw !== '') {
            $contenido = json_decode($raw, false, 512);
            if (!is_object($contenido)) throw new MdError('El archivo está dañado.');
        }
    }
    return [
        'r' => $rel,
        'modo' => $nativo ? 'nativo' : 'importar',
        'contenido' => $contenido,
        'version' => md_doc_version($abs),
        'titulo' => md_base_nombre($nombre),
        'ext' => $ext,
        'carpeta' => $carpeta,
        'volver' => md_url($carpeta),
        'origen' => $nativo ? '' : '/panel/drive/descargar.php?' . http_build_query(['r' => $rel], '', '&', PHP_QUERY_RFC3986),
        'token' => md_csrf($u),
        'api' => '/panel/drive/api.php',
        'exportar' => preg_match('/\A(xlsx|csv|pptx|pdf)\z/', (string)($_GET['exportar'] ?? '')) ? (string)$_GET['exportar'] : '',
    ];
}

/** JSON seguro para incrustar en <script type="application/json">. */
function md_json_script($d): string {
    return (string)json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
}
