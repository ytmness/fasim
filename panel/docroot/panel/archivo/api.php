<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/lib/archivo.php';

header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');

function fa_api_ok(array $data = []): void { echo json_encode(['ok' => true] + $data, JSON_UNESCAPED_UNICODE); exit; }
function fa_api_err(string $msg, int $code = 400): void { http_response_code($code); echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE); exit; }
function fa_api_c(string $k = 'c'): string { return trim((string)($_POST[$k] ?? $_GET[$k] ?? ''), '/'); }

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$accion = (string)($_POST['accion'] ?? $_GET['accion'] ?? '');

try {
    $id = fa_identidad();

    /* ---- Lectura (todos los usuarios del panel) ---- */
    if ($metodo === 'GET') {
        if ($accion === 'yo') {
            fa_api_ok(['yo' => ['correo' => $id['correo'], 'nombre' => $id['nombre'], 'via' => $id['via'], 'admin' => $id['admin'],
                                'titular_de' => $id['correo'] !== '' ? fa_empresas_de($id['correo']) : []]]);
        }
        if ($accion === 'estado') {
            $out = [];
            foreach (fa_estructura()['empresas'] as $emp) {
                fa_preparar_empresa($emp['slug']);
                $r = fa_resumen_empresa($emp);
                $out[] = ['slug' => $emp['slug'], 'nombre' => $emp['nombre'], 'titular' => fa_titular($emp['slug']),
                          'archivos' => $r['archivos'], 'tramites' => $r['tramites'], 'rojos' => $r['rojos'], 'verdes' => $r['verdes'],
                          'grises' => $r['grises'], 'secciones' => $r['secciones'], 'anios' => $r['anios'],
                          'notas_nuevas' => count(fa_notas_nuevas($emp['slug'], $id['correo']))];
            }
            fa_api_ok(['empresas' => $out, 'anio_actual' => fa_anio_actual()]);
        }
        if ($accion === 'listar') {
            $eList = (string)($_GET['e'] ?? '');
            fa_preparar_empresa($eList);
            $n = fa_nodo($eList, fa_api_c());
            $hijos = [];
            foreach (fa_hijos_fijos($n) as [$k, $nom, $tipo]) $hijos[] = ['c' => ($n['c'] === '' ? '' : $n['c'] . '/') . $k, 'nombre' => $nom, 'tipo' => $tipo];
            if ($n['extras']) foreach (fa_extras_hijos($n['e'], $n['c']) as $x) $hijos[] = ['c' => $x['c'], 'nombre' => $x['nombre'], 'tipo' => 'extra'];
            fa_api_ok(['ruta' => $n['rel'], 'tipo' => $n['tipo'], 'carpetas' => $hijos, 'archivos' => $n['archivos'] ? fa_listar($n['dir']) : []]);
        }
        if ($accion === 'checklists') {
            fa_api_ok(['checklists' => fa_checklists()]);
        }
        if ($accion === 'checklist') {
            $n = fa_nodo((string)($_GET['e'] ?? ''), fa_api_c());
            if (!$n['tramite']) fa_api_err('Abre un trámite.', 404);
            fa_api_ok(['estado' => fa_checklist_estado($n['emp'], $n['tramite'])]);
        }
        if ($accion === 'docs_tramite') {
            $n = fa_nodo((string)($_GET['e'] ?? ''), fa_api_c());
            if (!$n['tramite']) fa_api_err('Abre un trámite.', 404);
            $docs = [];
            foreach (fa_docs_tramite($n['e'], (int)$n['tramite']['anio'], (string)$n['tramite']['id']) as [$c, $label]) $docs[] = ['doc' => $c, 'label' => $label];
            fa_api_ok(['docs' => $docs]);
        }
        if ($accion === 'notas') {
            $e = (string)($_GET['e'] ?? '');
            if (!fa_empresa($e)) fa_api_err('Empresa no encontrada.', 404);
            fa_api_ok(['notas' => fa_notas($e), 'nuevas' => fa_notas_nuevas($e, $id['correo'])]);
        }
        fa_api_err('Acción no reconocida.', 404);
    }

    if ($metodo !== 'POST') fa_api_err('Método no permitido.', 405);

    /* ---- Escritura: CSRF + origen + permiso ---- */
    if (!fa_origen_ok()) fa_api_err('Origen no permitido.', 403);
    if (!fa_csrf_ok((string)($_POST['token'] ?? $_SERVER['HTTP_X_ARCHIVO_TOKEN'] ?? ''))) fa_api_err('La sesión cambió. Recarga la página.', 403);
    if ($id['correo'] === '') fa_api_err('No se pudo identificar tu usuario.', 403);

    $e = (string)($_POST['e'] ?? '');
    if ($e !== '' && $accion !== 'crear_empresa') fa_preparar_empresa($e);

    if ($accion === 'crear_empresa') {
        if (!fa_puede_crear_empresa($id)) fa_api_err('Inicia sesión con tu cuenta @fasim.com.mx para crear una empresa.', 403);
        $ants = $_POST['antecedentes'] ?? [];
        if (!is_array($ants)) $ants = ($ants !== '' && $ants !== null) ? [(string)$ants] : [];
        $emp = fa_crear_empresa((string)($_POST['nombre'] ?? ''), (string)($_POST['alias'] ?? ''), $ants);
        $auto = fa_auto_titular_si_corresponde($emp['slug']);
        fa_bitacora('crear_empresa', $emp['slug'], $emp['slug'], [
            'nombre' => $emp['nombre'], 'titular_auto' => $auto,
            'antecedentes' => $emp['antecedentes_subs'] ?? [],
        ]);
        fa_api_ok(['empresa' => $emp, 'titular' => fa_titular($emp['slug']), 'titular_auto' => $auto]);
    }

    if ($accion === 'guardar_checklists') {
        if (!$id['admin'] || !fa_via_es_zoho($id)) fa_api_err('Sólo el administrador puede editar los requisitos.', 403);
        $tipos = json_decode((string)($_POST['tipos'] ?? ''), true);
        if (!is_array($tipos)) fa_api_err('Datos inválidos.');
        $res = fa_guardar_checklists($tipos);
        $n = [];
        foreach ($res['tipos'] as $k => $t) $n[$k] = count($t['requisitos']);
        fa_bitacora('guardar_checklists', '_config', 'checklists.json', ['requisitos' => $n]);
        fa_api_ok(['checklists' => $res]);
    }

    if ($accion === 'restaurar_carpeta') {
        if (!fa_puede_borrar()) fa_api_err('Sólo el administrador puede mandar a la papelera o restaurar.', 403);
        $ruta = fa_restaurar_carpeta((string)($_POST['marca'] ?? ''));
        $empBit = explode('/', $ruta)[0] ?? $e;
        fa_bitacora('restaurar_carpeta', $empBit, $ruta, ['papelera' => (string)($_POST['marca'] ?? '')]);
        fa_api_ok(['ruta' => $ruta]);
    }

    if ($accion === 'vaciar_papelera') {
        if (!fa_puede_vaciar_papelera($id)) fa_api_err('Sólo el administrador con sesión Zoho puede vaciar la papelera.', 403);
        $alcance = (string)($_POST['alcance'] ?? '');
        if ($alcance === 'carpetas') {
            $res = fa_vaciar_papelera_carpetas_global();
            $nombres = [];
            foreach ($res['elementos'] as $it) $nombres[] = (string)($it['archivo'] ?? $it['origen'] ?? '');
            fa_bitacora('vaciar_papelera', '_carpetas', 'papelera/_carpetas', [
                'alcance' => 'carpetas', 'cantidad' => $res['cantidad'], 'elementos' => array_slice($nombres, 0, 50),
            ]);
            fa_api_ok($res);
        }
        if ($alcance === 'empresa') {
            if (!fa_empresa($e)) fa_api_err('Empresa no encontrada.', 404);
            $res = fa_vaciar_papelera_empresa($e);
            $nombres = [];
            foreach ($res['elementos'] as $it) $nombres[] = (string)($it['archivo'] ?? $it['origen'] ?? '');
            fa_bitacora('vaciar_papelera', $e, 'papelera/' . $e, [
                'alcance' => 'empresa', 'cantidad' => $res['cantidad'], 'elementos' => array_slice($nombres, 0, 50),
            ]);
            fa_api_ok($res);
        }
        fa_api_err('Indica si vacías la papelera de la empresa o la de carpetas.');
    }
    if ($accion === 'borrar_definitivo') {
        if (!fa_puede_vaciar_papelera($id)) fa_api_err('Sólo el administrador con sesión Zoho puede vaciar la papelera.', 403);
        $clase = (string)($_POST['clase'] ?? 'documento');
        $marca = (string)($_POST['marca'] ?? '');
        if ($clase === 'carpeta') {
            $res = fa_borrar_definitivo_carpeta($marca);
            fa_bitacora('borrar_definitivo', (string)($res['empresa'] ?? '_carpetas'), (string)($res['origen'] ?? $marca), $res);
            fa_api_ok($res);
        }
        if ($clase === 'documento') {
            if (!preg_match('/^[a-z0-9-]+$/', $e) || $e === '_carpetas') fa_api_err('Empresa inválida.');
            $res = fa_borrar_definitivo_documento($e, $marca);
            fa_bitacora('borrar_definitivo', $e, (string)($res['origen'] ?? '') . '/' . (string)($res['archivo'] ?? ''), $res);
            fa_api_ok($res);
        }
        fa_api_err('Elemento inválido.');
    }

    if (!fa_empresa($e)) fa_api_err('Empresa no encontrada.', 404);
    $c = fa_api_c();

    if ($accion === 'cambiar_titular') {
        if (!$id['admin']) fa_api_err('Sólo el administrador puede cambiar el titular.', 403);
        fa_asignar_titular($e, strtolower(trim((string)($_POST['correo'] ?? ''))), (string)($_POST['nombre'] ?? ''));
        $t = fa_titular($e);
        fa_bitacora('cambiar_titular', $e, $e, ['correo' => $t['correo'] ?? '', 'nombre' => $t['nombre'] ?? '']);
        fa_api_ok(['titular' => $t]);
    }

    if ($accion === 'borrar_carpeta') {
        if (!fa_puede_borrar()) fa_api_err('Sólo el administrador puede mandar a la papelera o restaurar.', 403);
        $tipo = fa_clase_carpeta($e, $c);
        $marca = fa_a_papelera_carpeta($e, $c);
        fa_bitacora('papelera_carpeta', $e, $c === '' ? $e : $e . '/' . $c, ['papelera' => $marca, 'tipo' => $tipo]);
        fa_api_ok(['papelera' => $marca, 'tipo' => $tipo, 'padre' => fa_c_padre(fa_c_alias_legacy($c))]);
    }

    /* «No aplica» en una carpeta de Pendientes (antecedentes, PTU, RIT, minutas): sólo el administrador. */
    if ($accion === 'pendiente_na') {
        if (!$id['admin']) fa_api_err('Sólo el administrador marca o quita «No aplica».', 403);
        $op = (string)($_POST['op'] ?? '');
        if (!in_array($op, ['na', 'aplica'], true)) fa_api_err('Acción inválida.');
        $emp = fa_pendiente_na($e, $c, $op === 'na');
        $esSec = in_array(trim($c, '/'), fa_secciones_opcionales(), true);   // PTU / RIT: además se oculta o reaparece
        fa_bitacora($esSec ? 'seccion_aplica' : 'pendiente_na', $e, $e . '/' . $c, ['op' => $op]);
        $r = fa_resumen_empresa($emp);
        fa_api_ok(['semaforo' => $r['semaforo']]);
    }

    if ($accion === 'activar_antecedentes') {
        $ants = $_POST['antecedentes'] ?? [];
        if (!is_array($ants)) $ants = ($ants !== '' && $ants !== null) ? [(string)$ants] : [];
        $res = fa_activar_antecedentes($e, $ants);
        fa_bitacora('activar_antecedentes', $e, $e . '/1-antecedentes', ['antecedentes' => $res['antecedentes_subs'] ?? []]);
        fa_api_ok($res);
    }

    if ($accion === 'crear_extra') {
        $res = fa_crear_extra($e, $c, (string)($_POST['nombre'] ?? ''));
        fa_bitacora('crear_extra', $e, $e . '/' . $res['c'], ['nombre' => $res['nombre']]);
        fa_api_ok(['extra' => $res]);
    }
    if ($accion === 'renombrar_extra') {
        $res = fa_renombrar_extra($e, $c, (string)($_POST['nombre'] ?? ''));
        fa_bitacora('renombrar_extra', $e, $e . '/' . $res['c'], ['nombre' => $res['nombre'], 'antes' => $c]);
        fa_api_ok(['extra' => $res]);
    }
    if ($accion === 'mover_extra') {
        $res = fa_mover_extra($e, $c, fa_api_c('destino_padre'));
        fa_bitacora('mover_extra', $e, $e . '/' . $res['c'], ['desde' => $c]);
        fa_api_ok(['extra' => $res]);
    }
    if ($accion === 'destinos_extra') {
        $meta = fa_extra($e, $c);
        if (!$meta) fa_api_err('Carpeta extra no encontrada.', 404);
        if (!fa_puede_gestionar_extra($meta, $id)) fa_api_err('Sólo quien creó la carpeta o el administrador pueden moverla.', 403);
        fa_api_ok(['destinos' => fa_destinos_extra($e, $c)]);
    }

    if ($accion === 'abrir_anio') {
        $anio = (int)($_POST['anio'] ?? 0);
        fa_abrir_anio_futuro($e, $anio);
        fa_bitacora('abrir_anio', $e, $e . '/2-contratos/' . $anio);
        fa_api_ok(['anio' => $anio]);
    }

    if ($accion === 'nota_nueva') {
        $n = fa_nota_agregar($e, (string)($_POST['texto'] ?? ''));
        fa_marcar_visto($id['correo'], $e);
        fa_bitacora('nota_nueva', $e, 'notas/' . $n['id'], ['texto' => mb_substr($n['texto'], 0, 120, 'UTF-8')]);
        fa_api_ok(['nota' => $n]);
    }
    if ($accion === 'nota_ocultar') {
        $n = fa_nota_ocultar($e, (string)($_POST['id'] ?? ''));
        fa_bitacora('nota_ocultar', $e, 'notas/' . $n['id']);
        fa_api_ok(['nota' => $n]);
    }

    if ($accion === 'restaurar') {
        if (!fa_puede_borrar($e)) fa_api_err('Sólo el administrador puede mandar a la papelera o restaurar.', 403);
        $ruta = fa_restaurar($e, (string)($_POST['marca'] ?? ''));
        fa_bitacora('restaurar', $e, $e . '/' . $ruta);
        fa_api_ok(['ruta' => $ruta]);
    }

    if ($accion === 'evento_nuevo' || $accion === 'evento_borrar') {
        if (!fa_puede_editar($e)) fa_api_err('Sólo el titular o el administrador pueden modificar esta empresa.', 403);
        $res = fa_con_candado(function () use ($accion, $e, $id) {
            $ev = fa_eventos();
            if ($accion === 'evento_borrar') {
                $eid = (string)($_POST['id'] ?? '');
                foreach ($ev as &$x) {
                    if ($x['id'] === $eid && $x['empresa'] === $e && empty($x['borrado'])) {
                        $x['borrado'] = ['por' => $id['correo'], 'fecha' => fa_ahora()->format('Y-m-d H:i:s')];
                        fa_guardar_eventos($ev);
                        return $x;
                    }
                }
                throw new InvalidArgumentException('Evento no encontrado.');
            }
            $fecha = (string)($_POST['fecha'] ?? '');
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
            if (!$d || $d->format('Y-m-d') !== $fecha) throw new InvalidArgumentException('Fecha inválida.');
            $tipo = (string)($_POST['tipo'] ?? 'otro');
            if (!isset(fa_tipos_evento()[$tipo])) $tipo = 'otro';
            $titulo = fa_limpiar_texto((string)($_POST['titulo'] ?? ''), 120);
            if ($titulo === '') $titulo = fa_tipos_evento()[$tipo];
            $nuevo = ['id' => bin2hex(random_bytes(6)), 'empresa' => $e, 'planta' => '', 'fecha' => $fecha, 'tipo' => $tipo,
                      'titulo' => $titulo, 'nota' => fa_limpiar_texto((string)($_POST['nota'] ?? ''), 300),
                      'creado_por' => $id['correo'], 'creado' => fa_ahora()->format('Y-m-d H:i:s')];
            $ev[] = $nuevo;
            fa_guardar_eventos($ev);
            return $nuevo;
        });
        fa_bitacora($accion, $e, 'eventos/' . $res['id'], ['fecha' => $res['fecha'], 'titulo' => $res['titulo']]);
        fa_api_ok(['evento' => $res]);
    }

    /* Trámites y checklist: titular o administrador */
    if (in_array($accion, ['crear_tramite', 'renombrar_tramite', 'checklist_marcar', 'subir', 'subir_parte', 'renombrar'], true) && !fa_puede_editar($e)) {
        $t = fa_titular($e);
        fa_api_err('Sólo ' . ($t ? ($t['nombre'] ?: $t['correo']) : 'el titular asignado') . ' o el administrador pueden modificar esta empresa.', 403);
    }

    if ($accion === 'crear_tramite') {
        $t = fa_crear_tramite($e, (int)($_POST['anio'] ?? 0), (string)($_POST['tipo'] ?? ''), (string)($_POST['nombre'] ?? ''));
        $tc = fa_tramite_c((int)$t['anio'], (string)$t['id']);
        fa_bitacora('crear_tramite', $e, $e . '/' . $tc, ['tipo' => $t['tipo'], 'nombre' => $t['nombre']]);
        fa_api_ok(['tramite' => $t, 'c' => $tc]);
    }

    if ($accion === 'renombrar_tramite' || $accion === 'checklist_marcar') {
        $n = fa_nodo($e, $c);
        if ($n['tipo'] !== 'tramite' && !($accion === 'checklist_marcar' && $n['tramite'])) fa_api_err('Abre un trámite.', 404);
        $anio = (int)$n['tramite']['anio']; $tid = (string)$n['tramite']['id'];
        if ($accion === 'renombrar_tramite') {
            $t = fa_renombrar_tramite($e, $anio, $tid, (string)($_POST['nombre'] ?? ''));
            fa_bitacora('renombrar_tramite', $e, $e . '/' . fa_tramite_c($anio, $tid), ['nombre' => $t['nombre']]);
            fa_api_ok(['tramite' => $t]);
        }
        $req = (string)($_POST['req'] ?? ''); $op = (string)($_POST['op'] ?? '');
        $doc = trim((string)($_POST['doc'] ?? ''), '/');
        $datos = ['nombre' => (string)($_POST['nombre'] ?? ''), 'correo' => (string)($_POST['correo'] ?? ''), 'telefono' => (string)($_POST['telefono'] ?? '')];
        $t = fa_checklist_marcar($e, $anio, $tid, $req, $op, $doc, $datos);
        fa_bitacora('checklist', $e, $e . '/' . fa_tramite_c($anio, $tid), ['req' => $req, 'op' => $op] + ($doc !== '' ? ['doc' => $doc] : []));
        fa_api_ok(['estado' => fa_checklist_estado(fa_empresa($e), $t)]);
    }

    /* Acciones sobre una carpeta de documentos */
    [$dir, $ctx] = fa_carpeta_archivos($e, $c);
    $nodo = $ctx['nodo'];
    /* Subir desde una fila del checklist: el documento queda asociado al requisito (sólo si la carpeta es la del requisito). */
    $reqSubida = (string)($_POST['req'] ?? '');
    /* El trámite sale de la carpeta o, si el requisito apunta a una sección de la empresa (p. ej. «4. RIT»), de «tc». */
    $tcSubida = trim((string)($_POST['tc'] ?? ''), '/');
    $asociarA = function (string $nombre) use ($e, $c, $nodo, $reqSubida, $tcSubida): bool {
        if ($reqSubida === '') return false;
        $tram = $nodo['tramite'];
        if (!$tram && $tcSubida !== '') {
            try { $nt = fa_nodo($e, $tcSubida); $tram = $nt['tipo'] === 'tramite' ? $nt['tramite'] : null; } catch (Throwable $ex) { $tram = null; }
        }
        if (!$tram) return false;
        $tc = fa_tramite_c((int)$tram['anio'], (string)$tram['id']);
        $cAqui = fa_c_alias_legacy($c);
        $cfg = fa_checklists()['tipos'][(string)$tram['tipo']]['requisitos'] ?? [];
        foreach ($cfg as $q) {
            if (($q['tipo'] ?? 'archivo') === 'contacto') continue;
            if ($q['id'] !== $reqSubida || fa_req_carpeta_c($tc, (string)$q['carpeta']) !== $cAqui) continue;
            fa_checklist_marcar($e, (int)$tram['anio'], (string)$tram['id'], $reqSubida, 'asociar', $cAqui . '/' . $nombre);
            return true;
        }
        return false;
    };

    if ($accion === 'subir' || $accion === 'subir_parte') @set_time_limit(600);
    if ($accion === 'subir') {
        $f = $_FILES['archivo'] ?? null;
        if (!is_array($f) || is_array($f['error'] ?? null)) fa_api_err('Manda un archivo a la vez.');
        $err = (int)$f['error'];
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) fa_api_err('El archivo es demasiado grande para el servidor.');
        if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) fa_api_err('No llegó el archivo (error ' . $err . ').');
        $ext = fa_validar_subida((string)$f['tmp_name'], (string)$f['name'], (int)$f['size']);
        $sha = (string)hash_file('sha256', (string)$f['tmp_name']);
        $bytesSubida = (int)filesize((string)$f['tmp_name']);
        $nombre = fa_con_candado(function () use ($dir, $f, $ext, $e, $sha, $bytesSubida) {
            $dup = fa_buscar_duplicado($e, $sha, $bytesSubida);
            if ($dup !== null) throw fa_error_duplicado($e, $dup);
            $n = fa_nombre_libre($dir, fa_nombre_seguro((string)$f['name'], $ext));
            if (!move_uploaded_file((string)$f['tmp_name'], $dir . '/' . $n)) throw new RuntimeException('No se pudo guardar el archivo.');
            chmod($dir . '/' . $n, 0640);
            fa_hash_registrar($e, fa_rel_empresa($e, $dir, $n), $dir . '/' . $n, $sha);
            return $n;
        });
        $asociado = $asociarA($nombre);
        fa_bitacora('subir', $e, $ctx['rel'] . '/' . $nombre, ['original' => fa_limpiar_texto((string)$f['name'], 200), 'bytes' => (int)$f['size']] + ($asociado ? ['requisito' => $reqSubida] : []));
        fa_api_ok(['nombre' => $nombre, 'asociado' => $asociado]);
    }

    if ($accion === 'subir_parte') {
        $f = $_FILES['parte'] ?? $_FILES['archivo'] ?? null;
        if (!is_array($f) || is_array($f['error'] ?? null)) fa_api_err('Manda una parte a la vez.');
        $err = (int)$f['error'];
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) fa_api_err('El archivo es demasiado grande para el servidor.');
        if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) fa_api_err('No llegó la parte (error ' . $err . ').');
        $sid = (string)($_POST['id'] ?? '');
        $nombreOrig = (string)($_POST['nombre'] ?? $f['name'] ?? 'archivo');
        $total = (int)($_POST['total'] ?? 0);
        $correo = (string)$id['correo'];
        $res = fa_con_candado(function () use ($dir, $ctx, $sid, $nombreOrig, $total, $f, $correo) {
            return fa_subida_parte($dir, $ctx['rel'], $sid, $nombreOrig, $total, (string)$f['tmp_name'], (int)filesize((string)$f['tmp_name']), $correo);
        });
        if (!empty($res['listo'])) {
            $res['asociado'] = $asociarA((string)$res['nombre']);
            fa_bitacora('subir', $e, $ctx['rel'] . '/' . $res['nombre'], ['original' => fa_limpiar_texto($nombreOrig, 200), 'bytes' => $total, 'por_partes' => true]
                + ($res['asociado'] ? ['requisito' => $reqSubida] : []));
        }
        fa_api_ok($res);
    }

    $archivo = (string)($_POST['archivo'] ?? '');
    if ($accion === 'borrar' && !fa_puede_borrar($e)) fa_api_err('Sólo el administrador puede mandar a la papelera o restaurar.', 403);
    if (!fa_archivo_valido_nombre($archivo) || !is_file($dir . '/' . $archivo)) fa_api_err('Archivo no encontrado.', 404);

    if ($accion === 'renombrar') {
        $ext = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));
        $nuevo = fa_con_candado(function () use ($dir, $archivo, $ext, $e, $c) {
            $n = fa_nombre_seguro((string)($_POST['nuevo'] ?? '') . '.' . $ext, $ext);
            if ($n === $archivo) return $n;
            if (file_exists($dir . '/' . $n)) throw new InvalidArgumentException('Ya hay un archivo con ese nombre.');
            if (!rename($dir . '/' . $archivo, $dir . '/' . $n)) throw new RuntimeException('No se pudo renombrar.');
            fa_checklist_reubicar_doc($e, $c . '/' . $archivo, $c . '/' . $n);
            return $n;
        });
        fa_bitacora('renombrar', $e, $ctx['rel'] . '/' . $nuevo, ['antes' => $archivo]);
        fa_api_ok(['nombre' => $nuevo]);
    }
    if ($accion === 'borrar') {
        if (!fa_puede_borrar($e)) fa_api_err('Sólo el administrador puede mandar a la papelera o restaurar.', 403);
        $marca = fa_con_candado(function () use ($dir, $archivo, $ctx) { return fa_a_papelera($dir, $archivo, $ctx); });
        fa_bitacora('papelera', $e, $ctx['rel'] . '/' . $archivo, ['papelera' => $marca]);
        fa_api_ok(['papelera' => $marca]);
    }
    fa_api_err('Acción no reconocida.', 404);
} catch (FaDuplicado $ex) {
    http_response_code(409);
    echo json_encode(['ok' => false, 'error' => $ex->getMessage(), 'duplicado' => $ex->donde], JSON_UNESCAPED_UNICODE);
    exit;
} catch (InvalidArgumentException $ex) {
    fa_api_err($ex->getMessage(), 400);
} catch (RuntimeException $ex) {
    /* Los RuntimeException de la lib con mensaje para el usuario son de permiso ("Sólo ..."). */
    $m = $ex->getMessage();
    if (strpos($m, 'Sólo ') === 0) fa_api_err($m, 403);
    error_log('fasim-archivo api: ' . $m);
    fa_api_err('Error interno. Intenta de nuevo.', 500);
} catch (Throwable $ex) {
    error_log('fasim-archivo api: ' . $ex->getMessage());
    fa_api_err('Error interno. Intenta de nuevo.', 500);
}
