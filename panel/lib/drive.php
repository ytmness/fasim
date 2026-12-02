<?php
declare(strict_types=1);
/*
 * Mi drive (Panel FASIM): drive personal y privado por usuario.
 *
 *  - Sólo con sesión de Zoho (@fasim.com.mx). Con Basic Auth sola no hay drive.
 *  - Cada correo tiene su carpeta fuera del docroot:
 *        /var/lib/fasim-panel/drive/u/<hmac(correo)>/archivos   (lo que ve la persona)
 *        /var/lib/fasim-panel/drive/u/<hmac(correo)>/papelera   (su papelera)
 *    Nunca se recibe un id de usuario desde el navegador: la carpeta sale SIEMPRE de la sesión.
 *  - Nada se comparte y no tiene relación con el Archivo (/panel/archivo/).
 *  - Las rutas que manda el navegador son relativas a "archivos" y se validan segmento por segmento
 *    + realpath (sin "..", sin ocultos, sin enlaces que salgan de la carpeta).
 */

require_once __DIR__ . '/identidad.php';

if (!defined('MD_DIR')) define('MD_DIR', '/var/lib/fasim-panel/drive');   // definible antes (pruebas)
const MD_MAX_BYTES = 0;                           // 0 = sin tope por archivo (manda la cuota y el disco)
const MD_DISCO_MIN_LIBRE = 10 * 1024 * 1024 * 1024; // no aceptar subidas si el disco quedaría con menos de 10 GB
const MD_PARTE_MAX = 16 * 1024 * 1024;           // tamaño máximo de cada parte en subidas por trozos
const MD_CUOTA     = 10 * 1024 * 1024 * 1024;     // 10 GB por usuario (archivos + papelera)
const MD_DOC_EXT   = 'fdoc';                       // documentos del editor (HTML limpio)
const MD_DOC_MAX   = 3 * 1024 * 1024;              // 3 MB por documento del editor
const MD_HOJA_EXT  = 'fsheet';                     // hojas de cálculo (Univer, JSON)
const MD_PRES_EXT  = 'fslide';                     // presentaciones (PPTist, JSON)
const MD_OFFICE_MAX = 0;                          // 0 = sin tope fijo; ver md_office_max() (sale de la memoria de PHP)
const MD_PROF_MAX  = 25;                           // niveles de carpetas
const MD_ORIGENES  = ['https://fasim.com.mx', 'https://www.fasim.com.mx'];

class MdError extends RuntimeException {}

function md_h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function md_ahora(): DateTimeImmutable {
    return new DateTimeImmutable('now', new DateTimeZone('America/Monterrey'));
}

/* ---------- Usuario y carpeta ---------- */

/** Usuario de Zoho o null. */
function md_usuario(): ?array {
    $u = fasim_panel_usuario_actual();
    if (!$u || ($u['via'] ?? '') !== 'zoho') return null;
    if (!preg_match('/\A[a-z0-9._%+\-]{1,64}@fasim\.com\.mx\z/', (string)$u['email'])) return null;
    return $u;
}

function md_mkdir(string $d): void {
    if (!is_dir($d) && !@mkdir($d, 0750, true) && !is_dir($d)) throw new MdError('No se pudo preparar el almacenamiento.');
}

function md_clave(): string {
    md_mkdir(MD_DIR);
    $f = MD_DIR . '/.clave';
    if (!is_file($f)) {
        $tmp = $f . '.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, bin2hex(random_bytes(32)));
        chmod($tmp, 0600);
        if (!@rename($tmp, $f)) @unlink($tmp);
    }
    $k = trim((string)file_get_contents($f));
    if (strlen($k) < 32) throw new MdError('Clave del drive inválida.');
    return $k;
}

/** Carpeta raíz del usuario (se crea la primera vez). */
function md_raiz_usuario(array $u): string {
    $id = substr(hash_hmac('sha256', 'drive|' . $u['email'], md_clave()), 0, 32);
    $d = MD_DIR . '/u/' . $id;
    if (!is_dir($d . '/archivos') || !is_dir($d . '/papelera')) {
        md_mkdir($d . '/archivos');
        md_mkdir($d . '/papelera');
        $meta = $d . '/.propietario.json';
        if (!is_file($meta)) {
            file_put_contents($meta, json_encode(['correo' => $u['email'], 'creado' => md_ahora()->format('c')], JSON_UNESCAPED_UNICODE));
            chmod($meta, 0640);
        }
    }
    return $d;
}

function md_base(array $u): string {
    $b = realpath(md_raiz_usuario($u) . '/archivos');
    if ($b === false) throw new MdError('No se pudo abrir tu drive.');
    return $b;
}

function md_base_papelera(array $u): string {
    $b = realpath(md_raiz_usuario($u) . '/papelera');
    if ($b === false) throw new MdError('No se pudo abrir tu papelera.');
    return $b;
}

/* ---------- Nombres y rutas ---------- */

function md_segmento_ok(string $s): bool {
    if ($s === '' || $s === '.' || $s === '..') return false;
    if (!mb_check_encoding($s, 'UTF-8')) return false;
    if (strlen($s) > 240 || mb_strlen($s, 'UTF-8') > 120) return false;
    if (preg_match('/[\x00-\x1F\x7F\/\\\\:*?"<>|]/u', $s)) return false;
    if ($s[0] === '.' || trim($s) !== $s || substr($s, -1) === '.') return false;
    return true;
}

/** "a/b/c" -> ['a','b','c'] validado. "" = raíz. */
function md_segmentos(string $rel): array {
    $rel = trim(str_replace('\\', '/', $rel), '/');
    if ($rel === '') return [];
    $segs = explode('/', $rel);
    if (count($segs) > MD_PROF_MAX + 1) throw new MdError('Ruta demasiado profunda.');
    foreach ($segs as $s) if (!md_segmento_ok($s)) throw new MdError('Ruta no válida.');
    return $segs;
}

