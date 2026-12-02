<?php
declare(strict_types=1);
/**
 * Cliente CalDAV para el calendario compartido FASIM.
 * Habla con Radicale en localhost. Compatible con PHP 7.4.
 */

if (!function_exists('fasim_panel_h')) {
    function fasim_panel_h(?string $s): string {
        return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

function fasim_cal_tz(): DateTimeZone {
    return new DateTimeZone('America/Monterrey');
}

function fasim_cal_cfg(): array {
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $cfg = [
        'base' => 'http://127.0.0.1:5232',
        'user' => 'fasim-panel',
        'pass' => '',
        'principal' => '/shared/',
        'meta' => '/etc/fasim-caldav/usuarios.json',
        'ctl' => '/usr/local/sbin/fasim-caldav-ctl',
        'public_base' => 'https://fasim.com.mx/caldav',
    ];
    $secret = '/etc/fasim-caldav/panel.secret';
    if (is_readable($secret)) {
        $cfg['pass'] = rtrim((string)file_get_contents($secret), "\r\n");
    }
    return $cfg;
}

function fasim_cal_meta(): array {
    $path = fasim_cal_cfg()['meta'];
    if (!is_readable($path)) {
        return ['calendarios' => [], 'usuarios' => []];
    }
    $j = json_decode((string)file_get_contents($path), true);
    if (!is_array($j)) {
        return ['calendarios' => [], 'usuarios' => []];
    }
    if (!isset($j['calendarios']) || !is_array($j['calendarios'])) {
        $j['calendarios'] = [];
    }
    if (!isset($j['usuarios']) || !is_array($j['usuarios'])) {
        $j['usuarios'] = [];
    }
    return $j;
}

function fasim_cal_cal_by_id(string $id): ?array {
    foreach (fasim_cal_meta()['calendarios'] as $c) {
        if (($c['id'] ?? '') === $id) {
            return $c;
        }
    }
    return null;
}

/** @return array{status:int,headers:array,body:string} */
function fasim_cal_http(string $method, string $path, ?string $body = null, array $headers = []): array {
    $cfg = fasim_cal_cfg();
    if ($cfg['pass'] === '') {
        throw new RuntimeException('Falta la cuenta de servicio del calendario.');
    }
    $url = rtrim($cfg['base'], '/') . '/' . ltrim($path, '/');
    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('No se pudo iniciar curl.');
    }
    $hdrs = array_merge([
        'Content-Type: application/xml; charset=utf-8',
        'Depth: 1',
    ], $headers);
    $opts = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_USERPWD => $cfg['user'] . ':' . $cfg['pass'],
        CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
        CURLOPT_HTTPHEADER => $hdrs,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CONNECTTIMEOUT => 5,
    ];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = $body;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('CalDAV no respondió: ' . $err);
    }
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hsz = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [
        'status' => $status,
        'headers' => substr($raw, 0, $hsz),
        'body' => substr($raw, $hsz),
    ];
}

/** Permiso denegado sobre un calendario (el API responde 403). */
class FasimCalPermiso extends RuntimeException {
}

/** Un calendario es editable salvo que su ficha en usuarios.json traiga "solo_lectura": true. */
function fasim_cal_cal_editable(?array $cal): bool {
    if ($cal === null) {
        return false;
    }
    foreach (['solo_lectura', 'solo_lectura_panel'] as $k) {
        if (!empty($cal[$k])) {
            return false;
        }
    }
    return true;
}

/** Calendario cuya colección contiene la ruta CalDAV (ya normalizada, empieza con /). */
function fasim_cal_cal_de_ruta(string $ruta): ?array {
    foreach (fasim_cal_meta()['calendarios'] as $c) {
        $base = '/' . trim((string)($c['path'] ?? ''), '/') . '/';
        if ($base !== '//' && strncmp($ruta, $base, strlen($base)) === 0) {
            return $c;
        }
    }
    return null;
}

/**
 * Normaliza el href de un evento (el que devuelve Radicale, p. ej.
 * /shared/federacion/98f4bdb60f4898aa%40fasim.com.mx.ics, o el de Apple, p. ej.
 * /shared/federacion/9AF4671C-FB08-40A7-8844-622DF386D48A.ics) a la ruta que se usa
 * con CalDAV. Se decodifica, se valida ya decodificado y se vuelve a codificar el
 * nombre del archivo (@ queda como %40). Lanza InvalidArgumentException si no es válido.
 */
