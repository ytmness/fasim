<?php
declare(strict_types=1);
/*
 * Archivo FASIM v2: repositorio de documentos del sindicato.
 * Por EMPRESA (sin nivel planta):
 *   1. Antecedentes de registro (2022 hacia atrás, sin años) › 4 subcarpetas fijas
 *   2. Contratos / Revisiones › Año (2023 → año actual, automáticos) › Trámite › 5 subcarpetas fijas + checklist
 *   3. PTU y RIT (subs PTU + RIT) · 4. Minutas y oficios · Otros documentos (admiten documentos directos)
 * Carpetas extra (titular/admin crean; creador/admin renombran y mueven) debajo de cualquier sección,
 * salvo en la raíz de la empresa y en la raíz de "2. Contratos / Revisiones" (ahí sólo van años).
 * Los documentos viven FUERA del docroot (FA_DIR) y sólo salen por /panel/archivo/descargar.php.
 * Titulares y admins: /etc/fasim-panel/archivo-titulares.txt + FA_DIR/titulares.json.
 */

if (!defined('FA_DIR')) define('FA_DIR', '/var/lib/fasim-panel/archivo'); // definible antes (pruebas)
if (!defined('FA_CONF')) define('FA_CONF', '/etc/fasim-panel/archivo-titulares.txt'); // definible antes (pruebas)
const FA_VERSION_DATOS = 2;
const FA_ANIO_INICIAL = 2023;          // "2. Contratos / Revisiones" empieza aquí; lo anterior va a Antecedentes
const FA_ANIO_MAX = 2100;
const FA_MAX_BYTES = 0; // 0 = sin tope por archivo; el límite real es dejar 10 GB libres en el disco
const FA_DISCO_MIN_LIBRE = 10 * 1024 * 1024 * 1024;
const FA_PARTE_MAX = 16 * 1024 * 1024; // tamaño máximo de cada parte en subidas por trozos
const FA_ORIGENES  = ['https://fasim.com.mx', 'https://www.fasim.com.mx'];
const FA_EXTRA_MAX_PROF = 8;           // niveles seguidos de carpetas extra
const FA_C_MAX_SEG = 24;
const FA_NOTA_MAX = 2000;
const FA_REQ_MAX = 60;                 // requisitos por tipo de trámite

/* ---------- Utilidades (v1) ---------- */

function fa_h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ext => [mimes aceptados por fileinfo, mime con que se sirve, etiqueta] */
function fa_tipos_archivo(): array {
    $ole = ['application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-office', 'application/CDFV2',
            'application/x-ole-storage', 'application/octet-stream'];
    $zip = ['application/zip', 'application/octet-stream', 'application/x-zip-compressed'];
    $docx = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    $xlsx = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    return [
        'pdf'  => [['application/pdf'], 'application/pdf', 'PDF'],
        'doc'  => [$ole, 'application/msword', 'Word'],
        'docx' => [array_merge([$docx], $zip), $docx, 'Word'],
        'xls'  => [$ole, 'application/vnd.ms-excel', 'Excel'],
        'xlsx' => [array_merge([$xlsx], $zip), $xlsx, 'Excel'],
        'csv'  => [['text/plain', 'text/csv', 'application/csv'], 'text/csv', 'Excel'],
        'jpg'  => [['image/jpeg'], 'image/jpeg', 'Imagen'],
        'jpeg' => [['image/jpeg'], 'image/jpeg', 'Imagen'],
        'png'  => [['image/png'], 'image/png', 'Imagen'],
        'gif'  => [['image/gif'], 'image/gif', 'Imagen'],
        'webp' => [['image/webp'], 'image/webp', 'Imagen'],
        'heic' => [['image/heic', 'image/heif', 'image/heic-sequence', 'application/octet-stream'], 'image/heic', 'Imagen'],
        'heif' => [['image/heic', 'image/heif', 'application/octet-stream'], 'image/heif', 'Imagen'],
    ];
}

function fa_accept_attr(): string {
    return implode(',', array_map(function ($e) { return '.' . $e; }, array_keys(fa_tipos_archivo())));
}

function fa_ascii(string $s): string {
    $map = ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n','Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O',
            'Ú'=>'U','Ü'=>'U','Ñ'=>'N','à'=>'a','è'=>'e','ì'=>'i','ò'=>'o','ù'=>'u','ç'=>'c','Ç'=>'C','º'=>'o','ª'=>'a'];
    $s = strtr($s, $map);
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//IGNORE', $s);
        if (is_string($t)) $s = $t;
    }
    return $s;
}

