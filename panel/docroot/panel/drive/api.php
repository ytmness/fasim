<?php
declare(strict_types=1);
/* Mi drive: acciones (todas POST, con CSRF + origen + sesión Zoho). */
require_once dirname(__DIR__, 3) . '/lib/drive_office.php';

header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');

function md_api_ok(array $d = []): void { echo json_encode(['ok' => true] + $d, JSON_UNESCAPED_UNICODE); exit; }
function md_api_err(string $msg, int $code = 400, array $extra = []): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg] + $extra, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $u = md_usuario();
    if (!$u) md_api_err('Mi drive necesita que entres con tu cuenta @fasim.com.mx (Zoho).', 403);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') md_api_err('Método no permitido.', 405);
    if (!md_origen_ok()) md_api_err('Origen no permitido.', 403);
    if (!md_csrf_ok($u, (string)($_SERVER['HTTP_X_DRIVE_TOKEN'] ?? $_POST['token'] ?? ''))) md_api_err('La sesión cambió. Recarga la página.', 403);

    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) md_api_err('La petición es demasiado grande para el servidor.', 413);
    $accion = (string)($_POST['accion'] ?? '');
    $base = md_base($u);
    $r = (string)($_POST['r'] ?? '');

    switch ($accion) {
        case 'uso':
            $uso = md_uso($u);
            md_api_ok(['uso' => $uso, 'cuota' => MD_CUOTA, 'uso_txt' => md_tam($uso), 'cuota_txt' => md_tam(MD_CUOTA)]);
        case 'crear_carpeta':
            md_api_ok(['ruta' => md_crear_carpeta($base, $r, (string)($_POST['nombre'] ?? ''))]);
        case 'subir':
            if (empty($_FILES['archivo'])) md_api_err('No llegó el archivo. Intenta de nuevo.', 400);
            md_api_ok(['archivo' => md_subir($u, $base, $r, $_FILES['archivo'])]);
        case 'subir_parte':
            @set_time_limit(600);
            if (empty($_FILES['parte'])) md_api_err('No llegó la parte. Intenta de nuevo.', 400);
            md_api_ok(['archivo' => md_subir_parte($u, $base, $r, $_FILES['parte'], (string)($_POST['id'] ?? ''), (string)($_POST['nombre'] ?? 'archivo'), (int)($_POST['total'] ?? 0))]);
        case 'renombrar':
            md_api_ok(['ruta' => md_renombrar($base, $r, (string)($_POST['nombre'] ?? ''))]);
        case 'papelera':
            md_api_ok(['marca' => md_a_papelera($u, $base, $r)]);
        case 'restaurar':
            md_api_ok(['ruta' => md_restaurar($u, $base, (string)($_POST['marca'] ?? ''))]);
        case 'eliminar':
            md_eliminar_definitivo($u, (string)($_POST['marca'] ?? ''));
            md_api_ok();
        case 'crear_doc':
            $ruta = md_crear_doc($u, $base, $r, (string)($_POST['nombre'] ?? ''));
            md_api_ok(['ruta' => $ruta, 'abrir' => '/panel/drive/editor.php?' . http_build_query(['r' => $ruta], '', '&', PHP_QUERY_RFC3986)]);
        case 'guardar_doc':
            try {
                $res = md_guardar_doc($u, $base, $r, (string)($_POST['html'] ?? ''), (string)($_POST['version'] ?? ''), !empty($_POST['forzar']));
            } catch (MdError $e) {
                if ($e->getMessage() === 'CONFLICTO') md_api_err('Este documento cambió en otra pestaña o ventana.', 409, ['conflicto' => true]);
                throw $e;
            }
            $titulo = trim((string)($_POST['titulo'] ?? ''));
            $ruta = $r;
            $aviso = '';
            if ($titulo !== '' && $titulo !== md_base_nombre(basename($r))) {
                try { $ruta = md_renombrar($base, $r, $titulo); }
                catch (MdError $e) { $aviso = 'Se guardó, pero no se pudo cambiar el nombre: ' . $e->getMessage(); }
            }
            md_api_ok($res + ['ruta' => $ruta, 'aviso' => $aviso]);
        case 'crear_office':
            md_api_ok(md_crear_office($u, $base, $r, (string)($_POST['nombre'] ?? ''), (string)($_POST['tipo'] ?? '')));
        case 'guardar_office':
            if (!empty($_FILES['contenido']) && is_array($_FILES['contenido']) && ($_FILES['contenido']['error'] ?? 1) === UPLOAD_ERR_OK
                && is_uploaded_file((string)$_FILES['contenido']['tmp_name'])) {
                if ((int)$_FILES['contenido']['size'] > md_office_max()) md_api_err('Es demasiado grande para guardarlo desde el editor (máx. ' . md_tam(md_office_max()) . '). El archivo se puede subir y descargar sin límite.', 413);
                $json = (string)file_get_contents((string)$_FILES['contenido']['tmp_name']);
            } else {
                $json = (string)($_POST['contenido'] ?? '');
            }
            try {
                $res = md_guardar_office($u, $base, $r, $json, (string)($_POST['version'] ?? ''), !empty($_POST['forzar']));
            } catch (MdError $e) {
                if ($e->getMessage() === 'CONFLICTO') md_api_err('Este archivo cambió en otra pestaña o ventana.', 409, ['conflicto' => true]);
                throw $e;
            }
            unset($json);
            $titulo = trim((string)($_POST['titulo'] ?? ''));
            $ruta = $r;
            $aviso = '';
            if ($titulo !== '' && $titulo !== md_base_nombre(basename($r))) {
                try { $ruta = md_renombrar($base, $r, $titulo); }
                catch (MdError $e) { $aviso = 'Se guardó, pero no se pudo cambiar el nombre: ' . $e->getMessage(); }
            }
            md_api_ok($res + ['ruta' => $ruta, 'aviso' => $aviso]);
        default:
            md_api_err('Acción no reconocida.', 404);
    }
} catch (MdDuplicado $e) {
    md_api_err($e->getMessage(), 409, ['duplicado' => $e->donde]);
} catch (MdError $e) {
    md_api_err($e->getMessage(), 400);
} catch (Throwable $e) {
    error_log('fasim-drive api: ' . $e->getMessage());
    md_api_err('Error interno. Intenta de nuevo.', 500);
}
