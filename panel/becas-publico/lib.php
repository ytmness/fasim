<?php
declare(strict_types=1);

const FASIM_BECAS_TZ = 'America/Monterrey';
const FASIM_BECAS_DB = '/etc/fasim-export/becas/becas.sqlite';
const FASIM_BECAS_SECRET_FILE = '/etc/fasim-export/becas/secret';
const FASIM_BECAS_RL_MAX = 40;      // intentos por IP
const FASIM_BECAS_RL_MIN = 10;      // en estos minutos (holgado: en eventos muchos comparten WiFi)

function fasim_becas_now(): string {
    return (new DateTimeImmutable('now', new DateTimeZone(FASIM_BECAS_TZ)))->format('Y-m-d H:i:s');
}

function fasim_becas_db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (!is_file(FASIM_BECAS_DB)) {
        throw new RuntimeException('Base de becas no encontrada');
    }
    $pdo = new PDO('sqlite:' . FASIM_BECAS_DB, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA busy_timeout=5000');
    return $pdo;
}

function fasim_becas_secret(): string {
    if (!is_file(FASIM_BECAS_SECRET_FILE)) {
        throw new RuntimeException('Secret CSRF ausente');
    }
    $s = trim((string)file_get_contents(FASIM_BECAS_SECRET_FILE));
    if ($s === '') {
        throw new RuntimeException('Secret CSRF vacío');
    }
    return $s;
}

function fasim_becas_csrf_for_day(string $day, string $nonce): string {
    return hash_hmac('sha256', $day . '|' . $nonce, fasim_becas_secret());
}

function fasim_becas_nonce(): string {
    $c = (string)($_COOKIE['fasim_becas_nonce'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $c)) {
        $c = bin2hex(random_bytes(16));
        setcookie('fasim_becas_nonce', $c, [
            'expires' => time() + 86400 * 3,
            'path' => '/becas/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['fasim_becas_nonce'] = $c;
    }
    return $c;
}

function fasim_becas_csrf_token(): string {
    $day = (new DateTimeImmutable('now', new DateTimeZone(FASIM_BECAS_TZ)))->format('Y-m-d');
    return fasim_becas_csrf_for_day($day, fasim_becas_nonce());
}

function fasim_becas_csrf_ok(string $token): bool {
    if ($token === '') {
        return false;
    }
    $c = (string)($_COOKIE['fasim_becas_nonce'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $c)) {
        return false;
    }
    $tz = new DateTimeZone(FASIM_BECAS_TZ);
    $hoy = new DateTimeImmutable('now', $tz);
    // Acepta el token de hoy y de ayer (por si la página quedó abierta pasada la medianoche)
    foreach ([$hoy, $hoy->modify('-1 day')] as $d) {
        if (hash_equals(fasim_becas_csrf_for_day($d->format('Y-m-d'), $c), $token)) {
            return true;
        }
    }
    return false;
}

function fasim_becas_clean(string $s): string {
    return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
}

function fasim_becas_norm(string $s): string {
    $n = mb_strtolower(fasim_becas_clean($s), 'UTF-8');
    return strtr($n, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);
}

function fasim_becas_validar_texto(string $v, string $etiqueta, int $min, int $max): ?string {
    $n = fasim_becas_clean($v);
    if ($n === '') {
        return 'Escribe ' . $etiqueta . '.';
    }
    if (mb_strlen($n, 'UTF-8') < $min) {
        return 'Revisa ' . $etiqueta . ', es muy corto.';
    }
    if (mb_strlen($n, 'UTF-8') > $max) {
        return 'Revisa ' . $etiqueta . ', es demasiado largo.';
    }
    if (!preg_match('/\p{L}/u', $n)) {
        return 'Revisa ' . $etiqueta . ', debe incluir letras.';
    }
    return null;
}

/** @return array{0:?string,1:string} */
function fasim_becas_validar_celular(string $cel): array {
    $d = preg_replace('/\D+/', '', $cel) ?? '';
    if ($d === '') {
        return ['Escribe tu número de celular.', ''];
    }
    if (strlen($d) === 13 && strpos($d, '521') === 0) {
        $d = substr($d, 3);
    } elseif (strlen($d) === 12 && strpos($d, '52') === 0) {
        $d = substr($d, 2);
    } elseif (strlen($d) === 11 && $d[0] === '1') {
        $d = substr($d, 1);
    }
    if (strlen($d) !== 10 || $d[0] === '0') {
        return ['El celular debe tener 10 dígitos (México).', ''];
    }
    return [null, $d];
}

function fasim_becas_fmt_cel(string $d): string {
    return strlen($d) === 10 ? substr($d, 0, 2) . ' ' . substr($d, 2, 4) . ' ' . substr($d, 6) : $d;
}

function fasim_becas_client_ip(): string {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (!empty($_SERVER['HTTP_X_REAL_IP']) && filter_var($_SERVER['HTTP_X_REAL_IP'], FILTER_VALIDATE_IP)) {
        $ip = (string)$_SERVER['HTTP_X_REAL_IP'];
    }
    return substr($ip, 0, 64);
}

/** true si la IP ya rebasó el límite; registra el intento */
function fasim_becas_rate_limited(PDO $pdo, string $ip): bool {
    $tz = new DateTimeZone(FASIM_BECAS_TZ);
    $desde = (new DateTimeImmutable('now', $tz))->modify('-' . FASIM_BECAS_RL_MIN . ' minutes')->format('Y-m-d H:i:s');
    $pdo->prepare('DELETE FROM intentos WHERE created_at < :d')->execute([':d' => (new DateTimeImmutable('now', $tz))->modify('-1 day')->format('Y-m-d H:i:s')]);
    $st = $pdo->prepare('SELECT COUNT(*) FROM intentos WHERE ip = :ip AND created_at >= :d');
    $st->execute([':ip' => $ip, ':d' => $desde]);
    $n = (int)$st->fetchColumn();
    $pdo->prepare('INSERT INTO intentos (ip, created_at) VALUES (:ip, :c)')->execute([':ip' => $ip, ':c' => fasim_becas_now()]);
    return $n >= FASIM_BECAS_RL_MAX;
}

function fasim_becas_json(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fasim_h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
