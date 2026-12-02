<?php
declare(strict_types=1);
/* Mi drive: descarga / vista de un archivo del PROPIO usuario (la ruta siempre es relativa a su carpeta). */
require_once dirname(__DIR__, 3) . '/lib/drive.php';

header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

function md_no(int $code, string $msg): void {
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $msg;
    exit;
}

$u = md_usuario();
if (!$u) md_no(403, 'Mi drive necesita que entres con tu cuenta @fasim.com.mx (Zoho).');
try {
    $base = md_base($u);
    $abs = md_abs($base, (string)($_GET['r'] ?? ''), 'file');
} catch (Throwable $e) {
    md_no(404, 'Archivo no encontrado.');
}
$nombre = basename($abs);
$ext = md_ext($nombre);
$limpioNombre = str_replace(['"', '\\', "\r", "\n"], '', $nombre);

if ($ext === MD_DOC_EXT) {
    /* Documento del editor: se descarga como página HTML para abrir o imprimir (nunca se muestra en línea aquí). */
    $titulo = md_base_nombre($nombre);
    $html = (string)file_get_contents($abs);
    $out = "<!DOCTYPE html>\n<html lang=\"es-MX\"><head><meta charset=\"UTF-8\"><title>" . md_h($titulo) . "</title>\n"
         . "<style>body{font:11pt/1.15 Arial,Helvetica,sans-serif;color:#202124;max-width:816px;margin:40px auto;padding:0 48px}"
         . "h1{font-size:26pt;font-weight:400}h2{font-size:20pt;font-weight:400}h3{font-size:16pt;font-weight:400}"
         . "ul[data-type=taskList]{list-style:none;padding-left:4px}ul[data-type=taskList] li{display:flex;gap:8px}"
         . "[data-indent=\"1\"]{margin-left:36px}[data-indent=\"2\"]{margin-left:72px}[data-indent=\"3\"]{margin-left:108px}[data-indent=\"4\"]{margin-left:144px}"
         . "@media print{body{margin:0;padding:0}}</style></head><body>\n"
         . "<h1 class=\"titulo\">" . md_h($titulo) . "</h1>\n" . $html . "\n</body></html>\n";
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Length: ' . strlen($out));
    header('Cache-Control: private, no-store');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
    $dl = md_base_nombre($limpioNombre) . '.html';
    header('Content-Disposition: attachment; filename="' . $dl . '"; filename*=UTF-8\'\'' . rawurlencode(md_base_nombre($nombre) . '.html'));
    echo $out;
    exit;
}

if ($ext === MD_HOJA_EXT || $ext === MD_PRES_EXT) {
    /* Hoja o presentación del drive: se exporta desde su editor (.xlsx / .pptx); "?formato=json" baja el archivo tal cual. */
    if ((string)($_GET['formato'] ?? '') !== 'json') {
        $rel = (string)($_GET['r'] ?? '');
        $dest = md_url_editor($rel);
        header('Cache-Control: no-store');
        header('Location: ' . $dest . '&exportar=' . ($ext === MD_HOJA_EXT ? 'xlsx' : 'pptx'), true, 303);
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Length: ' . filesize($abs));
    header('Cache-Control: private, no-store');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Content-Disposition: attachment; filename="' . $limpioNombre . '"; filename*=UTF-8\'\'' . rawurlencode($nombre));
    readfile($abs);
    exit;
}

$tipos = md_tipos();
$mime = $tipos[$ext][1] ?? 'application/octet-stream';
$inline = !empty($_GET['ver']) && in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'], true);
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($abs));
header('Cache-Control: private, no-store');
if ($ext !== 'pdf') header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $limpioNombre . '"; filename*=UTF-8\'\'' . rawurlencode($nombre));
readfile($abs);
