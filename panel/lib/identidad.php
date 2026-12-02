<?php
declare(strict_types=1);
/*
 * Identidad común del Panel FASIM.
 *
 * fasim_panel_usuario_actual(): devuelve el usuario de la sesión de Zoho
 * (login /panel-login/) o null si no hay sesión válida. Con null, cada pantalla
 * debe conservar su comportamiento anterior (p. ej. campo de asesor editable
 * con Basic Auth "fasim").
 *
 * Llamar ANTES de imprimir salida (la sesión de PHP puede enviar la cookie).
 */

/* @return null|array{nombre:string,email:string,usuario:string,rol:string,via:string} */
function fasim_panel_usuario_actual(): ?array {
    static $listo = false, $cache = null;
    if ($listo) return $cache;
    $listo = true;
    if (!isset($_COOKIE['FASIMPANEL'])) return null;          // sin cookie: ni se abre la sesión
    $lib = __DIR__ . '/zoho_auth.php';
    if (!is_file($lib)) return null;
    try {
        require_once $lib;
        $u = fasim_sesion_usuario();
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();   // no dejar la sesión bloqueada
        if (!is_array($u)) return null;
        $email = strtolower(trim((string)($u['email'] ?? '')));
        if (!preg_match('/^[a-z0-9._%+\-]+@fasim\.com\.mx$/', $email)) return null;
        $nombre = trim((string)preg_replace('/[\x00-\x1f]/', '', (string)($u['nombre'] ?? '')));
        if ($nombre === '') $nombre = $email;
        $cache = [
            'nombre'  => mb_substr($nombre, 0, 80),
            'email'   => $email,
            'usuario' => (string)($u['usuario'] ?? ''),
            'rol'     => (string)($u['rol'] ?? ''),
            'via'     => 'zoho',
        ];
    } catch (Throwable $e) {
        error_log('fasim-panel identidad: ' . $e->getMessage());
        $cache = null;
    }
    return $cache;
}

/* Nombre para guardar como "quien hizo la acción" (máx. $max caracteres), o null si no hay sesión Zoho. */
function fasim_panel_actor_nombre(int $max = 50): ?string {
    $u = fasim_panel_usuario_actual();
    return $u ? mb_substr($u['nombre'], 0, $max) : null;
}
