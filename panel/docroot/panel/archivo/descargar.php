<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/lib/archivo.php';

header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
try {
    [$dir, $ctx] = fa_resolver_c((string)($_GET['e'] ?? ''), trim((string)($_GET['c'] ?? ''), '/'));
    $f = (string)($_GET['f'] ?? '');
    $ruta = $dir . '/' . $f;
    $real = realpath($ruta);
    if (!fa_archivo_valido_nombre($f) || $real === false || strpos($real, realpath(FA_DIR . '/docs') . '/') !== 0 || !is_file($real)) {
        throw new InvalidArgumentException('Archivo no encontrado.');
    }
} catch (Throwable $ex) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Archivo no encontrado.';
    exit;
}
$ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
$mime = fa_tipos_archivo()[$ext][1];
/* Miniatura (sólo imágenes, mismo permiso y misma ruta validada): JPEG de hasta 360 px, en caché fuera del docroot. */
if (!empty($_GET['mini']) && in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) && function_exists('imagecreatetruecolor')) {
    $cacheDir = FA_DIR . '/.mini';
    $cache = $cacheDir . '/' . sha1($real . '|' . filemtime($real) . '|' . filesize($real)) . '.jpg';
    if (!is_file($cache)) {
        try {
            $dim = @getimagesize($real);
            if ($dim && $dim[0] > 0 && $dim[1] > 0 && $dim[0] * $dim[1] <= 24000000) {
                $src = null;
                if ($ext === 'png') $src = @imagecreatefrompng($real);
                elseif ($ext === 'gif') $src = @imagecreatefromgif($real);
                elseif ($ext === 'webp' && function_exists('imagecreatefromwebp')) $src = @imagecreatefromwebp($real);
                elseif ($ext === 'jpg' || $ext === 'jpeg') $src = @imagecreatefromjpeg($real);
                if ($src) {
                    if (($ext === 'jpg' || $ext === 'jpeg') && function_exists('exif_read_data')) {
                        $ex = @exif_read_data($real);
                        $o = (int)($ex['Orientation'] ?? 1);
                        if ($o === 3) $src = imagerotate($src, 180, 0);
                        elseif ($o === 6) $src = imagerotate($src, -90, 0);
                        elseif ($o === 8) $src = imagerotate($src, 90, 0);
                    }
                    $w = imagesx($src); $h = imagesy($src);
                    $k = min(1, 360 / max($w, $h));
                    $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
                    $dst = imagecreatetruecolor($nw, $nh);
                    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
                    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
                    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0750, true);
                    $tmp = $cache . '.' . bin2hex(random_bytes(3));
                    if (@imagejpeg($dst, $tmp, 80)) @rename($tmp, $cache);
                    imagedestroy($src); imagedestroy($dst);
                }
            }
        } catch (Throwable $e) {
            error_log('fasim-archivo miniatura: ' . $e->getMessage());
        }
    }
    if (is_file($cache)) {
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($cache));
        header('Cache-Control: private, max-age=3600');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        readfile($cache);
        exit;
    }
}
$inline = !empty($_GET['ver']) && in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'], true);
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($real));
header('Cache-Control: private, no-store');
if ($ext !== 'pdf') header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace(['"', '\\'], '', $f) . '"; filename*=UTF-8\'\'' . rawurlencode($f));
readfile($real);