function md_rel(array $segs): string { return implode('/', $segs); }

/** Ruta absoluta validada dentro de $base. $tipo: 'dir' | 'file' | null (cualquiera). */
function md_abs(string $base, string $rel, ?string $tipo = null): string {
    $segs = md_segmentos($rel);
    $p = $base . ($segs ? '/' . implode('/', $segs) : '');
    if (is_link($p)) throw new MdError('No encontrado.');
    $real = realpath($p);
    if ($real === false || ($real !== $base && strpos($real, $base . '/') !== 0)) throw new MdError('No encontrado.');
    if ($tipo === 'dir' && !is_dir($real)) throw new MdError('Carpeta no encontrada.');
    if ($tipo === 'file' && !is_file($real)) throw new MdError('Archivo no encontrado.');
    return $real;
}

/** Limpia un nombre escrito por la persona (acentos permitidos). */
function md_limpiar_nombre(string $s, int $max = 100): string {
    $s = (string)preg_replace('/[\x00-\x1F\x7F]/u', '', $s);
    $s = (string)preg_replace('/[\/\\\\:*?"<>|]+/u', '-', $s);
    $s = (string)preg_replace('/\.{2,}/u', '.', $s);
    $s = trim((string)preg_replace('/\s+/u', ' ', $s));
    $s = trim($s, " .-\t");
    $s = mb_substr($s, 0, $max, 'UTF-8');
    $s = rtrim($s, " .");
    if ($s === '' || !md_segmento_ok($s)) throw new MdError('Escribe un nombre válido.');
    return $s;
}

function md_ext(string $nombre): string {
    $p = strrpos($nombre, '.');
    return $p === false ? '' : strtolower(substr($nombre, $p + 1));
}

function md_base_nombre(string $nombre): string {
    $p = strrpos($nombre, '.');
    return $p === false || $p === 0 ? $nombre : substr($nombre, 0, $p);
}

function md_nombre_libre(string $dir, string $nombre, bool $esDir = false): string {
    if (!file_exists($dir . '/' . $nombre)) return $nombre;
    $ext = $esDir ? '' : md_ext($nombre);
    $base = $esDir ? $nombre : md_base_nombre($nombre);
    for ($i = 2; $i < 1000; $i++) {
        $n = $base . ' (' . $i . ')' . ($ext !== '' ? '.' . $ext : '');
        if (!file_exists($dir . '/' . $n)) return $n;
    }
    return $base . '-' . bin2hex(random_bytes(3)) . ($ext !== '' ? '.' . $ext : '');
}

/* ---------- Tipos de archivo (mismos que el Archivo + PowerPoint y texto) ---------- */

/* ext => [mimes aceptados por fileinfo, mime con que se sirve, etiqueta, ícono] */
function md_tipos(): array {
    $ole = ['application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-powerpoint', 'application/vnd.ms-office',
            'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream'];
    $zip = ['application/zip', 'application/octet-stream', 'application/x-zip-compressed'];
    $docx = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    $xlsx = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    $pptx = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';
    return [
        'pdf'  => [['application/pdf'], 'application/pdf', 'PDF', 'fd-pdf'],
        'doc'  => [$ole, 'application/msword', 'Word', 'fd-doc'],
        'docx' => [array_merge([$docx], $zip), $docx, 'Word', 'fd-doc'],
        'xls'  => [$ole, 'application/vnd.ms-excel', 'Excel', 'fd-xls'],
        'xlsx' => [array_merge([$xlsx], $zip), $xlsx, 'Excel', 'fd-xls'],
        'csv'  => [['text/plain', 'text/csv', 'application/csv'], 'text/csv', 'Excel', 'fd-xls'],
        'ppt'  => [$ole, 'application/vnd.ms-powerpoint', 'PowerPoint', 'fd-ppt'],
        'pptx' => [array_merge([$pptx], $zip), $pptx, 'PowerPoint', 'fd-ppt'],
        'txt'  => [['text/plain'], 'text/plain', 'Texto', 'fd-file'],
        'jpg'  => [['image/jpeg'], 'image/jpeg', 'Imagen', 'fd-img'],
        'jpeg' => [['image/jpeg'], 'image/jpeg', 'Imagen', 'fd-img'],
        'png'  => [['image/png'], 'image/png', 'Imagen', 'fd-img'],
        'gif'  => [['image/gif'], 'image/gif', 'Imagen', 'fd-img'],
        'webp' => [['image/webp'], 'image/webp', 'Imagen', 'fd-img'],
        'heic' => [['image/heic', 'image/heif', 'image/heic-sequence', 'application/octet-stream'], 'image/heic', 'Imagen', 'fd-img'],
        'heif' => [['image/heic', 'image/heif', 'application/octet-stream'], 'image/heif', 'Imagen', 'fd-img'],
    ];
}

function md_accept_attr(): string {
    return implode(',', array_map(function ($e) { return '.' . $e; }, array_keys(md_tipos())));
}

