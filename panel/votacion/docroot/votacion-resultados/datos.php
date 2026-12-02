<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/lib.php';

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

try {
    $pdo = fasim_votacion_db();
} catch (Throwable $e) {
    fasim_votacion_json(['ok' => false, 'error' => 'DB'], 500);
}

$q = trim((string)($_GET['q'] ?? ''));
$filtro = (string)($_GET['opcion'] ?? 'todas');
$since = trim((string)($_GET['since'] ?? ''));
$empresa = trim((string)($_GET['empresa'] ?? 'schneider'));
if ($empresa !== 'todas' && !fasim_votacion_empresa_ok($empresa)) {
    $empresa = 'schneider';
}

$where = [];
$params = [];

if ($empresa !== 'todas') {
    $where[] = 'empresa = :emp';
    $params[':emp'] = $empresa;
}

if ($filtro === 'regalo' || $filtro === 'rifa') {
    $where[] = 'opcion = :op';
    $params[':op'] = $filtro;
}

if ($q !== '') {
    $where[] = '(nombre LIKE :q OR nombre_norm LIKE :qn OR nomina LIKE :q2 OR telefono LIKE :q3 OR correo LIKE :q4)';
    $params[':q'] = '%' . $q . '%';
    $params[':qn'] = '%' . fasim_votacion_norm_nombre($q) . '%';
    $params[':q2'] = '%' . $q . '%';
    $params[':q3'] = '%' . preg_replace('/\D+/', '', $q) . '%';
    $params[':q4'] = '%' . mb_strtolower($q, 'UTF-8') . '%';
}

$sqlWhere = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$totWhere = [];
$totParams = [];
if ($empresa !== 'todas') {
    $totWhere[] = 'empresa = :empTot';
    $totParams[':empTot'] = $empresa;
}
$totSql = $totWhere ? ('WHERE ' . implode(' AND ', $totWhere)) : '';
$stTot = $pdo->prepare("SELECT COUNT(*) FROM votos $totSql");
$stTot->execute($totParams);
$stReg = $pdo->prepare("SELECT COUNT(*) FROM votos $totSql" . ($totSql ? ' AND' : 'WHERE') . " opcion='regalo'");
$stReg->execute($totParams);
$stRifa = $pdo->prepare("SELECT COUNT(*) FROM votos $totSql" . ($totSql ? ' AND' : 'WHERE') . " opcion='rifa'");
$stRifa->execute($totParams);
$totales = [
    'total' => (int)$stTot->fetchColumn(),
    'regalo' => (int)$stReg->fetchColumn(),
    'rifa' => (int)$stRifa->fetchColumn(),
];

if ($empresa === 'todas') {
    $repRows = $pdo->query(
        'SELECT empresa, nombre_norm, COUNT(*) AS c FROM votos GROUP BY empresa, nombre_norm HAVING c > 1'
    )->fetchAll();
} else {
    $stRep = $pdo->prepare(
        'SELECT nombre_norm, COUNT(*) AS c FROM votos WHERE empresa = :emp GROUP BY nombre_norm HAVING c > 1'
    );
    $stRep->execute([':emp' => $empresa]);
    $repRows = $stRep->fetchAll();
}
$repNorms = [];
foreach ($repRows as $r) {
    $key = ($empresa === 'todas' ? ($r['empresa'] . "\0" . $r['nombre_norm']) : $r['nombre_norm']);
    $repNorms[$key] = (int)$r['c'];
}
$totales['nombres_repetidos'] = count($repNorms);

if ($filtro === 'repetidos') {
    if (!$repNorms) {
        $rows = [];
    } else {
        $placeholders = [];
        $i = 0;
        foreach (array_keys($repNorms) as $nn) {
            $k = ':r' . $i++;
            $placeholders[] = $k;
            $params[$k] = $nn;
        }
        $extra = 'nombre_norm IN (' . implode(',', $placeholders) . ')';
        $sqlWhere = $sqlWhere ? ($sqlWhere . ' AND ' . $extra) : ('WHERE ' . $extra);
        $st = $pdo->prepare("SELECT id, nombre, nombre_norm, nomina, telefono, correo, opcion, empresa, created_at FROM votos $sqlWhere ORDER BY created_at DESC, id DESC LIMIT 2000");
        $st->execute($params);
        $rows = $st->fetchAll();
    }
} else {
    $st = $pdo->prepare("SELECT id, nombre, nombre_norm, nomina, telefono, correo, opcion, empresa, created_at FROM votos $sqlWhere ORDER BY created_at DESC, id DESC LIMIT 2000");
    $st->execute($params);
    $rows = $st->fetchAll();
}

$stMax = $pdo->prepare("SELECT COALESCE(MAX(id),0) FROM votos $totSql");
$stMax->execute($totParams);
$maxId = (int)$stMax->fetchColumn();

$out = [];
foreach ($rows as $r) {
    $nn = $r['nombre_norm'];
    $emp = (string)($r['empresa'] ?? 'schneider');
    $repKey = ($empresa === 'todas' ? ($emp . "\0" . $nn) : $nn);
    $out[] = [
        'id' => (int)$r['id'],
        'nombre' => $r['nombre'],
        'nomina' => $r['nomina'],
        'telefono' => $r['telefono'],
        'correo' => $r['correo'],
        'opcion' => $r['opcion'],
        'opcion_label' => fasim_votacion_opcion_label($r['opcion']),
        'empresa' => $emp,
        'empresa_label' => fasim_votacion_empresa_label($emp),
        'created_at' => $r['created_at'],
        'repetido' => isset($repNorms[$repKey]),
        'veces' => $repNorms[$repKey] ?? 1,
    ];
}

$nuevos = 0;
if ($since !== '' && ctype_digit($since)) {
    $sid = (int)$since;
    foreach ($out as $r) {
        if ($r['id'] > $sid) {
            $nuevos++;
        }
    }
}

fasim_votacion_json([
    'ok' => true,
    'empresa' => $empresa,
    'totales' => $totales,
    'max_id' => $maxId,
    'nuevos' => $nuevos,
    'votos' => $out,
    'server_time' => fasim_votacion_now(),
]);