function fasim_cal_ruta_evento(string $href): string {
    $href = trim($href);
    if ($href === '' || strlen($href) > 400) {
        throw new InvalidArgumentException('Evento inválido.');
    }
    $path = parse_url($href, PHP_URL_PATH);
    $path = ($path !== null && $path !== false && $path !== '') ? (string)$path : $href;
    $path = rawurldecode($path);
    if (preg_match('/[\x00-\x1f\x7f\\\\]/', $path) || strpos($path, '..') !== false || strpos($path, '//') !== false) {
        throw new InvalidArgumentException('Ruta de evento inválida.');
    }
    if (strpos($path, '/caldav/') === 0) {
        $path = substr($path, strlen('/caldav'));
    }
    if (!preg_match('#^/(shared/[a-z0-9._-]+)/([A-Za-z0-9._@{}()+=~ -]+\.ics)$#', $path, $m)) {
        throw new InvalidArgumentException('Ruta de evento inválida.');
    }
    $ruta = '/' . $m[1] . '/' . rawurlencode($m[2]);
    if (fasim_cal_cal_de_ruta('/' . $m[1] . '/') === null) {
        throw new InvalidArgumentException('Calendario no encontrado.');
    }
    return $ruta;
}

function fasim_cal_exigir_editable(?array $cal): void {
    if (!fasim_cal_cal_editable($cal)) {
        throw new FasimCalPermiso('Este calendario es de solo lectura.');
    }
}

function fasim_cal_unfold_ics(string $ics): string {
    $ics = str_replace(["\r\n", "\r"], "\n", $ics);
    return preg_replace("/\n[ \t]/", '', $ics);
}

function fasim_cal_fold_ics(string $ics): string {
    $out = [];
    foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $ics)) as $line) {
        $line = rtrim($line, "\n");
        if ($line === '') {
            $out[] = '';
            continue;
        }
        while (strlen($line) > 75) {
            $out[] = substr($line, 0, 75);
            $line = ' ' . substr($line, 75);
        }
        $out[] = $line;
    }
    return implode("\r\n", $out) . "\r\n";
}

function fasim_cal_unescape(string $s): string {
    return str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $s);
}

function fasim_cal_escape(string $s): string {
    return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $s);
}

function fasim_cal_parse_dt(string $raw, array $params, DateTimeZone $tz): ?DateTimeImmutable {
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }
    $isUtc = substr($raw, -1) === 'Z';
    $isDate = (isset($params['VALUE']) && strtoupper($params['VALUE']) === 'DATE') || (strlen($raw) === 8 && !$isUtc);
    try {
        if ($isDate) {
            $d = DateTimeImmutable::createFromFormat('Ymd', substr($raw, 0, 8), $tz);
            return $d ? $d->setTime(0, 0, 0) : null;
        }
        if ($isUtc) {
            $d = DateTimeImmutable::createFromFormat('Ymd\THis\Z', $raw, new DateTimeZone('UTC'));
            return $d ? $d->setTimezone($tz) : null;
        }
        $tzid = $params['TZID'] ?? null;
        $use = $tzid ? new DateTimeZone($tzid) : $tz;
        $d = DateTimeImmutable::createFromFormat('Ymd\THis', $raw, $use);
        return $d ? $d->setTimezone($tz) : null;
    } catch (Throwable $e) {
        return null;
    }
}

function fasim_cal_parse_params(string $namePart): array {
    $params = [];
    $parts = explode(';', $namePart);
    array_shift($parts);
    foreach ($parts as $p) {
        $kv = explode('=', $p, 2);
        if (count($kv) === 2) {
            $params[strtoupper($kv[0])] = trim($kv[1], "\"");
        }
    }
    return $params;
}

/** @return array<string,mixed> */
function fasim_cal_parse_vevent(string $block): array {
    $tz = fasim_cal_tz();
    $ev = [
        'uid' => '',
        'titulo' => '',
        'descripcion' => '',
        'lugar' => '',
        'inicio' => null,
        'fin' => null,
        'todo_el_dia' => false,
        'recordatorio' => null,
        'etag' => null,
        'href' => null,
        'calendario' => null,
        'recurrente' => false,
    ];
    $inAlarm = false;
    $alarmTrigger = null;
    foreach (explode("\n", fasim_cal_unfold_ics($block)) as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, ':') === false) {
            continue;
        }
        [$namePart, $value] = explode(':', $line, 2);
        $name = strtoupper(explode(';', $namePart, 2)[0]);
        $params = fasim_cal_parse_params($namePart);
        if ($name === 'BEGIN' && strtoupper($value) === 'VALARM') {
            $inAlarm = true;
            continue;
        }
        if ($name === 'END' && strtoupper($value) === 'VALARM') {
            $inAlarm = false;
            continue;
        }
        if ($inAlarm) {
            if ($name === 'TRIGGER') {
                $alarmTrigger = $value;
            }
            continue;
        }
        if ($name === 'RRULE' || $name === 'RDATE' || $name === 'RECURRENCE-ID') {
            $ev['recurrente'] = true;
        }
        if ($name === 'UID') {
            $ev['uid'] = $value;
        } elseif ($name === 'SUMMARY') {
            $ev['titulo'] = fasim_cal_unescape($value);
        } elseif ($name === 'DESCRIPTION') {
            $ev['descripcion'] = fasim_cal_unescape($value);
        } elseif ($name === 'LOCATION') {
            $ev['lugar'] = fasim_cal_unescape($value);
        } elseif ($name === 'DTSTART') {
            $ev['inicio'] = fasim_cal_parse_dt($value, $params, $tz);
            $ev['todo_el_dia'] = (isset($params['VALUE']) && strtoupper($params['VALUE']) === 'DATE') || (strlen($value) === 8 && substr($value, -1) !== 'Z');
        } elseif ($name === 'DTEND') {
            $ev['fin'] = fasim_cal_parse_dt($value, $params, $tz);
        }
    }
    if ($ev['inicio'] instanceof DateTimeImmutable && $ev['fin'] === null) {
        $ev['fin'] = $ev['todo_el_dia']
            ? $ev['inicio']->modify('+1 day')
            : $ev['inicio']->modify('+1 hour');
    }
    $ev['recordatorio'] = fasim_cal_trigger_to_min($alarmTrigger);
    return $ev;
}

