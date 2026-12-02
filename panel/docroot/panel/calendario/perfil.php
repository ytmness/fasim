<?php
declare(strict_types=1);
$lib = dirname(__DIR__, 3) . '/lib';
if (is_file($lib . '/bootstrap.php')) {
    require_once $lib . '/bootstrap.php';
}
require_once $lib . '/calendario.php';

$user = strtolower(trim((string)($_GET['user'] ?? '')));
$quiereEnlace = (string)($_GET['enlace'] ?? '') === '1';

if (!preg_match('/^[a-z][a-z0-9._-]{1,31}$/', $user)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    echo "Usuario inválido.\n";
    exit;
}

try {
    $r = fasim_cal_ctl(['make-download', $user]);
    $info = fasim_cal_parse_token_line($r['text']);
    $url = fasim_cal_url_perfil($info['token']);
    if ($quiereEnlace) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        $tz = new DateTimeZone('America/Monterrey');
        $expira = (new DateTimeImmutable('@' . $info['exp']))->setTimezone($tz)->format('H:i');
        echo json_encode([
            'ok' => true,
            'url' => $url,
            'expira' => $expira,
            'minutos' => 15,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Cache-Control: no-store');
    header('Location: ' . $url, true, 302);
    exit;
} catch (Throwable $e) {
    error_log('fasim-calendario perfil: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "No se pudo generar el perfil. Si acaba de crear a la persona, pruebe de nuevo o restablezca la contraseña.\n";
    exit;
}
