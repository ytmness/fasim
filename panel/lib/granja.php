<?php
declare(strict_types=1);

/** Granja de números: lectura del sqlite del bot y acciones vía API interna del bot (127.0.0.1:8091). */

const FASIM_GRANJA_DB = '/etc/fasim-export/encuesta/encuestas.sqlite';
const FASIM_GRANJA_BOT = 'http://127.0.0.1:8091';
const FASIM_GRANJA_KEY = '/etc/fasim-bot-internal/internal.key';

function fasim_granja_lineas(): array {
    // Números conocidos de la WABA 2271094717015487. Estado de respaldo si Meta no responde.
    return [
        ['id' => '1486247087894357', 'numero' => '+52 1 656 557 1456', 'estado' => 'CONNECTED'],
        ['id' => '1444358572092512', 'numero' => '+52 1 656 815 4235', 'estado' => 'PENDING'],
        ['id' => '1418864614641090', 'numero' => '+52 1 656 854 3103', 'estado' => 'PENDING'],
        ['id' => '1415040238364582', 'numero' => '+52 1 656 556 5926', 'estado' => 'PENDING'],
        ['id' => '1384190244783914', 'numero' => '+52 1 656 855 6041', 'estado' => 'PENDING'],
        ['id' => '1346199638587247', 'numero' => '+52 1 656 319 0243', 'estado' => 'PENDING'],
        ['id' => '1332824589923956', 'numero' => '+52 1 656 273 8333', 'estado' => 'PENDING'],
        ['id' => '1332111356662331', 'numero' => '+52 1 656 328 3854', 'estado' => 'PENDING'],
    ];
}