function fasim_cal_trigger_to_min(?string $trigger): ?int {
    if ($trigger === null || $trigger === '') {
        return null;
    }
    // -PT15M, -PT1H, -P1D, -PT30M
    if (!preg_match('/^-P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', $trigger, $m)) {
        return null;
    }
    $d = isset($m[1]) && $m[1] !== '' ? (int)$m[1] : 0;
    $h = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : 0;
    $min = isset($m[3]) && $m[3] !== '' ? (int)$m[3] : 0;
    $s = isset($m[4]) && $m[4] !== '' ? (int)$m[4] : 0;
    return $d * 24 * 60 + $h * 60 + $min + (int)round($s / 60);
}

function fasim_cal_min_to_trigger(int $min): string {
    if ($min % (24 * 60) === 0) {
        return '-P' . (int)($min / (24 * 60)) . 'D';
    }
    if ($min % 60 === 0) {
        return '-PT' . (int)($min / 60) . 'H';
    }
    return '-PT' . $min . 'M';
}

function fasim_cal_vtimezone(): string {
    return "BEGIN:VTIMEZONE\r\n"
        . "TZID:America/Monterrey\r\n"
        . "X-LIC-LOCATION:America/Monterrey\r\n"
        . "BEGIN:STANDARD\r\n"
        . "TZOFFSETFROM:-0600\r\n"
        . "TZOFFSETTO:-0600\r\n"
        . "TZNAME:CST\r\n"
        . "DTSTART:19700101T000000\r\n"
        . "END:STANDARD\r\n"
        . "END:VTIMEZONE";
}

function fasim_cal_build_ics(array $ev): string {
    $tz = fasim_cal_tz();
    $uid = $ev['uid'] !== '' ? $ev['uid'] : (bin2hex(random_bytes(8)) . '@fasim.com.mx');
    $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Ymd\THis\Z');
    $title = fasim_cal_escape((string)$ev['titulo']);
    $desc = fasim_cal_escape((string)($ev['descripcion'] ?? ''));
    $lugar = fasim_cal_escape((string)($ev['lugar'] ?? ''));
    $todo = !empty($ev['todo_el_dia']);
    /** @var DateTimeImmutable $ini */
    $ini = $ev['inicio'];
    /** @var DateTimeImmutable $fin */
    $fin = $ev['fin'];
    if ($todo) {
        $dtstart = 'DTSTART;VALUE=DATE:' . $ini->setTimezone($tz)->format('Ymd');
        $dtend = 'DTEND;VALUE=DATE:' . $fin->setTimezone($tz)->format('Ymd');
    } else {
        $dtstart = 'DTSTART;TZID=America/Monterrey:' . $ini->setTimezone($tz)->format('Ymd\THis');
        $dtend = 'DTEND;TZID=America/Monterrey:' . $fin->setTimezone($tz)->format('Ymd\THis');
    }
    $alarm = '';
    if (isset($ev['recordatorio']) && $ev['recordatorio'] !== null && $ev['recordatorio'] !== '') {
        $mins = (int)$ev['recordatorio'];
        if ($mins > 0) {
            $alarm = "BEGIN:VALARM\r\nACTION:DISPLAY\r\nDESCRIPTION:" . $title . "\r\nTRIGGER:" . fasim_cal_min_to_trigger($mins) . "\r\nEND:VALARM\r\n";
        }
    }
    $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//FASIM//Calendario//ES\r\nCALSCALE:GREGORIAN\r\n"
        . fasim_cal_vtimezone() . "\r\n"
        . "BEGIN:VEVENT\r\n"
        . "UID:$uid\r\n"
        . "DTSTAMP:$now\r\n"
        . "LAST-MODIFIED:$now\r\n"
        . "$dtstart\r\n$dtend\r\n"
        . "SUMMARY:$title\r\n";
    if ($desc !== '') {
        $ics .= "DESCRIPTION:$desc\r\n";
    }
    if ($lugar !== '') {
        $ics .= "LOCATION:$lugar\r\n";
    }
    $ics .= $alarm . "END:VEVENT\r\nEND:VCALENDAR\r\n";
    return fasim_cal_fold_ics($ics);
}