/** Valida extensión + contenido real (copia de la validación del Archivo). Regresa la extensión normalizada. */
function md_validar_subida(string $tmp, string $nombreOriginal, int $bytes): string {
    if ($bytes <= 0) throw new MdError('El archivo está vacío.');
    if (MD_MAX_BYTES > 0 && $bytes > MD_MAX_BYTES) throw new MdError('El archivo pasa de ' . md_tam(MD_MAX_BYTES) . '.');
    $ext = md_ext($nombreOriginal);
    if ($ext === 'jpeg') $ext = 'jpg';
    $tipos = md_tipos();
    if (!isset($tipos[$ext])) throw new MdError('Tipo no permitido. Sube PDF, Word, Excel, PowerPoint, texto o imágenes.');
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!in_array($mime, $tipos[$ext][0], true)) throw new MdError('El contenido no corresponde a un .' . $ext . ' (detectado: ' . $mime . ').');
    $fh = fopen($tmp, 'rb'); $head = (string)fread($fh, 16); fclose($fh);
    if (in_array($ext, ['doc', 'xls', 'ppt'], true) && substr($head, 0, 8) !== "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
        throw new MdError('El archivo .' . $ext . ' no es un documento de Office válido.');
    }
    if (in_array($ext, ['docx', 'xlsx', 'pptx'], true)) {
        $z = new ZipArchive();
        if ($z->open($tmp) !== true) throw new MdError('El archivo .' . $ext . ' está dañado.');
        $main = ['docx' => 'word/document.xml', 'xlsx' => 'xl/workbook.xml', 'pptx' => 'ppt/presentation.xml'][$ext];
        $ok = $z->locateName('[Content_Types].xml') !== false && $z->locateName($main) !== false;
        $z->close();
        if (!$ok) throw new MdError('El archivo .' . $ext . ' no es un documento de Office válido.');
    }
    if (in_array($ext, ['heic', 'heif'], true) && substr($head, 4, 4) !== 'ftyp') throw new MdError('La foto HEIC no es válida.');
    if (in_array($ext, ['csv', 'txt'], true) && strpos((string)file_get_contents($tmp, false, null, 0, 65536), "\0") !== false) {
        throw new MdError('El archivo de texto no es válido.');
    }
    return $ext;
}

/* ---------- Archivos que se abren en un editor del drive ---------- */

/** ext => [kind, página del editor, etiqueta, ícono, nativo] */
function md_editables(): array {
    return [
        MD_DOC_EXT  => ['doc',  '/panel/drive/editor.php',       'Documento',       'fd-fdoc',   true],
        MD_HOJA_EXT => ['hoja', '/panel/drive/hoja.php',         'Hoja de cálculo', 'fd-fsheet', true],
        MD_PRES_EXT => ['pres', '/panel/drive/presentacion.php', 'Presentación',    'fd-fslide', true],
        'xlsx'      => ['file', '/panel/drive/hoja.php',         'Excel',           'fd-xls',    false],
        'csv'       => ['file', '/panel/drive/hoja.php',         'CSV',             'fd-xls',    false],
        'pptx'      => ['file', '/panel/drive/presentacion.php', 'PowerPoint',      'fd-ppt',    false],
    ];
}

function md_es_nativo(string $nombre): bool {
    $e = md_editables()[md_ext($nombre)] ?? null;
    return $e !== null && $e[4];
}

/** URL del editor para un archivo (o null si se descarga/ve). */
function md_url_editor(string $ruta): ?string {
    $e = md_editables()[md_ext($ruta)] ?? null;
    return $e ? $e[1] . '?' . http_build_query(['r' => $ruta], '', '&', PHP_QUERY_RFC3986) : null;
}

/* ---------- Tamaños, fechas, uso ---------- */

function md_tam(int $b): string {
    if ($b < 1024) return $b . ' B';
    if ($b < 1048576) return round($b / 1024) . ' KB';
    if ($b < 1073741824) return number_format($b / 1048576, 1, '.', ',') . ' MB';
    return number_format($b / 1073741824, 2, '.', ',') . ' GB';
}

function md_fecha(int $t): string {
    $d = (new DateTimeImmutable('@' . $t))->setTimezone(new DateTimeZone('America/Monterrey'));
    $hoy = md_ahora();
    if ($d->format('Y-m-d') === $hoy->format('Y-m-d')) return 'Hoy ' . $d->format('H:i');
    if ($d->format('Y-m-d') === $hoy->modify('-1 day')->format('Y-m-d')) return 'Ayer ' . $d->format('H:i');
    $m = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][(int)$d->format('n') - 1];
    return $d->format('j') . ' ' . $m . ' ' . $d->format('Y');
}

function md_bytes_rec(string $dir): int {
    $t = 0;
    if (!is_dir($dir)) return 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if ($f->isFile() && !$f->isLink()) $t += $f->getSize();
    return $t;
}

/** Bytes usados por el usuario (archivos + papelera). */
function md_uso(array $u): int {
    $r = md_raiz_usuario($u);
    return md_bytes_rec($r . '/archivos') + md_bytes_rec($r . '/papelera');
}

function md_cuota_ok(array $u, int $extra): void {
    if (md_uso($u) + $extra > MD_CUOTA) {
        throw new MdError('No hay espacio: tu drive llegó a ' . md_tam(MD_CUOTA) . '. Libera espacio vaciando la papelera o borrando archivos.');
    }
}

/* ---------- Listado ---------- */

function md_conteo(string $dir): int {
    $n = 0;
    foreach ((array)@scandir($dir) as $x) if ($x !== '' && $x[0] !== '.') $n++;
    return $n;
}

