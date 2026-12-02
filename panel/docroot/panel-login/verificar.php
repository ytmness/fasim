<?php
declare(strict_types=1);
/*
 * auth_request de nginx para /panel/: 204 si hay sesión Zoho válida (@fasim.com.mx), 401 si no.
 * Sin cookie o con una cookie que no corresponde a una sesión existente responde 401 sin abrir sesión
 * (así no se crean archivos de sesión por peticiones anónimas).
 */
require_once dirname(__DIR__, 2) . '/lib/zoho_auth.php';
header('Cache-Control: no-store');
$sid = (string)($_COOKIE[FASIM_SESION_NOMBRE] ?? '');
if (!preg_match('/^[A-Za-z0-9,-]{16,128}$/', $sid) || !is_file(FASIM_SESION_DIR . '/sess_' . $sid)) {
    http_response_code(401);
    exit;
}
require_once dirname(__DIR__, 2) . '/lib/identidad.php';
$yo = fasim_panel_usuario_actual();
if ($yo !== null) {
    header('X-Fasim-Usuario: ' . preg_replace('/[^a-zA-Z0-9._@\-]/', '', $yo['email']));
    http_response_code(204);
    exit;
}
http_response_code(401);