function fasim_cal_in_range(array $ev, DateTimeImmutable $desde, DateTimeImmutable $hasta): bool {
    if (!$ev['inicio'] instanceof DateTimeImmutable) {
        return false;
    }
    $ini = $ev['inicio'];
    $fin = $ev['fin'] instanceof DateTimeImmutable ? $ev['fin'] : $ini->modify('+1 hour');
    return $ini < $hasta && $fin > $desde;
}

/** @return array<int,array<string,mixed>> */
function fasim_cal_eventos(?string $desdeYmd, ?string $hastaYmd, ?string $calId = null): array {
    $tz = fasim_cal_tz();
    $desde = $desdeYmd
        ? DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $desdeYmd . ' 00:00:00', $tz)
        : (new DateTimeImmutable('first day of this month', $tz))->setTime(0, 0, 0);
    $hasta = $hastaYmd
        ? DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $hastaYmd . ' 23:59:59', $tz)
        : $desde->modify('last day of this month')->setTime(23, 59, 59);
    if (!$desde || !$hasta) {
        throw new InvalidArgumentException('Fechas inválidas.');
    }
    $startUtc = $desde->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    $endUtc = $hasta->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    $cals = fasim_cal_meta()['calendarios'];
    $out = [];
    foreach ($cals as $c) {
        if ($calId !== null && $calId !== '' && ($c['id'] ?? '') !== $calId) {
            continue;
        }
        $path = '/' . trim((string)$c['path'], '/') . '/';
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<C:calendar-query xmlns:D="DAV:" xmlns:C="urn:ietf:params:xml:ns:caldav">'
            . '<D:prop><D:getetag/><C:calendar-data/></D:prop>'
            . '<C:filter><C:comp-filter name="VCALENDAR"><C:comp-filter name="VEVENT">'
            . '<C:time-range start="' . $startUtc . '" end="' . $endUtc . '"/>'
            . '</C:comp-filter></C:comp-filter></C:filter></C:calendar-query>';
        $res = fasim_cal_http('REPORT', $path, $xml, [
            'Content-Type: application/xml; charset=utf-8',
            'Depth: 1',
        ]);
        if ($res['status'] === 404) {
            continue;
        }
        if ($res['status'] !== 207 && $res['status'] !== 200) {
            throw new RuntimeException('No se pudieron leer los eventos de ' . $c['nombre'] . ' (HTTP ' . $res['status'] . ').');
        }
        foreach (fasim_cal_parse_multistatus($res['body']) as $item) {
            $data = $item['calendar_data'] ?? '';
            if ($data === '') {
                continue;
            }
            if (!preg_match_all('/BEGIN:VEVENT.*?END:VEVENT/s', fasim_cal_unfold_ics($data), $mm)) {
                continue;
            }
            foreach ($mm[0] as $block) {
                $ev = fasim_cal_parse_vevent($block);
                if ($ev['uid'] === '' || !fasim_cal_in_range($ev, $desde, $hasta->modify('+1 second'))) {
                    continue;
                }
                $ev['etag'] = $item['etag'] ?? null;
                $ev['href'] = $item['href'] ?? null;
                $ev['calendario'] = $c['id'];
                $ev['calendario_nombre'] = $c['nombre'];
                $ev['color'] = $c['color'] ?? '#E11E2E';
                $ev['puede_editar'] = fasim_cal_cal_editable($c);
                $out[] = fasim_cal_evento_public($ev);
            }
        }
    }
    usort($out, function ($a, $b) {
        return strcmp($a['inicio'], $b['inicio']);
    });
    return $out;
}

function fasim_cal_evento_public(array $ev): array {
    $tz = fasim_cal_tz();
    $fmt = function ($d, $todo, $end) use ($tz) {
        if (!$d instanceof DateTimeImmutable) {
            return null;
        }
        $d = $d->setTimezone($tz);
        return $todo ? $d->format('Y-m-d') : $d->format('Y-m-d\TH:i:s');
    };
    return [
        'uid' => $ev['uid'],
        'titulo' => $ev['titulo'],
        'descripcion' => $ev['descripcion'] ?? '',
        'lugar' => $ev['lugar'] ?? '',
        'inicio' => $fmt($ev['inicio'], !empty($ev['todo_el_dia']), false),
        'fin' => $fmt($ev['fin'], !empty($ev['todo_el_dia']), true),
        'todo_el_dia' => !empty($ev['todo_el_dia']),
        'recordatorio' => $ev['recordatorio'],
        'calendario' => $ev['calendario'],
        'calendario_nombre' => $ev['calendario_nombre'] ?? '',
        'color' => $ev['color'] ?? '#E11E2E',
        'href' => $ev['href'],
        'recurrente' => !empty($ev['recurrente']),
        'puede_editar' => !isset($ev['puede_editar']) || !empty($ev['puede_editar']),
    ];
}

