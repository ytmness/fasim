<?php
declare(strict_types=1);

const FASIM_VOTACION_TZ = 'America/Monterrey';
const FASIM_VOTACION_DB = '/etc/fasim-export/votacion/votos.sqlite';
const FASIM_VOTACION_SECRET_FILE = '/etc/fasim-export/votacion/secret';

function fasim_votacion_now(): string {
    $dt = new DateTimeImmutable('now', new DateTimeZone(FASIM_VOTACION_TZ));
    return $dt->format('Y-m-d H:i:s');
}

function fasim_votacion_db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (!is_file(FASIM_VOTACION_DB)) {
        throw new RuntimeException('Base de votos no encontrada');
    }
    $pdo = new PDO('sqlite:' . FASIM_VOTACION_DB, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys=ON');
    fasim_votacion_migrate($pdo);
    return $pdo;
}

function fasim_votacion_migrate(PDO $pdo): void {
    $cols = [];
    foreach ($pdo->query('PRAGMA table_info(votos)') as $row) {
        $cols[$row['name']] = true;
    }
    foreach (['nomina' => "TEXT NOT NULL DEFAULT ''", 'telefono' => "TEXT NOT NULL DEFAULT ''", 'correo' => "TEXT NOT NULL DEFAULT ''", 'empresa' => "TEXT NOT NULL DEFAULT 'schneider'"] as $col => $def) {
        if (!isset($cols[$col])) {
            $pdo->exec("ALTER TABLE votos ADD COLUMN {$col} {$def}");
        }
    }
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_votos_empresa ON votos(empresa)");
}

const FASIM_VOTACION_EMPRESAS = [
    'schneider' => 'Schneider Electric',
    'trouw-nutrition' => 'Trouw Nutrition',
];

function fasim_votacion_empresa_ok(string $empresa): bool {
    return isset(FASIM_VOTACION_EMPRESAS[$empresa]);
}

function fasim_votacion_empresa_label(string $empresa): string {
    return FASIM_VOTACION_EMPRESAS[$empresa] ?? $empresa;
}

/** Empresa for this request: constant from a company-specific votar.php, otherwise Schneider. */
function fasim_votacion_empresa_actual(): string {
    if (defined('FASIM_VOTACION_EMPRESA')) {
        $e = (string) FASIM_VOTACION_EMPRESA;
        if (fasim_votacion_empresa_ok($e)) {
            return $e;
        }
    }
    return 'schneider';
}

function fasim_votacion_secret(): string {
    if (!is_file(FASIM_VOTACION_SECRET_FILE)) {
        throw new RuntimeException('Secret CSRF ausente');
    }
    $s = trim((string)file_get_contents(FASIM_VOTACION_SECRET_FILE));
    if ($s === '') {
        throw new RuntimeException('Secret CSRF vacío');
    }
    return $s;
}

function fasim_votacion_csrf_token(): string {
    $secret = fasim_votacion_secret();
    $day = (new DateTimeImmutable('now', new DateTimeZone(FASIM_VOTACION_TZ)))->format('Y-m-d');
    if (empty($_COOKIE['fasim_voto_nonce']) || !preg_match('/^[a-f0-9]{32}$/', (string)$_COOKIE['fasim_voto_nonce'])) {
        $nonce = bin2hex(random_bytes(16));
        setcookie('fasim_voto_nonce', $nonce, [
            'expires' => time() + 86400 * 2,
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['fasim_voto_nonce'] = $nonce;
    } else {
        $nonce = (string)$_COOKIE['fasim_voto_nonce'];
    }
    return hash_hmac('sha256', $day . '|' . $nonce, $secret);
}

function fasim_votacion_csrf_ok(?string $token): bool {
    if ($token === null || $token === '') {
        return false;
    }
    $expected = fasim_votacion_csrf_token();
    return hash_equals($expected, $token);
}

function fasim_votacion_norm_nombre(string $nombre): string {
    $n = trim(preg_replace('/\s+/u', ' ', $nombre) ?? '');
    $n = mb_strtolower($n, 'UTF-8');
    $map = [
        'á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n',
        'Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u','Ü'=>'u','Ñ'=>'n',
    ];
    return strtr($n, $map);
}

function fasim_votacion_clean_text(string $s): string {
    return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
}

function fasim_votacion_validar_nombre(string $nombre): ?string {
    $n = fasim_votacion_clean_text($nombre);
    if ($n === '') {
        return 'Escribe tu nombre completo.';
    }
    if (mb_strlen($n, 'UTF-8') < 3) {
        return 'El nombre es muy corto.';
    }
    if (mb_strlen($n, 'UTF-8') > 120) {
        return 'El nombre es demasiado largo.';
    }
    if (!preg_match('/\p{L}/u', $n)) {
        return 'El nombre debe incluir letras.';
    }
    return null;
}

function fasim_votacion_validar_nomina(string $nomina): ?string {
    $n = fasim_votacion_clean_text($nomina);
    if ($n === '') {
        return 'Escribe tu número de nómina.';
    }
    if (mb_strlen($n, 'UTF-8') > 40) {
        return 'El número de nómina es demasiado largo.';
    }
    return null;
}

/** @return array{0:?string,1:string} error or null, and digits-only phone */
function fasim_votacion_validar_telefono(string $telefono): array {
    $raw = fasim_votacion_clean_text($telefono);
    if ($raw === '') {
        return ['Escribe tu número telefónico.', ''];
    }
    $digits = preg_replace('/\D+/', '', $raw) ?? '';
    // México: 10 dígitos; aceptar 52 + 10
    if (strlen($digits) === 12 && strpos($digits, '52') === 0) {
        $digits = substr($digits, 2);
    }
    if (strlen($digits) === 13 && strpos($digits, '521') === 0) {
        $digits = substr($digits, 3);
    }
    if (strlen($digits) !== 10) {
        return ['El teléfono debe tener 10 dígitos (México).', ''];
    }
    return [null, $digits];
}

function fasim_votacion_validar_correo(string $correo): ?string {
    $c = mb_strtolower(fasim_votacion_clean_text($correo), 'UTF-8');
    if ($c === '') {
        return 'Escribe tu correo electrónico.';
    }
    if (mb_strlen($c, 'UTF-8') > 180) {
        return 'El correo es demasiado largo.';
    }
    if (!filter_var($c, FILTER_VALIDATE_EMAIL)) {
        return 'El correo no tiene un formato válido.';
    }
    return null;
}

function fasim_votacion_opcion_label(string $opcion): string {
    if ($opcion === 'regalo') {
        return 'Regalo parejo para todos';
    }
    if ($opcion === 'rifa') {
        return 'Mega rifa';
    }
    return $opcion;
}

function fasim_votacion_client_ip(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!empty($_SERVER['HTTP_X_REAL_IP']) && filter_var($_SERVER['HTTP_X_REAL_IP'], FILTER_VALIDATE_IP)) {
        $ip = $_SERVER['HTTP_X_REAL_IP'];
    }
    return substr((string)$ip, 0, 64);
}

function fasim_votacion_json(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fasim_h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