/** Contenido de una carpeta: carpetas primero, luego archivos (por nombre). */
function md_listar(string $base, string $rel): array {
    $dir = md_abs($base, $rel, 'dir');
    $carpetas = $archivos = [];
    $tipos = md_tipos();
    foreach ((array)scandir($dir) as $n) {
        if (!is_string($n) || $n === '' || $n[0] === '.') continue;
        $p = $dir . '/' . $n;
        if (is_link($p)) continue;
        $r = ($rel === '' ? '' : trim($rel, '/') . '/') . $n;
        if (is_dir($p)) {
            $carpetas[] = ['tipo' => 'carpeta', 'nombre' => $n, 'ruta' => $r, 'n' => md_conteo($p), 'mtime' => (int)filemtime($p)];
        } elseif (is_file($p)) {
            $ext = md_ext($n);
            $ed = md_editables()[$ext] ?? null;
            $nat = $ed !== null && $ed[4];
            $archivos[] = ['tipo' => $nat ? $ed[0] : 'archivo', 'nombre' => $n, 'ruta' => $r, 'ext' => $ext,
                           'etiqueta' => $nat ? $ed[2] : ($tipos[$ext][2] ?? strtoupper($ext)),
                           'icono' => $nat ? $ed[3] : ($tipos[$ext][3] ?? 'fd-file'),
                           'bytes' => (int)filesize($p), 'mtime' => (int)filemtime($p)];
        }
    }
    $cmp = function ($a, $b) { return strnatcasecmp($a['nombre'], $b['nombre']); };
    usort($carpetas, $cmp);
    usort($archivos, $cmp);
    return array_merge($carpetas, $archivos);
}

/** Carpetas de primer nivel (para la barra lateral). */
function md_carpetas_raiz(string $base): array {
    $out = [];
    foreach ((array)scandir($base) as $n) {
        if (!is_string($n) || $n === '' || $n[0] === '.') continue;
        if (is_dir($base . '/' . $n) && !is_link($base . '/' . $n)) $out[] = $n;
    }
    natcasesort($out);
    return array_values($out);
}

/* ---------- Operaciones ---------- */

function md_crear_carpeta(string $base, string $rel, string $nombre): string {
    $dir = md_abs($base, $rel, 'dir');
    if (count(md_segmentos($rel)) >= MD_PROF_MAX) throw new MdError('Demasiados niveles de carpetas.');
    $n = md_limpiar_nombre($nombre);
    if (file_exists($dir . '/' . $n)) throw new MdError('Ya existe algo con ese nombre aquí.');
    if (!@mkdir($dir . '/' . $n, 0750)) throw new MdError('No se pudo crear la carpeta.');
    return ($rel === '' ? '' : trim($rel, '/') . '/') . $n;
}


/* ---------- Archivos repetidos (mismo contenido) dentro del drive de cada usuario ---------- */

class MdDuplicado extends MdError {
    public $donde = '';
}

function md_con_candado(array $u, callable $fn) {
    $f = md_raiz_usuario($u) . '/.candado';
    $fh = fopen($f, 'c');
    if (!$fh) throw new MdError('No se pudo bloquear tu drive.');
    try {
        flock($fh, LOCK_EX);
        return $fn();
    } finally {
        flock($fh, LOCK_UN);
        fclose($fh);
    }
}

function md_hash_cache_ruta(array $u): string { return md_raiz_usuario($u) . '/.hashes.json'; }

function md_hash_cache_leer(array $u): array {
    $f = md_hash_cache_ruta($u);
    if (!is_file($f)) return [];
    $j = json_decode((string)file_get_contents($f), true);
    return is_array($j) ? $j : [];
}

function md_hash_cache_escribir(array $u, array $c): void {
    $f = md_hash_cache_ruta($u);
    $tmp = $f . '.tmp' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) return;
    @chmod($tmp, 0640);
    @rename($tmp, $f);
}

/* Archivos del drive (sin papelera ni temporales): [rel, abs, bytes, mtime]. */
function md_archivos_drive(string $base): array {
    $out = [];
    $pend = [''];
    while ($pend) {
        $rel = array_pop($pend);
        $dir = $base . ($rel === '' ? '' : '/' . $rel);
        foreach ((array)@scandir($dir) as $f) {
            $f = (string)$f;
            if ($f === '' || $f[0] === '.') continue;
            $abs = $dir . '/' . $f;
            $r = $rel === '' ? $f : $rel . '/' . $f;
            if (is_link($abs)) continue;
            if (is_dir($abs)) { $pend[] = $r; continue; }
            if (is_file($abs)) $out[] = [$r, $abs, (int)filesize($abs), (int)filemtime($abs)];
        }
    }
    return $out;
}

function md_buscar_duplicado(array $u, string $base, string $sha, int $bytes): ?string {
    $cache = md_hash_cache_leer($u);
    $cambio = false;
    $hallado = null;
    foreach (md_archivos_drive($base) as [$rel, $abs, $s, $m]) {
        if ($s !== $bytes) continue;
        $c = $cache[$rel] ?? null;
        if (is_array($c) && (int)($c['s'] ?? -1) === $s && (int)($c['m'] ?? -1) === $m && is_string($c['h'] ?? null)) {
            $h = $c['h'];
        } else {
            $h = @hash_file('sha256', $abs);
            if ($h === false) continue;
            $cache[$rel] = ['s' => $s, 'm' => $m, 'h' => $h];
            $cambio = true;
        }
        if (hash_equals($h, $sha)) { $hallado = $rel; break; }
    }
    if ($cambio) md_hash_cache_escribir($u, $cache);
    return $hallado;
}

function md_hash_registrar(array $u, string $rel, string $abs, string $sha): void {
    clearstatcache(true, $abs);
    if (!is_file($abs)) return;
    $c = md_hash_cache_leer($u);
    $c[$rel] = ['s' => (int)filesize($abs), 'm' => (int)filemtime($abs), 'h' => $sha];
    md_hash_cache_escribir($u, $c);
}

function md_error_duplicado(string $rel): MdDuplicado {
    $donde = 'Mi drive › ' . str_replace('/', ' › ', $rel);
    $ex = new MdDuplicado('Ya tienes este mismo archivo en tu drive: «' . $donde . '». No se subió otra copia.');
    $ex->donde = $donde;
    return $ex;
}