/** @return array<int,array{href:?string,etag:?string,calendar_data:?string}> */
function fasim_cal_parse_multistatus(string $xml): array {
    if (trim($xml) === '') {
        return [];
    }
    $items = [];
    if (preg_match_all('#<(?:[a-zA-Z0-9]+:)?response\b[^>]*>(.*?)</(?:[a-zA-Z0-9]+:)?response>#s', $xml, $rs)) {
        foreach ($rs[1] as $chunk) {
            $href = null;
            $etag = null;
            $data = null;
            if (preg_match('#<(?:[a-zA-Z0-9]+:)?href\b[^>]*>(.*?)</(?:[a-zA-Z0-9]+:)?href>#s', $chunk, $m)) {
                $href = html_entity_decode(trim(strip_tags($m[1])), ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
            if (preg_match('#<(?:[a-zA-Z0-9]+:)?getetag\b[^>]*>(.*?)</(?:[a-zA-Z0-9]+:)?getetag>#s', $chunk, $m)) {
                $etag = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_XML1, 'UTF-8'));
            }
            if (preg_match('#<(?:[a-zA-Z0-9]+:)?calendar-data\b[^>]*>(.*?)</(?:[a-zA-Z0-9]+:)?calendar-data>#s', $chunk, $m)) {
                $data = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
            if ($data !== null || $href !== null) {
                $items[] = ['href' => $href, 'etag' => $etag, 'calendar_data' => $data];
            }
        }
    }
    return $items;
}

function fasim_cal_item_path(string $calPath, string $uid): string {
    $safe = preg_replace('/[^A-Za-z0-9._@-]/', '_', $uid);
    return '/' . trim($calPath, '/') . '/' . $safe . '.ics';
}

function fasim_cal_parse_input_dt(string $s, bool $todo, bool $esFin): DateTimeImmutable {
    $tz = fasim_cal_tz();
    $s = trim($s);
    if ($todo) {
        $d = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', substr($s, 0, 10) . ' 00:00:00', $tz);
        if (!$d) {
            throw new InvalidArgumentException('Fecha inválida.');
        }
        return $esFin ? $d->modify('+1 day') : $d;
    }
    $s = str_replace('T', ' ', $s);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $s)) {
        $s .= ':00';
    }
    $d = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $s, $tz);
    if (!$d) {
        throw new InvalidArgumentException('Fecha y hora inválidas.');
    }
    return $d;
}

function fasim_cal_guardar(array $in): array {
    $titulo = trim((string)($in['titulo'] ?? ''));
    if ($titulo === '') {
        throw new InvalidArgumentException('Falta el título del evento.');
    }
    $calId = trim((string)($in['calendario'] ?? 'federacion'));
    $cal = fasim_cal_cal_by_id($calId);
    if (!$cal) {
        throw new InvalidArgumentException('Calendario no encontrado.');
    }
    fasim_cal_exigir_editable($cal);
    $todo = !empty($in['todo_el_dia']);
    $inicio = fasim_cal_parse_input_dt((string)($in['inicio'] ?? ''), $todo, false);
    $finRaw = trim((string)($in['fin'] ?? ''));
    if ($todo) {
        $fin = $finRaw !== '' ? fasim_cal_parse_input_dt($finRaw, true, true) : $inicio->modify('+1 day');
    } else {
        $fin = $finRaw !== '' ? fasim_cal_parse_input_dt($finRaw, false, false) : $inicio->modify('+1 hour');
    }
    if ($fin <= $inicio) {
        throw new InvalidArgumentException('La hora de fin debe ser posterior al inicio.');
    }
    $uid = trim((string)($in['uid'] ?? ''));
    $href = isset($in['href']) ? (string)$in['href'] : '';
    if ($uid === '') {
        $uid = bin2hex(random_bytes(8)) . '@fasim.com.mx';
    }
    $rec = $in['recordatorio'] ?? null;
    if ($rec === '' || $rec === null) {
        $rec = null;
    } else {
        $rec = (int)$rec;
        if ($rec <= 0) {
            $rec = null;
        }
    }
    $ev = [
        'uid' => $uid,
        'titulo' => $titulo,
        'descripcion' => (string)($in['descripcion'] ?? ''),
        'lugar' => (string)($in['lugar'] ?? ''),
        'inicio' => $inicio,
        'fin' => $fin,
        'todo_el_dia' => $todo,
        'recordatorio' => $rec,
    ];
    $ics = fasim_cal_build_ics($ev);
    if ($href !== '') {
        $path = fasim_cal_ruta_evento($href);
        fasim_cal_exigir_editable(fasim_cal_cal_de_ruta($path));
    } else {
        $path = fasim_cal_item_path((string)$cal['path'], $uid);
    }
    $res = fasim_cal_http('PUT', $path, $ics, [
        'Content-Type: text/calendar; charset=utf-8',
    ]);
    if ($res['status'] < 200 || $res['status'] >= 300) {
        throw new RuntimeException('No se pudo guardar el evento (HTTP ' . $res['status'] . ').');
    }
    $ev['calendario'] = $cal['id'];
    $ev['calendario_nombre'] = $cal['nombre'];
    $ev['color'] = $cal['color'] ?? '#E11E2E';
    $ev['href'] = $path;
    $ev['puede_editar'] = true;
    return fasim_cal_evento_public($ev);
}