function fasim_granja_pdo(): PDO {
    $pdo = new PDO('sqlite:' . FASIM_GRANJA_DB, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    @$pdo->exec('PRAGMA busy_timeout=5000');
    @$pdo->exec('PRAGMA query_only=ON');
    return $pdo;
}

function fasim_granja_cols(PDO $pdo, string $t): array {
    $c = [];
    foreach ($pdo->query("PRAGMA table_info($t)") as $r) { $c[$r['name']] = true; }
    return $c;
}

/** UTC 'Y-m-d H:i:s' -> Monterrey */
function fasim_granja_local(?string $utc): ?string {
    if (!$utc) return null;
    try {
        $d = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        return $d->setTimezone(new DateTimeZone('America/Monterrey'))->format('Y-m-d H:i:s');
    } catch (Throwable $e) { return $utc; }
}

function fasim_granja_counts(PDO $pdo): array {
    $cols = fasim_granja_cols($pdo, 'encuestas');
    $hm = isset($cols['modo']) ? "SUM(modo='humano')" : '0';
    if (isset($cols['atencion'])) {
        $pt = "SUM(atencion='por_tomar' AND COALESCE(modo,'bot')<>'humano' AND baja=0)";
        $at = "SUM(atencion='atendida' AND COALESCE(modo,'bot')<>'humano')";
    } else {
        $pt = isset($cols['pide_contacto']) ? 'SUM(pide_contacto=1)' : '0';
        $at = '0';
    }
    $r = $pdo->query("SELECT COUNT(*) total, SUM(estado='en_curso') en_curso, SUM(estado='completada') completadas,
        SUM(estado='baja' OR baja=1) bajas, $pt por_tomar, $hm en_atencion, $at atendidas, SUM(alerta_riesgo=1) alertas,
        SUM(estado='pendiente') pendientes, SUM(estado='omitida') omitidas FROM encuestas")->fetch();
    $out = [];
    foreach ($r as $k => $v) { $out[$k] = (int)$v; }
    $out['pide_contacto'] = $out['por_tomar'];  // compatibilidad: "piden contacto" = solo por tomar
    $out['con_asesor'] = $out['en_atencion'];
    return $out;
}

function fasim_granja_list(PDO $pdo): array {
    $cols = fasim_granja_cols($pdo, 'encuestas');
    $extra = [];
    foreach (['pide_contacto', 'modo', 'tomado_por', 'tomado_en', 'atencion', 'atendida_por', 'fecha_atendida', 'liberado_en'] as $c) {
        $extra[] = isset($cols[$c]) ? "e.$c" : "NULL AS $c";
    }
    $hasWa = (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='wa_status'")->fetchColumn();
    $waEstado = $hasWa
        ? "(SELECT s.status FROM wa_status s WHERE s.wamid=(SELECT m.wamid FROM mensajes m WHERE m.telefono=e.telefono AND m.direccion='out' ORDER BY m.fecha DESC, m.rowid DESC LIMIT 1) ORDER BY CASE s.status WHEN 'read' THEN 4 WHEN 'delivered' THEN 3 WHEN 'sent' THEN 2 WHEN 'failed' THEN 1 ELSE 0 END DESC LIMIT 1) AS ultimo_wa_estado"
        : "NULL AS ultimo_wa_estado";
    $sql = "SELECT e.telefono, e.nombre, e.estado, e.ultimo_paso, e.fecha_ultima, e.fecha_inicio, e.numero_linea, e.phone_number_id,
            e.alerta_riesgo, e.baja, " . implode(', ', $extra) . ",
            (SELECT texto FROM mensajes m WHERE m.telefono=e.telefono ORDER BY m.fecha DESC, m.rowid DESC LIMIT 1) AS ultimo_texto,
            (SELECT direccion FROM mensajes m WHERE m.telefono=e.telefono ORDER BY m.fecha DESC, m.rowid DESC LIMIT 1) AS ultimo_dir,
            (SELECT MAX(fecha) FROM mensajes m WHERE m.telefono=e.telefono AND m.direccion='in') AS ultimo_in,
            (SELECT COUNT(*) FROM mensajes m WHERE m.telefono=e.telefono) AS n_mensajes,
            $waEstado
            FROM encuestas e ORDER BY e.fecha_ultima DESC LIMIT 2000";
    $rows = [];
    $waMap = fasim_granja_wamap($pdo);  // [chats30]
    foreach ($pdo->query($sql) as $r) {
        $r['wa_id'] = $waMap[$r['telefono']] ?? $r['telefono'];  // [chats30] número real
        $r['fecha_ultima_local'] = fasim_granja_local($r['fecha_ultima']);
        $r['ultimo_in_local'] = fasim_granja_local($r['ultimo_in']);
        $r['tomado_en_local'] = fasim_granja_local($r['tomado_en']);
        $r['fecha_atendida_local'] = fasim_granja_local($r['fecha_atendida']);
        $r['ultimo_texto'] = mb_substr((string)$r['ultimo_texto'], 0, 120);
        foreach (['alerta_riesgo', 'baja', 'pide_contacto', 'ultimo_paso', 'n_mensajes'] as $k) { $r[$k] = (int)$r[$k]; }
        $rows[] = $r;
    }
    return $rows;
}

function fasim_granja_thread(PDO $pdo, string $tel): ?array {
    $st = $pdo->prepare('SELECT * FROM encuestas WHERE telefono=?');
    $st->execute([$tel]);
    $e = $st->fetch();
    if (!$e) return null;
    unset($e['raw']);
    $e['wa_id'] = fasim_granja_wamap($pdo)[$e['telefono']] ?? $e['telefono'];  // [chats30]
    $e['banco'] = fasim_granja_banco($pdo, $e);  // [banco-resumen]
    foreach (['fecha_inicio', 'fecha_ultima', 'fecha_baja', 'tomado_en', 'liberado_en', 'fecha_pide_contacto', 'fecha_atendida'] as $k) {
        if (array_key_exists($k, $e)) $e[$k . '_local'] = fasim_granja_local($e[$k]);
    }
    $mc = fasim_granja_cols($pdo, 'mensajes');
    $autor = isset($mc['autor']) ? 'autor' : 'NULL AS autor';
    $hasWa = (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='wa_status'")->fetchColumn();
    $waSel = $hasWa
        ? ", (SELECT s.status FROM wa_status s WHERE s.wamid=mensajes.wamid ORDER BY CASE s.status WHEN 'read' THEN 4 WHEN 'delivered' THEN 3 WHEN 'sent' THEN 2 WHEN 'failed' THEN 1 ELSE 0 END DESC LIMIT 1) AS wa_estado, (SELECT s.error FROM wa_status s WHERE s.wamid=mensajes.wamid AND s.status='failed' LIMIT 1) AS wa_error"
        : ", NULL AS wa_estado, NULL AS wa_error";
    $st = $pdo->prepare("SELECT rowid AS id, direccion, tipo, texto, fecha, $autor$waSel FROM mensajes WHERE telefono=? ORDER BY fecha ASC, rowid ASC");
    $st->execute([$tel]);
    $msgs = [];
    $lastIn = null;
    foreach ($st as $m) {
        $m['fecha_local'] = fasim_granja_local($m['fecha']);
        if ($m['direccion'] === 'in') $lastIn = $m['fecha'];
        $msgs[] = $m;
    }
    $ventana = null;
    if ($lastIn) {
        $ventana = max(0, 24 * 3600 - (time() - (new DateTimeImmutable($lastIn, new DateTimeZone('UTC')))->getTimestamp()));
    }
    return ['encuesta' => $e, 'mensajes' => $msgs, 'ventana_seg' => $ventana];
}

/* [banco-resumen] preguntas reales del banco que contestó esta persona (último intento) */
function fasim_granja_banco(PDO $pdo, array $e): ?array {
    try {
        $t = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name IN ('respuestas','banco_preguntas','intentos')")->fetchAll(PDO::FETCH_COLUMN);
        if (count($t) < 3) return null;
        $tel = $e['telefono'];
        $int = (int)($e['banco_intento'] ?? 0);
        if ($int <= 0) {
            $st = $pdo->prepare('SELECT MAX(intento) FROM respuestas WHERE telefono=?');
            $st->execute([$tel]);
            $int = (int)$st->fetchColumn();
        }
        if ($int <= 0) return null;
        $st = $pdo->prepare("SELECT r.id, r.posicion, r.pregunta_id, r.tema, r.extra, r.es_seguimiento, r.enviada_en, r.respondida_en,
                                    r.opcion_titulo, r.opcion_id, r.dolor, r.detalle, r.omitida, q.texto, q.seguimiento
                             FROM respuestas r LEFT JOIN banco_preguntas q ON q.id = REPLACE(r.pregunta_id, '.s', '')
                             WHERE r.telefono=? AND r.intento=? ORDER BY r.posicion, r.es_seguimiento, r.id");
        $st->execute([$tel, $int]);
        $items = [];
        $plan = 0; $resp = 0;
        foreach ($st as $r) {
            $txt = $r['texto'];
            if ((int)$r['es_seguimiento']) {
                $sg = json_decode((string)$r['seguimiento'], true);
                $txt = is_array($sg) && !empty($sg['texto']) ? $sg['texto'] : 'Seguimiento';
            } else {
                $plan++;
                if ($r['respondida_en'] && !(int)$r['omitida']) $resp++;
            }
            $op = (string)$r['opcion_titulo'];
            if (substr((string)$r['opcion_id'], -5) === '_OTRO') $op = 'Otro';
            $items[] = [
                'pos' => (int)$r['posicion'], 'seg' => (int)$r['es_seguimiento'], 'extra' => (int)$r['extra'],
                'tema' => (string)$r['tema'], 'pregunta' => (string)$txt,
                'opcion' => $op, 'detalle' => (string)$r['detalle'],
                'dolor' => $r['dolor'] === null ? null : (int)$r['dolor'],
                'omitida' => (int)$r['omitida'], 'respondida' => $r['respondida_en'] ? 1 : 0,
            ];
        }
        $st = $pdo->prepare('SELECT * FROM intentos WHERE clave=? AND intento=?');
        $st->execute([$tel, $int]);
        $in = $st->fetch() ?: [];
        if (!$items && !$in) return null;
        return [
            'intento' => $int, 'preguntas' => $items, 'n_plan' => $plan, 'n_resp' => $resp,
            'completada' => (int)($in['completada'] ?? 0),
            'resumen' => (string)($in['resumen'] ?? ''), 'incumplimiento' => isset($in['incumplimiento']) ? (int)$in['incumplimiento'] : null,
            'eleccion' => (string)($in['eleccion'] ?? ($e['cierre_eleccion'] ?? '')),
            'eleccion_local' => !empty($in['eleccion_en']) ? fasim_granja_local($in['eleccion_en']) : '',
        ];
    } catch (Throwable $ex) {
        return null;
    }
}

function fasim_granja_bot(string $method, string $path, ?array $body = null): array {
    $key = @file_get_contents(FASIM_GRANJA_KEY);
    if ($key === false || trim($key) === '') {
        return ['ok' => false, 'error' => 'Panel sin acceso a la API interna del bot', '_code' => 500];
    }
    $ch = curl_init(FASIM_GRANJA_BOT . $path);
    $headers = ['X-Internal-Key: ' . trim($key), 'Accept: application/json'];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 3,
    ]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($res === false) return ['ok' => false, 'error' => 'El bot no responde', '_code' => 502];
    $j = json_decode((string)$res, true);
    if (!is_array($j)) $j = ['ok' => false, 'error' => 'Respuesta inválida del bot'];
    $j['_code'] = $code;
    return $j;
}

/** Líneas con estado en vivo de Meta (vía bot, el token nunca llega al panel). */
function fasim_granja_lineas_vivo(): array {
    $base = fasim_granja_lineas();
    $live = fasim_granja_bot('GET', '/internal/lines');
    $byId = [];
    if (!empty($live['ok']) && is_array($live['data'] ?? null)) {
        foreach ($live['data'] as $l) { $byId[(string)($l['id'] ?? '')] = $l; }
    }
    $known = [];
    foreach ($base as &$b) {
        $known[$b['id']] = true;
        $b['fuente'] = 'lista';
        if (isset($byId[$b['id']])) {
            $l = $byId[$b['id']];
            $b['estado'] = (string)($l['status'] ?? $b['estado']);
            $b['calidad'] = $l['quality_rating'] ?? null;
            $b['nombre'] = $l['verified_name'] ?? null;
            $b['fuente'] = 'meta';
        }
    }
    unset($b);
    foreach ($byId as $id => $l) {
        if (!isset($known[$id]) && $id !== '') {
            $base[] = ['id' => $id, 'numero' => (string)($l['display_phone_number'] ?? $id), 'estado' => (string)($l['status'] ?? ''),
                       'calidad' => $l['quality_rating'] ?? null, 'nombre' => $l['verified_name'] ?? null, 'fuente' => 'meta'];
        }
    }
    return ['ok' => true, 'meta' => !empty($live['ok']), 'lineas' => $base];
}

/** [chats30] clave de conversación (número+línea) -> número real del trabajador. */
function fasim_granja_wamap(PDO $pdo): array {
    static $map = null;
    if ($map !== null) return $map;
    $map = [];
    try {
        $ok = (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='chats'")->fetchColumn();
        if ($ok) {
            foreach ($pdo->query('SELECT clave, wa_id FROM chats') as $r) { $map[$r['clave']] = $r['wa_id']; }
        }
    } catch (Throwable $e) { error_log('granja wamap: ' . $e->getMessage()); }
    return $map;
}

