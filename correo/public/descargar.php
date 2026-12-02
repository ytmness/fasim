<?php
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');

$token = isset($_SERVER['CORREO_TOKEN']) ? (string) $_SERVER['CORREO_TOKEN'] : '';
if (!preg_match('/^[a-f0-9]{40}$/', $token) && isset($_SERVER['REQUEST_URI'])) {
    if (preg_match('#/correo/([a-f0-9]{40})\.mobileconfig#', $_SERVER['REQUEST_URI'], $m)) {
        $token = $m[1];
    }
}
if (!preg_match('/^[a-f0-9]{40}$/', $token)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "No encontrado.";
    exit;
}

$mapFile = '/var/www/fasim-correo/private/mapa.json';
$json = @file_get_contents($mapFile);
$map = $json ? json_decode($json, true) : null;
$usuario = null;
if (is_array($map)) {
    foreach ($map as $row) {
        if (is_array($row) && isset($row['token']) && hash_equals((string) $row['token'], $token)) {
            $usuario = isset($row['usuario']) ? (string) $row['usuario'] : 'correo-fasim';
            break;
        }
    }
}
$path = '/var/www/fasim-correo/private/profiles/' . $token . '.mobileconfig';
if ($usuario === null || !is_readable($path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "No encontrado.";
    exit;
}
if (!preg_match('/^[a-z0-9][a-z0-9._-]*$/', $usuario)) {
    $usuario = 'correo-fasim';
}

$data = file_get_contents($path);
header('Content-Type: application/x-apple-aspen-config');
header('Content-Disposition: inline; filename="' . $usuario . '.mobileconfig"');
header('Content-Length: ' . strlen($data));
header('X-Content-Type-Options: nosniff');
echo $data;