function fasim_cal_borrar(string $href): void {
    $path = fasim_cal_ruta_evento($href);
    fasim_cal_exigir_editable(fasim_cal_cal_de_ruta($path));
    $res = fasim_cal_http('DELETE', $path, null, ['Content-Type: text/plain']);
    if ($res['status'] !== 204 && $res['status'] !== 200 && $res['status'] !== 404) {
        throw new RuntimeException('No se pudo borrar el evento (HTTP ' . $res['status'] . ').');
    }
}

/** Duración ISO 8601 (PT1H, P1D...) en segundos, o null. */
function fasim_cal_duracion_seg(string $v): ?int {
    $v = trim($v);
    if (!preg_match('/^([+-])?P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', $v, $m)) {
        return null;
    }
    $n = ((int)($m[2] ?? 0)) * 604800 + ((int)($m[3] ?? 0)) * 86400 + ((int)($m[4] ?? 0)) * 3600
        + ((int)($m[5] ?? 0)) * 60 + (int)($m[6] ?? 0);
    return ($m[1] ?? '') === '-' ? -$n : $n;
}

/**
 * Cambia la fecha de un evento existente (PUT sobre el mismo href y el mismo UID, sin duplicar).
 * Solo toca DTSTART/DTEND (conserva duración) y LAST-MODIFIED/DTSTAMP/SEQUENCE; todo lo demás
 * del archivo (alarmas, asistentes, campos de Apple) queda igual. Usa If-Match con el ETag leído.
 * $inicio: "Y-m-d" (todo el día) o "Y-m-d\TH:i" (con hora), hora de Monterrey.
 */
