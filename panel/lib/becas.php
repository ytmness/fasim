<?php
declare(strict_types=1);

const FASIM_PANEL_BECAS_DB = '/etc/fasim-export/becas/becas.sqlite';
const FASIM_PANEL_BECAS_FORM = 'https://fasim.com.mx/becas/';

function fasim_becas_panel_pdo(): PDO {
    if (!is_readable(FASIM_PANEL_BECAS_DB)) {
        throw new RuntimeException('Sin acceso a registros de becas');
    }
    $pdo = new PDO('sqlite:' . FASIM_PANEL_BECAS_DB, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA busy_timeout=5000');
    @$pdo->exec('PRAGMA query_only=ON');
    return $pdo;
}

function fasim_becas_panel_norm(string $s): string {
    $n = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s) ?? ''), 'UTF-8');
    return strtr($n, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);
}

function fasim_becas_panel_fmt_cel(string $d): string {
    return strlen($d) === 10 ? substr($d, 0, 2) . ' ' . substr($d, 2, 4) . ' ' . substr($d, 6) : $d;
}

function fasim_becas_panel_counts(PDO $pdo): array {
    $hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Monterrey')))->format('Y-m-d');
    $st = $pdo->prepare('SELECT COUNT(*) FROM registros WHERE substr(created_at,1,10) = :h');
    $st->execute([':h' => $hoy]);
    return [
        'total' => (int)$pdo->query('SELECT COUNT(*) FROM registros')->fetchColumn(),
        'hoy' => (int)$st->fetchColumn(),
        'empresas' => (int)$pdo->query('SELECT COUNT(DISTINCT lower(trim(empresa))) FROM registros')->fetchColumn(),
        'ciudades' => (int)$pdo->query('SELECT COUNT(DISTINCT lower(trim(ciudad))) FROM registros')->fetchColumn(),
    ];
}

/** @return array<int,array<string,mixed>> */
function fasim_becas_panel_rows(PDO $pdo, string $q = '', int $limit = 5000): array {
    $q = trim(preg_replace('/\s+/u', ' ', $q) ?? '');
    $where = '';
    $p = [];
    if ($q !== '') {
        $dig = preg_replace('/\D+/', '', $q) ?? '';
        $where = 'WHERE (nombre LIKE :a OR nombre_norm LIKE :b OR empresa LIKE :c OR ciudad LIKE :d' . ($dig !== '' ? ' OR celular LIKE :e' : '') . ')';
        $p = [':a' => "%$q%", ':b' => '%' . fasim_becas_panel_norm($q) . '%', ':c' => "%$q%", ':d' => "%$q%"];
        if ($dig !== '') {
            $p[':e'] = "%$dig%";
        }
    }
    $st = $pdo->prepare("SELECT id, nombre, empresa, celular, ciudad, created_at FROM registros $where ORDER BY id DESC LIMIT " . max(1, $limit));
    $st->execute($p);
    return $st->fetchAll();
}
