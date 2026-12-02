<?php
declare(strict_types=1);
/*
 * Login de empleados FASIM con Zoho (OAuth2 / OpenID Connect, flujo authorization code).
 * Ruta de prueba: /panel-login/  (NO reemplaza el login actual del panel).
 * Credenciales: /etc/fasim-panel/zoho.env (fuera del docroot, nunca se imprimen).
 * Accesos permitidos: /etc/fasim-panel/zoho-usuarios.txt
 */

const FASIM_ZOHO_ENV       = '/etc/fasim-panel/zoho.env';
const FASIM_ZOHO_USUARIOS  = '/etc/fasim-panel/zoho-usuarios.txt';
const FASIM_ZOHO_DOMINIO   = 'fasim.com.mx';
const FASIM_ZOHO_ACCOUNTS  = 'https://accounts.zoho.com'; // MX de fasim.com.mx = mx.zoho.com (DC Estados Unidos)
const FASIM_ZOHO_SCOPE     = 'openid email profile';
const FASIM_SESION_NOMBRE  = 'FASIMPANEL';
const FASIM_SESION_DIR     = '/var/lib/fasim-panel/sesiones';
const FASIM_SESION_HORAS   = 10;

/* Servidores de cuentas Zoho válidos (https://accounts.zoho.com/oauth/serverinfo) */
function fasim_zoho_servidores_validos(): array {
    return [
        'https://accounts.zoho.com', 'https://accounts.zoho.eu', 'https://accounts.zoho.in',
        'https://accounts.zoho.com.au', 'https://accounts.zoho.jp', 'https://accounts.zoho.uk',
        'https://accounts.zohocloud.ca', 'https://accounts.zoho.sa', 'https://accounts.zoho.ae',
        'https://accounts.zoho.sg', 'https://accounts.zohohq.in',
    ];
}

function fasim_zoho_h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* Lee KEY=VALUE del archivo de credenciales. Nunca imprime valores. */
function fasim_zoho_config(): array {
    $cfg = ['ZOHO_CLIENT_ID' => '', 'ZOHO_CLIENT_SECRET' => '', 'ZOHO_REDIRECT_URI' => '', 'ZOHO_ACCOUNTS_URL' => ''];
    if (is_readable(FASIM_ZOHO_ENV)) {
        foreach ((array)file(FASIM_ZOHO_ENV, FILE_IGNORE_NEW_LINES) as $linea) {
            $linea = trim((string)$linea);
            if ($linea === '' || $linea[0] === '#' || strpos($linea, '=') === false) continue;
            [$k, $v] = explode('=', $linea, 2);
            $k = trim($k); $v = trim($v);
            if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && substr($v, -1) === $v[0]) $v = substr($v, 1, -1);
            if (array_key_exists($k, $cfg)) $cfg[$k] = $v;
        }
    }
    if ($cfg['ZOHO_REDIRECT_URI'] === '') $cfg['ZOHO_REDIRECT_URI'] = 'https://fasim.com.mx/panel-login/callback.php';
    $acc = rtrim($cfg['ZOHO_ACCOUNTS_URL'], '/');
    $cfg['ZOHO_ACCOUNTS_URL'] = in_array($acc, fasim_zoho_servidores_validos(), true) ? $acc : FASIM_ZOHO_ACCOUNTS;
    return $cfg;
}

function fasim_zoho_configurado(array $cfg): bool {
    return $cfg['ZOHO_CLIENT_ID'] !== '' && $cfg['ZOHO_CLIENT_SECRET'] !== '';
}

function fasim_sesion_iniciar(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    if (is_dir(FASIM_SESION_DIR) && is_writable(FASIM_SESION_DIR)) {
        session_save_path(FASIM_SESION_DIR);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)(FASIM_SESION_HORAS * 3600));
    session_name(FASIM_SESION_NOMBRE);
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'domain' => '',
        'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
}

/* Usuario autenticado por Zoho (o null). Misma estructura que usará el panel. */
function fasim_sesion_usuario(): ?array {
    fasim_sesion_iniciar();
    $u = $_SESSION['fasim_panel_usuario'] ?? null;
    if (!is_array($u)) return null;
    if ((int)($u['expira'] ?? 0) < time()) { unset($_SESSION['fasim_panel_usuario']); return null; }
    return $u;
}

/*
 * Mapa correo -> usuario/rol del panel. Formato (una línea por persona, separado por "|"):
 *   correo@fasim.com.mx | usuario_panel | rol | Nombre visible
 * Hoy el panel sólo tiene el usuario "fasim" (htpasswd), así que normalmente usuario_panel = fasim.
 */
function fasim_zoho_mapa(): array {
    $mapa = [];
    if (!is_readable(FASIM_ZOHO_USUARIOS)) return $mapa;
    foreach ((array)file(FASIM_ZOHO_USUARIOS, FILE_IGNORE_NEW_LINES) as $linea) {
        $linea = trim((string)$linea);
        if ($linea === '' || $linea[0] === '#') continue;
        $p = array_map('trim', explode('|', $linea));
        $correo = strtolower($p[0] ?? '');
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) continue;
        $mapa[$correo] = [
            'usuario' => ($p[1] ?? '') !== '' ? $p[1] : 'fasim',
            'rol'     => ($p[2] ?? '') !== '' ? $p[2] : 'empleado',
            'nombre'  => $p[3] ?? '',
        ];
    }
    return $mapa;
}

