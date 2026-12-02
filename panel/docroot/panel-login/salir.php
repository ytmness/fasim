<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/lib/zoho_auth.php';
header('Cache-Control: no-store');
fasim_sesion_iniciar();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    session_destroy();
    header('Location: /panel-login/?salio=1', true, 303);
    exit;
}
header('Location: /panel-login/', true, 302);