function fa_slug(string $s): string {
    $s = strtolower(fa_ascii($s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim(substr(trim((string)$s, '-'), 0, 40), '-');
}

function fa_limpiar_texto(string $s, int $max = 80): string {
    $s = preg_replace('/[\x00-\x1F\x7F<>]/u', '', $s);
    $s = trim(preg_replace('/\s+/u', ' ', (string)$s));
    return mb_substr($s, 0, $max, 'UTF-8');
}

function fa_nombre_seguro(string $orig, string $ext): string {
    $base = pathinfo($orig, PATHINFO_FILENAME);
    $t = fa_ascii((string)$base);
    $t = preg_replace('/[^A-Za-z0-9 ._()\-]+/', '-', $t);
    $t = preg_replace('/\s+/', ' ', (string)$t);
    $t = preg_replace('/-{2,}/', '-', (string)$t);
    $t = preg_replace('/\.{2,}/', '.', (string)$t);
    $t = trim((string)$t, " .-_");
    if ($t === '') $t = 'documento';
    $t = rtrim(substr($t, 0, 100), " .-_");
    return $t . '.' . $ext;
}

function fa_nombre_libre(string $dir, string $nombre): string {
    if (!file_exists($dir . '/' . $nombre)) return $nombre;
    $ext = pathinfo($nombre, PATHINFO_EXTENSION);
    $base = pathinfo($nombre, PATHINFO_FILENAME);
    for ($i = 2; $i < 1000; $i++) {
        $n = $base . ' (' . $i . ')' . ($ext !== '' ? '.' . $ext : '');
        if (!file_exists($dir . '/' . $n)) return $n;
    }
    return $base . '-' . bin2hex(random_bytes(3)) . ($ext !== '' ? '.' . $ext : '');
}

function fa_tam(int $b): string {
    if ($b >= 1048576) return rtrim(rtrim(number_format($b / 1048576, 1), '0'), '.') . ' MB';
    if ($b >= 1024) return number_format($b / 1024, 0) . ' KB';
    return $b . ' B';
}

function fa_ahora(): DateTimeImmutable {
    if (PHP_SAPI === 'cli' && defined('FA_AHORA_PRUEBA')) return new DateTimeImmutable((string)FA_AHORA_PRUEBA, new DateTimeZone('America/Monterrey'));
    return new DateTimeImmutable('now', new DateTimeZone('America/Monterrey'));
}

function fa_mkdir(string $d): void {
    if (!is_dir($d) && !@mkdir($d, 0750, true) && !is_dir($d)) {
        throw new RuntimeException('No se pudo crear la carpeta de almacenamiento.');
    }
}

function fa_con_candado(callable $fn) {
    fa_mkdir(FA_DIR);
    $fh = fopen(FA_DIR . '/.candado', 'c');
    if (!$fh) throw new RuntimeException('No se pudo bloquear el archivo.');
    flock($fh, LOCK_EX);
    try { return $fn(); } finally { flock($fh, LOCK_UN); fclose($fh); }
}

function fa_json_leer(string $path, array $def): array {
    if (!is_file($path)) return $def;
    $j = json_decode((string)file_get_contents($path), true);
    return is_array($j) ? $j : $def;
}

function fa_json_escribir(string $path, array $data): void {
    $tmp = $path . '.tmp' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) {
        throw new RuntimeException('No se pudo guardar.');
    }
    chmod($tmp, 0640);
    rename($tmp, $path);
}

/* ---------- Catálogos fijos v2 ---------- */

/* Secciones de cada empresa, en orden. 'archivos': admite documentos en su raíz. 'extras': admite carpetas extra. */
function fa_secciones(): array {
    return [
        '1-antecedentes' => [
            'nombre' => '1. Antecedentes de registro', 'corto' => 'Antecedentes de registro',
            'desc' => '2022 hacia atrás, sin años. Las subcarpetas se eligen (no vienen todas vacías).',
            'archivos' => false, 'extras' => true, 'subs' => [],
        ],
        '2-contratos' => [
            'nombre' => '2. Contratos / Revisiones', 'corto' => 'Contratos / Revisiones',
            'desc' => 'Por año (2023 en adelante), con trámites', 'archivos' => false, 'extras' => true, 'subs' => [],
        ],
        '3-ptu-rit' => [
            'nombre' => '3. PTU y RIT', 'corto' => 'PTU y RIT',
            'desc' => 'Participación de utilidades y reglamento interior',
            'archivos' => false, 'extras' => true,
            'subs' => [
                'ptu' => 'PTU',
                'rit' => 'RIT',
            ],
        ],
        '4-minutas' => [
            'nombre' => '4. Minutas y oficios', 'corto' => 'Minutas y oficios',
            'desc' => 'Acuerdos firmados, oficios de liberación de delegados, cuotas',
            'archivos' => true, 'extras' => true, 'subs' => [],
        ],
        '5-otros' => [
            'nombre' => 'Otros documentos', 'corto' => 'Otros documentos',
            'desc' => 'Carpeta libre (p. ej. subcontratos de satélites)',
            'archivos' => true, 'extras' => true, 'subs' => [],
        ],
    ];
}

/* Catálogo opcional de antecedentes: se activan al crear la empresa o con «Agregar carpetas…». */
function fa_antecedentes_catalogo(): array {
    return [
        'constancia-legitimacion'      => 'Constancia de legitimación',
        'constancia-representatividad' => 'Constancia de representatividad',
        'resoluciones-positivas'       => 'Resoluciones positivas',
        'contratos-anteriores'         => 'Contratos anteriores y acuerdos',
    ];
}

function fa_antecedentes_subs(array $emp): array {
    $cat = fa_antecedentes_catalogo();
    $out = [];
    foreach ((array)($emp['antecedentes_subs'] ?? []) as $k) {
        $k = (string)$k;
        if (isset($cat[$k])) $out[$k] = $cat[$k];
    }
    return $out;
}

function fa_seccion_subs(string $seccion, array $emp): array {
    if ($seccion === '1-antecedentes') return fa_antecedentes_subs($emp);
    return fa_secciones()[$seccion]['subs'] ?? [];
}

function fa_sub_desc(string $seccion, string $sub): string {
    if ($sub === 'resoluciones-positivas') return 'Sólo resoluciones positivas (no prevenciones)';
    if ($seccion === '1-antecedentes' && $sub === 'contratos-anteriores') return 'Contratos y acuerdos de 2022 hacia atrás';
    if ($seccion === '3-ptu-rit' && $sub === 'ptu') return 'Participación de utilidades (sin años obligatorios)';
    if ($seccion === '3-ptu-rit' && $sub === 'rit') return 'Reglamento interior de trabajo';
    return '';
}

/* Subcarpetas fijas de cada trámite. */
function fa_tramite_subs(): array {
    return [
        'contratos-convenios'          => 'Contratos y/o convenios',
        'resoluciones-positivas'       => 'Resoluciones positivas',
        'fotografias'                  => 'Carpeta de fotografías',
        'constancia-representatividad' => 'Constancia de representatividad',
        'documentos-consulta'          => 'Documentos de consulta',
    ];
}

function fa_tramite_sub_desc(string $sub): string {
    $d = [
        'resoluciones-positivas' => 'Sólo resoluciones positivas (no prevenciones)',
        'documentos-consulta'    => 'Padrón o listados con folios, actas de resultados, cartas poder, INE, carpeta completa subida al Centro',
        'fotografias'            => 'Fotos de la votación o consulta',
    ];
    return $d[$sub] ?? '';
}

function fa_tipos_tramite(): array {
    return [
        'contrato-inicial'    => 'Contrato inicial',
        'revision-integral'   => 'Revisión integral',
        'revision-salarial'   => 'Revisión salarial (convenio salarial)',
        'reglamento-interior' => 'Reglamento interior de trabajo',
    ];
}

/* Tipos que llevan votación (fotos, padrón y actas). Revisión salarial NO. */
function fa_tipo_lleva_votacion(string $tipo): bool {
    return in_array($tipo, ['contrato-inicial', 'revision-integral'], true);
}

function fa_tipos_evento(): array {
    return [
        'salarial'   => 'Revisión salarial',
        'integral'   => 'Revisión integral / contrato',
        'contrato'   => 'Contrato inicial',
        'utilidades' => 'PTU / utilidades',
        'rit'        => 'Reglamento interior',
        'consulta'   => 'Consulta',
        'otro'       => 'Otro',
    ];
}

/* Nombres de sistema: no pueden usarse como segmento de una carpeta extra. Los choques con carpetas fijas,
   trámites o carpetas extra hermanas se revisan en el nivel donde se crea (fa_extra_slug_libre). */
function fa_segmentos_reservados(): array {
    // Incluye claves antiguas (3-ptu, 4-rit, 5-minutas, 6-otros) y catálogo de antecedentes.
    return array_merge(
        array_keys(fa_secciones()),
        array_keys(fa_antecedentes_catalogo()),
        array_keys(fa_tramite_subs()),
        ['3-ptu', '4-rit', '5-minutas', '6-otros', 'tmp-subidas', 'papelera', 'docs', 'hashes', 'notas', 'mini', 'ptu', 'rit']
    );
}

/* ---------- Titulares, admins e identidad (v1) ---------- */

/*
 * Formato de FA_CONF (una regla por línea, separada por "|"; "#" = comentario):
 *   admin   | correo@fasim.com.mx | Nombre visible
 *   titular | slug-empresa        | correo@fasim.com.mx | Nombre visible
 *   basic   | usuario_htpasswd    | correo@fasim.com.mx      (puente temporal mientras no haya login Zoho)
 */
function fa_conf(bool $recargar = false): array {
    static $c = null;
    if ($recargar) $c = null;
    if ($c !== null) return $c;
    $c = ['admins' => [], 'titulares' => [], 'basic' => []];
    if (is_readable(FA_CONF)) {
        foreach ((array)file(FA_CONF, FILE_IGNORE_NEW_LINES) as $l) {
            $l = trim((string)$l);
            if ($l === '' || $l[0] === '#') continue;
            $p = array_map('trim', explode('|', $l));
            $tipo = strtolower($p[0] ?? '');
            if ($tipo === 'admin' && filter_var($p[1] ?? '', FILTER_VALIDATE_EMAIL)) {
                $c['admins'][strtolower($p[1])] = $p[2] ?? '';
            } elseif ($tipo === 'titular' && ($p[1] ?? '') !== '' && filter_var($p[2] ?? '', FILTER_VALIDATE_EMAIL)) {
                $c['titulares'][strtolower($p[1])] = ['correo' => strtolower($p[2]), 'nombre' => $p[3] ?? ''];
            } elseif ($tipo === 'basic' && ($p[1] ?? '') !== '' && filter_var($p[2] ?? '', FILTER_VALIDATE_EMAIL)) {
                $c['basic'][$p[1]] = strtolower($p[2]);
            }
        }
    }
    /* Asignaciones hechas desde el panel (alta automática o cambio del admin). Pisan al archivo de config para la misma empresa. */
    $j = fa_json_leer(FA_DIR . '/titulares.json', []);
    foreach ((array)($j['basic'] ?? []) as $user => $correo) {
        $user = (string)$user; $correo = strtolower(trim((string)$correo));
        if ($user !== '' && fa_correo_fasim($correo)) $c['basic'][$user] = $correo;
    }
    foreach ((array)($j['titulares'] ?? []) as $slug => $t) {
        if (!is_array($t) || !filter_var($t['correo'] ?? '', FILTER_VALIDATE_EMAIL)) {
            if (is_array($t) && (($t['correo'] ?? '') === '') && isset($c['titulares'][strtolower((string)$slug)])) {
                unset($c['titulares'][strtolower((string)$slug)]);
            }
            continue;
        }
        $c['titulares'][strtolower((string)$slug)] = ['correo' => strtolower((string)$t['correo']), 'nombre' => (string)($t['nombre'] ?? '')];
    }
    return $c;
}

function fa_titular(string $eslug): ?array {
    return fa_conf()['titulares'][$eslug] ?? null;
}

/* Sólo sesión Zoho (no el puente basic del usuario genérico "fasim"). */
function fa_via_es_zoho(array $id): bool {
    return ($id['via'] ?? '') === 'zoho' && ($id['correo'] ?? '') !== '';
}

/* Cualquier persona identificada por Zoho puede crear una empresa (y queda como titular). El puente basic no basta. */
function fa_puede_crear_empresa(?array $id = null): bool {
    return fa_via_es_zoho($id ?? fa_identidad());
}

function fa_correo_fasim(string $correo): bool {
    $correo = strtolower(trim($correo));
    return (bool)preg_match('/^[a-z0-9._%+\-]+@fasim\.com\.mx$/', $correo);
}

function fa_asignar_titular(string $eslug, string $correo, string $nombre = ''): void {
    $eslug = strtolower(trim($eslug));
    if ($eslug === '' || !preg_match('/^[a-z0-9-]+$/', $eslug)) throw new InvalidArgumentException('Empresa inválida.');
    $correo = strtolower(trim($correo));
    $nombre = fa_limpiar_texto($nombre, 80);
    if ($correo !== '') {
        if (!fa_correo_fasim($correo)) throw new InvalidArgumentException('El titular debe ser un correo @fasim.com.mx.');
        if ($nombre === '') $nombre = $correo;
    }
    $id = fa_identidad();
    fa_con_candado(function () use ($eslug, $correo, $nombre, $id) {
        $j = fa_json_leer(FA_DIR . '/titulares.json', ['titulares' => []]);
        if (!isset($j['titulares']) || !is_array($j['titulares'])) $j['titulares'] = [];
        if ($correo === '') {
            $j['titulares'][$eslug] = ['correo' => '', 'nombre' => '', 'quitado' => fa_ahora()->format('Y-m-d H:i:s'), 'por' => $id['correo']];
        } else {
            $j['titulares'][$eslug] = [
                'correo' => $correo, 'nombre' => $nombre,
                'asignado' => fa_ahora()->format('Y-m-d H:i:s'), 'por' => $id['correo'], 'via' => $id['via'],
            ];
        }
        fa_json_escribir(FA_DIR . '/titulares.json', $j);
    });
    fa_conf(true);
}

function fa_auto_titular_si_corresponde(string $eslug): bool {
    $id = fa_identidad();
    if (!fa_via_es_zoho($id)) return false;
    fa_asignar_titular($eslug, $id['correo'], $id['nombre']);
    return true;
}

function fa_puede_borrar(?string $eslug = null): bool {
    return !empty(fa_identidad()['admin']);
}

/* Vaciar o borrar definitivo en la papelera: sólo admin con sesión Zoho. */
function fa_puede_vaciar_papelera(?array $id = null): bool {
    $id = $id ?? fa_identidad();
    return !empty($id['admin']) && fa_via_es_zoho($id);
}

function fa_empresas_de(string $correo): array {
    $out = [];
    foreach (fa_conf()['titulares'] as $e => $t) if ($t['correo'] === $correo) $out[] = $e;
    return $out;
}

/* Identidad: 1) sesión Zoho válida (si existe la cookie), 2) usuario Basic Auth mapeado en "basic". */
function fa_identidad(): array {
    if (PHP_SAPI === 'cli' && defined('FA_PRUEBAS') && isset($GLOBALS['FA_ID_PRUEBA'])) {
        $p = $GLOBALS['FA_ID_PRUEBA'];
        $c = strtolower((string)($p['correo'] ?? ''));
        return ['correo' => $c, 'nombre' => (string)($p['nombre'] ?? $c), 'via' => (string)($p['via'] ?? 'zoho'), 'basic' => '',
                'admin' => $c !== '' && isset(fa_conf()['admins'][$c])];
    }
    static $id = null;
    if ($id !== null) return $id;
    $conf = fa_conf();
    $correo = ''; $nombre = ''; $via = 'ninguna';
    $lib = __DIR__ . '/zoho_auth.php';
    if (isset($_COOKIE['FASIMPANEL']) && is_file($lib)) {
        try {
            require_once $lib;
            $u = fasim_sesion_usuario();
            if ($u && !empty($u['email'])) {
                $correo = strtolower((string)$u['email']);
                $nombre = (string)($u['nombre'] ?? '');
                $via = 'zoho';
            }
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        } catch (Throwable $e) {
            error_log('fasim-archivo identidad zoho: ' . $e->getMessage());
        }
    }
    $basic = (string)($_SERVER['REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? '');
    if ($correo === '' && $basic !== '' && isset($conf['basic'][$basic])) {
        $correo = $conf['basic'][$basic];
        $via = 'basic:' . $basic;
    }
    if ($correo !== '' && $nombre === '') {
        $nombre = $conf['admins'][$correo] ?? '';
        if ($nombre === '') foreach ($conf['titulares'] as $t) if ($t['correo'] === $correo && $t['nombre'] !== '') { $nombre = $t['nombre']; break; }
    }
    $id = [
        'correo' => $correo,
        'nombre' => $nombre !== '' ? $nombre : ($correo !== '' ? $correo : ($basic !== '' ? $basic : 'Invitado')),
        'via'    => $via,
        'basic'  => $basic,
        'admin'  => $correo !== '' && isset($conf['admins'][$correo]),
    ];
    return $id;
}

function fa_puede_editar(string $eslug): bool {
    $id = fa_identidad();
    if ($id['correo'] === '') return false;
    if ($id['admin']) return true;
    $t = fa_titular($eslug);
    return $t !== null && $t['correo'] === $id['correo'];
}

/* ---------- Protección CSRF (v1) ---------- */

function fa_clave(): string {
    $f = FA_DIR . '/.clave';
    if (!is_file($f)) {
        fa_mkdir(FA_DIR);
        $tmp = $f . '.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, bin2hex(random_bytes(32)));
        chmod($tmp, 0600);
        @rename($tmp, $f);
    }
    return trim((string)file_get_contents($f));
}

function fa_csrf(?string $dia = null): string {
    $id = fa_identidad();
    $dia = $dia ?? fa_ahora()->format('Y-m-d');
    return hash_hmac('sha256', $id['correo'] . '|' . $id['via'] . '|' . $dia, fa_clave());
}

function fa_csrf_ok(string $t): bool {
    if ($t === '') return false;
    $hoy = fa_ahora();
    foreach ([$hoy, $hoy->modify('-1 day')] as $d) if (hash_equals(fa_csrf($d->format('Y-m-d')), $t)) return true;
    return false;
}

function fa_origen_ok(): bool {
    $o = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($o !== '') return in_array(rtrim($o, '/'), FA_ORIGENES, true);
    $r = (string)($_SERVER['HTTP_REFERER'] ?? '');
    if ($r === '') return true;
    foreach (FA_ORIGENES as $ok) if (strpos($r, $ok . '/') === 0) return true;
    return false;
}

/* ---------- Estructura v2 (empresas, años, trámites) ---------- */

function fa_estructura(): array {
    $e = fa_json_leer(FA_DIR . '/estructura.json', ['version' => FA_VERSION_DATOS, 'empresas' => []]);
    if (!isset($e['empresas']) || !is_array($e['empresas'])) $e['empresas'] = [];
    foreach ($e['empresas'] as &$emp) $emp = fa_empresa_normalizar($emp);
    unset($emp);
    return $e;
}

function fa_empresa_normalizar(array $emp): array {
    $emp['slug'] = (string)($emp['slug'] ?? '');
    $emp['nombre'] = (string)($emp['nombre'] ?? $emp['slug']);
    $emp['alias'] = (string)($emp['alias'] ?? '');
    if (!isset($emp['tramites']) || !is_array($emp['tramites'])) $emp['tramites'] = [];
    if (!isset($emp['anios_extra']) || !is_array($emp['anios_extra'])) $emp['anios_extra'] = [];
    $emp['anios_extra'] = array_values(array_unique(array_map('intval', $emp['anios_extra'])));
    if (array_key_exists('antecedentes_subs', $emp)) {
        $cat = fa_antecedentes_catalogo();
        $subs = [];
        foreach ((array)$emp['antecedentes_subs'] as $k) {
            $k = (string)$k;
            if (isset($cat[$k]) && !in_array($k, $subs, true)) $subs[] = $k;
        }
        $emp['antecedentes_subs'] = $subs;
    }
    return $emp;
}

function fa_guardar_estructura(array $e): void {
    $e['version'] = FA_VERSION_DATOS;
    usort($e['empresas'], function ($a, $b) { return strcasecmp((string)$a['nombre'], (string)$b['nombre']); });
    foreach ($e['empresas'] as &$emp) {
        $emp = fa_empresa_normalizar($emp);
        sort($emp['anios_extra']);
        usort($emp['tramites'], function ($x, $y) {
            return [(int)$x['anio'], (string)($x['creado'] ?? ''), (string)$x['id']] <=> [(int)$y['anio'], (string)($y['creado'] ?? ''), (string)$y['id']];
        });
    }
    unset($emp);
    fa_json_escribir(FA_DIR . '/estructura.json', $e);
}

function fa_empresa(string $slug): ?array {
    foreach (fa_estructura()['empresas'] as $e) if ($e['slug'] === $slug) return $e;
    return null;
}

/* Modifica una empresa dentro del candado. $fn recibe la empresa por referencia. */
function fa_editar_empresa(string $eslug, callable $fn) {
    $est = fa_estructura();
    foreach ($est['empresas'] as $i => $emp) {
        if ($emp['slug'] !== $eslug) continue;
        $r = $fn($est['empresas'][$i]);
        fa_guardar_estructura($est);
        return $r;
    }
    throw new InvalidArgumentException('Empresa no encontrada.');
}

function fa_anio_actual(): int {
    return (int)fa_ahora()->format('Y');
}

/* Años de "2. Contratos / Revisiones": 2023 → año actual (se calcula al listar con la fecha de Monterrey; el 1 de enero
   aparece solo), más los años futuros que haya abierto el administrador y cualquier año que ya tenga trámites. */
function fa_anios_empresa(array $emp): array {
    $cur = max(FA_ANIO_INICIAL, fa_anio_actual());
    $out = range(FA_ANIO_INICIAL, $cur);
    foreach ((array)($emp['anios_extra'] ?? []) as $a) {
        $a = (int)$a;
        if ($a >= FA_ANIO_INICIAL && $a <= FA_ANIO_MAX) $out[] = $a;
    }
    foreach ((array)($emp['tramites'] ?? []) as $t) {
        $a = (int)($t['anio'] ?? 0);
        if ($a >= FA_ANIO_INICIAL && $a <= FA_ANIO_MAX) $out[] = $a;
    }
    $out = array_values(array_unique($out));
    rsort($out);
    return $out;
}

function fa_anio_valido(array $emp, int $a): bool {
    return in_array($a, fa_anios_empresa($emp), true);
}

/* Sólo el administrador, y sólo años futuros (> año actual). Los años 2023..actual ya existen solos. */
function fa_abrir_anio_futuro(string $eslug, int $anio): void {
    $id = fa_identidad();
    if (empty($id['admin']) || !fa_via_es_zoho($id)) throw new RuntimeException('Sólo el administrador puede abrir un año futuro.');
    $cur = fa_anio_actual();
    if ($anio <= $cur) throw new InvalidArgumentException('Los años hasta ' . $cur . ' ya aparecen solos. Sólo se abren años futuros.');
    if ($anio > FA_ANIO_MAX) throw new InvalidArgumentException('Año inválido.');
    fa_con_candado(function () use ($eslug, $anio) {
        fa_editar_empresa($eslug, function (array &$emp) use ($anio) {
            if (in_array($anio, $emp['anios_extra'], true)) throw new InvalidArgumentException('Ese año ya está abierto.');
            $emp['anios_extra'][] = $anio;
        });
    });
}

function fa_dir_empresa(string $e): string {
    return FA_DIR . '/docs/' . $e;
}

function fa_crear_empresa(string $nombre, string $alias = '', array $antecedentes = []): array {
    $nombre = fa_limpiar_texto($nombre, 60);
    $slug = fa_slug($nombre);
    if ($nombre === '' || $slug === '') throw new InvalidArgumentException('Escribe el nombre de la empresa.');
    if (in_array($slug, ['_carpetas', 'docs', 'papelera'], true)) throw new InvalidArgumentException('Ese nombre no es válido.');
    $cat = fa_antecedentes_catalogo();
    $subs = [];
    foreach ($antecedentes as $k) {
        $k = (string)$k;
        if (isset($cat[$k]) && !in_array($k, $subs, true)) $subs[] = $k;
    }
    return fa_con_candado(function () use ($nombre, $slug, $alias, $subs) {
        $e = fa_estructura();
        foreach ($e['empresas'] as $x) if ($x['slug'] === $slug) throw new InvalidArgumentException('Esa empresa ya existe.');
        if (is_dir(fa_dir_empresa($slug))) throw new InvalidArgumentException('Ya hay una carpeta con ese nombre. Elige otro.');
        $id = fa_identidad();
        $nueva = fa_empresa_normalizar([
            'slug' => $slug, 'nombre' => $nombre, 'alias' => fa_limpiar_texto($alias, 120),
            'creado' => fa_ahora()->format('Y-m-d H:i:s'), 'creado_por' => $id['correo'],
            'tramites' => [], 'anios_extra' => [], 'antecedentes_subs' => $subs,
        ]);
        $e['empresas'][] = $nueva;
        fa_asegurar_secciones($slug, $nueva);
        fa_guardar_estructura($e);
        return $nueva;
    });
}

/* Activa subcarpetas de antecedentes (opción múltiple). Sólo agrega; no borra las que ya existen. */
function fa_activar_antecedentes(string $e, array $slugs): array {
    $id = fa_identidad();
    if (!fa_puede_editar($e)) throw new RuntimeException('Sólo el titular o el administrador pueden agregar carpetas de antecedentes.');
    $cat = fa_antecedentes_catalogo();
    $pedir = [];
    foreach ($slugs as $k) {
        $k = (string)$k;
        if (isset($cat[$k]) && !in_array($k, $pedir, true)) $pedir[] = $k;
    }
    if (!$pedir) throw new InvalidArgumentException('Elige al menos una carpeta de antecedentes.');
    return fa_con_candado(function () use ($e, $pedir, $cat) {
        return fa_editar_empresa($e, function (array &$emp) use ($e, $pedir, $cat) {
            $tiene = (array)($emp['antecedentes_subs'] ?? []);
            foreach ($pedir as $k) {
                if (!in_array($k, $tiene, true)) $tiene[] = $k;
                fa_mkdir(fa_dir_empresa($e) . '/1-antecedentes/' . $k);
            }
            $emp['antecedentes_subs'] = $tiene;
            $out = [];
            foreach ($tiene as $k) if (isset($cat[$k])) $out[$k] = $cat[$k];
            return ['antecedentes_subs' => $tiene, 'nombres' => $out];
        });
    });
}

/* Mueve/fusiona una carpeta de sección antigua y actualiza extras.json. */
function fa_migrar_ruta_seccion(string $e, string $de, string $a): void {
    if ($de === '' || $a === '' || $de === $a || !fa_c_ok($de) || !fa_c_ok($a)) return;
    $base = fa_dir_empresa($e);
    $src = $base . '/' . $de;
    $dst = $base . '/' . $a;
    if (is_dir($src)) {
        if (!is_dir($dst)) {
            fa_mkdir(dirname($dst));
            if (!@rename($src, $dst)) throw new RuntimeException('No se pudo migrar la carpeta ' . $de . '.');
        } else {
            foreach (scandir($src) ?: [] as $f) {
                if ($f === '.' || $f === '..') continue;
                $from = $src . '/' . $f;
                $to = $dst . '/' . $f;
                if (file_exists($to)) {
                    if (is_dir($from) && is_dir($to)) continue;
                    $to = $dst . '/' . fa_nombre_libre($dst, $f);
                }
                if (!@rename($from, $to)) throw new RuntimeException('No se pudo migrar el contenido de ' . $de . '.');
            }
            @rmdir($src);
        }
        fa_extras_reubicar($e, $de, $a);
    }
}

/* Rutas antiguas en enlaces guardados (3-ptu, 4-rit, …). */
function fa_c_alias_legacy(string $c): string {
    $c = trim($c, '/');
    $map = [
        '3-ptu' => '3-ptu-rit/ptu',
        '4-rit' => '3-ptu-rit/rit',
        '5-minutas' => '4-minutas',
        '6-otros' => '5-otros',
    ];
    foreach ($map as $de => $a) {
        if ($c === $de) return $a;
        if (strpos($c, $de . '/') === 0) return $a . substr($c, strlen($de));
    }
    return $c;
}

function fa_secciones_desactualizadas(string $e): bool {
    $base = fa_dir_empresa($e);
    if (!is_dir($base)) return false;
    if (is_dir($base . '/3-ptu') || is_dir($base . '/4-rit') || is_dir($base . '/5-minutas') || is_dir($base . '/6-otros')) return true;
    if (!is_dir($base . '/3-ptu-rit') || !is_dir($base . '/3-ptu-rit/ptu') || !is_dir($base . '/3-ptu-rit/rit')) return true;
    if (!is_dir($base . '/4-minutas') || !is_dir($base . '/5-otros')) return true;
    return false;
}

function fa_asegurar_secciones(string $e, ?array $emp = null): void {
    // Estructura previa: 3-ptu y 4-rit sueltas → 3-ptu-rit/{ptu,rit}; 5-minutas→4; 6-otros→5.
    fa_migrar_ruta_seccion($e, '3-ptu', '3-ptu-rit/ptu');
    fa_migrar_ruta_seccion($e, '4-rit', '3-ptu-rit/rit');
    fa_migrar_ruta_seccion($e, '5-minutas', '4-minutas');
    fa_migrar_ruta_seccion($e, '6-otros', '5-otros');
    $emp = $emp ?? fa_empresa($e);
    foreach (fa_secciones() as $k => $s) {
        fa_mkdir(fa_dir_empresa($e) . '/' . $k);
        foreach (array_keys(fa_seccion_subs($k, $emp ?: ['antecedentes_subs' => []])) as $sub) {
            fa_mkdir(fa_dir_empresa($e) . '/' . $k . '/' . $sub);
        }
    }
}

/* Migra antecedentes fijos antiguos → lista opcional por empresa (solo conserva carpetas con archivos). */
function fa_migrar_antecedentes_opcionales(string $e): void {
    $emp = fa_empresa($e);
    if (!$emp) return;
    if (array_key_exists('antecedentes_subs', $emp) && is_array($emp['antecedentes_subs'])) {
        // Ya migrada: sólo asegura dirs de las activas.
        foreach (array_keys(fa_antecedentes_subs($emp)) as $sub) fa_mkdir(fa_dir_empresa($e) . '/1-antecedentes/' . $sub);
        return;
    }
    $cat = fa_antecedentes_catalogo();
    $base = fa_dir_empresa($e) . '/1-antecedentes';
    $activas = [];
    foreach ($cat as $k => $_nom) {
        $dir = $base . '/' . $k;
        if (!is_dir($dir)) continue;
        [$n] = fa_conteo_rec($dir);
        if ($n > 0) $activas[] = $k;
        else {
            // Carpeta vacía del modelo viejo: se elimina para no mostrar huecos.
            $vacia = true;
            foreach (scandir($dir) ?: [] as $f) {
                if ($f === '.' || $f === '..') continue;
                $vacia = false;
                break;
            }
            if ($vacia) @rmdir($dir);
        }
    }
    fa_editar_empresa($e, function (array &$em) use ($activas) {
        $em['antecedentes_subs'] = $activas;
    });
    foreach ($activas as $sub) fa_mkdir($base . '/' . $sub);
}

/* Para empresas ya creadas: migra y completa carpetas si hace falta (con candado). */
function fa_preparar_empresa(string $e): void {
    if ($e === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $e)) return;
    $emp = fa_empresa($e);
    $migAnte = $emp && !array_key_exists('antecedentes_subs', $emp);
    if (!fa_secciones_desactualizadas($e) && !$migAnte) return;
    fa_con_candado(function () use ($e, $migAnte) {
        if ($migAnte) fa_migrar_antecedentes_opcionales($e);
        if (fa_secciones_desactualizadas($e)) fa_asegurar_secciones($e);
    });
}

/* ---------- Trámites (dentro de un año de "2. Contratos / Revisiones") ---------- */

function fa_tramite_c(int $anio, string $id): string {
    return '2-contratos/' . $anio . '/' . $id;
}

function fa_tramites(array $emp, ?int $anio = null): array {
    $out = [];
    foreach ((array)$emp['tramites'] as $t) {
        if (!is_array($t) || !isset(fa_tipos_tramite()[(string)($t['tipo'] ?? '')])) continue;
        if ($anio !== null && (int)$t['anio'] !== $anio) continue;
        $out[] = $t;
    }
    return $out;
}

function fa_tramite(array $emp, int $anio, string $id): ?array {
    foreach (fa_tramites($emp, $anio) as $t) if ((string)$t['id'] === $id) return $t;
    return null;
}

function fa_tramite_titulo(array $t): string {
    $tipos = fa_tipos_tramite();
    $n = $tipos[(string)$t['tipo']] ?? (string)$t['tipo'];
    $d = trim((string)($t['nombre'] ?? ''));
    return $d !== '' ? $n . ' — ' . $d : $n;
}

function fa_crear_tramite(string $e, int $anio, string $tipo, string $nombre = ''): array {
    $id = fa_identidad();
    if (!fa_puede_editar($e)) throw new RuntimeException('Sólo el titular o el administrador pueden registrar trámites.');
    if (!isset(fa_tipos_tramite()[$tipo])) throw new InvalidArgumentException('Elige el tipo de trámite.');
    fa_extra_nombre_bruto_ok($nombre);
    $nombre = fa_limpiar_texto($nombre, 80);
    return fa_con_candado(function () use ($e, $anio, $tipo, $nombre, $id) {
        return fa_editar_empresa($e, function (array &$emp) use ($e, $anio, $tipo, $nombre, $id) {
            if (!fa_anio_valido($emp, $anio)) throw new InvalidArgumentException('Ese año no está abierto.');
            $n = 1;
            do {
                $tid = $n === 1 ? $tipo : $tipo . '-' . $n;
                $n++;
                $c = fa_tramite_c($anio, $tid);
                $ocupado = fa_tramite($emp, $anio, $tid) || fa_extra($e, $c) || is_dir(fa_dir_empresa($e) . '/' . $c);
                if ($n > 200) throw new RuntimeException('No se pudo asignar un nombre al trámite.');
            } while ($ocupado);
            foreach (array_keys(fa_tramite_subs()) as $s) fa_mkdir(fa_dir_empresa($e) . '/' . $c . '/' . $s);
            $t = [
                'id' => $tid, 'anio' => $anio, 'tipo' => $tipo, 'nombre' => $nombre,
                'creado' => fa_ahora()->format('Y-m-d H:i:s'), 'creador' => $id['correo'], 'creador_nombre' => $id['nombre'],
                'checklist' => (object)[],
            ];
            $emp['tramites'][] = $t;
            return $t;
        });
    });
}

/* Sólo cambia la descripción visible (el tipo y la carpeta no cambian). */
function fa_renombrar_tramite(string $e, int $anio, string $tid, string $nombre): array {
    if (!fa_puede_editar($e)) throw new RuntimeException('Sólo el titular o el administrador pueden cambiar el trámite.');
    fa_extra_nombre_bruto_ok($nombre);
    $nombre = fa_limpiar_texto($nombre, 80);
    return fa_con_candado(function () use ($e, $anio, $tid, $nombre) {
        return fa_editar_empresa($e, function (array &$emp) use ($anio, $tid, $nombre) {
            foreach ($emp['tramites'] as &$t) {
                if ((int)$t['anio'] === $anio && (string)$t['id'] === $tid) { $t['nombre'] = $nombre; return $t; }
            }
            throw new InvalidArgumentException('Trámite no encontrado.');
        });
    });
}

/* ---------- Rutas: c = ruta relativa a docs/<empresa>/ ---------- */

function fa_c_segmento_ok(string $s): bool {
    return (bool)preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $s) && strlen($s) <= 60;
}

function fa_c_ok(string $c): bool {
    if ($c === '') return true;
    if (strpos($c, '..') !== false || strpos($c, '\\') !== false || $c[0] === '/' || substr($c, -1) === '/' || strpos($c, '//') !== false) return false;
    $p = explode('/', $c);
    if (count($p) > FA_C_MAX_SEG) return false;
    foreach ($p as $s) if (!fa_c_segmento_ok($s)) return false;
    return true;
}

function fa_c_padre(string $c): string {
    $i = strrpos($c, '/');
    return $i === false ? '' : substr($c, 0, $i);
}

/*
 * Valida c contra la estructura y regresa el nodo:
 *  tipo: raiz | seccion | sub | anio | tramite | tsub | extra
 *  archivos: admite documentos; extras: admite carpetas extra; dir: ruta absoluta; rel: "<e>/<c>"
 *  migas: [[nombre, c], ...] desde la sección
 */
function fa_nodo(string $e, string $c, ?array $emp = null): array {
    $c = fa_c_alias_legacy(trim($c, '/'));
    $emp = $emp ?? fa_empresa($e);
    if (!$emp) throw new InvalidArgumentException('Empresa no encontrada.');
    if (!fa_c_ok($c)) throw new InvalidArgumentException('Carpeta inválida.');
    $secs = fa_secciones();
    $n = ['tipo' => 'raiz', 'seccion' => '', 'anio' => 0, 'tramite' => null, 'extra' => null, 'sub' => '',
          'archivos' => false, 'extras' => true, 'prof_extra' => 0, 'nombre' => $emp['nombre']];
    $migas = [];
    $acc = '';
    foreach ($c === '' ? [] : explode('/', $c) as $s) {
        $acc = $acc === '' ? $s : $acc . '/' . $s;
        $sig = null;
        if ($n['tipo'] === 'raiz' && isset($secs[$s])) {
            $sig = ['tipo' => 'seccion', 'seccion' => $s, 'nombre' => $secs[$s]['nombre'],
                    'archivos' => $secs[$s]['archivos'], 'extras' => $secs[$s]['extras']];
        } elseif ($n['tipo'] === 'seccion' && $n['seccion'] === '2-contratos' && ctype_digit($s)) {
            if (!ctype_digit($s) || !fa_anio_valido($emp, (int)$s)) throw new InvalidArgumentException('Ese año no está abierto.');
            $sig = ['tipo' => 'anio', 'anio' => (int)$s, 'nombre' => $s, 'archivos' => false, 'extras' => true];
        } elseif ($n['tipo'] === 'seccion' && isset(fa_seccion_subs($n['seccion'], $emp)[$s])) {
            $sig = ['tipo' => 'sub', 'sub' => $s, 'nombre' => fa_seccion_subs($n['seccion'], $emp)[$s], 'archivos' => true, 'extras' => true];
        } elseif ($n['tipo'] === 'anio' && ($t = fa_tramite($emp, $n['anio'], $s))) {
            $sig = ['tipo' => 'tramite', 'tramite' => $t, 'nombre' => fa_tramite_titulo($t), 'archivos' => false, 'extras' => true];
        } elseif ($n['tipo'] === 'tramite' && isset(fa_tramite_subs()[$s])) {
            $sig = ['tipo' => 'tsub', 'sub' => $s, 'nombre' => fa_tramite_subs()[$s], 'archivos' => true, 'extras' => true];
        } elseif ($n['extras'] && ($x = fa_extra($e, $acc))) {
            $prof = $n['tipo'] === 'extra' ? $n['prof_extra'] + 1 : 1;
            if ($prof > FA_EXTRA_MAX_PROF) throw new InvalidArgumentException('Carpeta no encontrada.');
            $sig = ['tipo' => 'extra', 'extra' => $x, 'nombre' => (string)$x['nombre'], 'archivos' => true, 'extras' => true, 'prof_extra' => $prof];
        } else {
            throw new InvalidArgumentException('Carpeta no encontrada.');
        }
        if ($sig['tipo'] !== 'extra') { $sig['prof_extra'] = 0; $sig['extra'] = null; }
        if ($sig['tipo'] !== 'sub' && $sig['tipo'] !== 'tsub') $sig['sub'] = ($sig['tipo'] === 'extra') ? $n['sub'] : '';
        $n = array_merge($n, $sig);
        $migas[] = [$n['nombre'], $acc];
    }
    $n['e'] = $e;
    $n['emp'] = $emp;
    $n['c'] = $c;
    $n['rel'] = $c === '' ? $e : $e . '/' . $c;
    $n['dir'] = fa_dir_empresa($e) . ($c === '' ? '' : '/' . $c);
    $n['migas'] = $migas;
    $n['tramite_c'] = $n['tramite'] ? fa_tramite_c((int)$n['tramite']['anio'], (string)$n['tramite']['id']) : '';
    return $n;
}

/* Compatibilidad con el resto del código: [ruta absoluta, contexto]. */
function fa_resolver_c(string $e, string $c): array {
    $n = fa_nodo($e, $c);
    return [$n['dir'], ['emp' => $n['emp'], 'rel' => $n['rel'], 'c' => $n['c'], 'nodo' => $n]];
}

/* Carpeta donde se pueden subir documentos (crea el directorio si hace falta). */
function fa_carpeta_archivos(string $e, string $c): array {
    $n = fa_nodo($e, $c);
    if (!$n['archivos']) {
        throw new InvalidArgumentException('Aquí no se guardan documentos. Abre una subcarpeta (o una carpeta extra) y súbelos ahí.');
    }
    fa_mkdir($n['dir']);
    return [$n['dir'], ['emp' => $n['emp'], 'rel' => $n['rel'], 'c' => $n['c'], 'nodo' => $n]];
}

/* Hijos fijos (sin extras) de un nodo: [[slug, nombre, tipo, desc], ...] */
function fa_hijos_fijos(array $n): array {
    $out = [];
    if ($n['tipo'] === 'raiz') {
        foreach (fa_secciones() as $k => $s) $out[] = [$k, $s['nombre'], 'seccion', $s['desc']];
    } elseif ($n['tipo'] === 'seccion' && $n['seccion'] === '2-contratos') {
        foreach (fa_anios_empresa($n['emp']) as $a) $out[] = [(string)$a, (string)$a, 'anio', ''];
    } elseif ($n['tipo'] === 'seccion') {
        foreach (fa_seccion_subs($n['seccion'], $n['emp']) as $k => $nom) $out[] = [$k, $nom, 'sub', fa_sub_desc($n['seccion'], $k)];
    } elseif ($n['tipo'] === 'anio') {
        foreach (fa_tramites($n['emp'], $n['anio']) as $t) $out[] = [(string)$t['id'], fa_tramite_titulo($t), 'tramite', ''];
    } elseif ($n['tipo'] === 'tramite') {
        foreach (fa_tramite_subs() as $k => $nom) $out[] = [$k, $nom, 'tsub', fa_tramite_sub_desc($k)];
    }
    return $out;
}

/* Todas las carpetas de una empresa que admiten carpetas extra (para "Mover…"). [[c, etiqueta], ...] */
function fa_contenedores_extra(array $emp): array {
    $out = [];
    $e = $emp['slug'];
    $walk = function (string $c, string $label) use (&$walk, &$out, $e, $emp) {
        try { $n = fa_nodo($e, $c, $emp); } catch (Throwable $ex) { return; }
        if ($n['extras']) $out[] = [$c, $label];
        foreach (fa_hijos_fijos($n) as $h) $walk($c === '' ? $h[0] : $c . '/' . $h[0], ($label === '' ? '' : $label . ' › ') . $h[1]);
        foreach (fa_extras_hijos($e, $c) as $x) $walk((string)$x['c'], ($label === '' ? '' : $label . ' › ') . $x['nombre']);
    };
    $walk('', '');
    return $out;
}

/* ---------- Carpetas extra v2 (registro en extras.json por empresa + ruta c completa) ---------- */

function fa_extra_nombre_bruto_ok(string $nombre): void {
    if (strpos($nombre, '..') !== false || strpbrk($nombre, "/\\") !== false) {
        throw new InvalidArgumentException('El nombre no puede contener barras ni recorridos de ruta.');
    }
}

function fa_extras(): array {
    $j = fa_json_leer(FA_DIR . '/extras.json', ['version' => FA_VERSION_DATOS, 'carpetas' => []]);
    if (!isset($j['carpetas']) || !is_array($j['carpetas'])) $j['carpetas'] = [];
    $j['carpetas'] = array_values(array_filter($j['carpetas'], function ($x) {
        return is_array($x) && isset($x['e'], $x['c']) && fa_c_ok((string)$x['c']) && (string)$x['c'] !== '';
    }));
    return $j;
}

function fa_guardar_extras(array $j): void {
    $j['version'] = FA_VERSION_DATOS;
    $j['carpetas'] = array_values($j['carpetas']);
    fa_json_escribir(FA_DIR . '/extras.json', $j);
}

function fa_extra(string $e, string $c): ?array {
    if ($c === '' || !fa_c_ok($c)) return null;
    foreach (fa_extras()['carpetas'] as $x) if ($x['e'] === $e && $x['c'] === $c) return $x;
    return null;
}

function fa_extras_hijos(string $e, string $padre): array {
    $out = [];
    foreach (fa_extras()['carpetas'] as $x) if ($x['e'] === $e && fa_c_padre((string)$x['c']) === $padre) $out[] = $x;
    usort($out, function ($a, $b) { return strcasecmp((string)$a['nombre'], (string)$b['nombre']); });
    return $out;
}

function fa_extras_bajo(string $e, string $c): array {
    $out = [];
    foreach (fa_extras()['carpetas'] as $x) {
        if ($x['e'] === $e && ($x['c'] === $c || strpos((string)$x['c'], $c . '/') === 0)) $out[] = $x;
    }
    return $out;
}

function fa_puede_crear_extra(string $e, ?array $id = null): bool {
    $id = $id ?? fa_identidad();
    return fa_puede_editar($e) && fa_via_es_zoho($id);
}

function fa_puede_gestionar_extra(array $meta, ?array $id = null): bool {
    $id = $id ?? fa_identidad();
    if ($id['correo'] === '' || !fa_via_es_zoho($id)) return false;
    if (!empty($id['admin'])) return true;
    return strtolower((string)($meta['creador'] ?? '')) === $id['correo'];
}

/* ¿Se puede usar $seg como carpeta nueva dentro de $padre? (sin choques con fijas, trámites, extras ni directorios) */
function fa_extra_slug_libre(array $emp, array $nPadre, string $seg, string $ignorarC = ''): bool {
    if (!fa_c_segmento_ok($seg) || in_array($seg, fa_segmentos_reservados(), true)) return false;
    foreach (fa_hijos_fijos($nPadre) as $h) if ($h[0] === $seg) return false;
    if ($nPadre['tipo'] === 'raiz' && isset(fa_secciones()[$seg])) return false;
    if ($nPadre['tipo'] === 'seccion' && $nPadre['seccion'] === '2-contratos' && ctype_digit($seg)) return false;
    if ($nPadre['tipo'] === 'anio') {
        if (ctype_digit($seg)) return false;
        foreach (array_keys(fa_tipos_tramite()) as $t) if ($seg === $t || strpos($seg, $t . '-') === 0) return false;
    }
    $c = $nPadre['c'] === '' ? $seg : $nPadre['c'] . '/' . $seg;
    if ($c === $ignorarC) return true;
    if (fa_extra($emp['slug'], $c)) return false;
    if (file_exists(fa_dir_empresa($emp['slug']) . '/' . $c)) return false;
    return true;
}

function fa_extra_slug_para(array $emp, array $nPadre, string $base, string $ignorarC = ''): string {
    if ($base === '' || !fa_c_segmento_ok($base)) $base = 'carpeta';
    $esTipo = false;
    if ($nPadre['tipo'] === 'anio') foreach (array_keys(fa_tipos_tramite()) as $t) if ($base === $t || strpos($base, $t . '-') === 0) $esTipo = true;
    if (in_array($base, fa_segmentos_reservados(), true) || (in_array($nPadre['tipo'], ['anio', 'seccion'], true) && ctype_digit($base)) || ($nPadre['tipo'] === 'raiz' && isset(fa_secciones()[$base])) || $esTipo) $base = 'carpeta-' . $base;
    for ($n = 1; $n < 200; $n++) {
        $seg = $n === 1 ? $base : $base . '-' . $n;
        if (fa_extra_slug_libre($emp, $nPadre, $seg, $ignorarC)) return $seg;
    }
    throw new RuntimeException('No se pudo asignar un nombre libre a la carpeta.');
}

/* Nombres que confundirían con carpetas fijas: en la raíz (las 6 secciones y nombres reservados)
   y en «Contratos / Revisiones» (años). Lanza un error claro en vez de renombrar en silencio. */
function fa_extra_nombre_permitido(array $nPadre, string $nombre): void {
    $slug = fa_slug($nombre);
    if ($nPadre['tipo'] === 'raiz') {
        $choca = in_array($slug, fa_segmentos_reservados(), true) || isset(fa_secciones()[$slug]);
        foreach (fa_secciones() as $k => $s) {
            $sinNum = (string)preg_replace('/^\d+\.\s*/u', '', (string)$s['nombre']);
            if ($slug === fa_slug((string)$s['nombre']) || $slug === fa_slug($sinNum)) $choca = true;
        }
        if ($choca) throw new InvalidArgumentException('Ya hay una carpeta fija o reservada con ese nombre en la raíz de la empresa. Elige otro nombre.');
    }
    if ($nPadre['tipo'] === 'seccion' && $nPadre['seccion'] === '2-contratos') {
        if (preg_match('/^\s*(a(n|ñ)o\s*)?\d+\s*$/iu', $nombre) || ctype_digit($slug)) {
            throw new InvalidArgumentException('En «Contratos / Revisiones» los años aparecen solos. Ponle a la carpeta un nombre que no sea un año.');
        }
        if (in_array($slug, fa_segmentos_reservados(), true)) throw new InvalidArgumentException('Ese nombre está reservado. Elige otro.');
    }
}

/* Crea una carpeta extra dentro de $padre (cualquier nivel que admita extras). */
function fa_crear_extra(string $e, string $padre, string $nombre): array {
    $id = fa_identidad();
    fa_extra_nombre_bruto_ok($nombre);
    $nombre = fa_limpiar_texto($nombre, 80);
    if ($nombre === '' || fa_slug($nombre) === '') throw new InvalidArgumentException('Escribe el nombre de la carpeta.');
    $padre = trim($padre, '/');
    return fa_con_candado(function () use ($e, $padre, $nombre, $id) {
        $n = fa_nodo($e, $padre);
        if (!$n['extras']) throw new InvalidArgumentException('Aquí no se pueden crear carpetas extra.');
        fa_extra_nombre_permitido($n, $nombre);
        if ($n['tipo'] === 'extra') {
            if (!fa_puede_gestionar_extra($n['extra'], $id)) throw new RuntimeException('Sólo quien creó la carpeta o el administrador pueden agregar subcarpetas.');
            if ($n['prof_extra'] + 1 > FA_EXTRA_MAX_PROF) throw new InvalidArgumentException('No se pueden crear más niveles de subcarpetas.');
        } elseif (!fa_puede_crear_extra($e, $id)) {
            throw new RuntimeException('Sólo el titular o el administrador pueden crear una carpeta extra.');
        }
        $seg = fa_extra_slug_para($n['emp'], $n, fa_slug($nombre));
        $c = $padre === '' ? $seg : $padre . '/' . $seg;
        fa_mkdir(fa_dir_empresa($e) . '/' . $c);
        $nueva = ['e' => $e, 'c' => $c, 'nombre' => $nombre, 'creador' => $id['correo'], 'creador_nombre' => $id['nombre'],
                  'creado' => fa_ahora()->format('Y-m-d H:i:s')];
        $j = fa_extras();
        $j['carpetas'][] = $nueva;
        fa_guardar_extras($j);
        return $nueva;
    });
}

/* Cambia el prefijo c de un árbol de extras (registro) y de los documentos asociados a requisitos. */
function fa_extras_reubicar(string $e, string $de, string $a): void {
    $j = fa_extras();
    foreach ($j['carpetas'] as &$x) {
        if ($x['e'] !== $e) continue;
        if ($x['c'] === $de) $x['c'] = $a;
        elseif (strpos((string)$x['c'], $de . '/') === 0) $x['c'] = $a . substr((string)$x['c'], strlen($de));
    }
    unset($x);
    fa_guardar_extras($j);
    fa_checklist_reubicar_prefijo($e, $de, $a);
}

function fa_renombrar_extra(string $e, string $c, string $nuevoNombre): array {
    $id = fa_identidad();
    $c = trim($c, '/');
    fa_extra_nombre_bruto_ok($nuevoNombre);
    $nuevoNombre = fa_limpiar_texto($nuevoNombre, 80);
    if ($nuevoNombre === '' || fa_slug($nuevoNombre) === '') throw new InvalidArgumentException('Escribe el nombre de la carpeta.');
    return fa_con_candado(function () use ($e, $c, $nuevoNombre, $id) {
        $meta = fa_extra($e, $c);
        if (!$meta) throw new InvalidArgumentException('Carpeta extra no encontrada.');
        if (!fa_puede_gestionar_extra($meta, $id)) throw new RuntimeException('Sólo quien creó la carpeta o el administrador pueden cambiarle el nombre.');
        $padre = fa_c_padre($c);
        $nPadre = fa_nodo($e, $padre);
        fa_extra_nombre_permitido($nPadre, $nuevoNombre);
        $seg = fa_slug($nuevoNombre);
        $nuevaC = ($padre === '' ? '' : $padre . '/') . $seg;
        if ($nuevaC !== $c) {
            $seg = fa_extra_slug_para($nPadre['emp'], $nPadre, $seg, $c);
            $nuevaC = ($padre === '' ? '' : $padre . '/') . $seg;
        }
        if ($nuevaC !== $c) {
            $src = fa_dir_empresa($e) . '/' . $c;
            $dst = fa_dir_empresa($e) . '/' . $nuevaC;
            if (file_exists($dst)) throw new InvalidArgumentException('Ya existe una carpeta con ese nombre.');
            if (is_dir($src) && !@rename($src, $dst)) throw new RuntimeException('No se pudo renombrar la carpeta.');
            if (!is_dir($src) && !is_dir($dst)) fa_mkdir($dst);
            fa_extras_reubicar($e, $c, $nuevaC);
        }
        $j = fa_extras();
        foreach ($j['carpetas'] as &$x) if ($x['e'] === $e && $x['c'] === $nuevaC) { $x['nombre'] = $nuevoNombre; $meta = $x; }
        unset($x);
        fa_guardar_extras($j);
        return $meta;
    });
}

function fa_mover_extra(string $e, string $c, string $destPadre): array {
    $id = fa_identidad();
    $c = trim($c, '/');
    $destPadre = trim($destPadre, '/');
    return fa_con_candado(function () use ($e, $c, $destPadre, $id) {
        $meta = fa_extra($e, $c);
        if (!$meta) throw new InvalidArgumentException('Carpeta extra no encontrada.');
        if (!fa_puede_gestionar_extra($meta, $id)) throw new RuntimeException('Sólo quien creó la carpeta o el administrador pueden moverla.');
        if ($destPadre === $c || strpos($destPadre . '/', $c . '/') === 0) throw new InvalidArgumentException('No se puede mover una carpeta dentro de sí misma.');
        if ($destPadre === fa_c_padre($c)) return $meta;
        $nD = fa_nodo($e, $destPadre);
        if (!$nD['extras']) throw new InvalidArgumentException('Ahí no se pueden poner carpetas extra.');
        fa_extra_nombre_permitido($nD, (string)$meta['nombre']);
        $profArbol = 1;
        foreach (fa_extras_bajo($e, $c) as $x) $profArbol = max($profArbol, substr_count((string)$x['c'], '/') - substr_count($c, '/') + 1);
        $profBase = $nD['tipo'] === 'extra' ? $nD['prof_extra'] : 0;
        if ($profBase + $profArbol > FA_EXTRA_MAX_PROF) throw new InvalidArgumentException('El destino dejaría la carpeta demasiado profunda.');
        $seg = fa_extra_slug_para($nD['emp'], $nD, basename($c));
        $nuevaC = ($destPadre === '' ? '' : $destPadre . '/') . $seg;
        $src = fa_dir_empresa($e) . '/' . $c;
        $dst = fa_dir_empresa($e) . '/' . $nuevaC;
        fa_mkdir(dirname($dst));
        if (is_dir($src)) { if (!@rename($src, $dst)) throw new RuntimeException('No se pudo mover la carpeta.'); }
        else fa_mkdir($dst);
        fa_extras_reubicar($e, $c, $nuevaC);
        $meta['c'] = $nuevaC;
        return $meta;
    });
}

function fa_destinos_extra(string $e, string $c): array {
    $emp = fa_empresa($e);
    if (!$emp) return [];
    $out = [];
    $padreActual = fa_c_padre($c);
    foreach (fa_contenedores_extra($emp) as [$cc, $label]) {
        if ($cc !== '' && ($cc === $c || strpos($cc . '/', $c . '/') === 0)) continue;
        if ($cc === '') $label = 'Raíz de ' . $emp['nombre'] . ' (junto a las 5 carpetas)';
        $out[] = ['padre' => $cc, 'label' => $label . ($cc === $padreActual ? ' (aquí está)' : '')];
    }
    return $out;
}

/* ---------- Documentos repetidos (SHA-256 por empresa) (v1) ---------- */

class FaDuplicado extends InvalidArgumentException {
    public $donde = '';
}

function fa_hash_cache_ruta(string $e): string {
    return FA_DIR . '/hashes/' . $e . '.json';
}

function fa_hash_cache_leer(string $e): array {
    if (!preg_match('/^[a-z0-9-]+$/', $e)) return [];
    return fa_json_leer(fa_hash_cache_ruta($e), []);
}

function fa_hash_cache_escribir(string $e, array $c): void {
    if (!preg_match('/^[a-z0-9-]+$/', $e)) return;
    fa_mkdir(FA_DIR . '/hashes');
    fa_json_escribir(fa_hash_cache_ruta($e), $c);
}

/* Todos los documentos de una empresa (sin papelera): [rel, abs, bytes, mtime]. */
function fa_archivos_empresa(string $e): array {
    $raiz = FA_DIR . '/docs/' . $e;
    $out = [];
    if (!preg_match('/^[a-z0-9-]+$/', $e) || !is_dir($raiz)) return $out;
    $pend = [''];
    while ($pend) {
        $rel = array_pop($pend);
        $dir = $raiz . ($rel === '' ? '' : '/' . $rel);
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

/* Busca un documento con el mismo contenido. Sólo calcula SHA-256 de los que miden lo mismo (y los guarda en caché). */
function fa_buscar_duplicado(string $e, string $sha, int $bytes, string $excluirAbs = ''): ?string {
    $cache = fa_hash_cache_leer($e);
    $cambio = false;
    $hallado = null;
    foreach (fa_archivos_empresa($e) as [$rel, $abs, $s, $m]) {
        if ($s !== $bytes || ($excluirAbs !== '' && $abs === $excluirAbs)) continue;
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
    if ($cambio) fa_hash_cache_escribir($e, $cache);
    return $hallado;
}

function fa_hash_registrar(string $e, string $relEmpresa, string $abs, string $sha): void {
    clearstatcache(true, $abs);
    if (!is_file($abs)) return;
    $cache = fa_hash_cache_leer($e);
    $cache[$relEmpresa] = ['s' => (int)filesize($abs), 'm' => (int)filemtime($abs), 'h' => $sha];
    fa_hash_cache_escribir($e, $cache);
}

/* Relativo a docs/<empresa>/ para un archivo dentro de $dir. */
function fa_rel_empresa(string $e, string $dir, string $nombre): string {
    $base = FA_DIR . '/docs/' . $e . '/';
    $abs = $dir . '/' . $nombre;
    return strpos($abs, $base) === 0 ? substr($abs, strlen($base)) : $nombre;
}

/* Llena la caché de una empresa y devuelve grupos de repetidos que ya existían (no se borra nada). */
function fa_hash_indexar_empresa(string $e): array {
    $cache = [];
    $grupos = [];
    foreach (fa_archivos_empresa($e) as [$rel, $abs, $s, $m]) {
        $h = @hash_file('sha256', $abs);
        if ($h === false) continue;
        $cache[$rel] = ['s' => $s, 'm' => $m, 'h' => $h];
        $grupos[$h][] = $rel;
    }
    fa_hash_cache_escribir($e, $cache);
    return array_values(array_filter($grupos, function ($g) { return count($g) > 1; }));
}

/* ---------- Archivos, disco y subidas por partes (v1) ---------- */

function fa_archivo_valido_nombre(string $f): bool {
    return $f !== '' && basename($f) === $f && $f[0] !== '.' && strpos($f, "\0") === false
        && isset(fa_tipos_archivo()[strtolower(pathinfo($f, PATHINFO_EXTENSION))]);
}

function fa_listar(string $dir): array {
    $out = [];
    if (!is_dir($dir)) return $out;
    foreach ((array)scandir($dir) as $f) {
        $f = (string)$f;
        if ($f === '' || $f[0] === '.' || !is_file($dir . '/' . $f)) continue;
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        $out[] = ['nombre' => $f, 'bytes' => (int)filesize($dir . '/' . $f), 'mtime' => (int)filemtime($dir . '/' . $f),
                  'ext' => $ext, 'tipo' => fa_tipos_archivo()[$ext][2] ?? 'Archivo'];
    }
    usort($out, function ($x, $y) { return $y['mtime'] <=> $x['mtime']; });
    return $out;
}

function fa_contar(string $dir): int {
    $n = 0;
    if (!is_dir($dir)) return 0;
    foreach ((array)scandir($dir) as $f) { $f = (string)$f; if ($f !== '' && $f[0] !== '.' && is_file($dir . '/' . $f)) $n++; }
    return $n;
}

/* Espacio en disco: no se acepta una subida si el servidor se quedaría con menos de FA_DISCO_MIN_LIBRE. */
function fa_disco_libre(): int {
    $b = @disk_free_space(FA_DIR);
    if ($b === false) $b = @disk_free_space('/');
    return $b === false ? 0 : (int)$b;
}

function fa_cabe_en_disco(int $bytes): void {
    if ($bytes < 0) $bytes = 0;
    $libre = fa_disco_libre();
    if ($libre <= 0 || ($libre - $bytes) < FA_DISCO_MIN_LIBRE) {
        throw new InvalidArgumentException('No hay espacio suficiente en el servidor. Tienen que quedar al menos ' . fa_tam(FA_DISCO_MIN_LIBRE) . ' libres.');
    }
}

function fa_tmp_subidas(): string {
    $d = FA_DIR . '/tmp-subidas';
    fa_mkdir($d);
    return $d;
}

function fa_subida_id_ok(string $id): bool {
    return (bool)preg_match('/^[a-f0-9]{32}$/', $id);
}

function fa_subida_limpiar_viejas(): void {
    $base = fa_tmp_subidas();
    $limite = time() - 86400;
    foreach ((array)@scandir($base) as $n) {
        $n = (string)$n;
        if (!fa_subida_id_ok($n)) continue;
        $d = $base . '/' . $n;
        if (!is_dir($d)) continue;
        $meta = fa_json_leer($d . '/meta.json', []);
        $t = (int)($meta['creado'] ?? @filemtime($d) ?: 0);
        if ($t > 0 && $t < $limite) fa_subida_borrar($n);
    }
}

function fa_subida_borrar(string $id): void {
    if (!fa_subida_id_ok($id)) return;
    $d = fa_tmp_subidas() . '/' . $id;
    $real = realpath($d);
    $base = realpath(fa_tmp_subidas());
    if ($real === false || $base === false || strpos($real, $base . '/') !== 0) return;
    foreach (['datos', 'meta.json'] as $f) {
        if (is_file($real . '/' . $f)) @unlink($real . '/' . $f);
    }
    @rmdir($real);
}

function fa_copiar_flujo(string $src, $out, int $max): int {
    $in = fopen($src, 'rb');
    if ($in === false) throw new RuntimeException('No se pudo leer la parte.');
    $n = 0;
    try {
        while (!feof($in)) {
            $buf = fread($in, 8192);
            if ($buf === false || $buf === '') break;
            $n += strlen($buf);
            if ($n > $max) throw new InvalidArgumentException('La parte es más grande de lo permitido.');
            if (fwrite($out, $buf) === false) throw new RuntimeException('No se pudo guardar la parte.');
        }
    } finally {
        fclose($in);
    }
    return $n;
}

/* Inicia o continúa una subida por partes (archivos grandes). $dir es la carpeta destino ya validada. */
function fa_subida_parte(string $dir, string $rel, string $id, string $nombre, int $total, string $tmpParte, int $bytesParte, string $correo): array {
    fa_subida_limpiar_viejas();
    if ($correo === '') throw new InvalidArgumentException('No se pudo identificar tu usuario.');
    if ($total <= 0) throw new InvalidArgumentException('El archivo está vacío.');
    if ($bytesParte <= 0 || $bytesParte > FA_PARTE_MAX) throw new InvalidArgumentException('Parte inválida.');
    if ($id === '') {
        fa_cabe_en_disco($total);
        $id = bin2hex(random_bytes(16));
        $sd = fa_tmp_subidas() . '/' . $id;
        fa_mkdir($sd);
        if (file_put_contents($sd . '/datos', '') === false) throw new RuntimeException('No se pudo preparar la subida.');
        fa_json_escribir($sd . '/meta.json', [
            'correo' => $correo, 'rel' => $rel, 'dir' => $dir, 'nombre' => $nombre,
            'total' => $total, 'recibido' => 0, 'creado' => time(),
        ]);
    }
    if (!fa_subida_id_ok($id)) throw new InvalidArgumentException('Subida inválida.');
    $sd = fa_tmp_subidas() . '/' . $id;
    $meta = fa_json_leer($sd . '/meta.json', []);
    if (!$meta || !is_file($sd . '/datos')) throw new InvalidArgumentException('No se encontró la subida.');
    if (($meta['correo'] ?? '') !== $correo) throw new InvalidArgumentException('No se encontró la subida.');
    if ((string)($meta['dir'] ?? '') !== $dir || (int)($meta['total'] ?? 0) !== $total) {
        throw new InvalidArgumentException('La subida no coincide.');
    }
    $recibido = (int)($meta['recibido'] ?? 0);
    if ($recibido + $bytesParte > $total) throw new InvalidArgumentException('La subida se pasó del tamaño del archivo.');
    $out = fopen($sd . '/datos', 'ab');
    if ($out === false) throw new RuntimeException('No se pudo guardar la parte.');
    try {
        $n = fa_copiar_flujo($tmpParte, $out, FA_PARTE_MAX);
    } finally {
        fclose($out);
    }
    $recibido += $n;
    $meta['recibido'] = $recibido;
    fa_json_escribir($sd . '/meta.json', $meta);
    if ($recibido < $total) {
        return ['id' => $id, 'recibido' => $recibido, 'total' => $total, 'listo' => false];
    }
    if ($recibido !== $total || filesize($sd . '/datos') !== $total) {
        fa_subida_borrar($id);
        throw new InvalidArgumentException('El archivo no llegó completo. Intenta de nuevo.');
    }
    try {
        $ext = fa_validar_subida($sd . '/datos', (string)($meta['nombre'] ?? $nombre), $total, false);
        $eslug = (string)explode('/', $rel)[0];
        $sha = (string)hash_file('sha256', $sd . '/datos');
        $dup = fa_buscar_duplicado($eslug, $sha, $total);
        if ($dup !== null) throw fa_error_duplicado($eslug, $dup);
    } catch (Throwable $ex) {
        fa_subida_borrar($id);
        throw $ex;
    }
    $final = fa_nombre_libre($dir, fa_nombre_seguro((string)($meta['nombre'] ?? $nombre), $ext));
    if (!rename($sd . '/datos', $dir . '/' . $final)) {
        fa_subida_borrar($id);
        throw new RuntimeException('No se pudo guardar el archivo.');
    }
    @chmod($dir . '/' . $final, 0640);
    fa_subida_borrar($id);
    fa_hash_registrar($eslug, fa_rel_empresa($eslug, $dir, $final), $dir . '/' . $final, $sha);
    return ['id' => $id, 'recibido' => $recibido, 'total' => $total, 'listo' => true, 'nombre' => $final];
}

/* Valida extensión + contenido real. Regresa la extensión normalizada. */
function fa_validar_subida(string $tmp, string $nombreOriginal, int $bytes, bool $revisarDisco = true): string {
    if ($bytes <= 0) throw new InvalidArgumentException('El archivo está vacío.');
    if (FA_MAX_BYTES > 0 && $bytes > FA_MAX_BYTES) throw new InvalidArgumentException('El archivo pasa de ' . fa_tam(FA_MAX_BYTES) . '.');
    if ($revisarDisco) fa_cabe_en_disco($bytes);
    $ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
    if ($ext === 'jpeg') $ext = 'jpg';
    $tipos = fa_tipos_archivo();
    if (!isset($tipos[$ext])) throw new InvalidArgumentException('Tipo no permitido. Sólo PDF, Word, Excel o imágenes.');
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!in_array($mime, $tipos[$ext][0], true)) {
        throw new InvalidArgumentException('El contenido no corresponde a un .' . $ext . ' (detectado: ' . $mime . ').');
    }
    $fh = fopen($tmp, 'rb'); $head = (string)fread($fh, 16); fclose($fh);
    if (in_array($ext, ['doc', 'xls'], true) && substr($head, 0, 8) !== "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
        throw new InvalidArgumentException('El archivo .' . $ext . ' no es un documento de Office válido.');
    }
    if (in_array($ext, ['docx', 'xlsx'], true)) {
        $z = new ZipArchive();
        if ($z->open($tmp) !== true) throw new InvalidArgumentException('El archivo .' . $ext . ' está dañado.');
        $okCT = $z->locateName('[Content_Types].xml') !== false;
        $okMain = $ext === 'docx' ? $z->locateName('word/document.xml') !== false : $z->locateName('xl/workbook.xml') !== false;
        $z->close();
        if (!$okCT || !$okMain) throw new InvalidArgumentException('El archivo .' . $ext . ' no es un documento de Office válido.');
    }
    if (in_array($ext, ['heic', 'heif'], true) && substr($head, 4, 4) !== 'ftyp') {
        throw new InvalidArgumentException('La foto HEIC no es válida.');
    }
    if ($ext === 'csv' && strpos((string)file_get_contents($tmp, false, null, 0, 65536), "\0") !== false) {
        throw new InvalidArgumentException('El CSV no es texto.');
    }
    return $ext;
}

/* ---------- Checklist de requisitos por tipo de trámite (editable por el admin) ---------- */

/* Requisitos por defecto. Revisión salarial y Revisión integral: listas REALES de FASIM (1-dic-2026).
   Contrato inicial y Reglamento interior: todavía de EJEMPLO para que el administrador los reemplace. */
function fa_checklists_def(): array {
    $r = function (string $id, string $nombre, string $carpeta) {
        return ['id' => $id, 'nombre' => $nombre, 'carpeta' => $carpeta, 'ejemplo' => true, 'tipo' => 'archivo'];
    };
    $real = function (string $id, string $nombre, string $carpeta, string $tipo = 'archivo') {
        return ['id' => $id, 'nombre' => $nombre, 'carpeta' => $carpeta, 'ejemplo' => false, 'tipo' => $tipo];
    };
    $votacion = [
        $r('padron-folios', 'Padrón o listado de trabajadores con folios', 'documentos-consulta'),
        $r('convocatoria', 'Convocatoria a la consulta', 'documentos-consulta'),
        $r('actas-resultados', 'Actas de resultados de la votación', 'documentos-consulta'),
        $r('cartas-poder', 'Cartas poder', 'documentos-consulta'),
        $r('ine', 'Identificaciones (INE)', 'documentos-consulta'),
        $r('fotos-votacion', 'Fotografías de la votación', 'fotografias'),
    ];
    return [
        'version' => 1,
        'tipos' => [
            'contrato-inicial' => ['descripcion' => 'Requisitos Constancia de Representatividad', 'requisitos' => [
                $real('csf', 'Constancia de Situación Fiscal', 'documentos-consulta'),
                $real('apertura-o-domicilio', 'Constancia de Apertura de Establecimiento o Comprobante de Domicilio (no mayor a 3 meses)', 'documentos-consulta'),
                $real('croquis', 'Croquis', 'documentos-consulta'),
                $real('padron-excel', 'Padrón (Excel)', 'documentos-consulta'),
                $real('padron-pdf', 'Padrón (PDF)', 'documentos-consulta'),
                $real('poder-representante-legal', 'Poder del representante legal', 'documentos-consulta'),
                $real('ine-representante-legal', 'INE del representante legal', 'documentos-consulta'),
                $real('evidencia-votaciones', 'Evidencia de votaciones', 'fotografias'),
                $real('contacto-empresa', 'Contacto de la empresa (nombre, correo y teléfono)', 'documentos-consulta', 'contacto'),
            ]],
            'revision-integral' => ['descripcion' => 'Requisitos de papelería para la solicitud de ingreso a la plataforma del Centro Federal', 'requisitos' => [
                $real('poder-representante-legal', 'Poder representante legal', 'documentos-consulta'),
                $real('ine-representante-legal', 'INE representante legal', 'documentos-consulta'),
                $real('comprobante-domicilio', 'Comprobante de domicilio no mayor a 3 meses', 'documentos-consulta'),
                $real('csf-apertura', 'Constancia de situación fiscal y apertura de establecimiento', 'documentos-consulta'),
                $real('tabulador-pdf', 'Tabulador PDF', 'contratos-convenios'),
                $real('tabulador-excel', 'Tabulador Excel', 'contratos-convenios'),
                $real('padron-excel', 'Padrón Excel en formato del Centro Federal', 'documentos-consulta'),
                $real('padron-pdf', 'Padrón en formato del Centro Federal PDF', 'documentos-consulta'),
                $real('contacto-empresa', 'Contacto de la empresa (nombre, correo y teléfono)', 'documentos-consulta', 'contacto'),
                $real('contrato-firmado', 'Contrato firmado', 'contratos-convenios'),
                $real('convenio-firmado', 'Convenio firmado', 'contratos-convenios'),
                $real('antecedente-resolucion', 'Antecedente depositado y su resolución', 'resoluciones-positivas'),
                $real('convocatoria-pdf', 'Convocatoria PDF', 'documentos-consulta'),
                $real('evidencia-convocatoria', 'Evidencia de publicación de la convocatoria', 'fotografias'),
            ]],
            'revision-salarial' => ['descripcion' => 'Requisitos para subir CCT salarial', 'requisitos' => [
                $real('convenio', 'Convenio', 'contratos-convenios'),
                $real('tabulador-excel', 'Tabulador Excel', 'contratos-convenios'),
                $real('tabulador-pdf', 'Tabulador PDF', 'contratos-convenios'),
                $real('antecedente', 'Antecedente', 'contratos-convenios'),
                $real('resolucion-positiva', 'Resolución positiva', 'resoluciones-positivas'),
                $real('ine-representante-legal', 'INE representante legal PDF', 'documentos-consulta'),
                $real('poder', 'Poder PDF', 'documentos-consulta'),
                $real('ine-secretario-general', 'INE secretario general PDF', 'documentos-consulta'),
                $real('toma-de-nota', 'Toma de nota vigente', 'constancia-representatividad'),
                $real('contacto-empresa', 'Contacto de la empresa: nombre, correo, teléfono', 'documentos-consulta', 'contacto'),
                $real('csf', 'CSF de la empresa (constancia de situación fiscal)', 'documentos-consulta'),
            ]],
            'reglamento-interior' => ['requisitos' => [
                $r('reglamento-firmado', 'Reglamento interior firmado', 'contratos-convenios'),
                $r('acta-comision-mixta', 'Acta de la comisión mixta', 'documentos-consulta'),
                $r('resolucion', 'Constancia de depósito / resolución positiva', 'resoluciones-positivas'),
            ]],
        ],
    ];
}

function fa_req_normalizar(array $q): ?array {
    $id = strtolower(trim((string)($q['id'] ?? '')));
    $nombre = fa_limpiar_texto((string)($q['nombre'] ?? ''), 140);
    $carpeta = (string)($q['carpeta'] ?? '');
    if ($nombre === '') return null;
    if (!isset(fa_tramite_subs()[$carpeta])) $carpeta = 'documentos-consulta';
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $id) || strlen($id) > 60) $id = '';
    $tipo = (string)($q['tipo'] ?? 'archivo');
    if (!in_array($tipo, ['archivo', 'contacto'], true)) $tipo = 'archivo';
    return ['id' => $id, 'nombre' => $nombre, 'carpeta' => $carpeta, 'ejemplo' => !empty($q['ejemplo']), 'tipo' => $tipo];
}

/* Datos de contacto (requisito tipo «contacto»): nombre, correo y teléfono. */
function fa_contacto_limpiar(array $d): array {
    return [
        'nombre' => fa_limpiar_texto((string)($d['nombre'] ?? ''), 120),
        'correo' => strtolower(fa_limpiar_texto((string)($d['correo'] ?? ''), 160)),
        'telefono' => fa_limpiar_texto((string)($d['telefono'] ?? ''), 40),
    ];
}

function fa_contacto_completo(array $d): bool {
    return $d['nombre'] !== '' && $d['correo'] !== '' && $d['telefono'] !== ''
        && filter_var($d['correo'], FILTER_VALIDATE_EMAIL) !== false
        && (bool)preg_match('/^[0-9+()\-.\s]{7,40}$/', $d['telefono']) && strlen((string)preg_replace('/\D/', '', $d['telefono'])) >= 7;
}

function fa_checklists(): array {
    $def = fa_checklists_def();
    $j = fa_json_leer(FA_DIR . '/checklists.json', $def);
    $out = ['version' => 1, 'tipos' => [], 'actualizado' => (string)($j['actualizado'] ?? ''), 'por' => (string)($j['por'] ?? '')];
    foreach (fa_tipos_tramite() as $tipo => $nom) {
        $lista = $j['tipos'][$tipo]['requisitos'] ?? ($def['tipos'][$tipo]['requisitos'] ?? []);
        $reqs = []; $ids = [];
        foreach ((array)$lista as $q) {
            if (!is_array($q)) continue;
            $q = fa_req_normalizar($q);
            if (!$q || $q['id'] === '' || isset($ids[$q['id']])) continue;
            $ids[$q['id']] = 1;
            $reqs[] = $q;
        }
        $desc = $j['tipos'][$tipo]['descripcion'] ?? ($def['tipos'][$tipo]['descripcion'] ?? '');
        $out['tipos'][$tipo] = ['nombre' => $nom, 'votacion' => fa_tipo_lleva_votacion($tipo),
                                'descripcion' => fa_limpiar_texto((string)$desc, 200), 'requisitos' => $reqs];
    }
    return $out;
}

/* Guarda la configuración que manda el editor del admin. Los ids existentes se respetan; los nuevos se generan. */
function fa_guardar_checklists(array $tipos): array {
    $id = fa_identidad();
    if (empty($id['admin']) || !fa_via_es_zoho($id)) throw new RuntimeException('Sólo el administrador puede editar los requisitos.');
    return fa_con_candado(function () use ($tipos, $id) {
        $out = ['version' => 1, 'tipos' => [], 'actualizado' => fa_ahora()->format('Y-m-d H:i:s'), 'por' => $id['correo']];
        $actual = fa_checklists();
        foreach (fa_tipos_tramite() as $tipo => $nom) {
            /* Un tipo que no viene en la petición conserva sus requisitos actuales. */
            /* Cada tipo puede venir como lista de requisitos o como {descripcion, requisitos}. */
            $v = array_key_exists($tipo, $tipos) ? $tipos[$tipo] : null;
            $desc = (string)($actual['tipos'][$tipo]['descripcion'] ?? '');
            if (is_array($v) && array_key_exists('requisitos', $v)) {
                if (array_key_exists('descripcion', $v)) $desc = (string)$v['descripcion'];
                $lista = $v['requisitos'];
            } else {
                $lista = $v !== null ? $v : ($actual['tipos'][$tipo]['requisitos'] ?? []);
            }
            if (!is_array($lista)) $lista = [];
            if (count($lista) > FA_REQ_MAX) throw new InvalidArgumentException('Máximo ' . FA_REQ_MAX . ' requisitos por tipo de trámite.');
            $reqs = []; $ids = [];
            foreach ($lista as $q) {
                if (!is_array($q)) continue;
                $q = fa_req_normalizar($q);
                if (!$q) continue;
                if ($q['id'] === '' || isset($ids[$q['id']])) {
                    $base = fa_slug($q['nombre']) ?: 'requisito';
                    $base = substr($base, 0, 40);
                    $k = $base; $i = 2;
                    while (isset($ids[$k])) $k = $base . '-' . $i++;
                    $q['id'] = $k;
                }
                $ids[$q['id']] = 1;
                $reqs[] = $q;
            }
            $out['tipos'][$tipo] = ['descripcion' => fa_limpiar_texto($desc, 200), 'requisitos' => $reqs];
        }
        fa_json_escribir(FA_DIR . '/checklists.json', $out);
        return fa_checklists();
    });
}

/* Estado de cada requisito de un trámite: verde (documento asociado que existe), gris (No aplica), rojo (falta). */
function fa_checklist_estado(array $emp, array $t): array {
    $cfg = fa_checklists()['tipos'][(string)$t['tipo']] ?? ['requisitos' => []];
    $marcas = is_array($t['checklist'] ?? null) ? $t['checklist'] : [];
    $tc = fa_tramite_c((int)$t['anio'], (string)$t['id']);
    $base = fa_dir_empresa($emp['slug']) . '/';
    $asociados = [];
    foreach ($marcas as $m) if (is_array($m) && !empty($m['doc'])) $asociados[(string)$m['doc']] = 1;
    $filas = []; $tot = ['verde' => 0, 'rojo' => 0, 'gris' => 0];
    foreach ($cfg['requisitos'] as $q) {
        $m = $marcas[$q['id']] ?? null;
        $estado = 'rojo'; $doc = ''; $docNombre = '';
        $esContacto = ($q['tipo'] ?? 'archivo') === 'contacto';
        $datos = $esContacto ? fa_contacto_limpiar(is_array($m) && is_array($m['datos'] ?? null) ? $m['datos'] : []) : null;
        if (is_array($m) && !empty($m['na'])) {
            $estado = 'gris';
        } elseif ($esContacto) {
            if (fa_contacto_completo($datos)) $estado = 'verde';
        } elseif (is_array($m) && !empty($m['doc'])) {
            $doc = (string)$m['doc'];
            if (strpos($doc, $tc . '/') === 0 && strpos($doc, '..') === false && is_file($base . $doc)) {
                $estado = 'verde';
                $docNombre = basename($doc);
            }
        }
        $sinAsociar = 0;
        if ($estado === 'rojo' && !$esContacto) {
            foreach (fa_listar($base . $tc . '/' . $q['carpeta']) as $f) {
                if (!isset($asociados[$tc . '/' . $q['carpeta'] . '/' . $f['nombre']])) $sinAsociar++;
            }
        }
        $tot[$estado]++;
        $filas[] = $q + [
            'estado' => $estado, 'doc' => $estado === 'verde' ? $doc : '', 'doc_nombre' => $docNombre,
            'doc_perdido' => (!$esContacto && $estado === 'rojo' && is_array($m) && !empty($m['doc'])),
            'carpeta_nombre' => $esContacto ? 'Datos de contacto' : (fa_tramite_subs()[$q['carpeta']] ?? $q['carpeta']),
            'datos' => $datos, 'datos_incompletos' => ($esContacto && $estado === 'rojo' && $datos && implode('', $datos) !== ''),
            'por' => is_array($m) ? (string)($m['nombre'] ?? $m['por'] ?? '') : '', 'fecha' => is_array($m) ? (string)($m['fecha'] ?? '') : '',
            'sin_asociar' => $sinAsociar,
        ];
    }
    return ['filas' => $filas, 'total' => count($filas), 'descripcion' => (string)($cfg['descripcion'] ?? '')] + $tot;
}

/* op: asociar (doc = ruta c del documento) | quitar | na | aplica | contacto (datos = nombre, correo, telefono) */
function fa_checklist_marcar(string $e, int $anio, string $tid, string $req, string $op, string $doc = '', array $datos = []): array {
    $id = fa_identidad();
    if (!fa_puede_editar($e) || $id['correo'] === '') throw new RuntimeException('Sólo el titular o el administrador pueden marcar requisitos.');
    if (!in_array($op, ['asociar', 'quitar', 'na', 'aplica', 'contacto'], true)) throw new InvalidArgumentException('Acción inválida.');
    return fa_con_candado(function () use ($e, $anio, $tid, $req, $op, $doc, $datos, $id) {
        return fa_editar_empresa($e, function (array &$emp) use ($e, $anio, $tid, $req, $op, $doc, $datos, $id) {
            foreach ($emp['tramites'] as &$t) {
                if ((int)$t['anio'] !== $anio || (string)$t['id'] !== $tid) continue;
                $cfg = fa_checklists()['tipos'][(string)$t['tipo']] ?? ['requisitos' => []];
                $existe = null;
                foreach ($cfg['requisitos'] as $q) if ($q['id'] === $req) $existe = $q;
                if (!$existe) throw new InvalidArgumentException('Requisito no encontrado.');
                $esContacto = ($existe['tipo'] ?? 'archivo') === 'contacto';
                if ($esContacto && $op === 'asociar') throw new InvalidArgumentException('Este requisito se llena con datos de contacto, no con un documento.');
                if (!$esContacto && $op === 'contacto') throw new InvalidArgumentException('Este requisito es un documento.');
                if (!is_array($t['checklist'] ?? null)) $t['checklist'] = [];
                $sello = ['por' => $id['correo'], 'nombre' => $id['nombre'], 'fecha' => fa_ahora()->format('Y-m-d H:i:s')];
                if ($op === 'asociar') {
                    $tc = fa_tramite_c($anio, $tid);
                    $doc = trim($doc, '/');
                    $f = basename($doc);
                    if (strpos($doc, $tc . '/') !== 0 || strpos($doc, '..') !== false || !fa_archivo_valido_nombre($f)
                        || !fa_c_ok(fa_c_padre($doc)) || !is_file(fa_dir_empresa($e) . '/' . $doc)) {
                        throw new InvalidArgumentException('Elige un documento de este trámite.');
                    }
                    $t['checklist'][$req] = ['doc' => $doc] + $sello;
                } elseif ($op === 'contacto') {
                    $d = fa_contacto_limpiar($datos);
                    if ($d['correo'] !== '' && filter_var($d['correo'], FILTER_VALIDATE_EMAIL) === false) throw new InvalidArgumentException('El correo no es válido.');
                    if ($d['telefono'] !== '' && !fa_contacto_completo(['nombre' => 'x', 'correo' => 'a@b.mx', 'telefono' => $d['telefono']])) throw new InvalidArgumentException('El teléfono no es válido (al menos 7 dígitos; se permiten espacios, +, ( ) y guiones).');
                    if (implode('', $d) === '') unset($t['checklist'][$req]);
                    else $t['checklist'][$req] = ['datos' => $d] + $sello;
                } elseif ($op === 'na') {
                    $t['checklist'][$req] = ['na' => true] + $sello;
                } else {
                    unset($t['checklist'][$req]);
                }
                if (!$t['checklist']) $t['checklist'] = (object)[];
                return $t;
            }
            throw new InvalidArgumentException('Trámite no encontrado.');
        });
    });
}

/* Documentos de un trámite (recursivo, para "Asociar…"). [[c_del_doc, etiqueta], ...] */
function fa_docs_tramite(string $e, int $anio, string $tid): array {
    $tc = fa_tramite_c($anio, $tid);
    $out = [];
    foreach (fa_archivos_empresa($e) as [$rel, $abs, $s, $m]) {
        if (strpos($rel, $tc . '/') !== 0) continue;
        $out[] = [$rel, fa_ruta_legible($e, $rel, $tc)];
    }
    usort($out, function ($a, $b) { return strcmp($a[1], $b[1]); });
    return $out;
}

/* Al renombrar un documento o mover/renombrar una carpeta: actualiza las asociaciones del checklist. */
function fa_checklist_reubicar_doc(string $e, string $de, string $a): void {
    fa_checklist_reubicar($e, function (string $doc) use ($de, $a) { return $doc === $de ? $a : null; });
}

function fa_checklist_reubicar_prefijo(string $e, string $de, string $a): void {
    fa_checklist_reubicar($e, function (string $doc) use ($de, $a) {
        return strpos($doc, $de . '/') === 0 ? $a . substr($doc, strlen($de)) : null;
    });
}

/* Sin candado propio: se llama desde dentro de fa_con_candado. */
function fa_checklist_reubicar(string $e, callable $map): void {
    $est = fa_estructura();
    $cambio = false;
    foreach ($est['empresas'] as &$emp) {
        if ($emp['slug'] !== $e) continue;
        foreach ($emp['tramites'] as &$t) {
            if (!is_array($t['checklist'] ?? null)) continue;
            foreach ($t['checklist'] as $k => $m) {
                if (!is_array($m) || empty($m['doc'])) continue;
                $n = $map((string)$m['doc']);
                if ($n !== null && $n !== $m['doc']) { $t['checklist'][$k]['doc'] = $n; $cambio = true; }
            }
        }
        unset($t);
    }
    unset($emp);
    if ($cambio) fa_guardar_estructura($est);
}

/* ---------- Notas / observaciones por empresa ---------- */

function fa_notas_ruta(string $e): string {
    return FA_DIR . '/notas/' . $e . '.json';
}

function fa_limpiar_nota(string $s): string {
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    $s = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $s);
    $s = preg_replace("/\n{3,}/", "\n\n", (string)$s);
    return trim(mb_substr((string)$s, 0, FA_NOTA_MAX, 'UTF-8'));
}