function fasim_cal_mover(string $href, string $inicio, ?bool $todoEsperado = null): array {
    $tz = fasim_cal_tz();
    $path = fasim_cal_ruta_evento($href);
    $cal = fasim_cal_cal_de_ruta($path);
    fasim_cal_exigir_editable($cal);

    $get = fasim_cal_http('GET', $path, null, ['Depth: 0']);
    if ($get['status'] === 404) {
        throw new InvalidArgumentException('El evento ya no existe. Recargue la página.');
    }
    if ($get['status'] !== 200) {
        throw new RuntimeException('No se pudo leer el evento (HTTP ' . $get['status'] . ').');
    }
    $etag = null;
    if (preg_match('/^ETag:\s*(.+?)\s*$/mi', $get['headers'], $m)) {
        $etag = $m[1];
    }
    $lines = explode("\n", fasim_cal_unfold_ics($get['body']));
    while ($lines && trim((string)end($lines)) === '') {
        array_pop($lines);
    }

    // Localizar el único VEVENT
    $ini = -1;
    $fin = -1;
    $nEv = 0;
    foreach ($lines as $i => $l) {
        $u = strtoupper(trim($l));
        if ($u === 'BEGIN:VEVENT') {
            $nEv++;
            $ini = $i;
        } elseif ($u === 'END:VEVENT') {
            $fin = $i;
        }
    }
    if ($nEv !== 1 || $ini < 0 || $fin < $ini) {
        throw new InvalidArgumentException('Este evento tiene varias partes y no se puede mover desde aquí. Edítelo en Calendario de Apple.');
    }

    $dtstart = null;
    $dtend = null;
    $dur = null;
    $depth = 0;
    $firstPos = null;
    $keep = [];
    $seq = null;
    for ($i = $ini + 1; $i < $fin; $i++) {
        $l = $lines[$i];
        $t = trim($l);
        if ($t === '') {
            continue;
        }
        $u = strtoupper($t);
        if (strpos($u, 'BEGIN:') === 0) {
            $depth++;
            $keep[] = $l;
            continue;
        }
        if (strpos($u, 'END:') === 0) {
            $depth--;
            $keep[] = $l;
            continue;
        }
        if ($depth > 0 || strpos($t, ':') === false) {
            $keep[] = $l;
            continue;
        }
        [$namePart, $value] = explode(':', $t, 2);
        $name = strtoupper(explode(';', $namePart, 2)[0]);
        if ($name === 'RRULE' || $name === 'RDATE' || $name === 'RECURRENCE-ID' || $name === 'EXDATE') {
            throw new InvalidArgumentException('Este evento se repite y no se puede mover desde aquí. Edítelo en Calendario de Apple.');
        }
        if ($name === 'DTSTART' || $name === 'DTEND' || $name === 'DURATION') {
            if ($firstPos === null) {
                $firstPos = count($keep);
                $keep[] = '@@FECHAS@@';
            }
            if ($name === 'DTSTART') {
                $dtstart = ['params' => fasim_cal_parse_params($namePart), 'value' => $value];
            } elseif ($name === 'DTEND') {
                $dtend = ['params' => fasim_cal_parse_params($namePart), 'value' => $value];
            } else {
                $dur = fasim_cal_duracion_seg($value);
            }
            continue;
        }
        if ($name === 'DTSTAMP' || $name === 'LAST-MODIFIED') {
            continue;
        }
        if ($name === 'SEQUENCE') {
            $seq = (int)$value;
            continue;
        }
        $keep[] = $l;
    }
    if ($dtstart === null) {
        throw new InvalidArgumentException('El evento no tiene fecha de inicio.');
    }
    $pStart = $dtstart['params'];
    $todo = (isset($pStart['VALUE']) && strtoupper($pStart['VALUE']) === 'DATE')
        || (strlen(trim($dtstart['value'])) === 8 && substr(trim($dtstart['value']), -1) !== 'Z');
    if ($todoEsperado !== null && $todoEsperado !== $todo) {
        throw new InvalidArgumentException('El evento cambió de tipo. Recargue la página.');
    }
    $oIni = fasim_cal_parse_dt($dtstart['value'], $pStart, $tz);
    if (!$oIni) {
        throw new InvalidArgumentException('No se pudo leer la fecha del evento.');
    }
    $oFin = null;
    if ($dtend !== null) {
        $oFin = fasim_cal_parse_dt($dtend['value'], $dtend['params'], $tz);
    } elseif ($dur !== null) {
        $oFin = $oIni->modify(($dur >= 0 ? '+' : '-') . abs($dur) . ' seconds');
    }
    if (!$oFin) {
        $oFin = $todo ? $oIni->modify('+1 day') : $oIni->modify('+1 hour');
    }

    // Nueva fecha de inicio y misma duración
    $nIni = fasim_cal_parse_input_dt($inicio, $todo, false);
    if ($todo) {
        $dias = (int)round(($oFin->setTime(12, 0)->getTimestamp() - $oIni->setTime(12, 0)->getTimestamp()) / 86400);
        if ($dias < 1) {
            $dias = 1;
        }
        $nFin = $nIni->modify('+' . $dias . ' days');
        $lDtstart = 'DTSTART;VALUE=DATE:' . $nIni->format('Ymd');
        $lDtend = 'DTEND;VALUE=DATE:' . $nFin->format('Ymd');
    } else {
        $secs = $oFin->getTimestamp() - $oIni->getTimestamp();
        if ($secs <= 0) {
            $secs = 3600;
        }
        $nFin = $nIni->modify('+' . $secs . ' seconds');
        $raw = trim($dtstart['value']);
        $f = 'Ymd\THis';
        if (substr($raw, -1) === 'Z') {
            $utc = new DateTimeZone('UTC');
            $lDtstart = 'DTSTART:' . $nIni->setTimezone($utc)->format($f) . 'Z';
            $lDtend = 'DTEND:' . $nFin->setTimezone($utc)->format($f) . 'Z';
        } elseif (!empty($pStart['TZID'])) {
            try {
                $z = new DateTimeZone($pStart['TZID']);
                $lDtstart = 'DTSTART;TZID=' . $pStart['TZID'] . ':' . $nIni->setTimezone($z)->format($f);
                $lDtend = 'DTEND;TZID=' . $pStart['TZID'] . ':' . $nFin->setTimezone($z)->format($f);
            } catch (Throwable $e) {
                $utc = new DateTimeZone('UTC');
                $lDtstart = 'DTSTART:' . $nIni->setTimezone($utc)->format($f) . 'Z';
                $lDtend = 'DTEND:' . $nFin->setTimezone($utc)->format($f) . 'Z';
            }
        } else {
            $lDtstart = 'DTSTART:' . $nIni->format($f);
            $lDtend = 'DTEND:' . $nFin->format($f);
        }
    }
    $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Ymd\THis\Z');
    $nuevo = [];
    foreach ($keep as $l) {
        if ($l === '@@FECHAS@@') {
            $nuevo[] = $lDtstart;
            $nuevo[] = $lDtend;
        } else {
            $nuevo[] = $l;
        }
    }
    $nuevo[] = 'DTSTAMP:' . $now;
    $nuevo[] = 'LAST-MODIFIED:' . $now;
    $nuevo[] = 'SEQUENCE:' . (($seq ?? 0) + 1);
    $out = array_merge(array_slice($lines, 0, $ini + 1), $nuevo, array_slice($lines, $fin));
    $ics = fasim_cal_fold_ics(implode("\n", $out));

    $hdr = ['Content-Type: text/calendar; charset=utf-8'];
    if ($etag !== null && $etag !== '') {
        $hdr[] = 'If-Match: ' . $etag;
    }
    $res = fasim_cal_http('PUT', $path, $ics, $hdr);
    if ($res['status'] === 412) {
        throw new RuntimeException('El evento cambió mientras lo movía. Recargue la página e intente de nuevo.');
    }
    if ($res['status'] < 200 || $res['status'] >= 300) {
        throw new RuntimeException('No se pudo mover el evento (HTTP ' . $res['status'] . ').');
    }
    $parsed = null;
    if (preg_match('/BEGIN:VEVENT.*?END:VEVENT/s', fasim_cal_unfold_ics($ics), $mm)) {
        $parsed = fasim_cal_parse_vevent($mm[0]);
    }
    if (!$parsed) {
        throw new RuntimeException('El evento se movió, pero no se pudo leer el resultado.');
    }
    $parsed['href'] = $path;
    $parsed['calendario'] = $cal['id'];
    $parsed['calendario_nombre'] = $cal['nombre'];
    $parsed['color'] = $cal['color'] ?? '#E11E2E';
    $parsed['puede_editar'] = true;
    return fasim_cal_evento_public($parsed);
}

