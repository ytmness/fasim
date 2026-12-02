<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/lib/bootstrap.php';
require_once dirname(__DIR__, 3) . '/lib/becas.php';

try {
    $pdo = fasim_becas_panel_pdo();
    $rows = $pdo->query('SELECT id, nombre, empresa, celular, ciudad, created_at FROM registros ORDER BY id ASC')->fetchAll();
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se pudieron leer los registros';
    exit;
}

function becas_x(string $s): string {
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}
function becas_col(int $n): string {
    $c = '';
    do { $c = chr(65 + ($n % 26)) . $c; $n = intdiv($n, 26) - 1; } while ($n >= 0);
    return $c;
}

$head = ['#', 'Nombre completo', 'Empresa', 'Celular', 'Ciudad', 'Fecha y hora (Monterrey)'];
$data = [];
foreach ($rows as $r) {
    $data[] = [(int)$r['id'], (string)$r['nombre'], (string)$r['empresa'], (string)$r['celular'], (string)$r['ciudad'], (string)$r['created_at']];
}
$last = count($data) + 1;
$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
    . '<cols><col min="1" max="1" width="6" customWidth="1"/><col min="2" max="2" width="36" customWidth="1"/><col min="3" max="3" width="32" customWidth="1"/>'
    . '<col min="4" max="4" width="14" customWidth="1"/><col min="5" max="5" width="22" customWidth="1"/><col min="6" max="6" width="22" customWidth="1"/></cols><sheetData>';
$sheet .= '<row r="1">';
foreach ($head as $j => $h) {
    $sheet .= '<c r="' . becas_col($j) . '1" t="inlineStr" s="1"><is><t>' . becas_x($h) . '</t></is></c>';
}
$sheet .= '</row>';
foreach ($data as $i => $cols) {
    $r = $i + 2;
    $sheet .= '<row r="' . $r . '">';
    foreach ($cols as $j => $v) {
        $ref = becas_col($j) . $r;
        if ($j === 0) {
            $sheet .= '<c r="' . $ref . '"><v>' . (int)$v . '</v></c>';
        } else {
            $sheet .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . becas_x((string)$v) . '</t></is></c>';
        }
    }
    $sheet .= '</row>';
}
$sheet .= '</sheetData><autoFilter ref="A1:F' . $last . '"/></worksheet>';

$styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
    . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
    . '<fill><patternFill patternType="solid"><fgColor rgb="FFE11E2E"/><bgColor indexed="64"/></patternFill></fill></fills>'
    . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
    . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
    . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
    . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
    . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
$ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    . '<Default Extension="xml" ContentType="application/xml"/>'
    . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
    . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
    . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
    . '</Types>';
$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
$wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . '<sheets><sheet name="Rifa de becas" sheetId="1" r:id="rId1"/></sheets>'
    . '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'Rifa de becas\'!$A$1:$F$' . $last . '</definedName></definedNames></workbook>';
$wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
    . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';

$tmp = tempnam(sys_get_temp_dir(), 'becasxlsx');
$zip = new ZipArchive();
if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
    http_response_code(500);
    echo 'zip';
    exit;
}
$zip->addFromString('[Content_Types].xml', $ct);
$zip->addFromString('_rels/.rels', $rels);
$zip->addFromString('xl/workbook.xml', $wb);
$zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
$zip->addFromString('xl/styles.xml', $styles);
$zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
$zip->close();

$stamp = (new DateTimeImmutable('now', new DateTimeZone('America/Monterrey')))->format('Ymd-His');
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="rifa-becas-fasim-' . $stamp . '.xlsx"');
header('Content-Length: ' . filesize($tmp));
header('Cache-Control: no-store');
readfile($tmp);
@unlink($tmp);
exit;