function fa_notas(string $e, bool $incluirOcultas = false): array {
    if (!preg_match('/^[a-z0-9-]+$/', $e)) return [];
    $j = fa_json_leer(fa_notas_ruta($e), ['notas' => []]);
    $out = [];
    foreach ((array)($j['notas'] ?? []) as $n) {
        if (!is_array($n) || !isset($n['id'], $n['texto'], $n['fecha'])) continue;
        if (!$incluirOcultas && !empty($n['oculta'])) continue;
        $out[] = $n;
    }
    usort($out, function ($a, $b) { return strcmp((string)$b['fecha'], (string)$a['fecha']) ?: strcmp((string)$b['id'], (string)$a['id']); });
    return $out;
}

function fa_puede_notas(string $e, ?array $id = null): bool {
    $id = $id ?? fa_identidad();
    return fa_via_es_zoho($id) && fa_puede_editar($e);
}

function fa_nota_agregar(string $e, string $texto): array {
    $id = fa_identidad();
    if (!fa_puede_notas($e, $id)) throw new RuntimeException('Sólo el titular o el administrador pueden escribir notas.');
    $texto = fa_limpiar_nota($texto);
    if ($texto === '') throw new InvalidArgumentException('Escribe la nota.');
    return fa_con_candado(function () use ($e, $texto, $id) {
        fa_mkdir(FA_DIR . '/notas');
        $j = fa_json_leer(fa_notas_ruta($e), ['notas' => []]);
        if (!isset($j['notas']) || !is_array($j['notas'])) $j['notas'] = [];
        $n = ['id' => bin2hex(random_bytes(6)), 'texto' => $texto, 'correo' => $id['correo'], 'nombre' => $id['nombre'],
              'fecha' => fa_ahora()->format('Y-m-d H:i:s')];
        $j['notas'][] = $n;
        fa_json_escribir(fa_notas_ruta($e), $j);
        return $n;
    });
}

