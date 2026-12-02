<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/lib.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fasim_votacion_json(['ok' => false, 'error' => 'Método no permitido'], 405);
}

$ctype = $_SERVER['CONTENT_TYPE'] ?? '';
$nombre = $nomina = $telefono = $correo = $opcion = $csrf = '';

if (stripos($ctype, 'application/json') !== false) {
    $raw = file_get_contents('php://input') ?: '';
    $body = json_decode($raw, true);
    if (!is_array($body)) {
        fasim_votacion_json(['ok' => false, 'error' => 'JSON inválido'], 400);
    }
    $nombre = (string)($body['nombre'] ?? '');
    $nomina = (string)($body['nomina'] ?? '');
    $telefono = (string)($body['telefono'] ?? '');
    $correo = (string)($body['correo'] ?? '');
    $opcion = (string)($body['opcion'] ?? '');
    $csrf = (string)($body['csrf'] ?? '');
} else {
    $nombre = (string)($_POST['nombre'] ?? '');
    $nomina = (string)($_POST['nomina'] ?? '');
    $telefono = (string)($_POST['telefono'] ?? '');
    $correo = (string)($_POST['correo'] ?? '');
    $opcion = (string)($_POST['opcion'] ?? '');
    $csrf = (string)($_POST['csrf'] ?? '');
}

if (!fasim_votacion_csrf_ok($csrf)) {
    fasim_votacion_json(['ok' => false, 'error' => 'Sesión expirada. Recarga la página e intenta de nuevo.'], 403);
}

if (($err = fasim_votacion_validar_nombre($nombre)) !== null) {
    fasim_votacion_json(['ok' => false, 'error' => $err], 422);
}
if (($err = fasim_votacion_validar_nomina($nomina)) !== null) {
    fasim_votacion_json(['ok' => false, 'error' => $err], 422);
}
[$errTel, $telDigits] = fasim_votacion_validar_telefono($telefono);
if ($errTel !== null) {
    fasim_votacion_json(['ok' => false, 'error' => $errTel], 422);
}
$correoClean = mb_strtolower(fasim_votacion_clean_text($correo), 'UTF-8');
if (($err = fasim_votacion_validar_correo($correoClean)) !== null) {
    fasim_votacion_json(['ok' => false, 'error' => $err], 422);
}
if (!in_array($opcion, ['regalo', 'rifa'], true)) {
    fasim_votacion_json(['ok' => false, 'error' => 'Elige una de las dos opciones.'], 422);
}

$nombre = fasim_votacion_clean_text($nombre);
$nomina = fasim_votacion_clean_text($nomina);

try {
    $empresa = fasim_votacion_empresa_actual();
    $pdo = fasim_votacion_db();
    $st = $pdo->prepare(
        'INSERT INTO votos (nombre, nombre_norm, nomina, telefono, correo, opcion, empresa, ip, user_agent, created_at)
         VALUES (:n, :nn, :nom, :tel, :cor, :o, :emp, :ip, :ua, :c)'
    );
    $st->execute([
        ':n' => $nombre,
        ':nn' => fasim_votacion_norm_nombre($nombre),
        ':nom' => $nomina,
        ':tel' => $telDigits,
        ':cor' => $correoClean,
        ':o' => $opcion,
        ':emp' => $empresa,
        ':ip' => fasim_votacion_client_ip(),
        ':ua' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250),
        ':c' => fasim_votacion_now(),
    ]);
    fasim_votacion_json([
        'ok' => true,
        'id' => (int)$pdo->lastInsertId(),
        'mensaje' => 'Gracias. Tu voto quedó registrado.',
    ]);
} catch (Throwable $e) {
    error_log('fasim votacion: ' . $e->getMessage());
    fasim_votacion_json(['ok' => false, 'error' => 'No pudimos guardar tu voto. Intenta de nuevo.'], 500);
}
