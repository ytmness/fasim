<?php
// Genera confirmaciones-fasim.xlsx (o CSV con ?csv=1) en vivo: lista de invitados + respuestas.
require __DIR__.'/lib.php';
$D = fasim_datos();
$uniq = []; foreach ($D['confirmaciones'] as $c) $uniq[] = [$c['invitado'], $c['nombre'], $c['correo'], $c['respuesta']==='Si'?'Sí':$c['respuesta'], $c['fecha'], (int)$c['veces'], $c['nota'], $c['pagina'], (string)$c['id']];
$all = []; foreach ($D['envios'] as $e) $all[] = [$e['fecha'], $e['invitado'], $e['nombre'], $e['correo'], $e['respuesta']==='Si'?'Sí':$e['respuesta'], $e['nota'], $e['pagina'], (string)$e['id']];
$h1 = ['Invitado (id)', 'Nombre', 'Correo', 'Estado', 'Fecha y hora (Monterrey)', 'Veces que respondió', 'Nota', 'Página', 'ID envío'];
$h2 = ['Fecha y hora (Monterrey)', 'Invitado (id)', 'Nombre', 'Correo', 'Respuesta', 'Nota', 'Página', 'ID envío'];
$fn = 'confirmaciones-fasim-'.date('Y-m-d').'';
if (isset($_GET['csv'])) {
  header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename=$fn.csv");
  $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, $h1); foreach ($uniq as $r) fputcsv($o, $r); exit;
}
function col($i){ $s=''; $i++; while($i>0){ $m=($i-1)%26; $s=chr(65+$m).$s; $i=intdiv($i-1,26);} return $s; }
function sheet($head, $rows, $widths){
  $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
  foreach ($widths as $i=>$w) $x .= '<col min="'.($i+1).'" max="'.($i+1).'" width="'.$w.'" customWidth="1"/>';
  $x .= '</cols><sheetData>';
  $all = array_merge([$head], $rows);
  foreach ($all as $ri=>$r) { $x .= '<row r="'.($ri+1).'">';
    foreach (array_values($r) as $ci=>$v) { $ref = col($ci).($ri+1); $st = $ri==0 ? ' s="1"' : '';
      if ($ri>0 && is_int($v)) $x .= "<c r=\"$ref\"$st><v>$v</v></c>";
      else $x .= "<c r=\"$ref\" t=\"inlineStr\"$st><is><t>".htmlspecialchars((string)$v, ENT_XML1)."</t></is></c>"; }
    $x .= '</row>'; }
  $x .= '</sheetData><autoFilter ref="A1:'.col(count($head)-1).max(1,count($all)).'"/></worksheet>';
  return $x;
}
$tmp = tempnam(sys_get_temp_dir(), 'xl'); $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
$z->addFromString('[Content_Types].xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
$z->addFromString('_rels/.rels','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
$z->addFromString('xl/workbook.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Confirmaciones" sheetId="1" r:id="rId1"/><sheet name="Historial" sheetId="2" r:id="rId2"/></sheets><definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">Confirmaciones!$A$1:$I$'.max(1,count($uniq)+1).'</definedName><definedName name="_xlnm._FilterDatabase" localSheetId="1" hidden="1">Historial!$A$1:$H$'.max(1,count($all)+1).'</definedName></definedNames></workbook>');
$z->addFromString('xl/_rels/workbook.xml.rels','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
$z->addFromString('xl/styles.xml','<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE11E2E"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf/><xf fontId="1" fillId="2" applyFont="1" applyFill="1"/></cellXfs></styleSheet>');
$z->addFromString('xl/worksheets/sheet1.xml', sheet($h1, $uniq, [8,40,34,12,20,10,16,40,10]));
$z->addFromString('xl/worksheets/sheet2.xml', sheet($h2, $all, [20,8,40,34,12,16,40,10]));
$z->close();
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header("Content-Disposition: attachment; filename=$fn.xlsx"); header('Cache-Control: no-store');
readfile($tmp); unlink($tmp);
