<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/lib/bootstrap.php';
require_once dirname(__DIR__, 3) . '/lib/becas.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try {
    $pdo = fasim_becas_panel_pdo();
    $rows = [];
    foreach (fasim_becas_panel_rows($pdo, (string)($_GET['q'] ?? '')) as $r) {
        $rows[] = [
            'id' => (int)$r['id'], 'nombre' => $r['nombre'], 'empresa' => $r['empresa'],
            'celular' => fasim_becas_panel_fmt_cel((string)$r['celular']), 'cel' => (string)$r['celular'],
            'ciudad' => $r['ciudad'], 'created_at' => $r['created_at'],
        ];
    }
    echo json_encode([
        'ok' => true,
        'totales' => fasim_becas_panel_counts($pdo),
        'max_id' => (int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM registros')->fetchColumn(),
        'registros' => $rows,
        'server_time' => fasim_panel_now(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('fasim-panel becas: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No se pudieron leer los registros']);
}