/* Llena la caché del drive de un usuario y devuelve grupos de repetidos que ya existían (no se borra nada). */
function md_hash_indexar(array $u, string $base): array {
    $cache = [];
    $grupos = [];
    foreach (md_archivos_drive($base) as [$rel, $abs, $s, $m]) {
        $h = @hash_file('sha256', $abs);
        if ($h === false) continue;
        $cache[$rel] = ['s' => $s, 'm' => $m, 'h' => $h];
        $grupos[$h][] = $rel;
    }
    md_hash_cache_escribir($u, $cache);
    return array_values(array_filter($grupos, function ($g) { return count($g) > 1; }));
}

function md_subir(array $u, string $base, string $rel, array $f): array {
    $dir = md_abs($base, $rel, 'dir');
    $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) throw new MdError('El archivo es demasiado grande para el servidor.');
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string)($f['tmp_name'] ?? ''))) throw new MdError('No llegó el archivo. Intenta de nuevo.');
    $orig = (string)($f['name'] ?? 'archivo');
    $bytes = (int)filesize((string)$f['tmp_name']);
    $ext = md_validar_subida((string)$f['tmp_name'], $orig, $bytes);
    md_cuota_ok($u, $bytes);
    md_cabe_en_disco($bytes);
    try { $nom = md_limpiar_nombre(md_base_nombre(basename(str_replace('\\', '/', $orig)))); } catch (MdError $e) { $nom = 'archivo'; }
    $sha = (string)hash_file('sha256', (string)$f['tmp_name']);
    $final = md_con_candado($u, function () use ($u, $base, $dir, $nom, $ext, $f, $sha, $bytes, $rel) {
        $dup = md_buscar_duplicado($u, $base, $sha, $bytes);
        if ($dup !== null) throw md_error_duplicado($dup);
        $final = md_nombre_libre($dir, $nom . '.' . $ext);
        if (!move_uploaded_file((string)$f['tmp_name'], $dir . '/' . $final)) throw new MdError('No se pudo guardar el archivo.');
        @chmod($dir . '/' . $final, 0640);
        md_hash_registrar($u, ($rel === '' ? '' : trim($rel, '/') . '/') . $final, $dir . '/' . $final, $sha);
        return $final;
    });
    return ['nombre' => $final, 'ruta' => ($rel === '' ? '' : trim($rel, '/') . '/') . $final, 'bytes' => $bytes];
}


/* ---------- Disco y subidas por partes (archivos grandes) ---------- */

/** Tope real para guardar una hoja/presentación del editor: el JSON se procesa en memoria, así que depende de memory_limit. */
function md_office_max(): int {
    if (MD_OFFICE_MAX > 0) return MD_OFFICE_MAX;
    $m = trim((string)ini_get('memory_limit'));
    if ($m === '' || $m === '-1') return 256 * 1024 * 1024;
    $n = (int)$m; $u = strtolower(substr($m, -1));
    if ($u === 'g') $n *= 1024 ** 3; elseif ($u === 'm') $n *= 1024 ** 2; elseif ($u === 'k') $n *= 1024;
    return max(20 * 1024 * 1024, intdiv($n, 5));
}

function md_disco_libre(): int {
    $b = @disk_free_space(MD_DIR);
    if ($b === false) $b = @disk_free_space('/');
    return $b === false ? 0 : (int)$b;
}

function md_cabe_en_disco(int $bytes): void {
    $libre = md_disco_libre();
    if ($libre <= 0 || ($libre - max(0, $bytes)) < MD_DISCO_MIN_LIBRE) {
        throw new MdError('No hay espacio suficiente en el servidor. Tienen que quedar al menos ' . md_tam(MD_DISCO_MIN_LIBRE) . ' libres.');
    }
}

/* Las partes viven en la carpeta del propio usuario (fuera de "archivos" y de "papelera", así no las ve ni las lista). */
function md_tmp_subidas(array $u): string {
    $d = md_raiz_usuario($u) . '/.subidas';
    md_mkdir($d);
    return $d;
}

function md_subida_id_ok(string $id): bool { return (bool)preg_match('/\A[a-f0-9]{32}\z/', $id); }

function md_subida_borrar(array $u, string $id): void {
    if (!md_subida_id_ok($id)) return;
    $base = realpath(md_tmp_subidas($u));
    $d = realpath(md_tmp_subidas($u) . '/' . $id);
    if ($base === false || $d === false || strpos($d, $base . '/') !== 0) return;
    foreach (['datos', 'meta.json'] as $f) if (is_file($d . '/' . $f)) @unlink($d . '/' . $f);
    @rmdir($d);
}

function md_subidas_viejas(array $u): void {
    $base = md_tmp_subidas($u);
    foreach ((array)@scandir($base) as $n) {
        if (!is_string($n) || !md_subida_id_ok($n)) continue;
        $m = json_decode((string)@file_get_contents($base . '/' . $n . '/meta.json'), true);
        $t = (int)($m['creado'] ?? (@filemtime($base . '/' . $n) ?: 0));
        if ($t > 0 && $t < time() - 86400) md_subida_borrar($u, $n);
    }
}

/** Bytes ya recibidos en subidas por partes sin terminar (cuentan para la cuota mientras se suben). */
function md_subidas_pendientes(array $u): int {
    $t = 0;
    $base = md_tmp_subidas($u);
    foreach ((array)@scandir($base) as $n) {
        if (!is_string($n) || !md_subida_id_ok($n)) continue;
        $f = $base . '/' . $n . '/datos';
        if (is_file($f)) $t += (int)filesize($f);
    }
    return $t;
}

