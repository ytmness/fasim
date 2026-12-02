<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/lib/zoho_auth.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function fasim_cb_fallo(string $codigo, string $detalleLog = ''): void {
    if ($detalleLog !== '') error_log('fasim-panel login-zoho: ' . $codigo . ' ' . $detalleLog);
    header('Location: /panel-login/?e=' . rawurlencode($codigo), true, 302);
    exit;
}

$cfg = fasim_zoho_config();
fasim_sesion_iniciar();
if (!fasim_zoho_configurado($cfg)) fasim_cb_fallo('config');

// 1) CSRF: state de un solo uso, máximo 10 minutos
$guardado = $_SESSION['fasim_zoho_state'] ?? null;
unset($_SESSION['fasim_zoho_state']);
$state = (string)($_GET['state'] ?? '');
if (!is_array($guardado) || $state === '' || !hash_equals((string)$guardado['v'], $state) || time() - (int)$guardado['t'] > 600) {
    fasim_cb_fallo('estado');
}
if (isset($_GET['error'])) fasim_cb_fallo(((string)$_GET['error'] === 'access_denied') ? 'cancelado' : 'zoho', 'error=' . substr((string)$_GET['error'], 0, 60));
$code = (string)($_GET['code'] ?? '');
if ($code === '' || strlen($code) > 512) fasim_cb_fallo('zoho', 'sin code');

// 2) Data center del usuario (Zoho lo manda en accounts-server); sólo se aceptan servidores oficiales
$servidor = $cfg['ZOHO_ACCOUNTS_URL'];
$as = rtrim((string)($_GET['accounts-server'] ?? ''), '/');
if ($as !== '' && in_array($as, fasim_zoho_servidores_validos(), true)) $servidor = $as;

// 3) Intercambio code -> tokens
$r = fasim_zoho_post($servidor . '/oauth/v2/token', [
    'grant_type'    => 'authorization_code',
    'client_id'     => $cfg['ZOHO_CLIENT_ID'],
    'client_secret' => $cfg['ZOHO_CLIENT_SECRET'],
    'redirect_uri'  => $cfg['ZOHO_REDIRECT_URI'],
    'code'          => $code,
]);
$idToken = (string)($r['json']['id_token'] ?? '');
if ($r['code'] !== 200 || $idToken === '') fasim_cb_fallo('token', 'http=' . $r['code'] . ' err=' . substr((string)($r['json']['error'] ?? ''), 0, 60));

// 4) Validar id_token (aud, iss, exp, nonce si viene)
$c = fasim_zoho_claims($idToken, $cfg, $servidor);
if ($c === null) fasim_cb_fallo('token', 'claims invalidos');
if (isset($c['nonce']) && !hash_equals((string)$guardado['nonce'], (string)$c['nonce'])) fasim_cb_fallo('token', 'nonce');

// 5) Acceso: sólo con el correo verificado que devolvió Zoho (dominio exacto @fasim.com.mx).
//    Entrada explícita en zoho-usuarios.txt = prioridad; si no hay, entra como usuario normal.
$ev = fasim_zoho_evaluar_acceso($c, fasim_zoho_mapa());
if (!$ev['ok']) fasim_cb_fallo((string)$ev['error'], 'acceso rechazado: ' . $ev['error']);

// 6) Iniciar sesión
session_regenerate_id(true);
$_SESSION['fasim_panel_usuario'] = $ev['sesion'];
error_log('fasim-panel login-zoho: ok ' . $ev['sesion']['email'] . ' rol=' . $ev['sesion']['rol'] . ' (' . $ev['origen'] . ')');
header('Location: /panel-login/yo.php', true, 302);
exit;