/* true sólo si $correo (ya en minúsculas) es usuario@fasim.com.mx exacto: sin subdominios, sin segundo "@", ASCII. */
function fasim_zoho_correo_del_dominio(string $correo): bool {
    if ($correo === '' || strlen($correo) > 254 || $correo !== strtolower($correo)) return false;
    return (bool)preg_match('/\A[a-z0-9._%+\-]{1,64}@' . preg_quote(FASIM_ZOHO_DOMINIO, '/') . '\z/', $correo);
}

/*
 * Si es false, un id_token SIN la claim email_verified también se acepta (sólo se rechaza si Zoho la manda en falso).
 * Poner true para exigirla siempre.
 */
const FASIM_ZOHO_EXIGIR_VERIFICADO_SIEMPRE = false;

/*
 * Decide el acceso a partir de las claims que devolvió Zoho (NUNCA de lo que escriba la persona).
 *  - correo del id_token en minúsculas, exactamente usuario@fasim.com.mx
 *  - email_verified verdadero (si Zoho lo manda)
 *  - entrada explícita en zoho-usuarios.txt = prioridad (usuario/rol/nombre del archivo)
 *  - si no hay entrada: usuario normal, rol "usuario", nombre el que da Zoho
 * Devuelve ['ok'=>bool, 'error'=>codigo|null, 'sesion'=>array|null, 'origen'=>'explicito'|'dominio'|null]
 */
function fasim_zoho_evaluar_acceso(array $claims, array $mapa): array {
    $no = static function (string $e): array { return ['ok' => false, 'error' => $e, 'sesion' => null, 'origen' => null]; };
    $raw = $claims['email'] ?? '';
    if (!is_string($raw)) return $no('dominio');
    $correo = strtolower(trim($raw));
    if (!fasim_zoho_correo_del_dominio($correo)) return $no('dominio');
    if (array_key_exists('email_verified', $claims)) {
        if (!fasim_zoho_bool($claims['email_verified'])) return $no('verificado');
    } elseif (FASIM_ZOHO_EXIGIR_VERIFICADO_SIEMPRE) {
        return $no('verificado');
    }
    $limpia = static function ($v): string {
        $v = is_string($v) ? (string)preg_replace('/[\x00-\x1f\x7f]/', '', $v) : '';
        return mb_substr(trim($v), 0, 80);
    };
    $nombreZoho = $limpia($claims['name'] ?? '');
    if ($nombreZoho === '') $nombreZoho = $limpia(trim($limpia($claims['first_name'] ?? '') . ' ' . $limpia($claims['last_name'] ?? '')));
    if ($nombreZoho === '') $nombreZoho = substr($correo, 0, (int)strpos($correo, '@'));
    if (isset($mapa[$correo])) {
        $m = $mapa[$correo];
        $usuario = $m['usuario']; $rol = $m['rol'];
        $nombre = ($m['nombre'] ?? '') !== '' ? $m['nombre'] : $nombreZoho;
        $origen = 'explicito';
    } else {
        $usuario = 'fasim'; $rol = 'usuario'; $nombre = $nombreZoho; $origen = 'dominio';
    }
    return ['ok' => true, 'error' => null, 'origen' => $origen, 'sesion' => [
        'usuario' => $usuario,
        'rol'     => $rol,
        'nombre'  => $nombre,
        'email'   => $correo,
        'zoho_sub'=> is_scalar($claims['sub'] ?? null) ? (string)$claims['sub'] : '',
        'via'     => 'zoho',
        'inicio'  => time(),
        'expira'  => time() + FASIM_SESION_HORAS * 3600,
    ]];
}

function fasim_zoho_url_autorizacion(array $cfg, string $state, string $nonce): string {
    return $cfg['ZOHO_ACCOUNTS_URL'] . '/oauth/v2/auth?' . http_build_query([
        'response_type' => 'code',
        'client_id'     => $cfg['ZOHO_CLIENT_ID'],
        'scope'         => FASIM_ZOHO_SCOPE,
        'redirect_uri'  => $cfg['ZOHO_REDIRECT_URI'],
        'state'         => $state,
        'nonce'         => $nonce,
        'access_type'   => 'online',
    ], '', '&', PHP_QUERY_RFC3986);
}

function fasim_zoho_post(string $url, array $campos): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($campos),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = is_string($body) ? json_decode($body, true) : null;
    return ['code' => $code, 'json' => is_array($json) ? $json : []];
}

function fasim_zoho_b64url(string $s): string {
    $s = strtr($s, '-_', '+/');
    $pad = strlen($s) % 4;
    if ($pad) $s .= str_repeat('=', 4 - $pad);
    return (string)base64_decode($s, true);
}

/*
 * El id_token llega directo del endpoint de token de Zoho por TLS verificado
 * (OIDC Core 3.1.3.7: se permite validar por TLS en vez de firma); aun así se validan iss, aud y exp.
 */
function fasim_zoho_claims(string $idToken, array $cfg, string $servidor): ?array {
    $partes = explode('.', $idToken);
    if (count($partes) !== 3) return null;
    $c = json_decode(fasim_zoho_b64url($partes[1]), true);
    if (!is_array($c)) return null;
    $aud = $c['aud'] ?? '';
    $audOk = is_array($aud) ? in_array($cfg['ZOHO_CLIENT_ID'], $aud, true) : ((string)$aud === $cfg['ZOHO_CLIENT_ID']);
    if (!$audOk) return null;
    if (rtrim((string)($c['iss'] ?? ''), '/') !== $servidor) return null;
    if ((int)($c['exp'] ?? 0) < time() - 60) return null;
    return $c;
}

function fasim_zoho_bool($v): bool {
    return $v === true || $v === 1 || $v === '1' || (is_string($v) && strtolower($v) === 'true');
}