function md_subir_parte(array $u, string $base, string $rel, array $f, string $id, string $nombre, int $total): array {
    $dir = md_abs($base, $rel, 'dir');
    $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) throw new MdError('La parte es demasiado grande para el servidor.');
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string)($f['tmp_name'] ?? ''))) throw new MdError('No llegó la parte. Intenta de nuevo.');
    $bp = (int)filesize((string)$f['tmp_name']);
    if ($bp <= 0 || $bp > MD_PARTE_MAX) throw new MdError('Parte inválida.');
    if ($total <= 0) throw new MdError('El archivo está vacío.');
    md_subidas_viejas($u);
    $sub = md_tmp_subidas($u);
    if ($id === '') {
        md_cuota_ok($u, $total + md_subidas_pendientes($u));
        md_cabe_en_disco($total);
        $id = bin2hex(random_bytes(16));
        md_mkdir($sub . '/' . $id);
        if (file_put_contents($sub . '/' . $id . '/datos', '') === false) throw new MdError('No se pudo preparar la subida.');
        file_put_contents($sub . '/' . $id . '/meta.json', json_encode(['rel' => trim($rel, '/'), 'nombre' => $nombre, 'total' => $total, 'recibido' => 0, 'creado' => time()], JSON_UNESCAPED_UNICODE));
    }
    if (!md_subida_id_ok($id) || !is_file($sub . '/' . $id . '/datos')) throw new MdError('No se encontró la subida. Vuelve a intentarlo.');
    $meta = json_decode((string)file_get_contents($sub . '/' . $id . '/meta.json'), true);
    if (!is_array($meta) || (string)$meta['rel'] !== trim($rel, '/') || (int)$meta['total'] !== $total) throw new MdError('La subida no coincide.');
    $rec = (int)$meta['recibido'];
    if ($rec + $bp > $total) throw new MdError('La subida se pasó del tamaño del archivo.');
    $in = fopen((string)$f['tmp_name'], 'rb');
    $out = fopen($sub . '/' . $id . '/datos', 'ab');
    if (!$in || !$out) throw new MdError('No se pudo guardar la parte.');
    $n = (int)stream_copy_to_stream($in, $out);
    fclose($in); fclose($out);
    $rec += $n;
    $meta['recibido'] = $rec;
    file_put_contents($sub . '/' . $id . '/meta.json', json_encode($meta, JSON_UNESCAPED_UNICODE));
    if ($rec < $total) return ['id' => $id, 'recibido' => $rec, 'total' => $total, 'listo' => false];
    $datos = $sub . '/' . $id . '/datos';
    clearstatcache(true, $datos);
    if ($rec !== $total || (int)filesize($datos) !== $total) { md_subida_borrar($u, $id); throw new MdError('El archivo no llegó completo. Intenta de nuevo.'); }
    try {
        $ext = md_validar_subida($datos, (string)$meta['nombre'], $total);
    } catch (MdError $e) { md_subida_borrar($u, $id); throw $e; }
    try { $nom = md_limpiar_nombre(md_base_nombre(basename(str_replace('\\', '/', (string)$meta['nombre'])))); } catch (MdError $e) { $nom = 'archivo'; }
    $sha = (string)hash_file('sha256', $datos);
    try {
        $final = md_con_candado($u, function () use ($u, $base, $dir, $nom, $ext, $datos, $sha, $total, $rel) {
            $dup = md_buscar_duplicado($u, $base, $sha, $total);
            if ($dup !== null) throw md_error_duplicado($dup);
            $final = md_nombre_libre($dir, $nom . '.' . $ext);
            if (!rename($datos, $dir . '/' . $final)) throw new MdError('No se pudo guardar el archivo.');
            @chmod($dir . '/' . $final, 0640);
            md_hash_registrar($u, ($rel === '' ? '' : trim($rel, '/') . '/') . $final, $dir . '/' . $final, $sha);
            return $final;
        });
    } catch (MdError $e) { md_subida_borrar($u, $id); throw $e; }
    md_subida_borrar($u, $id);
    return ['id' => $id, 'recibido' => $rec, 'total' => $total, 'listo' => true,
            'nombre' => $final, 'ruta' => ($rel === '' ? '' : trim($rel, '/') . '/') . $final, 'bytes' => $total];
}

function md_renombrar(string $base, string $rel, string $nuevo): string {
    $segs = md_segmentos($rel);
    if (!$segs) throw new MdError('No se puede renombrar la raíz.');
    $abs = md_abs($base, $rel);
    $esDir = is_dir($abs);
    $n = md_limpiar_nombre($nuevo);
    if (!$esDir) {
        $ext = md_ext(basename($abs));
        $b = md_ext($n) === $ext ? md_base_nombre($n) : $n;           // la extensión no se cambia
        $n = md_limpiar_nombre($b) . ($ext !== '' ? '.' . $ext : '');
        if (!md_segmento_ok($n)) throw new MdError('Escribe un nombre válido.');
    }
    $padre = dirname($abs);
    if ($n === basename($abs)) return $rel;
    if (file_exists($padre . '/' . $n) && strcasecmp($n, basename($abs)) !== 0) throw new MdError('Ya existe algo con ese nombre aquí.');
    if (!$esDir && strcasecmp($n, basename($abs)) !== 0) {
        /* link() falla si el nombre ya existe: así nunca se pisa otro archivo aunque llegue al mismo tiempo. */
        if (!@link($abs, $padre . '/' . $n)) throw new MdError('Ya existe algo con ese nombre aquí.');
        if (!@unlink($abs)) { @unlink($padre . '/' . $n); throw new MdError('No se pudo renombrar.'); }
    } elseif (!@rename($abs, $padre . '/' . $n)) throw new MdError('No se pudo renombrar.');
    array_pop($segs);
    $segs[] = $n;
    return md_rel($segs);
}

