<?php
declare(strict_types=1);
require_once __DIR__ . '/sidebar.php';

/** Banco de preguntas: lectura (solo lectura) del sqlite del bot para las secciones Preguntas y Participantes. */

if (!defined('BANCO_DB')) {
    define('BANCO_DB', getenv('BANCO_DB') ?: '/etc/fasim-export/encuesta/encuestas.sqlite');
}
if (!function_exists('fasim_panel_h')) {
    function fasim_panel_h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
if (!function_exists('fasim_panel_now')) {
    function fasim_panel_now(): string { return (new DateTimeImmutable('now', new DateTimeZone('America/Monterrey')))->format('Y-m-d H:i:s'); }
}

function banco_pdo(): PDO {
    $pdo = new PDO('sqlite:' . BANCO_DB, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    @$pdo->exec('PRAGMA busy_timeout=5000');
    @$pdo->exec('PRAGMA query_only=ON');
    return $pdo;
}

function banco_listo(PDO $pdo): bool {
    $r = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name IN ('respuestas','participantes','banco_preguntas')")->fetchColumn();
    return (int)$r === 3;
}

function banco_local(?string $utc): string {
    if (!$utc) return '';
    try {
        $d = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        return $d->setTimezone(new DateTimeZone('America/Monterrey'))->format('Y-m-d H:i');
    } catch (Throwable $e) { return (string)$utc; }
}

/** Fecha local (Y-m-d) -> límite UTC 'Y-m-d H:i:s'. $fin=true => fin de ese día. */
function banco_utc_limite(string $ymd, bool $fin): ?string {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) return null;
    try {
        $d = new DateTimeImmutable($ymd . ($fin ? ' 23:59:59' : ' 00:00:00'), new DateTimeZone('America/Monterrey'));
        return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    } catch (Throwable $e) { return null; }
}

function banco_config(PDO $pdo): array {
    $c = [];
    try {
        foreach ($pdo->query('SELECT k, v FROM banco_config') as $r) { $c[$r['k']] = json_decode((string)$r['v'], true); }
    } catch (Throwable $e) {}
    return $c;
}

function banco_preguntas(PDO $pdo): array {
    $out = [];
    foreach ($pdo->query('SELECT * FROM banco_preguntas ORDER BY id') as $r) {
        $r['opciones'] = json_decode((string)$r['opciones'], true) ?: [];
        $r['seguimiento'] = $r['seguimiento'] ? json_decode((string)$r['seguimiento'], true) : null;
        $out[$r['id']] = $r;
    }
    return $out;
}

function banco_campanas(PDO $pdo): array {
    return $pdo->query("SELECT DISTINCT campana FROM respuestas WHERE campana IS NOT NULL AND campana<>'' ORDER BY campana")->fetchAll(PDO::FETCH_COLUMN);
}

/** WHERE común a partir de filtros GET. */
function banco_where(array $f, array &$p): string {
    $w = ['1=1'];
    if (!empty($f['campana'])) { $w[] = 'r.campana = :campana'; $p[':campana'] = $f['campana']; }
    if (!empty($f['desde']) && ($u = banco_utc_limite($f['desde'], false))) { $w[] = 'r.enviada_en >= :desde'; $p[':desde'] = $u; }
    if (!empty($f['hasta']) && ($u = banco_utc_limite($f['hasta'], true))) { $w[] = 'r.enviada_en <= :hasta'; $p[':hasta'] = $u; }
    if (!empty($f['linea'])) { $w[] = 'r.numero_linea = :linea'; $p[':linea'] = $f['linea']; }
    if (empty($f['extras'])) { $w[] = 'r.extra = 0'; }
    return implode(' AND ', $w);
}

function banco_mediana(array $xs): ?float {
    $xs = array_values(array_filter($xs, function ($x) { return $x !== null && $x !== ''; }));
    $n = count($xs);
    if ($n === 0) return null;
    sort($xs, SORT_NUMERIC);
    return $n % 2 ? (float)$xs[intdiv($n, 2)] : ((float)$xs[$n / 2 - 1] + (float)$xs[$n / 2]) / 2;
}

function banco_pct(float $num, float $den): ?float { return $den > 0 ? $num / $den : null; }

/** Métricas por pregunta. */
function banco_metricas(PDO $pdo, array $f): array {
    $cfg = banco_config($pdo);
    $minResp = (int)($cfg['min_respuestas_ganadora'] ?? 30) ?: 30;
    $lim24 = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-24 hours')->format('Y-m-d H:i:s');
    $p = [':lim24' => $lim24, ':lim24b' => $lim24];
    $where = banco_where($f, $p);
    $sql = "SELECT r.pregunta_id,
              COUNT(*) enviadas,
              SUM(r.respondida_en IS NOT NULL AND r.omitida=0) respondidas,
              SUM(r.omitida=1) omitidas,
              SUM(r.respondida_en IS NULL AND r.omitida=0 AND r.enviada_en < :lim24) abandonadas,
              SUM(r.respondida_en IS NULL AND r.omitida=0 AND r.enviada_en >= :lim24b) esperando,
              SUM(r.detalle IS NOT NULL AND TRIM(r.detalle)<>'') con_detalle,
              SUM(r.dolor >= 2) arde, SUM(r.dolor >= 1) dolor1, SUM(r.dolor IS NOT NULL) con_opcion,
              SUM(r.pidio_asesor_despues) asesor, SUM(r.leido_en IS NOT NULL) leidas, SUM(r.entregado_en IS NOT NULL) entregadas,
              AVG(r.posicion) pos
            FROM respuestas r WHERE r.es_seguimiento=0 AND $where GROUP BY r.pregunta_id";
    $st = $pdo->prepare($sql); $st->execute($p);
    $agg = [];
    foreach ($st as $r) { $agg[$r['pregunta_id']] = $r; }

    $p2 = []; $where2 = banco_where($f, $p2);
    $st = $pdo->prepare("SELECT r.pregunta_id, r.segundos, r.enviada_en, r.leido_en, r.respondida_en FROM respuestas r
                         WHERE r.es_seguimiento=0 AND r.respondida_en IS NOT NULL AND r.omitida=0 AND $where2");
    $st->execute($p2);
    $tiempos = []; $desdeLeido = [];
    foreach ($st as $r) {
        $tiempos[$r['pregunta_id']][] = $r['segundos'];
        if ($r['leido_en']) {
            $d = strtotime($r['respondida_en'] . ' UTC') - strtotime($r['leido_en'] . ' UTC');
            if ($d >= 0) $desdeLeido[$r['pregunta_id']][] = $d;
        }
    }

    $preg = banco_preguntas($pdo);
    $rows = [];
    foreach ($preg as $id => $q) {
        $a = $agg[$id] ?? null;
        $env = (int)($a['enviadas'] ?? 0);
        $resp = (int)($a['respondidas'] ?? 0);
        $cerradas = $env - (int)($a['esperando'] ?? 0);
        $rr = banco_pct((float)$resp, (float)$cerradas);
        $ab = banco_pct((float)($a['abandonadas'] ?? 0), (float)$cerradas);
        $det = banco_pct((float)($a['con_detalle'] ?? 0), (float)$resp);
        $arde = banco_pct((float)($a['arde'] ?? 0), (float)($a['con_opcion'] ?? 0));
        $enganche = ($rr === null) ? null : min(1.0, $rr * (1 - (float)$ab) + 0.1 * (float)$det);
        $rows[$id] = [
            'id' => $id, 'tema' => $q['tema'], 'texto' => $q['texto'], 'activa' => (int)$q['activa'], 'sensible' => (int)$q['sensible'],
            'enviadas' => $env, 'respondidas' => $resp, 'omitidas' => (int)($a['omitidas'] ?? 0),
            'abandonadas' => (int)($a['abandonadas'] ?? 0), 'esperando' => (int)($a['esperando'] ?? 0),
            'tasa_respuesta' => $rr, 'abandono' => $ab, 'uso_detalle' => $det,
            'mediana_seg' => banco_mediana($tiempos[$id] ?? []), 'mediana_seg_leido' => banco_mediana($desdeLeido[$id] ?? []),
            'arde' => $arde, 'dolor_1o2' => banco_pct((float)($a['dolor1'] ?? 0), (float)($a['con_opcion'] ?? 0)),
            'pidio_asesor' => banco_pct((float)($a['asesor'] ?? 0), (float)$env),
            'leidas' => banco_pct((float)($a['leidas'] ?? 0), (float)$env),
            'posicion_prom' => $a ? round((float)$a['pos'], 1) : null,
            'enganche' => $enganche,
            'puntaje' => ($enganche === null || $arde === null) ? null : 0.5 * $enganche + 0.5 * $arde,
            'elegible' => $resp >= $minResp,
            'ganadora' => false,
        ];
    }
    // ganadoras sugeridas: top 6 por puntaje entre elegibles, máx. 2 por tema
    $eleg = array_filter($rows, function ($r) { return $r['elegible'] && $r['puntaje'] !== null; });
    usort($eleg, function ($x, $y) { return $y['puntaje'] <=> $x['puntaje']; });
    $porTema = []; $n = 0;
    foreach ($eleg as $r) {
        if ($n >= 6) break;
        $t = $r['tema'];
        if (($porTema[$t] ?? 0) >= 2) continue;
        $rows[$r['id']]['ganadora'] = true; $porTema[$t] = ($porTema[$t] ?? 0) + 1; $n++;
    }
    return ['rows' => $rows, 'min_resp' => $minResp];
}

function banco_distribucion(PDO $pdo, array $f, bool $seguimientos = false): array {
    $p = []; $where = banco_where($f, $p);
    $st = $pdo->prepare("SELECT r.pregunta_id, r.opcion_id, r.opcion_titulo, COUNT(*) n FROM respuestas r
                         WHERE r.es_seguimiento=" . ($seguimientos ? 1 : 0) . " AND r.opcion_id IS NOT NULL AND $where
                         GROUP BY r.pregunta_id, r.opcion_id ORDER BY r.pregunta_id, r.opcion_id");
    $st->execute($p);
    $out = [];
    foreach ($st as $r) { $out[$r['pregunta_id']][$r['opcion_id']] = $r; }
    return $out;
}

function banco_detalles(PDO $pdo, array $f, int $porPregunta = 8): array {
    $p = []; $where = banco_where($f, $p);
    $st = $pdo->prepare("SELECT r.pregunta_id, r.opcion_titulo, r.detalle, r.respondida_en, r.telefono FROM respuestas r
                         WHERE r.detalle IS NOT NULL AND TRIM(r.detalle)<>'' AND $where ORDER BY r.respondida_en DESC LIMIT 2000");
    $st->execute($p);
    $out = [];
    foreach ($st as $r) {
        $k = str_replace('.s', '', $r['pregunta_id']);
        if (count($out[$k] ?? []) < $porPregunta) $out[$k][] = $r;
    }
    return $out;
}

function banco_por_posicion(PDO $pdo, array $f): array {
    $lim24 = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-24 hours')->format('Y-m-d H:i:s');
    $p = [':lim24' => $lim24]; $where = banco_where($f, $p);
    $st = $pdo->prepare("SELECT r.posicion, COUNT(*) enviadas, SUM(r.respondida_en IS NOT NULL AND r.omitida=0) respondidas,
                           SUM(r.respondida_en IS NULL AND r.omitida=0 AND r.enviada_en < :lim24) abandonadas
                         FROM respuestas r WHERE r.es_seguimiento=0 AND $where GROUP BY r.posicion ORDER BY r.posicion");
    $st->execute($p);
    return $st->fetchAll();
}

function banco_resumen(PDO $pdo, array $f): array {
    $p = []; $where = banco_where($f, $p);
    $st = $pdo->prepare("SELECT COUNT(DISTINCT r.telefono || '-' || r.intento) encuestas, COUNT(*) enviadas,
                           SUM(r.respondida_en IS NOT NULL AND r.omitida=0) respondidas FROM respuestas r WHERE r.es_seguimiento=0 AND $where");
    $st->execute($p);
    $r = $st->fetch() ?: [];
    $r['participantes'] = (int)$pdo->query('SELECT COUNT(*) FROM participantes')->fetchColumn();
    $r['completadas'] = (int)$pdo->query("SELECT COUNT(*) FROM encuestas WHERE banco_intento > 0 AND estado='completada'")->fetchColumn();
    return $r;
}

function banco_participantes(PDO $pdo, array $f): array {
    $w = ['1=1']; $p = [];
    if (!empty($f['q'])) {
        $w[] = '(p.nombre_completo LIKE :q OR p.empresa LIKE :q OR p.telefono LIKE :q OR p.wa_id LIKE :q)';
        $p[':q'] = '%' . $f['q'] . '%';
    }
    if (!empty($f['empresa'])) { $w[] = 'p.empresa = :emp'; $p[':emp'] = $f['empresa']; }
    if (!empty($f['sexo'])) { $w[] = 'p.sexo = :sx'; $p[':sx'] = $f['sexo']; }
    if (!empty($f['campana'])) { $w[] = 'p.campana = :cp'; $p[':cp'] = $f['campana']; }
    $sql = "SELECT p.*, COALESCE(p.wa_id, p.telefono) AS numero, e.estado, e.alerta_riesgo, e.atencion, e.nombre AS perfil_whatsapp,
              (SELECT COUNT(*) FROM respuestas r WHERE r.telefono=p.telefono AND r.es_seguimiento=0 AND r.respondida_en IS NOT NULL AND r.omitida=0) contestadas,
              (SELECT COUNT(*) FROM respuestas r WHERE r.telefono=p.telefono AND r.dolor>=2) malas,
              " . banco_sql_eleccion($pdo, 'i.clave=p.telefono') . " AS cierre
            FROM participantes p LEFT JOIN encuestas e ON e.telefono=p.telefono
            WHERE " . implode(' AND ', $w) . " ORDER BY p.fecha_registro DESC LIMIT 5000";
    $st = $pdo->prepare($sql); $st->execute($p);
    return $st->fetchAll();
}

function banco_respuestas_de(PDO $pdo, string $tel): array {
    $st = $pdo->prepare('SELECT r.*, q.texto FROM respuestas r LEFT JOIN banco_preguntas q ON q.id = REPLACE(r.pregunta_id, \'.s\', \'\')
                         WHERE r.telefono=? ORDER BY r.intento, r.id');
    $st->execute([$tel]);
    return $st->fetchAll();
}

/** CSV seguro (evita fórmulas en Excel). */
function banco_csv(string $nombre, array $cab, array $filas): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9_.-]/i', '_', $nombre) . '"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, $cab);
    foreach ($filas as $f) {
        fputcsv($o, array_map(function ($v) {
            $v = (string)$v;
            return ($v !== '' && strpos('=+-@', $v[0]) !== false) ? "'" . $v : $v;
        }, $f));
    }
    fclose($o);
    exit;
}

function banco_fmt_pct(?float $x): string { return $x === null ? '–' : (string)round($x * 100) . '%'; }
function banco_fmt_seg(?float $s): string {
    if ($s === null) return '–';
    if ($s < 90) return (string)round($s) . ' s';
    if ($s < 5400) return (string)round($s / 60) . ' min';
    return (string)round($s / 3600, 1) . ' h';
}

function banco_layout_inicio(string $titulo, string $sub, string $activo): void {
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    echo "<!DOCTYPE html>\n<html lang=\"es-MX\">\n<head>\n<meta charset=\"UTF-8\">\n"
       . "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1, viewport-fit=cover\">\n"
       . '<title>' . fasim_panel_h($titulo) . " · Panel FASIM</title>\n<meta name=\"robots\" content=\"noindex,nofollow\">\n"
       . '<link rel="stylesheet" href="' . fasim_panel_h(fasim_panel_sidebar_css_href()) . "\">\n"
       . "<link rel=\"stylesheet\" href=\"/panel/assets/banco.css?v=20261123a\">\n</head>\n<body>\n";
    fasim_panel_shell_open($activo);
    echo '<header class="topbar"><button type="button" class="menu-toggle" id="menuBtn" aria-label="Abrir menú">☰</button><div>'
       . '<h1>' . fasim_panel_h($titulo) . '</h1><p class="sub">' . fasim_panel_h($sub) . '</p></div><div class="spacer"></div></header><main class="content bk">';
}

function banco_layout_fin(): void {
    echo "</main>";
    fasim_panel_shell_close();
    fasim_panel_sidebar_script();
    echo "</body>\n</html>\n";
}

/* ------------------------------------------------------------------ Contactos (base por número) */

function banco_tabla(PDO $pdo, string $t): bool {
    $st = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=?");
    $st->execute([$t]);
    return (int)$st->fetchColumn() > 0;
}

/** Veces completadas por número: banco (intentos) + clásico (encuestas y archivo), en todas sus líneas. */
function banco_sql_completadas(PDO $pdo, string $col): string {
    $claves = "(SELECT h.clave FROM chats h WHERE h.wa_id=$col)";
    $sql = "(SELECT COUNT(*) FROM intentos i WHERE i.wa_id=$col AND i.completada=1)"
         . " + (SELECT COUNT(*) FROM encuestas e WHERE e.estado='completada' AND COALESCE(e.banco_intento,0)=0 AND (e.telefono=$col OR e.telefono IN $claves))";
    if (banco_tabla($pdo, 'encuestas_archivo')) {
        $sql .= " + (SELECT COUNT(*) FROM encuestas_archivo a WHERE a.estado='completada' AND (a.telefono=$col OR a.telefono IN $claves))";
    }
    return "($sql)";
}

function banco_contactos(PDO $pdo, array $f): array {
    $w = ['1=1']; $p = [];
    if (!empty($f['q'])) {
        $q = '%' . $f['q'] . '%';
        $w[] = "(c.wa_id LIKE :q OR c.nombre_completo LIKE :q OR c.empresa LIKE :q OR c.perfil_whatsapp LIKE :q
                 OR EXISTS (SELECT 1 FROM chats h WHERE h.wa_id=c.wa_id AND (h.numero_linea LIKE :q OR h.phone_number_id LIKE :q)))";
        $p[':q'] = $q;
    }
    if (!empty($f['empresa'])) { $w[] = 'c.empresa = :emp'; $p[':emp'] = $f['empresa']; }
    if (($f['estado'] ?? '') === 'completo') $w[] = banco_sql_completadas($pdo, 'c.wa_id') . ' > 0';
    if (($f['estado'] ?? '') === 'sin_contestar') $w[] = "NOT EXISTS (SELECT 1 FROM chats h WHERE h.wa_id=c.wa_id AND h.ultimo_in IS NOT NULL)";
    $sql = "SELECT c.*, " . banco_sql_completadas($pdo, 'c.wa_id') . " AS completadas,
              (SELECT COUNT(*) FROM chats h WHERE h.wa_id=c.wa_id) AS n_lineas,
              (SELECT COUNT(*) FROM chats h WHERE h.wa_id=c.wa_id AND h.ultimo_in IS NOT NULL) AS n_hablo,
              (SELECT COALESCE(SUM(h.plantillas),0) FROM chats h WHERE h.wa_id=c.wa_id) AS plantillas,
              (SELECT MIN(h.creado) FROM chats h WHERE h.wa_id=c.wa_id) AS primera_chat,
              (SELECT MAX(COALESCE(h.ultimo_in, h.ultimo_out, h.creado)) FROM chats h WHERE h.wa_id=c.wa_id) AS ultima_chat,
              " . banco_sql_eleccion($pdo, 'i.wa_id=c.wa_id') . " AS cierre
            FROM contactos c WHERE " . implode(' AND ', $w) . " ORDER BY COALESCE(c.ultima, c.primera) DESC LIMIT 10000";
    $st = $pdo->prepare($sql); $st->execute($p);
    $rows = $st->fetchAll();
    $lin = $pdo->query("SELECT wa_id, clave, phone_number_id, numero_linea, origen, creado, ultimo_in, ultimo_out, plantillas FROM chats ORDER BY creado")->fetchAll();
    $por = [];
    foreach ($lin as $l) { $por[$l['wa_id']][] = $l; }
    foreach ($rows as &$r) {
        $r['lineas'] = $por[$r['wa_id']] ?? [];
        $a = array_values(array_filter([$r['primera'], $r['primera_chat']]));
        $z = array_values(array_filter([$r['ultima'], $r['ultima_chat']]));
        $r['primera'] = $a ? min($a) : null;
        $r['ultima'] = $z ? max($z) : null;
    }
    unset($r);
    return $rows;
}

function banco_linea_txt(array $l): string {
    $n = $l['numero_linea'] ? banco_fmt_tel((string)$l['numero_linea']) : (string)$l['phone_number_id'];
    $hablo = $l['ultimo_in'] ? 'habló' : 'solo plantilla';
    return $n . ' (' . $hablo . ')';
}

function banco_fmt_tel(string $t): string {
    if (preg_match('/^521(\d{3})(\d{3})(\d{4})$/', $t, $m)) return "+52 1 $m[1] $m[2] $m[3]";
    if (preg_match('/^52(\d{3})(\d{3})(\d{4})$/', $t, $m)) return "+52 $m[1] $m[2] $m[3]";
    return $t === '' ? '' : '+' . $t;
}

/* ------------------------------------------------------------------ Cierre (asesor / grupo / ahora no) y "las más respondidas" */

function banco_col(PDO $pdo, string $t, string $c): bool {
    static $cache = [];
    if (!isset($cache[$t])) {
        $cache[$t] = [];
        foreach ($pdo->query("PRAGMA table_info($t)") as $r) $cache[$t][$r['name']] = true;
    }
    return isset($cache[$t][$c]);
}

function banco_cierre_txt(?string $e): string {
    $m = ['asesor' => 'Pidió asesor', 'grupo' => 'Pidió link del grupo', 'ahora_no' => 'Ahora no'];
    return $e === null || $e === '' ? '' : ($m[$e] ?? $e);
}

/** Expresión SQL con la última elección de cierre; $donde es la condición sobre intentos i (p. ej. "i.clave=p.telefono"). */
function banco_sql_eleccion(PDO $pdo, string $donde): string {
    if (!banco_col($pdo, 'intentos', 'eleccion')) return 'NULL';
    return "(SELECT i.eleccion FROM intentos i WHERE $donde AND i.eleccion IS NOT NULL ORDER BY COALESCE(i.eleccion_en, i.fin) DESC LIMIT 1)";
}

/** Último intento con resumen de cierre de un chat (clave). */
function banco_cierre_de(PDO $pdo, string $clave): ?array {
    if (!banco_col($pdo, 'intentos', 'resumen')) return null;
    $st = $pdo->prepare('SELECT intento, resumen, incumplimiento, resumen_via, eleccion, eleccion_en, completada FROM intentos WHERE clave=? ORDER BY intento DESC LIMIT 1');
    $st->execute([$clave]);
    return $st->fetch() ?: null;
}

/** Ranking por número de respuestas (y % de respuesta), a partir de banco_metricas()['rows']. */
function banco_mas_respondidas(array $rows, int $n = 10): array {
    $r = array_values(array_filter($rows, function ($x) { return $x['respondidas'] > 0; }));
    usort($r, function ($a, $b) {
        if ($a['respondidas'] !== $b['respondidas']) return $b['respondidas'] <=> $a['respondidas'];
        $t = ($b['tasa_respuesta'] ?? 0) <=> ($a['tasa_respuesta'] ?? 0);
        return $t !== 0 ? $t : strcmp($a['id'], $b['id']);
    });
    return array_slice($r, 0, $n);
}

/** Conteo de elecciones del cierre entre encuestas del banco completadas. */
function banco_cierres(PDO $pdo): array {
    $out = ['completadas' => 0, 'asesor' => 0, 'grupo' => 0, 'ahora_no' => 0, 'sin_elegir' => 0, 'incumplimiento' => 0];
    if (!banco_col($pdo, 'intentos', 'eleccion')) return $out;
    foreach ($pdo->query("SELECT COALESCE(eleccion,'') e, COUNT(*) n, SUM(COALESCE(incumplimiento,0)) inc FROM intentos WHERE completada=1 GROUP BY 1") as $r) {
        $k = $r['e'] === '' ? 'sin_elegir' : $r['e'];
        $out[$k] = ($out[$k] ?? 0) + (int)$r['n'];
        $out['completadas'] += (int)$r['n'];
        $out['incumplimiento'] += (int)$r['inc'];
    }
    return $out;
}

/** Tabla HTML "Las más respondidas". */
function banco_html_mas_respondidas(array $top, bool $compacta = false): string {
    if (!$top) return '<p class="desc">Todavía no hay respuestas del banco.</p>';
    $max = max(1, $top[0]['respondidas']);
    $h = '<table class="bk-table small bk-top"><thead><tr><th>#</th><th>Pregunta</th><th>Respondidas</th><th>% resp.</th>'
       . ($compacta ? '' : '<th>Enviadas</th><th>% detalle</th><th>% arde</th>') . '</tr></thead><tbody>';
    foreach ($top as $i => $r) {
        $w = (int)round(100 * $r['respondidas'] / $max);
        $h .= '<tr><td>' . ($i + 1) . '</td><td><b>' . fasim_panel_h($r['id']) . '</b> · <span class="tema">' . fasim_panel_h($r['tema']) . '</span><br>'
            . fasim_panel_h($r['texto']) . '</td><td class="num"><span class="bar" style="width:' . $w . '%"></span>' . (int)$r['respondidas'] . '</td><td>'
            . banco_fmt_pct($r['tasa_respuesta']) . '</td>'
            . ($compacta ? '' : '<td>' . (int)$r['enviadas'] . '</td><td>' . banco_fmt_pct($r['uso_detalle']) . '</td><td>' . banco_fmt_pct($r['arde']) . '</td>') . '</tr>';
    }
    return $h . '</tbody></table>';
}
