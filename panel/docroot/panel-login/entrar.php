<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/lib/zoho_auth.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
$cfg = fasim_zoho_config();
fasim_sesion_iniciar();
$state = bin2hex(random_bytes(24));
$nonce = bin2hex(random_bytes(16));
$_SESSION['fasim_zoho_state'] = ['v' => $state, 'nonce' => $nonce, 't' => time()];
// Si aún no hay client_id se arma igual la URL (para pruebas) salvo que se pida ?probar=0
if (!fasim_zoho_configurado($cfg) && !isset($_GET['probar'])) {
    header('Location: /panel-login/?e=config', true, 302);
    exit;
}
header('Location: ' . fasim_zoho_url_autorizacion($cfg, $state, $nonce), true, 302);
exit;
