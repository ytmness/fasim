<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/lib.php';

$fmt = strtolower((string)($_GET['fmt'] ?? 'csv'));
if (!in_array($fmt, ['csv', 'xlsx'], true)) {
    $fmt = 'csv';
}

try {
    $pdo = fasim_votacion_db();
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Error';
    exit;
}

$empresa = trim((string)($_GET['empresa'] ?? 'schneider'));
if ($empresa !== 'todas' && !fasim_votacion_empresa_ok($empresa)) {
    $empresa = 'schneider';
}
if ($empresa === 'todas') {
    $rows = $pdo->query(
        'SELECT id, nombre, nomina, telefono, correo, opcion, empresa, created_at, ip FROM votos ORDER BY id ASC'
    )->fetchAll();
    $slug = 'todas';
} else {
    $st = $pdo->prepare(
        'SELECT id, nombre, nomina, telefono, correo, opcion, empresa, created_at, ip FROM votos WHERE empresa = :emp ORDER BY id ASC'
    );
    $st->execute([':emp' => $empresa]);
    $rows = $st->fetchAll();
    $slug = $empresa;
}

$stamp = (new DateTimeImmutable('now', new DateTimeZone(FASIM_VOTACION_TZ)))->format('Ymd-His');
$headers = ['id', 'nombre', 'nomina', 'telefono', 'correo', 'opcion', 'opcion_label', 'empresa', 'empresa_label', 'fecha_hora_monterrey', 'ip'];

if ($fmt === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="votacion-fasim-' . $slug . '-' . $stamp . '.csv"');
    header('Cache-Control: no-store');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, $headers);
    foreach ($rows as $r) {
        $emp = (string)($r['empresa'] ?? 'schneider');
        fputcsv($out, [
            $r['id'], $r['nombre'], $r['nomina'], $r['telefono'], $r['correo'],
            $r['opcion'], fasim_votacion_opcion_label($r['opcion']),
            $emp, fasim_votacion_empresa_label($emp),
            $r['created_at'], $r['ip'],
        ]);
    }
    fclose($out);
    exit;
}

$sheetRows = [$headers];
foreach ($rows as $r) {
    $emp = (string)($r['empresa'] ?? 'schneider');
    $sheetRows[] = [
        (string)$r['id'], (string)$r['nombre'], (string)$r['nomina'], (string)$r['telefono'],
        (string)$r['correo'], (string)$r['opcion'], fasim_votacion_opcion_label($r['opcion']),
        $emp, fasim_votacion_empresa_label($emp),
        (string)$r['created_at'], (string)$r['ip'],
    ];
}

function xlsx_escape(string $s): string {
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
foreach ($sheetRows as $i => $cols) {
    $r = $i + 1;
    $sheet .= '<row r="' . $r . '">';
    foreach ($cols as $j => $val) {
        $col = '';
        $n = $j;
        do {
            $col = chr(65 + ($n % 26)) . $col;
            $n = intdiv($n, 26) - 1;
        } while ($n >= 0);
        $sheet .= '<c r="' . $col . $r . '" t="inlineStr"><is><t>' . xlsx_escape((string)$val) . '</t></is></c>';
    }
    $sheet .= '</row>';
}
$sheet .= '</sheetData></worksheet>';

$contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    . '<Default Extension="xml" ContentType="application/xml"/>'
    . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
    . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
    . '</Types>';
$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
    . '</Relationships>';
$wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
    . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . '<sheets><sheet name="Votos" sheetId="1" r:id="rId1"/></sheets></workbook>';
$wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
    . '</Relationships>';

$tmp = tempnam(sys_get_temp_dir(), 'votxlsx');
$zip = new ZipArchive();
if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
    http_response_code(500);
    echo 'zip';
    exit;
}
$zip->addFromString('[Content_Types].xml', $contentTypes);
$zip->addFromString('_rels/.rels', $rels);
$zip->addFromString('xl/workbook.xml', $wb);
$zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
$zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
$zip->close();

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="votacion-fasim-' . $slug . '-' . $stamp . '.xlsx"');
header('Cache-Control: no-store');
readfile($tmp);
@unlink($tmp);
exit;
