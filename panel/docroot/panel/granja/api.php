<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/lib/bootstrap.php';
require_once dirname(__DIR__, 3) . '/lib/granja.php';
require_once dirname(__DIR__, 3) . '/lib/identidad.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

function out(array $d, int $code = 200): void {
    unset($d['_code']);
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

$action = (string)($_GET['action'] ?? 'list');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        if ($action === 'list') {
            $pdo = fasim_granja_pdo();
            out(['ok' => true, 'counts' => fasim_granja_counts($pdo), 'rows' => fasim_granja_list($pdo), 'now' => fasim_panel_now()]);
        }
        if ($action === 'thread') {
            $tel = preg_replace('/\D/', '', (string)($_GET['tel'] ?? ''));
            $t = fasim_granja_thread(fasim_granja_pdo(), $tel);
            if ($t === null) out(['ok' => false, 'error' => 'No existe'], 404);
            out(['ok' => true] + $t);
        }
        if ($action === 'lines') {
            out(fasim_granja_lineas_vivo());
        }
        out(['ok' => false, 'error' => 'Acción desconocida'], 400);
    }

    if ($method === 'POST') {
        // Anti-CSRF: encabezado propio (fuerza preflight cross-site) + mismo origen.
        if (($_SERVER['HTTP_X_FASIM_PANEL'] ?? '') !== '1') out(['ok' => false, 'error' => 'forbidden'], 403);
        $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origin !== '' && !in_array($origin, ['https://fasim.com.mx', 'https://www.fasim.com.mx'], true)) {
            out(['ok' => false, 'error' => 'forbidden'], 403);
        }
        $in = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($in)) $in = [];
        $tel = preg_replace('/\D/', '', (string)($in['telefono'] ?? ''));
        $user = (string)($_SERVER['REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? '');
        $nombre = trim(preg_replace('/[\x00-\x1f]/', '', (string)($in['asesor'] ?? '')));
        $asesor = mb_substr($nombre !== '' ? $nombre : ($user !== '' ? $user : 'Asesor FASIM'), 0, 50);
        // Con sesión Zoho la identidad sale de la sesión (el nombre que mande el navegador se ignora).
        $zoho = fasim_panel_usuario_actual();
        if ($zoho !== null) {
            $asesor = mb_substr($zoho['nombre'], 0, 50);
            error_log('fasim-panel granja: ' . $action . ' por ' . $zoho['email'] . ' (tel ...' . substr($tel, -4) . ')');
        }
        if ($tel === '') out(['ok' => false, 'error' => 'Falta teléfono'], 400);
        if ($action === 'take') {
            $r = fasim_granja_bot('POST', '/internal/take', ['telefono' => $tel, 'asesor' => $asesor]);
            out($r, $r['_code'] ?: 500);
        }
        if ($action === 'release') {
            $r = fasim_granja_bot('POST', '/internal/release', ['telefono' => $tel, 'asesor' => $asesor]);
            out($r, $r['_code'] ?: 500);
        }
        if ($action === 'send') {
            $texto = trim((string)($in['texto'] ?? ''));
            if ($texto === '') out(['ok' => false, 'error' => 'Mensaje vacío'], 400);
            $r = fasim_granja_bot('POST', '/internal/send', ['telefono' => $tel, 'asesor' => $asesor, 'texto' => $texto]);
            out($r, $r['_code'] ?: 500);
        }
        out(['ok' => false, 'error' => 'Acción desconocida'], 400);
    }
    out(['ok' => false, 'error' => 'Método no permitido'], 405);
} catch (Throwable $e) {
    error_log('fasim-panel granja: ' . $e->getMessage());
    out(['ok' => false, 'error' => 'No se pudo leer la base de la encuesta'], 500);
}