function md_a_papelera(array $u, string $base, string $rel): string {
    $segs = md_segmentos($rel);
    if (!$segs) throw new MdError('No se puede mandar la raíz a la papelera.');
    $abs = md_abs($base, $rel);
    $pap = md_base_papelera($u);
    $marca = md_ahora()->format('Ymd-His') . '-' . bin2hex(random_bytes(4));
    if (!@mkdir($pap . '/' . $marca, 0750)) throw new MdError('No se pudo preparar la papelera.');
    $nombre = basename($abs);
    $esDir = is_dir($abs);
    $bytes = $esDir ? md_bytes_rec($abs) : (int)filesize($abs);
    array_pop($segs);
    file_put_contents($pap . '/' . $marca . '/.meta.json', json_encode([
        'nombre' => $nombre, 'origen' => md_rel($segs), 'tipo' => $esDir ? 'carpeta' : 'archivo',
        'bytes' => $bytes, 'fecha' => md_ahora()->format('c'),
    ], JSON_UNESCAPED_UNICODE));
    if (!@rename($abs, $pap . '/' . $marca . '/' . $nombre)) {
        @unlink($pap . '/' . $marca . '/.meta.json');
        @rmdir($pap . '/' . $marca);
        throw new MdError('No se pudo mandar a la papelera.');
    }
    return $marca;
}

function md_marca_ok(string $m): bool { return (bool)preg_match('/\A\d{8}-\d{6}-[a-f0-9]{8}\z/', $m); }

function md_papelera(array $u): array {
    $pap = md_base_papelera($u);
    $out = [];
    foreach ((array)scandir($pap) as $m) {
        if (!is_string($m) || !md_marca_ok($m) || !is_dir($pap . '/' . $m)) continue;
        $meta = json_decode((string)@file_get_contents($pap . '/' . $m . '/.meta.json'), true);
        if (!is_array($meta) || !md_segmento_ok((string)($meta['nombre'] ?? ''))) continue;
        $p = $pap . '/' . $m . '/' . $meta['nombre'];
        if (!file_exists($p)) continue;
        $ext = md_ext((string)$meta['nombre']);
        $out[] = ['marca' => $m, 'nombre' => (string)$meta['nombre'], 'origen' => (string)($meta['origen'] ?? ''),
                  'tipo' => (string)($meta['tipo'] ?? 'archivo'), 'bytes' => (int)($meta['bytes'] ?? 0),
                  'fecha' => (string)($meta['fecha'] ?? ''), 'mtime' => (int)filemtime($pap . '/' . $m),
                  'icono' => ($meta['tipo'] ?? '') === 'carpeta' ? 'fd-folder' : ((md_editables()[$ext][4] ?? false) ? md_editables()[$ext][3] : (md_tipos()[$ext][3] ?? 'fd-file'))];
    }
    usort($out, function ($a, $b) { return strcmp($b['marca'], $a['marca']); });
    return $out;
}

function md_restaurar(array $u, string $base, string $marca): string {
    if (!md_marca_ok($marca)) throw new MdError('No encontrado en la papelera.');
    $pap = md_base_papelera($u);
    $meta = json_decode((string)@file_get_contents($pap . '/' . $marca . '/.meta.json'), true);
    if (!is_array($meta) || !md_segmento_ok((string)($meta['nombre'] ?? ''))) throw new MdError('No encontrado en la papelera.');
    $src = $pap . '/' . $marca . '/' . $meta['nombre'];
    if (!file_exists($src) || is_link($src)) throw new MdError('No encontrado en la papelera.');
    $origen = '';
    try { $destDir = md_abs($base, (string)($meta['origen'] ?? ''), 'dir'); $origen = (string)$meta['origen']; }
    catch (Throwable $e) { $destDir = $base; }
    $n = md_nombre_libre($destDir, (string)$meta['nombre'], is_dir($src));
    if (!@rename($src, $destDir . '/' . $n)) throw new MdError('No se pudo restaurar.');
    @unlink($pap . '/' . $marca . '/.meta.json');
    @rmdir($pap . '/' . $marca);
    return ($origen === '' ? '' : trim($origen, '/') . '/') . $n;
}

function md_borrar_rec(string $p): void {
    if (is_link($p) || is_file($p)) { @unlink($p); return; }
    if (!is_dir($p)) return;
    foreach ((array)scandir($p) as $x) {
        if ($x === '.' || $x === '..' || !is_string($x)) continue;
        md_borrar_rec($p . '/' . $x);
    }
    @rmdir($p);
}

/** Borra para siempre UN elemento de la papelera del propio usuario. */
function md_eliminar_definitivo(array $u, string $marca): void {
    if (!md_marca_ok($marca)) throw new MdError('No encontrado en la papelera.');
    $pap = md_base_papelera($u);
    $p = realpath($pap . '/' . $marca);
    if ($p === false || strpos($p, $pap . '/') !== 0 || !is_dir($p)) throw new MdError('No encontrado en la papelera.');
    md_borrar_rec($p);
}

/* ---------- Documentos del editor ---------- */