function fasim_cal_ctl(array $args, bool $binary = false): array {
    $ctl = fasim_cal_cfg()['ctl'];
    if (!is_executable($ctl)) {
        throw new RuntimeException('Falta la herramienta de gestión del calendario.');
    }
    $cmd = 'sudo -n ' . escapeshellcmd($ctl);
    foreach ($args as $a) {
        $cmd .= ' ' . escapeshellarg((string)$a);
    }
    $desc = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $desc, $pipes, null, null, ['bypass_shell' => false]);
    if (!is_resource($proc)) {
        throw new RuntimeException('No se pudo ejecutar la herramienta de gestión del calendario.');
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $rc = proc_close($proc);
    if ($rc !== 0) {
        $safe = preg_replace('/[A-Za-z0-9+\/=]{16,}/', '***', (string)$stderr . (string)$stdout);
        throw new RuntimeException(trim((string)$safe) !== '' ? trim((string)$safe) : 'No se pudo completar la operación.');
    }
    return ['ok' => true, 'text' => (string)$stdout];
}

/** Extrae un plist limpio, sin BOM ni texto alrededor. */
function fasim_cal_plist_puro(string $raw): string {
    if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
        $raw = substr($raw, 3);
    }
    $start = strpos($raw, '<?xml');
    $end = strrpos($raw, '</plist>');
    if ($start === false || $end === false) {
        throw new RuntimeException('No se pudo generar el perfil.');
    }
    return substr($raw, $start, $end + 8 - $start) . "\n";
}

function fasim_cal_enviar_mobileconfig(string $xml, string $filename): void {
    $xml = fasim_cal_plist_puro($xml);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (function_exists('header_remove')) {
        header_remove('X-Powered-By');
        header_remove('X-Content-Type-Options');
    }
    header('Content-Type: application/x-apple-aspen-config');
    header('Content-Disposition: inline; filename="' . $filename . '"');
    header('Content-Length: ' . (string)strlen($xml));
    header('Cache-Control: private, max-age=900');
    header('X-Robots-Tag: noindex, nofollow');
    echo $xml;
    exit;
}

function fasim_cal_parse_token_line(string $text): array {
    if (!preg_match('/OK token=([a-f0-9]{32,64}) exp=(\d+)/', $text, $m)) {
        throw new RuntimeException('No se pudo crear el enlace de descarga.');
    }
    return ['token' => $m[1], 'exp' => (int)$m[2]];
}

function fasim_cal_url_perfil(string $token): string {
    return 'https://fasim.com.mx/calendario-perfil/' . $token . '.mobileconfig';
}


function fasim_cal_once_password(string $user): string {
    if (!preg_match('/^[a-z][a-z0-9._-]{1,31}$/', $user)) {
        throw new InvalidArgumentException('Usuario inválido.');
    }
    $r = fasim_cal_ctl(['once', $user]);
    $pw = trim($r['text']);
    if ($pw === '') {
        throw new RuntimeException('No hay una contraseña nueva para mostrar. Puede generarla de nuevo con «Restablecer contraseña».');
    }
    return $pw;
}


function fasim_cal_url_acceso(string $token): string {
    return 'https://fasim.com.mx/calendario-acceso/' . $token;
}

/** Parsea emit-acceso o make-acceso. No registra el password. */
function fasim_cal_parse_acceso(string $text): array {
    $out = ['user' => '', 'nombre' => '', 'password' => '', 'token' => '', 'exp' => 0];
    if (preg_match('/OK token=([a-f0-9]{32,64}) exp=(\d+)/', $text, $m)) {
        $out['token'] = $m[1];
        $out['exp'] = (int)$m[2];
    }
    if (preg_match('/(?:^|\n)OK user=([a-z][a-z0-9._-]{1,31})\s*$/m', $text, $m)
        || preg_match('/(?:^|\n)OK valid=1 user=([a-z][a-z0-9._-]{1,31})\s*$/m', $text, $m)) {
        $out['user'] = $m[1];
    }
    if (preg_match('/^nombre=(.*)$/m', $text, $m)) {
        $out['nombre'] = trim($m[1]);
    }
    if (preg_match('/^password=(.*)$/m', $text, $m)) {
        $out['password'] = rtrim($m[1], "\r\n");
    }
    return $out;
}

function fasim_cal_json_body(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST;
    }
    $j = json_decode($raw, true);
    return is_array($j) ? $j : $_POST;
}