/* Ocultar (no se borra del servidor): sólo el administrador. */
function fa_nota_ocultar(string $e, string $nid): array {
    $id = fa_identidad();
    if (empty($id['admin']) || !fa_via_es_zoho($id)) throw new RuntimeException('Sólo el administrador puede quitar notas.');
    return fa_con_candado(function () use ($e, $nid, $id) {
        $j = fa_json_leer(fa_notas_ruta($e), ['notas' => []]);
        foreach ($j['notas'] as &$n) {
            if (($n['id'] ?? '') === $nid && empty($n['oculta'])) {
                $n['oculta'] = ['por' => $id['correo'], 'fecha' => fa_ahora()->format('Y-m-d H:i:s')];
                fa_json_escribir(fa_notas_ruta($e), $j);
                return $n;
            }
        }
        throw new InvalidArgumentException('Nota no encontrada.');
    });
}

/* Última vez que cada usuario abrió cada empresa (para el indicador de notas nuevas). */
function fa_vistos(): array {
    return fa_json_leer(FA_DIR . '/vistos.json', []);
}

function fa_visto(string $correo, string $e): string {
    $v = fa_vistos();
    return (string)($v[$correo][$e] ?? '');
}

function fa_marcar_visto(string $correo, string $e): void {
    if ($correo === '' || !preg_match('/^[a-z0-9-]+$/', $e)) return;
    fa_con_candado(function () use ($correo, $e) {
        $v = fa_vistos();
        $v[$correo][$e] = fa_ahora()->format('Y-m-d H:i:s');
        fa_json_escribir(FA_DIR . '/vistos.json', $v);
    });
}

