<?php
declare(strict_types=1);
$lib = dirname(__DIR__, 3) . '/lib';
if (is_file($lib . '/bootstrap.php')) {
    require_once $lib . '/bootstrap.php';
}
require_once $lib . '/calendario.php';

header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');

function fasim_cal_api_ok($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

function fasim_cal_api_err(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

$action = (string)($_GET['action'] ?? $_POST['action'] ?? '');
if ($action === '' && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    $body = fasim_cal_json_body();
    $action = (string)($body['action'] ?? '');
} else {
    $body = fasim_cal_json_body();
}

try {
    if ($action === 'eventos' || ($action === '' && $_SERVER['REQUEST_METHOD'] === 'GET')) {
        $desde = trim((string)($_GET['desde'] ?? $body['desde'] ?? ''));
        $hasta = trim((string)($_GET['hasta'] ?? $body['hasta'] ?? ''));
        $cal = trim((string)($_GET['calendario'] ?? $body['calendario'] ?? ''));
        fasim_cal_api_ok([
            'eventos' => fasim_cal_eventos($desde !== '' ? $desde : null, $hasta !== '' ? $hasta : null, $cal !== '' ? $cal : null),
            'calendarios' => fasim_cal_meta()['calendarios'],
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        fasim_cal_api_err('Acción no reconocida.', 404);
    }

    if ($action === 'make_acceso') {
        $user = strtolower(trim((string)($body['user'] ?? '')));
        $r = fasim_cal_ctl(['make-acceso', $user]);
        $info = fasim_cal_parse_acceso($r['text']);
        if (($info['token'] ?? '') === '') {
            throw new RuntimeException('No se pudo crear el enlace de acceso Android.');
        }
        error_log('fasim-calendario: link de acceso Android para ' . $user);
        $meta = fasim_cal_meta();
        $nombre = $user;
        foreach ($meta['usuarios'] as $u) {
            if (($u['user'] ?? '') === $user) {
                $nombre = (string)($u['nombre'] ?? $user);
                break;
            }
        }
        fasim_cal_api_ok([
            'usuario' => $user,
            'nombre' => $nombre,
            'url' => fasim_cal_url_acceso($info['token']),
            'vence' => null,
        ]);
    }

    if ($action === 'revoke_acceso') {
        $user = strtolower(trim((string)($body['user'] ?? '')));
        fasim_cal_ctl(['revoke-acceso', $user]);
        error_log('fasim-calendario: link de acceso Android revocado para ' . $user);
        fasim_cal_api_ok(['usuario' => $user, 'revocado' => true]);
    }

    if ($action === 'make_acceso_todos') {
        $meta = fasim_cal_meta();
        $skip = ['prueba' => true, 'demo' => true];
        $enlaces = [];
        foreach ($meta['usuarios'] as $u) {
            $user = (string)($u['user'] ?? '');
            if ($user === '' || isset($skip[$user])) {
                continue;
            }
            $r = fasim_cal_ctl(['make-acceso', $user]);
            $info = fasim_cal_parse_acceso($r['text']);
            if (($info['token'] ?? '') === '') {
                throw new RuntimeException('No se pudo crear el enlace de acceso Android de ' . $user . '.');
            }
            $enlaces[] = [
                'usuario' => $user,
                'nombre' => (string)($u['nombre'] ?? $user),
                'url' => fasim_cal_url_acceso($info['token']),
            ];
        }
        error_log('fasim-calendario: links de acceso Android generados: ' . (string)count($enlaces));
        fasim_cal_api_ok(['enlaces' => $enlaces]);
    }

    if ($action === 'list_accesos') {
        $r = fasim_cal_ctl(['list-accesos']);
        $j = json_decode(trim($r['text']), true);
        $enlaces = is_array($j) ? ($j['enlaces'] ?? []) : [];
        fasim_cal_api_ok(['enlaces' => $enlaces]);
    }

    if ($action === 'guardar') {
        $ev = fasim_cal_guardar($body);
        fasim_cal_api_ok(['evento' => $ev]);
    }

    if ($action === 'borrar') {
        $href = (string)($body['href'] ?? '');
        fasim_cal_borrar($href);
        fasim_cal_api_ok(['borrado' => true]);
    }

    if ($action === 'mover') {
        $href = (string)($body['href'] ?? '');
        $inicio = trim((string)($body['inicio'] ?? ''));
        $todo = array_key_exists('todo_el_dia', $body) ? !empty($body['todo_el_dia']) : null;
        if ($href === '' || $inicio === '') {
            throw new InvalidArgumentException('Faltan datos para mover el evento.');
        }
        $ev = fasim_cal_mover($href, $inicio, $todo);
        fasim_cal_api_ok(['evento' => $ev]);
    }

    if ($action === 'usuarios') {
        $meta = fasim_cal_meta();
        fasim_cal_api_ok($meta);
    }

    if ($action === 'alta_usuario') {
        $user = strtolower(trim((string)($body['user'] ?? '')));
        $nombre = trim((string)($body['nombre'] ?? $user));
        $perm = trim((string)($body['permiso'] ?? 'edit'));
        if ($perm !== 'edit' && $perm !== 'view') {
            $perm = 'edit';
        }
        fasim_cal_ctl(['add-user', $user, $nombre, $perm]);
        $pw = fasim_cal_once_password($user);
        // No se escribe la contraseña en el log.
        error_log('fasim-calendario: alta de usuario ' . $user);
        fasim_cal_api_ok([
            'usuario' => $user,
            'nombre' => $nombre,
            'password' => $pw,
            'meta' => fasim_cal_meta(),
        ]);
    }

    if ($action === 'reset_password') {
        $user = strtolower(trim((string)($body['user'] ?? '')));
        fasim_cal_ctl(['reset', $user]);
        $pw = fasim_cal_once_password($user);
        error_log('fasim-calendario: contraseña restablecida para ' . $user);
        fasim_cal_api_ok(['usuario' => $user, 'password' => $pw]);
    }

    if ($action === 'set_permiso') {
        $user = strtolower(trim((string)($body['user'] ?? '')));
        $cal = trim((string)($body['calendario'] ?? 'federacion'));
        $perm = trim((string)($body['permiso'] ?? 'view'));
        fasim_cal_ctl(['set-perm', $user, $cal, $perm]);
        error_log('fasim-calendario: permiso ' . $user . ' ' . $cal . ' ' . $perm);
        fasim_cal_api_ok(['meta' => fasim_cal_meta()]);
    }

    if ($action === 'baja_usuario') {
        $user = strtolower(trim((string)($body['user'] ?? '')));
        fasim_cal_ctl(['del-user', $user]);
        error_log('fasim-calendario: baja de usuario ' . $user);
        fasim_cal_api_ok(['meta' => fasim_cal_meta()]);
    }

    if ($action === 'alta_calendario') {
        $id = strtolower(trim((string)($body['id'] ?? '')));
        $nombre = trim((string)($body['nombre'] ?? $id));
        $color = trim((string)($body['color'] ?? '#595A5A'));
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            $color = '#595A5A';
        }
        fasim_cal_ctl(['add-cal', $id, $nombre, $color]);
        // Crear la colección CalDAV
        $path = '/shared/' . $id . '/';
        $bodyXml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<C:mkcalendar xmlns:D="DAV:" xmlns:C="urn:ietf:params:xml:ns:caldav" xmlns:ICAL="http://apple.com/ns/ical/">'
            . '<D:set><D:prop><D:displayname>' . fasim_panel_h($nombre) . '</D:displayname>'
            . '<ICAL:calendar-color>' . fasim_panel_h($color) . '</ICAL:calendar-color>'
            . '<C:supported-calendar-component-set><C:comp name="VEVENT"/></C:supported-calendar-component-set>'
            . '</D:prop></D:set></C:mkcalendar>';
        $res = fasim_cal_http('MKCALENDAR', $path, $bodyXml, ['Content-Type: application/xml; charset=utf-8', 'Depth: 0']);
        if ($res['status'] !== 201 && $res['status'] !== 204 && $res['status'] !== 200 && $res['status'] !== 405) {
            throw new RuntimeException('El área se registró, pero no se pudo crear la colección CalDAV (HTTP ' . $res['status'] . ').');
        }
        error_log('fasim-calendario: alta de calendario ' . $id);
        fasim_cal_api_ok(['meta' => fasim_cal_meta()]);
    }

    fasim_cal_api_err('Acción no reconocida.', 404);
} catch (FasimCalPermiso $e) {
    fasim_cal_api_err($e->getMessage(), 403);
} catch (InvalidArgumentException $e) {
    fasim_cal_api_err($e->getMessage(), 400);
} catch (Throwable $e) {
    error_log('fasim-calendario api: ' . $e->getMessage());
    fasim_cal_api_err($e->getMessage(), 500);
}