/** Allowlist de HTML (lo que produce el editor TipTap). Todo lo demás se quita. */
function md_html_limpio(string $html): string {
    if (strlen($html) > MD_DOC_MAX) throw new MdError('El documento es demasiado grande (máx. ' . md_tam(MD_DOC_MAX) . ').');
    if (trim($html) === '') return '';
    $tags = ['p', 'h1', 'h2', 'h3', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'mark', 'span', 'a', 'ul', 'ol', 'li',
             'br', 'hr', 'blockquote', 'code', 'pre', 'label', 'input', 'div'];
    $attrs = ['style', 'href', 'target', 'rel', 'data-type', 'data-checked', 'data-indent', 'data-color', 'type', 'checked', 'start', 'colspan'];
    $css = ['color', 'background-color', 'font-family', 'font-size', 'line-height', 'text-align'];
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="md-root">' . $html . '</div>', LIBXML_NONET | LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $root = $doc->getElementById('md-root');
    if (!$root) return '';
    $limpiar = function (DOMNode $n) use (&$limpiar, $tags, $attrs, $css, $doc) {
        for ($i = $n->childNodes->length - 1; $i >= 0; $i--) {
            $c = $n->childNodes->item($i);
            if ($c instanceof DOMText) continue;
            if (!($c instanceof DOMElement)) { $n->removeChild($c); continue; }
            $tag = strtolower($c->tagName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'link', 'meta', 'form', 'textarea', 'select', 'button', 'img', 'video', 'audio', 'source'], true)) {
                $n->removeChild($c);
                continue;
            }
            $limpiar($c);
            if (!in_array($tag, $tags, true)) {                    // etiqueta no permitida: se queda su contenido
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
                    if (!preg_match('~\A(https?://|mailto:|#)~i', trim($v))) $c->removeAttribute('href');
                } elseif ($an === 'style') {
                    $ok = [];
                    foreach (explode(';', $v) as $decl) {
                        $kv = explode(':', $decl, 2);
                        if (count($kv) !== 2) continue;
                        $k = strtolower(trim($kv[0])); $val = trim($kv[1]);
                        if (!in_array($k, $css, true)) continue;
                        if (preg_match('/url\s*\(|expression|javascript:|[<>\\\\]|@import/i', $val)) continue;
                        if (!preg_match('/\A[#a-zA-Z0-9 ,.\'"%()\-]{1,120}\z/', $val)) continue;
                        $ok[] = $k . ': ' . $val;
                    }
                    if ($ok) $c->setAttribute('style', implode('; ', $ok)); else $c->removeAttribute('style');
                } elseif ($an === 'target') {
                    $c->setAttribute('target', '_blank');
                } elseif ($an === 'rel') {
                    $c->setAttribute('rel', 'noopener noreferrer nofollow');
                } elseif ($an === 'type') {
                    if ($tag !== 'input' || strtolower($v) !== 'checkbox') $c->removeAttribute('type');
                }
            }
            if ($tag === 'input' && strtolower((string)$c->getAttribute('type')) !== 'checkbox') $n->removeChild($c);
        }
    };
    $limpiar($root);
    $out = '';
    foreach ($root->childNodes as $c) $out .= $doc->saveHTML($c);
    return $out;
}

function md_crear_doc(array $u, string $base, string $rel, string $nombre): string {
    $dir = md_abs($base, $rel, 'dir');
    $n = md_limpiar_nombre($nombre === '' ? 'Documento sin título' : $nombre);
    $final = md_nombre_libre($dir, $n . '.' . MD_DOC_EXT);
    md_cuota_ok($u, 0);
    if (file_put_contents($dir . '/' . $final, '', LOCK_EX) === false) throw new MdError('No se pudo crear el documento.');
    @chmod($dir . '/' . $final, 0640);
    return ($rel === '' ? '' : trim($rel, '/') . '/') . $final;
}

function md_doc_version(string $abs): string {
    clearstatcache(true, $abs);
    return substr(sha1((string)filemtime($abs) . '|' . (string)filesize($abs) . '|' . sha1_file($abs)), 0, 16);
}

/** Guarda un documento. $version = la que tenía el editor (evita pisar cambios de otra pestaña). */
function md_guardar_doc(array $u, string $base, string $rel, string $html, string $version, bool $forzar = false): array {
    $abs = md_abs($base, $rel, 'file');
    if (md_ext($abs) !== MD_DOC_EXT) throw new MdError('Sólo los documentos del drive se editan aquí.');
    if (!$forzar && $version !== '' && !hash_equals(md_doc_version($abs), $version)) {
        throw new MdError('CONFLICTO');
    }
    $limpio = md_html_limpio($html);
    $extra = strlen($limpio) - (int)filesize($abs);
    if ($extra > 0) md_cuota_ok($u, $extra);
    $tmp = $abs . '.tmp-' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $limpio, LOCK_EX) === false) throw new MdError('No se pudo guardar.');
    @chmod($tmp, 0640);
    if (!@rename($tmp, $abs)) { @unlink($tmp); throw new MdError('No se pudo guardar.'); }
    return ['version' => md_doc_version($abs), 'bytes' => strlen($limpio), 'mtime' => (int)filemtime($abs)];
}

/* ---------- CSRF ---------- */

function md_csrf(array $u, ?string $dia = null): string {
    $dia = $dia ?? md_ahora()->format('Y-m-d');
    return hash_hmac('sha256', 'csrf|' . $u['email'] . '|' . $dia, md_clave());
}

function md_csrf_ok(array $u, string $t): bool {
    if ($t === '') return false;
    $hoy = md_ahora();
    foreach ([$hoy, $hoy->modify('-1 day')] as $d) if (hash_equals(md_csrf($u, $d->format('Y-m-d')), $t)) return true;
    return false;
}

function md_origen_ok(): bool {
    $o = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($o !== '') return in_array(rtrim($o, '/'), MD_ORIGENES, true);
    $r = (string)($_SERVER['HTTP_REFERER'] ?? '');
    if ($r === '') return true;
    foreach (MD_ORIGENES as $ok) if (strpos($r, $ok . '/') === 0) return true;
    return false;
}

function md_url(string $rel = '', array $extra = []): string {
    $q = $extra;
    if ($rel !== '') $q = ['r' => $rel] + $q;
    return '/panel/drive/' . ($q ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '');
}