/* Notas de otras personas posteriores a la última visita del usuario a la empresa. */
function fa_notas_nuevas(string $e, string $correo, ?string $visto = null): array {
    if ($correo === '') return [];
    $visto = $visto ?? fa_visto($correo, $e);
    $out = [];
    foreach (fa_notas($e) as $n) {
        if (strtolower((string)($n['correo'] ?? '')) === $correo) continue;
        if ($visto === '' || strcmp((string)$n['fecha'], $visto) > 0) $out[] = $n['id'];
    }
    return $out;
}

/* ---------- Bitácora (v1) ---------- */

function fa_bitacora(string $accion, string $empresa, string $ruta, array $detalle = []): void {
    $id = fa_identidad();
    $l = [
        'fecha' => fa_ahora()->format('Y-m-d H:i:s'), 'accion' => $accion, 'empresa' => $empresa, 'ruta' => $ruta,
        'correo' => $id['correo'], 'nombre' => $id['nombre'], 'via' => $id['via'],
        'ip' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'detalle' => $detalle,
    ];
    fa_mkdir(FA_DIR);
    file_put_contents(FA_DIR . '/bitacora.jsonl', json_encode($l, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    @chmod(FA_DIR . '/bitacora.jsonl', 0640);
}

function fa_bitacora_leer(?string $empresa, int $n = 50): array {
    $f = FA_DIR . '/bitacora.jsonl';
    if (!is_file($f)) return [];
    $out = [];
    foreach (array_reverse((array)file($f, FILE_IGNORE_NEW_LINES)) as $l) {
        $j = json_decode((string)$l, true);
        if (!is_array($j)) continue;
        if ($empresa !== null && ($j['empresa'] ?? '') !== $empresa) continue;
        $out[] = $j;
        if (count($out) >= $n) break;
    }
    return $out;
}

/* "2-contratos/2026/revision-salarial/contratos-convenios/Doc.pdf"
   -> "2. Contratos / Revisiones › 2026 › Revisión salarial (convenio salarial) › Contratos y/o convenios › Doc.pdf"
   Con $desde (una c ancestro) la etiqueta empieza después de esa carpeta. */
function fa_ruta_legible(string $e, string $relEmpresa, string $desde = ''): string {
    $dirC = fa_c_padre($relEmpresa);
    $archivo = basename($relEmpresa);
    $partes = [];
    try {
        $n = fa_nodo($e, $dirC);
        foreach ($n['migas'] as [$nom, $c]) {
            if ($desde !== '' && ($c === $desde || strpos($desde . '/', $c . '/') === 0)) continue;
            $partes[] = $nom;
        }
    } catch (Throwable $ex) {
        foreach ($dirC === '' ? [] : explode('/', $dirC) as $s) $partes[] = $s;
    }
    $partes[] = $archivo;
    return implode(' › ', $partes);
}

/* Nombre legible de una carpeta: "2. Contratos / Revisiones › 2026 › Revisión salarial…" */
function fa_c_legible(string $e, string $c): string {
    if ($c === '') return '(raíz de la empresa)';
    try {
        $n = fa_nodo($e, $c);
        return implode(' › ', array_map(function ($m) { return $m[0]; }, $n['migas']));
    } catch (Throwable $ex) {
        return $c;
    }
}

function fa_error_duplicado(string $e, string $rel): FaDuplicado {
    $donde = fa_ruta_legible($e, $rel);
    $ex = new FaDuplicado('Este mismo documento ya está en esta empresa: «' . $donde . '». No se subió otra copia.');
    $ex->donde = $donde;
    return $ex;
}

/* ---------- Papelera de documentos (no hay borrado físico) ---------- */

function fa_a_papelera(string $dir, string $f, array $ctx): string {
    $id = fa_identidad();
    $marca = fa_marca_papelera();
    $dest = FA_DIR . '/papelera/' . $ctx['emp']['slug'] . '/' . $marca;
    fa_mkdir($dest);
    if (!rename($dir . '/' . $f, $dest . '/' . $f)) throw new RuntimeException('No se pudo mover a la papelera.');
    fa_json_escribir($dest . '/.meta.json', [
        'v' => FA_VERSION_DATOS, 'origen' => $ctx['rel'], 'c' => (string)($ctx['c'] ?? ''), 'archivo' => $f,
        'borrado_por' => $id['correo'], 'nombre' => $id['nombre'], 'fecha' => fa_ahora()->format('Y-m-d H:i:s'),
    ]);
    return $marca;
}

function fa_papelera(string $eslug): array {
    $base = FA_DIR . '/papelera/' . $eslug;
    $out = [];
    if (!is_dir($base)) return $out;
    foreach ((array)scandir($base) as $m) {
        $m = (string)$m;
        if (!fa_es_marca_papelera($m)) continue;
        $meta = fa_json_leer($base . '/' . $m . '/.meta.json', []);
        if (!$meta || !is_file($base . '/' . $m . '/' . ($meta['archivo'] ?? ''))) continue;
        $out[] = ['marca' => $m] + $meta;
    }
    usort($out, function ($x, $y) { return strcmp($y['marca'], $x['marca']); });
    return $out;
}

/* Restaura a su carpeta; si esa carpeta ya no existe (o era de la estructura anterior), a "Otros documentos". */
function fa_restaurar(string $eslug, string $marca): string {
    if (!fa_es_marca_papelera($marca)) throw new InvalidArgumentException('Elemento inválido.');
    return fa_con_candado(function () use ($eslug, $marca) {
        $src = FA_DIR . '/papelera/' . $eslug . '/' . $marca;
        $meta = fa_json_leer($src . '/.meta.json', []);
        $f = (string)($meta['archivo'] ?? '');
        if (!fa_archivo_valido_nombre($f) || !is_file($src . '/' . $f) || !empty($meta['restaurado'])) throw new InvalidArgumentException('No está en la papelera.');
        $c = isset($meta['c']) ? (string)$meta['c'] : null;
        $dir = null; $ctx = null; $aOtros = false;
        if ($c !== null) {
            try { [$dir, $ctx] = fa_carpeta_archivos($eslug, $c); } catch (InvalidArgumentException $ex) { $dir = null; }
        }
        if ($dir === null) { [$dir, $ctx] = fa_carpeta_archivos($eslug, '5-otros'); $aOtros = true; }
        $nuevo = fa_nombre_libre($dir, $f);
        if (!rename($src . '/' . $f, $dir . '/' . $nuevo)) throw new RuntimeException('No se pudo restaurar.');
        fa_json_escribir($src . '/.meta.json', $meta + ['restaurado' => fa_ahora()->format('Y-m-d H:i:s'),
            'restaurado_por' => fa_identidad()['correo'], 'restaurado_en' => $ctx['rel'] . '/' . $nuevo, 'a_otros' => $aOtros]);
        return $ctx['rel'] . '/' . $nuevo;
    });
}

/* ---------- Papelera de carpetas: empresa, trámite o carpeta extra. Sólo el admin. ---------- */

function fa_marca_papelera(): string {
    return fa_ahora()->format('Ymd-His') . '-' . bin2hex(random_bytes(3));
}

/* Qué se manda a la papelera con (e, c). Las secciones, años y subcarpetas fijas no se eliminan. */
function fa_clase_carpeta(string $e, string $c): string {
    $c = trim($c, '/');
    if ($e === '' || !preg_match('/^[a-z0-9-]+$/', $e)) throw new InvalidArgumentException('Empresa inválida.');
    if ($c === '') return 'empresa';
    $n = fa_nodo($e, $c);
    if ($n['tipo'] === 'tramite') return 'tramite';
    if ($n['tipo'] === 'extra') return 'extra';
    throw new InvalidArgumentException('Las carpetas fijas (secciones, años y subcarpetas) no se eliminan. Abre la carpeta y manda los documentos a la papelera.');
}

function fa_a_papelera_carpeta(string $e, string $c = ''): string {
    $id = fa_identidad();
    if (empty($id['admin'])) throw new RuntimeException('Sólo el administrador puede mandar carpetas a la papelera.');
    $c = trim($c, '/');
    $tipo = fa_clase_carpeta($e, $c);
    return fa_con_candado(function () use ($tipo, $e, $c, $id) {
        $est = fa_estructura();
        $ei = -1;
        foreach ($est['empresas'] as $i => $x) if ($x['slug'] === $e) { $ei = $i; break; }
        if ($ei < 0) throw new InvalidArgumentException('Empresa no encontrada.');
        $emp = $est['empresas'][$ei];
        $marca = fa_marca_papelera();
        $dest = FA_DIR . '/papelera/_carpetas/' . $marca;
        $meta = ['v' => FA_VERSION_DATOS, 'tipo' => $tipo, 'empresa' => $e, 'c' => $c, 'origen' => $c === '' ? $e : $e . '/' . $c,
                 'borrado_por' => $id['correo'], 'nombre' => $id['nombre'], 'fecha' => fa_ahora()->format('Y-m-d H:i:s'), 'clase' => 'carpeta'];
        if ($tipo === 'empresa') {
            $src = fa_dir_empresa($e);
            $meta['archivo'] = $emp['nombre'];
            $meta['fragmento'] = $emp;
        } elseif ($tipo === 'tramite') {
            $n = fa_nodo($e, $c, $emp);
            $src = $n['dir'];
            $meta['archivo'] = fa_tramite_titulo($n['tramite']) . ' · ' . $n['tramite']['anio'];
            $meta['fragmento'] = $n['tramite'];
        } else {
            $n = fa_nodo($e, $c, $emp);
            $src = $n['dir'];
            $meta['archivo'] = (string)$n['extra']['nombre'];
            $meta['fragmento'] = $n['extra'];
        }
        fa_mkdir($dest);
        if (is_dir($src) && !rename($src, $dest . '/docs')) throw new RuntimeException('No se pudo mover la carpeta a la papelera.');
        if ($tipo === 'empresa') {
            if (is_dir(FA_DIR . '/papelera/' . $e) && !rename(FA_DIR . '/papelera/' . $e, $dest . '/papelera-empresa')) {
                throw new RuntimeException('No se pudo mover la papelera de la empresa.');
            }
            if (is_file(fa_notas_ruta($e)) && !rename(fa_notas_ruta($e), $dest . '/notas.json')) {
                throw new RuntimeException('No se pudieron mover las notas de la empresa.');
            }
            array_splice($est['empresas'], $ei, 1);
            fa_guardar_estructura($est);
        } elseif ($tipo === 'tramite') {
            $t = $meta['fragmento'];
            $est['empresas'][$ei]['tramites'] = array_values(array_filter($est['empresas'][$ei]['tramites'], function ($x) use ($t) {
                return !((int)$x['anio'] === (int)$t['anio'] && (string)$x['id'] === (string)$t['id']);
            }));
            fa_guardar_estructura($est);
        }
        $ex = fa_extras();
        $llevadas = []; $quedan = [];
        foreach ($ex['carpetas'] as $x) {
            $lleva = $x['e'] === $e && ($tipo === 'empresa' || $x['c'] === $c || strpos((string)$x['c'], $c . '/') === 0);
            if ($lleva) $llevadas[] = $x; else $quedan[] = $x;
        }
        $ex['carpetas'] = $quedan;
        fa_guardar_extras($ex);
        $meta['extras'] = $llevadas;
        fa_json_escribir($dest . '/.meta.json', $meta);
        return $marca;
    });
}

function fa_papelera_carpetas(?string $eslug = null): array {
    $base = FA_DIR . '/papelera/_carpetas';
    $out = [];
    if (!is_dir($base)) return $out;
    foreach ((array)scandir($base) as $m) {
        $m = (string)$m;
        if (!fa_es_marca_papelera($m)) continue;
        $meta = fa_json_leer($base . '/' . $m . '/.meta.json', []);
        if (!$meta || ($meta['clase'] ?? '') !== 'carpeta') continue;
        if (!empty($meta['restaurado'])) continue;
        if ($eslug === null) {
            if (($meta['tipo'] ?? '') !== 'empresa') continue;
        } else {
            if (($meta['empresa'] ?? '') !== $eslug || ($meta['tipo'] ?? '') === 'empresa') continue;
        }
        $out[] = ['marca' => $m] + $meta;
    }
    usort($out, function ($x, $y) { return strcmp($y['marca'], $x['marca']); });
    return $out;
}

function fa_restaurar_carpeta(string $marca): string {
    if (!fa_es_marca_papelera($marca)) throw new InvalidArgumentException('Elemento inválido.');
    $id = fa_identidad();
    if (empty($id['admin'])) throw new RuntimeException('Sólo el administrador puede restaurar.');
    return fa_con_candado(function () use ($marca, $id) {
        $src = FA_DIR . '/papelera/_carpetas/' . $marca;
        $meta = fa_json_leer($src . '/.meta.json', []);
        if (!$meta || ($meta['clase'] ?? '') !== 'carpeta' || !empty($meta['restaurado'])) throw new InvalidArgumentException('No está en la papelera.');
        if ((int)($meta['v'] ?? 1) < FA_VERSION_DATOS) {
            throw new InvalidArgumentException('Esta carpeta es de la estructura anterior (con plantas). Pide al administrador del servidor que la migre.');
        }
        $tipo = (string)($meta['tipo'] ?? '');
        $e = strtolower((string)($meta['empresa'] ?? ''));
        $c = trim((string)($meta['c'] ?? ''), '/');
        $frag = $meta['fragmento'] ?? null;
        if (!is_array($frag) || !preg_match('/^[a-z0-9-]+$/', $e) || !fa_c_ok($c)) throw new InvalidArgumentException('Origen inválido.');
        $destDocs = fa_dir_empresa($e) . ($c === '' ? '' : '/' . $c);
        if (is_dir($src . '/docs') && file_exists($destDocs)) {
            throw new InvalidArgumentException('Ya existe otra vez una carpeta en ese lugar. No se restauró para no mezclarlas.');
        }
        $est = fa_estructura();
        if ($tipo === 'empresa') {
            foreach ($est['empresas'] as $x) if ($x['slug'] === $e) throw new InvalidArgumentException('Esa empresa ya existe otra vez. No se puede restaurar encima.');
            $est['empresas'][] = fa_empresa_normalizar($frag);
        } elseif ($tipo === 'tramite') {
            $ei = -1;
            foreach ($est['empresas'] as $i => $x) if ($x['slug'] === $e) { $ei = $i; break; }
            if ($ei < 0) throw new InvalidArgumentException('Primero restaura la empresa.');
            $emp = $est['empresas'][$ei];
            $anio = (int)($frag['anio'] ?? 0);
            if ($anio < FA_ANIO_INICIAL || $anio > FA_ANIO_MAX) throw new InvalidArgumentException('Año inválido.');
            if (fa_tramite($emp, $anio, (string)$frag['id']) || fa_extra($e, $c)) throw new InvalidArgumentException('Ese trámite ya existe otra vez. No se puede restaurar encima.');
            $est['empresas'][$ei]['tramites'][] = $frag;
        } elseif ($tipo === 'extra') {
            $nP = fa_nodo($e, fa_c_padre($c));
            if (!$nP['extras']) throw new InvalidArgumentException('La carpeta donde estaba ya no admite carpetas extra.');
            if (!fa_extra_slug_libre($nP['emp'], $nP, basename($c))) throw new InvalidArgumentException('Esa carpeta extra ya existe otra vez. No se puede restaurar encima.');
        } else {
            throw new InvalidArgumentException('Tipo de carpeta inválido.');
        }
        fa_mkdir(dirname($destDocs));
        if (is_dir($src . '/docs')) {
            if (!rename($src . '/docs', $destDocs)) throw new RuntimeException('No se pudo restaurar la carpeta.');
        } else {
            fa_mkdir($destDocs);
        }
        if ($tipo === 'empresa') {
            if (is_dir($src . '/papelera-empresa') && !is_dir(FA_DIR . '/papelera/' . $e)) {
                if (!rename($src . '/papelera-empresa', FA_DIR . '/papelera/' . $e)) throw new RuntimeException('No se pudo restaurar la papelera de la empresa.');
            }
            if (is_file($src . '/notas.json') && !is_file(fa_notas_ruta($e))) {
                fa_mkdir(FA_DIR . '/notas');
                if (!rename($src . '/notas.json', fa_notas_ruta($e))) throw new RuntimeException('No se pudieron restaurar las notas.');
            }
        }
        if ($tipo === 'empresa' || $tipo === 'tramite') fa_guardar_estructura($est);
        $ex = fa_extras();
        $lista = (array)($meta['extras'] ?? []);
        if ($tipo === 'extra' && !$lista) $lista = [$frag];
        foreach ($lista as $x) {
            if (!is_array($x) || ($x['e'] ?? '') !== $e || !fa_c_ok((string)($x['c'] ?? '')) || fa_extra($e, (string)$x['c'])) continue;
            $ex['carpetas'][] = $x;
        }
        fa_guardar_extras($ex);
        fa_json_escribir($src . '/.meta.json', $meta + ['restaurado' => fa_ahora()->format('Y-m-d H:i:s'), 'restaurado_por' => $id['correo']]);
        return (string)$meta['origen'];
    });
}

/* ---------- Resumen de una empresa (Pendientes y API "estado") ---------- */

function fa_resumen_empresa(array $emp): array {
    $e = $emp['slug'];
    $base = fa_dir_empresa($e);
    $out = ['slug' => $e, 'nombre' => $emp['nombre'], 'secciones' => [], 'antecedentes' => [], 'anios' => [],
            'archivos' => 0, 'rojos' => 0, 'verdes' => 0, 'grises' => 0, 'tramites' => 0,
            'semaforo' => ['luz' => 'rojo', 'listos' => 0, 'total' => 0, 'pct' => 0, 'texto' => 'Sin elementos']];
    foreach (fa_secciones() as $k => $s) {
        [$n] = fa_conteo_rec($base . '/' . $k);
        $out['secciones'][] = ['c' => $k, 'nombre' => $s['nombre'], 'n' => $n];
        $out['archivos'] += $n;
    }
    foreach (fa_antecedentes_subs($emp) as $k => $nom) {
        [$n] = fa_conteo_rec($base . '/1-antecedentes/' . $k);
        $out['antecedentes'][] = ['c' => '1-antecedentes/' . $k, 'nombre' => $nom, 'n' => $n];
    }
    foreach (fa_anios_empresa($emp) as $a) {
        $ra = ['anio' => $a, 'tramites' => []];
        foreach (fa_tramites($emp, $a) as $t) {
            $st = fa_checklist_estado($emp, $t);
            [$n] = fa_conteo_rec($base . '/' . fa_tramite_c($a, (string)$t['id']));
            $ra['tramites'][] = ['c' => fa_tramite_c($a, (string)$t['id']), 'id' => $t['id'], 'tipo' => $t['tipo'],
                                 'titulo' => fa_tramite_titulo($t), 'n' => $n,
                                 'verde' => $st['verde'], 'rojo' => $st['rojo'], 'gris' => $st['gris'], 'total' => $st['total']];
            $out['rojos'] += $st['rojo']; $out['verdes'] += $st['verde']; $out['grises'] += $st['gris']; $out['tramites']++;
        }
        $out['anios'][] = $ra;
    }
    $out['semaforo'] = fa_semaforo_empresa($emp, $out);
    return $out;
}

/*
 * Semáforo de la empresa:
 *  - cuenta carpetas fijas esperadas (antecedentes, PTU, RIT, minutas, otros) + requisitos de trámites
 *  - verde sólo con el 100%; amarillo si hay más de la mitad; rojo si hay la mitad o menos
 */
function fa_semaforo_empresa(array $emp, ?array $resumen = null): array {
    $e = $emp['slug'];
    $base = fa_dir_empresa($e);
    $r = $resumen;
    $listos = 0;
    $total = 0;

    foreach (fa_antecedentes_subs($emp) as $k => $_nom) {
        $total++;
        if ($r) {
            foreach ($r['antecedentes'] as $a) if ($a['c'] === '1-antecedentes/' . $k) { if ($a['n']) $listos++; continue 2; }
        }
        [$n] = fa_conteo_rec($base . '/1-antecedentes/' . $k);
        if ($n) $listos++;
    }

    foreach (fa_secciones() as $k => $s) {
        if ($k === '1-antecedentes' || $k === '2-contratos') continue;
        if (!empty($s['subs'])) {
            foreach ($s['subs'] as $sk => $_nom) {
                $total++;
                [$n] = fa_conteo_rec($base . '/' . $k . '/' . $sk);
                if ($n) $listos++;
            }
        } else {
            $total++;
            if ($r) {
                foreach ($r['secciones'] as $sec) if ($sec['c'] === $k) { if ($sec['n']) $listos++; continue 2; }
            }
            [$n] = fa_conteo_rec($base . '/' . $k);
            if ($n) $listos++;
        }
    }

    if ($r) {
        foreach ($r['anios'] as $ra) {
            foreach ($ra['tramites'] as $tr) {
                $apl = (int)$tr['verde'] + (int)$tr['rojo'];
                $total += $apl;
                $listos += (int)$tr['verde'];
            }
        }
    } else {
        foreach (fa_anios_empresa($emp) as $a) {
            foreach (fa_tramites($emp, $a) as $t) {
                $st = fa_checklist_estado($emp, $t);
                $total += (int)$st['verde'] + (int)$st['rojo'];
                $listos += (int)$st['verde'];
            }
        }
    }

    if ($total <= 0) {
        return ['luz' => 'rojo', 'listos' => 0, 'total' => 0, 'pct' => 0, 'texto' => 'Sin elementos por revisar'];
    }
    $pct = $listos / $total;
    if ($listos >= $total) {
        $luz = 'verde';
        $texto = 'Completo · ' . $listos . '/' . $total;
    } elseif ($pct > 0.5) {
        $luz = 'amarillo';
        $texto = 'Más de la mitad · ' . $listos . '/' . $total;
    } else {
        $luz = 'rojo';
        $texto = ($listos === 0 ? 'Sin avance' : 'Menos de la mitad') . ' · ' . $listos . '/' . $total;
    }
    return ['luz' => $luz, 'listos' => $listos, 'total' => $total, 'pct' => (int)round($pct * 100), 'texto' => $texto];
}

/* ---------- Vaciar / borrar definitivo (sólo lo que ya está en la papelera) (v1) ---------- */

function fa_papelera_raiz(): string {
    $r = realpath(FA_DIR . '/papelera');
    if ($r === false || !is_dir($r)) {
        fa_mkdir(FA_DIR . '/papelera');
        $r = realpath(FA_DIR . '/papelera');
    }
    if ($r === false || !is_dir($r)) throw new RuntimeException('No hay papelera.');
    return rtrim($r, '/');
}

/* La ruta (o el enlace mismo, sin seguirlo) tiene que vivir dentro de /papelera. Nunca la raíz de la papelera. */
function fa_bajo_papelera(string $ruta): ?string {
    $base = fa_papelera_raiz();
    if ($ruta === '' || strpos($ruta, "\0") !== false) return null;
    $parent = realpath(dirname($ruta));
    $nombre = basename($ruta);
    if ($parent === false || $nombre === '' || $nombre === '.' || $nombre === '..') return null;
    if ($parent !== $base && strpos($parent, $base . '/') !== 0) return null;
    $cand = $parent . '/' . $nombre;
    if ($cand === $base) return null;
    if (!file_exists($cand) && !is_link($cand)) return null;
    return $cand;
}

function fa_es_marca_papelera(string $m): bool {
    return (bool)preg_match('/^\d{8}-\d{6}-[a-f0-9]{6}$/', $m);
}

function fa_mini_limpiar_archivo(string $rutaArchivo, string $origenRel = '', string $nombre = ''): void {
    $miniDir = FA_DIR . '/.mini';
    $miniReal = realpath($miniDir);
    if ($miniReal === false || !is_dir($miniReal) || !is_file($rutaArchivo)) return;
    $sz = (string)filesize($rutaArchivo);
    $mt = (string)filemtime($rutaArchivo);
    $hashes = [sha1($rutaArchivo . '|' . $mt . '|' . $sz)];
    if ($origenRel !== '' && $nombre !== '' && fa_archivo_valido_nombre($nombre) && strpos($origenRel, '..') === false && strpos($origenRel, "\0") === false) {
        $hashes[] = sha1(FA_DIR . '/docs/' . $origenRel . '/' . $nombre . '|' . $mt . '|' . $sz);
        $rpDocs = realpath(dirname(FA_DIR . '/docs/' . $origenRel . '/' . $nombre));
        // no usamos realpath del archivo activo (puede no existir); sólo el path lógico
    }
    foreach (array_unique($hashes) as $h) {
        if (!preg_match('/^[a-f0-9]{40}$/', $h)) continue;
        $f = $miniReal . '/' . $h . '.jpg';
        $rf = realpath($f);
        if ($rf && strpos($rf, $miniReal . '/') === 0 && is_file($rf)) @unlink($rf);
    }
}

function fa_mini_limpiar_arbol(string $dir, string $origenRel = ''): void {
    $seguro = fa_bajo_papelera($dir);
    if ($seguro === null || !is_dir($seguro)) return;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($seguro, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $f) {
        if ($f->isLink() || !$f->isFile()) continue;
        $p = fa_bajo_papelera($f->getPathname());
        if ($p === null) continue;
        $n = basename($p);
        fa_mini_limpiar_archivo($p, $origenRel, fa_archivo_valido_nombre($n) ? $n : '');
    }
}

function fa_borrar_arbol_seguro(string $ruta): void {
    $real = fa_bajo_papelera($ruta);
    if ($real === null) throw new InvalidArgumentException('Ruta de papelera inválida.');
    if (is_link($real) || is_file($real)) {
        if (!@unlink($real)) throw new RuntimeException('No se pudo borrar el elemento.');
        return;
    }
    if (!is_dir($real)) throw new InvalidArgumentException('Ruta de papelera inválida.');
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        $seguro = fa_bajo_papelera($f->getPathname());
        if ($seguro === null) throw new InvalidArgumentException('Ruta de papelera inválida.');
        if (is_link($seguro) || $f->isLink() || $f->isFile()) {
            if (!@unlink($seguro)) throw new RuntimeException('No se pudo borrar un archivo de la papelera.');
        } else {
            if (!@rmdir($seguro)) throw new RuntimeException('No se pudo borrar una carpeta de la papelera.');
        }
    }
    if (!@rmdir($real)) throw new RuntimeException('No se pudo borrar la entrada de la papelera.');
}

function fa_entrada_papelera_documento(string $eslug, string $marca): array {
    $eslug = strtolower(trim($eslug));
    if ($eslug === '' || !preg_match('/^[a-z0-9-]+$/', $eslug) || $eslug === '_carpetas') {
        throw new InvalidArgumentException('Empresa inválida.');
    }
    if (!fa_es_marca_papelera($marca)) throw new InvalidArgumentException('Elemento inválido.');
    $dir = FA_DIR . '/papelera/' . $eslug . '/' . $marca;
    $seguro = fa_bajo_papelera($dir);
    if ($seguro === null || !is_dir($seguro)) throw new InvalidArgumentException('No está en la papelera.');
    $meta = fa_json_leer($seguro . '/.meta.json', []);
    if (!$meta) throw new InvalidArgumentException('No está en la papelera.');
    return [$seguro, $meta];
}

function fa_entrada_papelera_carpeta(string $marca): array {
    if (!fa_es_marca_papelera($marca)) throw new InvalidArgumentException('Elemento inválido.');
    $dir = FA_DIR . '/papelera/_carpetas/' . $marca;
    $seguro = fa_bajo_papelera($dir);
    if ($seguro === null || !is_dir($seguro)) throw new InvalidArgumentException('No está en la papelera.');
    $meta = fa_json_leer($seguro . '/.meta.json', []);
    if (!$meta || ($meta['clase'] ?? '') !== 'carpeta') throw new InvalidArgumentException('No está en la papelera.');
    return [$seguro, $meta];
}

/* Sin candado: sólo llamar desde una función que ya lo tomó. */
function fa_borrar_definitivo_documento_en(string $eslug, string $marca): array {
    [$dir, $meta] = fa_entrada_papelera_documento($eslug, $marca);
    $archivo = (string)($meta['archivo'] ?? '');
    $origen = (string)($meta['origen'] ?? '');
    if ($archivo !== '' && strpos($archivo, '/') === false && is_file($dir . '/' . $archivo)) {
        fa_mini_limpiar_archivo($dir . '/' . $archivo, $origen, $archivo);
    }
    fa_mini_limpiar_arbol($dir, $origen);
    fa_borrar_arbol_seguro($dir);
    return ['tipo' => 'documento', 'empresa' => $eslug, 'marca' => $marca, 'archivo' => $archivo, 'origen' => $origen];
}

function fa_borrar_definitivo_carpeta_en(string $marca): array {
    [$dir, $meta] = fa_entrada_papelera_carpeta($marca);
    $origen = (string)($meta['origen'] ?? '');
    if (is_dir($dir . '/docs')) fa_mini_limpiar_arbol($dir . '/docs', $origen);
    fa_borrar_arbol_seguro($dir);
    return [
        'tipo' => 'carpeta', 'marca' => $marca, 'clase' => (string)($meta['tipo'] ?? 'carpeta'),
        'archivo' => (string)($meta['archivo'] ?? ''), 'origen' => $origen, 'empresa' => (string)($meta['empresa'] ?? ''),
    ];
}

function fa_borrar_definitivo_documento(string $eslug, string $marca): array {
    if (!fa_puede_vaciar_papelera()) throw new RuntimeException('Sólo el administrador con sesión Zoho puede vaciar la papelera.');
    return fa_con_candado(function () use ($eslug, $marca) {
        return fa_borrar_definitivo_documento_en($eslug, $marca);
    });
}

function fa_borrar_definitivo_carpeta(string $marca): array {
    if (!fa_puede_vaciar_papelera()) throw new RuntimeException('Sólo el administrador con sesión Zoho puede vaciar la papelera.');
    return fa_con_candado(function () use ($marca) {
        return fa_borrar_definitivo_carpeta_en($marca);
    });
}

function fa_vaciar_papelera_empresa(string $eslug): array {
    if (!fa_puede_vaciar_papelera()) throw new RuntimeException('Sólo el administrador con sesión Zoho puede vaciar la papelera.');
    $eslug = strtolower(trim($eslug));
    if ($eslug === '' || !preg_match('/^[a-z0-9-]+$/', $eslug) || $eslug === '_carpetas') {
        throw new InvalidArgumentException('Empresa inválida.');
    }
    return fa_con_candado(function () use ($eslug) {
        $borrados = [];
        foreach (fa_papelera($eslug) as $it) {
            if (!empty($it['restaurado'])) continue;
            $marca = (string)($it['marca'] ?? '');
            if (!fa_es_marca_papelera($marca)) continue;
            $borrados[] = fa_borrar_definitivo_documento_en($eslug, $marca);
        }
        foreach (fa_papelera_carpetas($eslug) as $it) {
            $marca = (string)($it['marca'] ?? '');
            if (!fa_es_marca_papelera($marca)) continue;
            $borrados[] = fa_borrar_definitivo_carpeta_en($marca);
        }
        return ['alcance' => 'empresa', 'empresa' => $eslug, 'cantidad' => count($borrados), 'elementos' => $borrados];
    });
}

function fa_vaciar_papelera_carpetas_global(): array {
    if (!fa_puede_vaciar_papelera()) throw new RuntimeException('Sólo el administrador con sesión Zoho puede vaciar la papelera.');
    return fa_con_candado(function () {
        $borrados = [];
        foreach (fa_papelera_carpetas(null) as $it) {
            $marca = (string)($it['marca'] ?? '');
            if (!fa_es_marca_papelera($marca)) continue;
            $borrados[] = fa_borrar_definitivo_carpeta_en($marca);
        }
        return ['alcance' => 'carpetas', 'cantidad' => count($borrados), 'elementos' => $borrados];
    });
}

/* ---------- Eventos por empresa (v1) ---------- */

function fa_eventos(): array {
    $j = fa_json_leer(FA_DIR . '/eventos.json', ['eventos' => []]);
    return is_array($j['eventos'] ?? null) ? $j['eventos'] : [];
}

function fa_guardar_eventos(array $ev): void {
    usort($ev, function ($a, $b) { return strcmp($a['fecha'], $b['fecha']); });
    fa_json_escribir(FA_DIR . '/eventos.json', ['eventos' => array_values($ev)]);
}

/* Eventos del calendario compartido (Radicale) que mencionan a la empresa. Sólo lectura. */
function fa_eventos_compartidos(array $emp, int $anio): array {
    $lib = __DIR__ . '/calendario.php';
    if (!is_file($lib)) return ['ok' => false, 'error' => 'No se encontró el calendario compartido.', 'eventos' => []];
    try {
        require_once $lib;
        $todos = fasim_cal_eventos($anio . '-01-01', $anio . '-12-31');
    } catch (Throwable $e) {
        error_log('fasim-archivo calendario compartido: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'No se pudo leer el calendario compartido.', 'eventos' => []];
    }
    $claves = [$emp['nombre']];
    foreach (preg_split('/\s*,\s*/', (string)($emp['alias'] ?? '')) as $al) if (trim($al) !== '') $claves[] = trim($al);
    $out = [];
    foreach ($todos as $ev) {
        $txt = fa_ascii(mb_strtolower($ev['titulo'] . ' ' . $ev['descripcion'] . ' ' . $ev['lugar'], 'UTF-8'));
        $match = false;
        foreach ($claves as $k) {
            $k = fa_ascii(mb_strtolower($k, 'UTF-8'));
            if ($k !== '' && preg_match('/(^|[^a-z0-9])' . preg_quote($k, '/') . '([^a-z0-9]|$)/', $txt)) { $match = true; break; }
        }
        if (!$match) continue;
        $tipo = 'otro';
        if (preg_match('/salari/', $txt)) $tipo = 'salarial';
        elseif (preg_match('/integral|contrato/', $txt)) $tipo = 'integral';
        elseif (preg_match('/utilidad|ptu/', $txt)) $tipo = 'utilidades';
        elseif (preg_match('/consulta|legitimaci/', $txt)) $tipo = 'consulta';
        $out[] = ['fecha' => substr((string)$ev['inicio'], 0, 10), 'titulo' => $ev['titulo'], 'tipo' => $tipo,
                  'nota' => $ev['lugar'], 'fuente' => 'compartido'];
    }
    return ['ok' => true, 'error' => '', 'eventos' => $out];
}

/* ---------- Ayudas de presentación (v1) ---------- */

/* Documentos (recursivo) y fecha de modificación más reciente dentro de una carpeta del almacén. */
function fa_conteo_rec(string $dir): array {
    $n = 0; $m = 0;
    if (!is_dir($dir)) return [0, 0];
    foreach ((array)scandir($dir) as $f) {
        $f = (string)$f;
        if ($f === '' || $f[0] === '.') continue;
        $p = $dir . '/' . $f;
        if (is_file($p)) { $n++; $m = max($m, (int)filemtime($p)); }
        elseif (is_dir($p)) { [$a, $b] = fa_conteo_rec($p); $n += $a; $m = max($m, $b); }
    }
    return [$n, $m];
}

function fa_fecha_mtime(int $t): string {
    if ($t <= 0) return '—';
    return (new DateTimeImmutable('@' . $t))->setTimezone(new DateTimeZone('America/Monterrey'))->format('Y-m-d H:i');
}

function fa_n_elementos(int $n): string {
    return $n === 0 ? 'Vacía' : ($n === 1 ? '1 elemento' : $n . ' elementos');
}
