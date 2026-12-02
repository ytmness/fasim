<?php
declare(strict_types=1);

/** Lectura sola: contadores de votación y confirmaciones. */
function fasim_panel_votacion_stats(): array {
    $db = '/etc/fasim-export/votacion/votos.sqlite';
    $out = [
        'ok' => false,
        'total' => 0,
        'regalo' => 0,
        'rifa' => 0,
        'error' => null,
        'form_url' => 'https://fasim.com.mx/votacion/',
        'panel_url' => 'https://fasim.com.mx/votacion-resultados/',
    ];
    if (!is_readable($db)) {
        $out['error'] = 'Sin acceso a votos';
        return $out;
    }
    try {
        $pdo = new PDO('sqlite:' . $db, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        @$pdo->exec('PRAGMA query_only=ON');
        $out['total'] = (int)$pdo->query('SELECT COUNT(*) FROM votos')->fetchColumn();
        $out['regalo'] = (int)$pdo->query("SELECT COUNT(*) FROM votos WHERE opcion='regalo'")->fetchColumn();
        $out['rifa'] = (int)$pdo->query("SELECT COUNT(*) FROM votos WHERE opcion='rifa'")->fetchColumn();
        $out['ok'] = true;
    } catch (Throwable $e) {
        $out['error'] = 'No se pudieron leer los votos';
        error_log('fasim-panel votacion: ' . $e->getMessage());
    }
    return $out;
}

function fasim_panel_confirmaciones_stats(): array {
    $out = [
        'ok' => false,
        'total_lista' => 0,
        'si' => 0,
        'no' => 0,
        'pendiente' => 0,
        'error' => null,
        'panel_url' => 'https://fasim.com.mx/confirmaciones/',
    ];
    $lib = '/var/www/fasim-export/lib.php';
    if (!is_readable($lib)) {
        $out['error'] = 'Sin acceso a confirmaciones';
        return $out;
    }
    try {
        require_once $lib;
        if (!function_exists('fasim_datos')) {
            $out['error'] = 'lib confirmaciones incompleta';
            return $out;
        }
        $data = fasim_datos();
        $out['total_lista'] = (int)($data['total_lista'] ?? count($data['confirmaciones'] ?? []));
        foreach ($data['confirmaciones'] ?? [] as $row) {
            $r = (string)($row['respuesta'] ?? '');
            if ($r === 'Pendiente') {
                $out['pendiente']++;
            } elseif (strcasecmp($r, 'Si') === 0 || $r === 'Sí') {
                $out['si']++;
            } elseif (strcasecmp($r, 'No') === 0) {
                $out['no']++;
            } else {
                $out['pendiente']++;
            }
        }
        $out['ok'] = true;
    } catch (Throwable $e) {
        $out['error'] = 'No se pudieron leer confirmaciones';
        error_log('fasim-panel confirmaciones: ' . $e->getMessage());
    }
    return $out;
}
