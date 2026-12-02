<?php
declare(strict_types=1);
$lib = dirname(__DIR__) . '/lib';
require_once $lib . '/calendario.php';

$uri = (string)($_SERVER['REQUEST_URI'] ?? '');
if (!preg_match('~^/calendario-perfil/([a-f0-9]{32,64})\.mobileconfig(?:\?.*)?$~', $uri, $m)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    echo "Enlace no válido o vencido. Pida uno nuevo en el panel (Calendario, Personas y accesos).\n";
    exit;
}

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'HEAD') {
    try {
        fasim_cal_ctl(['stat-download', $m[1]]);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/x-apple-aspen-config');
        header('Content-Disposition: inline; filename="FASIM-calendario.mobileconfig"');
        header('Cache-Control: private, max-age=900');
        header('X-Robots-Tag: noindex, nofollow');
        exit;
    } catch (Throwable $e) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow');
        exit;
    }
}

try {
    $r = fasim_cal_ctl(['emit-download', $m[1]]);
    $xml = fasim_cal_plist_puro($r['text']);
    $fn = 'FASIM-calendario.mobileconfig';
    if (preg_match('#<key>CalDAVUsername</key>\s*<string>([^<]+)</string>#', $xml, $um)
        && preg_match('/^[a-z][a-z0-9._-]{1,31}$/', strtolower($um[1]))) {
        $fn = 'FASIM-calendario-' . strtolower($um[1]) . '.mobileconfig';
    }
    fasim_cal_enviar_mobileconfig($xml, $fn);
} catch (Throwable $e) {
    error_log('fasim-calendario descarga perfil: ' . $e->getMessage());
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    echo "Enlace no válido o vencido. Pida uno nuevo en el panel (Calendario, Personas y accesos).\n";
    exit;
}
