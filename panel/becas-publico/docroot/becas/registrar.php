<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/lib.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    fasim_becas_json(['ok' => false, 'error' => 'Método no permitido'], 405);
}

$ctype = (string)($_SERVER['CONTENT_TYPE'] ?? '');
if (stripos($ctype, 'application/json') !== false) {
    $body = json_decode((string)(file_get_contents('php://input') ?: ''), true);
    if (!is_array($body)) {
        fasim_becas_json(['ok' => false, 'error' => 'Solicitud inválida'], 400);
    }
} else {
    $body = $_POST;
}
$get = function (string $k) use ($body): string {
    $v = $body[$k] ?? '';
    return is_scalar($v) ? (string)$v : '';
};
$nombre = $get('nombre');
$empresa = $get('empresa');
$celular = $get('celular');
$ciudad = $get('ciudad');
$csrf = $get('csrf');
$hp = $get('sitio_web');   // honeypot: los humanos no lo ven

try {
    $pdo = fasim_becas_db();
    if (fasim_becas_rate_limited($pdo, fasim_becas_client_ip())) {
        fasim_becas_json(['ok' => false, 'error' => 'Demasiados intentos desde esta conexión. Espera unos minutos e intenta de nuevo.'], 429);
    }
} catch (Throwable $e) {
    error_log('fasim becas db: ' . $e->getMessage());
    fasim_becas_json(['ok' => false, 'error' => 'No pudimos guardar tu registro. Intenta de nuevo.'], 500);
}

if ($hp !== '') {
    // Bot: respondemos como si todo bien, sin guardar
    fasim_becas_json(['ok' => true, 'id' => 0, 'mensaje' => 'Ya estás participando en la rifa de becas FASIM.']);
}

if (!fasim_becas_csrf_ok($csrf)) {
    fasim_becas_json(['ok' => false, 'error' => 'La sesión expiró. Recarga la página e intenta de nuevo.'], 403);
}

if (($err = fasim_becas_validar_texto($nombre, 'tu nombre completo', 3, 120)) !== null) {
    fasim_becas_json(['ok' => false, 'error' => $err, 'campo' => 'nombre'], 422);
}
if (($err = fasim_becas_validar_texto($empresa, 'el nombre de tu empresa', 2, 120)) !== null) {
    fasim_becas_json(['ok' => false, 'error' => $err, 'campo' => 'empresa'], 422);
}
[$errCel, $cel] = fasim_becas_validar_celular($celular);
if ($errCel !== null) {
    fasim_becas_json(['ok' => false, 'error' => $errCel, 'campo' => 'celular'], 422);
}
if (($err = fasim_becas_validar_texto($ciudad, 'tu ciudad', 2, 80)) !== null) {
    fasim_becas_json(['ok' => false, 'error' => $err, 'campo' => 'ciudad'], 422);
}

$nombre = fasim_becas_clean($nombre);
$empresa = fasim_becas_clean($empresa);
$ciudad = fasim_becas_clean($ciudad);

try {
    $st = $pdo->prepare('SELECT id FROM registros WHERE celular = :c');
    $st->execute([':c' => $cel]);
    if ($st->fetchColumn() !== false) {
        fasim_becas_json([
            'ok' => true,
            'duplicado' => true,
            'mensaje' => 'Este celular ya está registrado. ¡Ya estás participando en la rifa de becas FASIM! No necesitas registrarte otra vez.',
        ]);
    }
    $st = $pdo->prepare(
        'INSERT INTO registros (nombre, nombre_norm, empresa, celular, ciudad, ip, user_agent, created_at)
         VALUES (:n, :nn, :e, :c, :ci, :ip, :ua, :t)'
    );
    $st->execute([
        ':n' => $nombre,
        ':nn' => fasim_becas_norm($nombre),
        ':e' => $empresa,
        ':c' => $cel,
        ':ci' => $ciudad,
        ':ip' => fasim_becas_client_ip(),
        ':ua' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250),
        ':t' => fasim_becas_now(),
    ]);
    fasim_becas_json([
        'ok' => true,
        'id' => (int)$pdo->lastInsertId(),
        'mensaje' => 'Ya estás participando en la rifa de becas FASIM.',
    ]);
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'UNIQUE') !== false) {
        fasim_becas_json(['ok' => true, 'duplicado' => true, 'mensaje' => 'Este celular ya está registrado. ¡Ya estás participando en la rifa de becas FASIM! No necesitas registrarte otra vez.']);
    }
    error_log('fasim becas: ' . $e->getMessage());
    fasim_becas_json(['ok' => false, 'error' => 'No pudimos guardar tu registro. Intenta de nuevo.'], 500);
} catch (Throwable $e) {
    error_log('fasim becas: ' . $e->getMessage());
    fasim_becas_json(['ok' => false, 'error' => 'No pudimos guardar tu registro. Intenta de nuevo.'], 500);
}
