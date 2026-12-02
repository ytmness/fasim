<?php
/*
 * Pruebas de lib/archivo.php (estructura 3, pizarrón) sobre un almacén temporal. No toca producción.
 *   php lib-test.php [ruta/lib/archivo.php] [fecha Y-m-d]
 * Construye una empresa con la estructura anterior (a19a3a0: 3-ptu-rit, 4-minutas, 5-otros), la migra y revisa:
 * carpetas fijas, fusión recursiva sin pérdida, renombres por choque, rutas guardadas, «No aplica», papelera y permisos.
 */
declare(strict_types=1);
$D = sys_get_temp_dir() . '/fa-lib-test-' . getmypid();
@mkdir($D . '/docs', 0750, true);
define('FA_DIR', $D);
define('FA_CONF', $D . '/conf-prueba.txt');
define('FA_PRUEBAS', true);
define('FA_AHORA_PRUEBA', $argv[2] ?? '2026-12-02 15:00:00');
file_put_contents(FA_CONF, "admin | admin@fasim.com.mx | Admin Prueba\ntitular | zz-prueba-a19 | titular@fasim.com.mx | Titular Prueba\n");
require $argv[1] ?? dirname(__DIR__, 2) . '/lib/archivo.php';

$ok = 0; $mal = 0;
function como(string $c, string $via = 'zoho'): void { $GLOBALS['FA_ID_PRUEBA'] = ['correo' => $c, 'nombre' => strtok($c, '@'), 'via' => $via]; }
function t(string $nom, bool $cond, string $extra = ''): void { global $ok, $mal; if ($cond) { $ok++; echo "  ok  $nom\n"; } else { $mal++; echo "  MAL $nom $extra\n"; } }
function falla(string $nom, callable $f, string $esperado = ''): void {
    try { $f(); t($nom, false, '(no falló)'); }
    catch (Throwable $e) { t($nom, $esperado === '' || strpos($e->getMessage(), $esperado) !== false, '[' . get_class($e) . '] ' . $e->getMessage()); }
}
function w(string $p, string $s): void { @mkdir(dirname($p), 0750, true); file_put_contents($p, $s); }
function pdfp(string $t): string { return "%PDF-1.4\n% $t\n%%EOF\n"; }
function inventario(string $raiz, bool $soloDocs = false): array {
    $out = [];
    if (!is_dir($raiz)) return $out;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) continue;
        if ($soloDocs && (substr($f->getFilename(), -5) === '.json' || substr($f->getFilename(), -6) === '.jsonl' || $f->getFilename()[0] === '.')) continue;
        $out[] = hash_file('sha256', $f->getPathname());
    }
    sort($out);
    return $out;
}
function fila(array $st, string $id): array { foreach ($st['filas'] as $q) if ($q['id'] === $id) return $q; return []; }

$E = 'zz-prueba-a19';
$cur = (int)fa_ahora()->format('Y');
$B = "$D/docs/$E";

echo "== Fixture con la estructura de a19a3a0\n";
$tS = ['id' => 'revision-salarial', 'anio' => $cur, 'tipo' => 'revision-salarial', 'nombre' => 'Planta Norte', 'creado' => '2026-12-01 10:00:00',
       'checklist' => ['convenio' => ['doc' => "2-contratos/$cur/revision-salarial/contratos-convenios/Convenio.pdf", 'por' => 'x', 'fecha' => '2026-12-01 10:00:00'],
                       'toma-de-nota' => ['na' => true, 'por' => 'titular@fasim.com.mx', 'fecha' => '2026-12-01 10:00:00']]];
$tI = ['id' => 'contrato-inicial', 'anio' => $cur - 1, 'tipo' => 'contrato-inicial', 'nombre' => '', 'creado' => '2026-12-01 10:00:00', 'checklist' => []];
$tR = ['id' => 'reglamento-interior', 'anio' => $cur, 'tipo' => 'reglamento-interior', 'nombre' => '', 'creado' => '2026-12-01 10:00:00', 'checklist' => []];
fa_json_escribir("$D/estructura.json", ['version' => 2, 'empresas' => [
    ['slug' => $E, 'nombre' => 'ZZ Prueba A19', 'alias' => '', 'tramites' => [$tS, $tI, $tR], 'anios_extra' => [],
     'antecedentes_subs' => ['constancia-legitimacion', 'constancia-representatividad']],
]]);
foreach (['1-antecedentes/constancia-legitimacion', '1-antecedentes/constancia-representatividad', '3-ptu-rit/ptu', '3-ptu-rit/rit', '4-minutas', '5-otros'] as $d) @mkdir("$B/$d", 0750, true);
foreach ([$tS, $tI, $tR] as $t) foreach (array_keys(fa_tramite_subs()) as $s) @mkdir("$B/2-contratos/{$t['anio']}/{$t['id']}/$s", 0750, true);
w("$B/1-antecedentes/constancia-legitimacion/Legitimacion.pdf", pdfp('legit'));
w("$B/3-ptu-rit/ptu/PTU 2025.pdf", pdfp('ptu 2025'));
w("$B/3-ptu-rit/ptu/anexos/Anexo.pdf", pdfp('ptu anexo'));          // carpeta extra dentro de PTU
w("$B/3-ptu-rit/rit/RIT vigente.pdf", pdfp('rit'));
w("$B/3-ptu-rit/suelto-raiz/Raro.pdf", pdfp('suelto en raiz ptu-rit')); // extra en la raíz de «PTU y RIT»
w("$B/4-minutas/Minuta 1.pdf", pdfp('minuta 1'));
w("$B/5-otros/Satelite.pdf", pdfp('satelite'));
w("$B/5-otros/subcontratos/Sub.pdf", pdfp('subcontrato'));
$cc = "$B/2-contratos/$cur/revision-salarial/contratos-convenios";
w("$cc/Convenio.pdf", pdfp('convenio salarial'));
w("$cc/Tabulador.xlsx", 'PK fake xlsx');
w("$B/2-contratos/" . ($cur - 1) . "/contrato-inicial/contratos-convenios/CCT inicial firmado.pdf", pdfp('cct inicial'));
w("$B/2-contratos/$cur/reglamento-interior/contratos-convenios/Reglamento viejo.pdf", pdfp('reglamento en contratos'));
// Choques: ya existe 3-ptu (estructura muy vieja) con un archivo de mismo nombre y la misma subcarpeta
w("$B/3-ptu/PTU 2025.pdf", pdfp('ptu 2025 OTRA version'));
w("$B/3-ptu/anexos/Otro anexo.pdf", pdfp('otro anexo'));
fa_json_escribir("$D/extras.json", ['version' => 2, 'carpetas' => [
    ['e' => $E, 'c' => '3-ptu-rit/ptu/anexos', 'nombre' => 'Anexos', 'creador' => 'titular@fasim.com.mx', 'creador_nombre' => 'T', 'creado' => '2026-12-01 10:00:00'],
    ['e' => $E, 'c' => '3-ptu-rit/suelto-raiz', 'nombre' => 'Suelto raíz', 'creador' => 'titular@fasim.com.mx', 'creador_nombre' => 'T', 'creado' => '2026-12-01 10:00:00'],
    ['e' => $E, 'c' => '5-otros/subcontratos', 'nombre' => 'Subcontratos', 'creador' => 'titular@fasim.com.mx', 'creador_nombre' => 'T', 'creado' => '2026-12-01 10:00:00'],
]]);
fa_hash_cache_escribir($E, ['4-minutas/Minuta 1.pdf' => ['s' => 1, 'm' => 1, 'h' => 'x']]);
// Documento en la papelera con ruta vieja
w("$D/papelera/$E/20261201-100000-aaaaaa/Viejo otros.pdf", pdfp('viejo otros'));
fa_json_escribir("$D/papelera/$E/20261201-100000-aaaaaa/.meta.json", ['v' => 2, 'origen' => "$E/5-otros", 'c' => '5-otros', 'archivo' => 'Viejo otros.pdf',
    'borrado_por' => 'admin@fasim.com.mx', 'nombre' => 'Admin', 'fecha' => '2026-12-01 10:00:00']);
$antes = inventario("$D/docs");
$antesTodo = inventario($D, true);

echo "== Migración (estructura 3)\n";
como('consulta@fasim.com.mx');
t('detecta que hay que migrar', fa_secciones_desactualizadas($E));
fa_preparar_empresa($E);
t('ya no hay que migrar', !fa_secciones_desactualizadas($E));
t('marca estructura 3', (int)(fa_empresa($E)['estructura'] ?? 0) === 3);
t('5 secciones fijas, sin las viejas', array_keys(fa_secciones()) === ['1-antecedentes', '2-contratos', '3-ptu', '4-rit', '5-minutas']
    && !is_dir("$B/3-ptu-rit") && !is_dir("$B/4-minutas") && !is_dir("$B/5-otros") && is_dir("$B/3-ptu") && is_dir("$B/4-rit") && is_dir("$B/5-minutas"));
t('no se perdió ni un archivo (mismos contenidos en docs)', inventario("$D/docs") === $antes);
t('PTU fusionado: el existente se queda y el que llega se renombra', file_get_contents("$B/3-ptu/PTU 2025.pdf") === pdfp('ptu 2025 OTRA version')
    && file_get_contents("$B/3-ptu/PTU 2025 (2).pdf") === pdfp('ptu 2025'));
t('fusión recursiva de subcarpeta (anexos)', is_file("$B/3-ptu/anexos/Anexo.pdf") && is_file("$B/3-ptu/anexos/Otro anexo.pdf"));
t('RIT', is_file("$B/4-rit/RIT vigente.pdf"));
t('Minutas', is_file("$B/5-minutas/Minuta 1.pdf"));
t('Otros documentos → 5. Minutas y oficios › Otros documentos', is_file("$B/5-minutas/otros-documentos/Satelite.pdf") && is_file("$B/5-minutas/otros-documentos/subcontratos/Sub.pdf"));
t('suelto en la raíz de PTU y RIT queda visible en Por reubicar', is_file("$B/5-minutas/por-reubicar-ptu-rit/suelto-raiz/Raro.pdf"));
t('CCT: convenio suelto de la salarial → CCT salarial', is_file("$cc/cct-salarial/Convenio.pdf") && is_file("$cc/cct-salarial/Tabulador.xlsx") && !is_file("$cc/Convenio.pdf"));
t('CCT: contrato inicial → CCT inicial', is_file("$B/2-contratos/" . ($cur - 1) . "/contrato-inicial/contratos-convenios/cct-inicial/CCT inicial firmado.pdf"));
t('reglamento: se queda donde estaba (sin CCT)', is_file("$B/2-contratos/$cur/reglamento-interior/contratos-convenios/Reglamento viejo.pdf"));
foreach (['cct-inicial', 'cct-salarial', 'cct-integral'] as $k) t("trámite con $k", is_dir("$cc/$k"));
$exC = array_column(array_filter(fa_extras()['carpetas'], function ($x) use ($E) { return $x['e'] === $E; }), 'c');
sort($exC);
t('extras.json reubicado y con las carpetas de la migración', $exC === ['3-ptu/anexos', '5-minutas/otros-documentos', '5-minutas/otros-documentos/subcontratos', '5-minutas/por-reubicar-ptu-rit', '5-minutas/por-reubicar-ptu-rit/suelto-raiz'], json_encode($exC));
$tSm = fa_tramite(fa_empresa($E), $cur, 'revision-salarial');
t('vínculo requisito→documento sigue al archivo movido', ($tSm['checklist']['convenio']['doc'] ?? '') === "2-contratos/$cur/revision-salarial/contratos-convenios/cct-salarial/Convenio.pdf");
t('el «No aplica» ya marcado se conserva', !empty($tSm['checklist']['toma-de-nota']['na']));
t('caché de hashes reubicada', isset(fa_hash_cache_leer($E)['5-minutas/Minuta 1.pdf']));
t('papelera intacta', is_file("$D/papelera/$E/20261201-100000-aaaaaa/Viejo otros.pdf"));
$rep = glob("$D/migracion-v3/$E-*.json");
$log = $rep ? fa_json_leer($rep[0], []) : [];
t('reporte de migración guardado', $log && $log['movidos'] === 10 && count($log['renombres']) === 1, json_encode([$log['movidos'] ?? null, $log['renombres'] ?? null]));
$snap = inventario($D);
fa_preparar_empresa($E);
t('idempotente: segunda pasada no cambia nada', inventario($D) === $snap && count(glob("$D/migracion-v3/*.json")) === 1);
t('rutas viejas en enlaces', fa_nodo($E, '3-ptu-rit/ptu')['c'] === '3-ptu' && fa_nodo($E, '4-minutas')['c'] === '5-minutas'
    && fa_nodo($E, '5-otros/subcontratos')['c'] === '5-minutas/otros-documentos/subcontratos' && fa_nodo($E, '3-ptu-rit/rit')['c'] === '4-rit');

echo "== Requisitos → carpetas nuevas\n";
$req = function (string $tipo) { $o = []; foreach (fa_checklists()['tipos'][$tipo]['requisitos'] as $q) $o[$q['id']] = $q['carpeta']; return $o; };
$mI = $req('contrato-inicial'); $mS = $req('revision-salarial'); $mT = $req('revision-integral'); $mR = $req('reglamento-interior');
t('contrato inicial: 1-7 → documentos de consultas, evidencia → fotografías', $mI['csf'] === 'documentos-consulta' && $mI['ine-representante-legal'] === 'documentos-consulta' && $mI['evidencia-votaciones'] === 'fotografias' && count($mI) === 9);
t('salarial: convenio, tabuladores y antecedente → CCT salarial', $mS['convenio'] === 'contratos-convenios/cct-salarial' && $mS['tabulador-pdf'] === 'contratos-convenios/cct-salarial' && $mS['antecedente'] === 'contratos-convenios/cct-salarial' && $mS['toma-de-nota'] === 'constancia-representatividad' && $mS['resolucion-positiva'] === 'resoluciones-positivas');
t('integral: contrato, convenio y tabuladores → CCT integral', $mT['contrato-firmado'] === 'contratos-convenios/cct-integral' && $mT['convenio-firmado'] === 'contratos-convenios/cct-integral' && $mT['tabulador-excel'] === 'contratos-convenios/cct-integral' && $mT['evidencia-convocatoria'] === 'fotografias' && $mT['antecedente-resolucion'] === 'resoluciones-positivas' && count($mT) === 14);
t('reglamento (EJEMPLO) → 4. RIT', array_unique(array_values($mR)) === ['@4-rit']);
$st = fa_checklist_estado(fa_empresa($E), $tSm);
t('salarial: convenio sigue verde tras migrar', fila($st, 'convenio')['estado'] === 'verde');
t('salarial: tabulador rojo con aviso de documento sin asociar en CCT salarial', fila($st, 'tabulador-excel')['estado'] === 'rojo' && fila($st, 'tabulador-excel')['sin_asociar'] === 1);
t('carpeta_c del requisito', fila($st, 'tabulador-excel')['carpeta_c'] === "2-contratos/$cur/revision-salarial/contratos-convenios/cct-salarial");
$tRm = fa_tramite(fa_empresa($E), $cur, 'reglamento-interior');
$stR = fa_checklist_estado(fa_empresa($E), $tRm);
t('reglamento apunta a 4-rit y ve el documento sin asociar', fila($stR, 'reglamento-firmado')['carpeta_c'] === '4-rit' && fila($stR, 'reglamento-firmado')['sin_asociar'] === 1);
como('titular@fasim.com.mx');
fa_checklist_marcar($E, $cur, 'reglamento-interior', 'reglamento-firmado', 'asociar', '4-rit/RIT vigente.pdf');
$stR = fa_checklist_estado(fa_empresa($E), fa_tramite(fa_empresa($E), $cur, 'reglamento-interior'));
t('se asocia un documento de 4. RIT al reglamento', fila($stR, 'reglamento-firmado')['estado'] === 'verde');
falla('no se asocia un documento de otra sección', function () use ($E, $cur) { fa_checklist_marcar($E, $cur, 'reglamento-interior', 'reglamento-firmado', 'asociar', '3-ptu/PTU 2025.pdf'); }, 'Elige un documento');
$docs = array_column(fa_docs_tramite($E, $cur, 'reglamento-interior'), 0);
t('«Asociar…» del reglamento lista lo de 4. RIT', in_array('4-rit/RIT vigente.pdf', $docs, true));

echo "== Trámite nuevo\n";
$tn = fa_crear_tramite($E, $cur, 'revision-integral', 'Planta Sur');
$tcN = fa_tramite_c($cur, $tn['id']);
t('5 subcarpetas + 3 CCT', count(glob("$B/$tcN/*", GLOB_ONLYDIR)) === 5 && count(glob("$B/$tcN/contratos-convenios/*", GLOB_ONLYDIR)) === 3);
t('nodo CCT', fa_nodo($E, "$tcN/contratos-convenios/cct-integral")['tipo'] === 'tsub' && fa_nodo($E, "$tcN/contratos-convenios/cct-integral")['sub'] === 'contratos-convenios/cct-integral');
t('Documentos de consultas (nombre)', fa_tramite_subs()['documentos-consulta'] === 'Documentos de consultas');

echo "== «No aplica» (sólo admin; no cuenta en el avance)\n";
como('titular@fasim.com.mx');
falla('titular no marca No aplica en requisito', function () use ($E, $cur, $tn) { fa_checklist_marcar($E, $cur, $tn['id'], 'csf-apertura', 'na'); }, 'Sólo el administrador');
falla('titular no quita No aplica', function () use ($E, $cur) { fa_checklist_marcar($E, $cur, 'revision-salarial', 'toma-de-nota', 'aplica'); }, 'Sólo el administrador');
falla('titular no marca No aplica en carpeta', function () use ($E) { fa_pendiente_na($E, '1-antecedentes/constancia-representatividad', true); }, 'Sólo el administrador');
como('admin@fasim.com.mx');
$r0 = fa_resumen_empresa(fa_empresa($E));
$st0 = fa_checklist_estado(fa_empresa($E), fa_tramite(fa_empresa($E), $cur, $tn['id']));
fa_checklist_marcar($E, $cur, $tn['id'], 'csf-apertura', 'na');
$st1 = fa_checklist_estado(fa_empresa($E), fa_tramite(fa_empresa($E), $cur, $tn['id']));
t('requisito NA: gris, fuera de lo que aplica', fila($st1, 'csf-apertura')['estado'] === 'gris' && $st1['aplican'] === $st0['aplican'] - 1 && $st1['gris'] === $st0['gris'] + 1);
$r1 = fa_resumen_empresa(fa_empresa($E));
t('semáforo: total baja 1, listos igual', $r1['semaforo']['total'] === $r0['semaforo']['total'] - 1 && $r1['semaforo']['listos'] === $r0['semaforo']['listos']);
fa_checklist_marcar($E, $cur, $tn['id'], 'csf-apertura', 'aplica');
t('admin desmarca', fila(fa_checklist_estado(fa_empresa($E), fa_tramite(fa_empresa($E), $cur, $tn['id'])), 'csf-apertura')['estado'] === 'rojo');
// Ejemplo de Sergio: legitimación sí, representatividad no aplica
$a = fa_resumen_empresa(fa_empresa($E))['semaforo'];
fa_pendiente_na($E, '1-antecedentes/constancia-representatividad', true);
$b = fa_resumen_empresa(fa_empresa($E));
$rep2 = array_values(array_filter($b['antecedentes'], function ($x) { return $x['c'] === '1-antecedentes/constancia-representatividad'; }))[0];
t('representatividad NA: no baja el avance (sale del total)', $b['semaforo']['total'] === $a['total'] - 1 && $b['semaforo']['listos'] === $a['listos'] && !empty($rep2['na']), json_encode([$a, $b['semaforo']]));
t('NA guardado en la empresa con quién y cuándo', (fa_empresa($E)['no_aplica']['1-antecedentes/constancia-representatividad']['por'] ?? '') === 'admin@fasim.com.mx');
fa_pendiente_na($E, '4-rit', true);
t('RIT NA (carpeta general)', isset(fa_empresa($E)['no_aplica']['4-rit']));
fa_pendiente_na($E, '4-rit', false);
t('RIT se desmarca', !isset(fa_empresa($E)['no_aplica']['4-rit']));
falla('no se marca una carpeta que no cuenta', function () use ($E) { fa_pendiente_na($E, '2-contratos', true); }, 'no cuenta');

echo "== Eliminar carpetas creadas (papelera, restaurable)\n";
como('titular@fasim.com.mx');
$x = fa_crear_extra($E, '3-ptu', 'Borrame');
w("$B/{$x['c']}/Doc.pdf", pdfp('borrame'));
falla('titular no manda carpeta extra a la papelera', function () use ($E, $x) { fa_a_papelera_carpeta($E, $x['c']); }, 'Sólo');
como('admin@fasim.com.mx');
foreach (['3-ptu', '4-rit', '5-minutas', '1-antecedentes/constancia-legitimacion', "$tcN/contratos-convenios", "$tcN/contratos-convenios/cct-integral", "2-contratos/$cur"] as $fija) {
    falla("fija no se elimina: $fija", function () use ($E, $fija) { fa_a_papelera_carpeta($E, $fija); }, 'no se eliminan');
}
$m = fa_a_papelera_carpeta($E, $x['c']);
t('carpeta extra a la papelera (no borra)', !is_dir("$B/{$x['c']}") && is_file("$D/papelera/_carpetas/$m/docs/Doc.pdf") && !fa_extra($E, $x['c']));
fa_restaurar_carpeta($m);
t('se restaura con su documento', is_file("$B/{$x['c']}/Doc.pdf") && fa_extra($E, $x['c']));
$m2 = fa_a_papelera_carpeta($E, '5-minutas/otros-documentos');
t('la carpeta «Otros documentos» migrada también se puede eliminar', !is_dir("$B/5-minutas/otros-documentos") && is_file("$D/papelera/_carpetas/$m2/docs/Satelite.pdf"));
fa_restaurar_carpeta($m2);
t('y restaurar', is_file("$B/5-minutas/otros-documentos/subcontratos/Sub.pdf") && fa_extra($E, '5-minutas/otros-documentos/subcontratos'));

echo "== Papelera con rutas viejas\n";
$ruta = fa_restaurar($E, '20261201-100000-aaaaaa');
t('documento borrado de «Otros documentos» se restaura en 5. Minutas y oficios', $ruta === "$E/5-minutas/Viejo otros.pdf" && is_file("$B/5-minutas/Viejo otros.pdf"), $ruta);

echo "== Empresa nueva\n";
como('titular2@fasim.com.mx');
$en = fa_crear_empresa('ZZ Nueva Pizarron', '', ['constancia-legitimacion']);
$Bn = "$D/docs/{$en['slug']}";
t('empresa nueva con 5 secciones y estructura 3', is_dir("$Bn/3-ptu") && is_dir("$Bn/4-rit") && is_dir("$Bn/5-minutas") && !is_dir("$Bn/3-ptu-rit") && !is_dir("$Bn/5-otros") && (int)(fa_empresa($en['slug'])['estructura'] ?? 0) === 3);
t('empresa nueva no necesita migrar', !fa_secciones_desactualizadas($en['slug']));

echo "== PTU / RIT por empresa: «Aplica» / «No aplica» (oculta, no borra)\n";
$empX = fa_empresa($E);
t('por omisión PTU y RIT aplican (migradas con contenido)', fa_seccion_activa($empX, '3-ptu') && fa_seccion_activa($empX, '4-rit'));
$semAntes = fa_semaforo_empresa($empX);
$stR0 = fa_checklist_estado($empX, fa_tramite($empX, $cur, 'reglamento-interior'));
$reqRit = $stR0['verde'] + $stR0['rojo'];   // requisitos del reglamento que apuntan a «4. RIT»
$nPtuAntes = count(glob("$B/3-ptu/*") ?: []);
como('titular@fasim.com.mx');
falla('el titular no puede desactivar PTU', function () use ($E) { fa_pendiente_na($E, '3-ptu', true); }, 'administrador');
como('admin@fasim.com.mx');
fa_pendiente_na($E, '3-ptu', true);
fa_pendiente_na($E, '4-rit', true);
$empX = fa_empresa($E);
$raizX = fa_nodo($E, '', $empX);
$visibles = array_map(function ($h) { return $h[0]; }, fa_hijos_fijos($raizX));
t('PTU y RIT ocultas en la raíz de la empresa', !in_array('3-ptu', $visibles, true) && !in_array('4-rit', $visibles, true) && in_array('5-minutas', $visibles, true));
t('al ocultar no se borra nada (PTU conserva sus archivos)', count(glob("$B/3-ptu/*") ?: []) === $nPtuAntes && is_file("$B/4-rit/RIT vigente.pdf"));
t('enlace guardado a la sección oculta sigue abriendo', fa_nodo($E, '3-ptu', $empX)['c'] === '3-ptu');
$semNa = fa_semaforo_empresa($empX);
t('PTU y RIT (y los requisitos que apuntan a RIT) no cuentan en el avance', $reqRit === 3 && $semNa['total'] === $semAntes['total'] - 2 - $reqRit, $semAntes['total'] . ' → ' . $semNa['total']);
$stR = fa_checklist_estado($empX, fa_tramite($empX, $cur, 'reglamento-interior'));
t('requisitos del reglamento (carpeta RIT) quedan en gris y no cuentan', $stR['rojo'] === 0 && $stR['verde'] === 0 && $stR['gris'] === $stR['total'] && !empty($stR['filas'][0]['seccion_na']));
t('desactivada: no se pide crear la carpeta', !in_array('4-rit', fa_dirs_fijos($E, $empX), true) && !fa_secciones_desactualizadas($E));
t('«Mover…» no ofrece la sección oculta', !in_array('3-ptu', array_map(function ($x) { return $x[0]; }, fa_contenedores_extra($empX)), true));
// Reactivar: reaparece igual (y si la carpeta faltaba, se crea)
exec('mv ' . escapeshellarg("$B/4-rit") . ' ' . escapeshellarg("$D/rit-aparte"));
fa_pendiente_na($E, '3-ptu', false);
fa_pendiente_na($E, '4-rit', false);
t('al reactivar RIT sin carpeta, se crea', is_dir("$B/4-rit"));
@rmdir("$B/4-rit"); exec('mv ' . escapeshellarg("$D/rit-aparte") . ' ' . escapeshellarg("$B/4-rit"));
$empX = fa_empresa($E);
$visibles = array_map(function ($h) { return $h[0]; }, fa_hijos_fijos(fa_nodo($E, '', $empX)));
t('reactivadas: PTU y RIT reaparecen con su contenido', in_array('3-ptu', $visibles, true) && in_array('4-rit', $visibles, true) && count(glob("$B/3-ptu/*") ?: []) === $nPtuAntes);
t('reactivadas: el avance vuelve a contarlas', fa_semaforo_empresa($empX)['total'] === $semAntes['total']);
falla('quitar «No aplica» que no estaba marcado', function () use ($E) { fa_pendiente_na($E, '3-ptu', false); }, 'no estaba');

echo "== Editor de requisitos\n";
como('admin@fasim.com.mx');
$cfg = fa_checklists();
$tipos = []; foreach ($cfg['tipos'] as $k => $tp) $tipos[$k] = $tp['requisitos'];
$tipos['revision-salarial'][] = ['id' => '', 'nombre' => 'Lista de asistencia', 'carpeta' => 'contratos-convenios/cct-salarial', 'ejemplo' => false];
$tipos['reglamento-interior'][] = ['id' => '', 'nombre' => 'Algo raro', 'carpeta' => '../../etc', 'ejemplo' => true];
$res = fa_guardar_checklists($tipos);
$rs = $res['tipos']['revision-salarial']['requisitos'];
t('acepta carpeta CCT', end($rs)['carpeta'] === 'contratos-convenios/cct-salarial');
$rr = $res['tipos']['reglamento-interior']['requisitos'];
t('carpeta inválida → documentos de consultas', end($rr)['carpeta'] === 'documentos-consulta');
// checklists.json de la versión anterior se traduce
fa_json_escribir("$D/checklists.json", ['version' => 1, 'tipos' => ['revision-integral' => ['requisitos' => [['id' => 'contrato-firmado', 'nombre' => 'Contrato', 'carpeta' => 'contratos-convenios']]]]]);
t('checklists.json viejo: contratos-convenios → CCT del tipo', fa_checklists()['tipos']['revision-integral']['requisitos'][0]['carpeta'] === 'contratos-convenios/cct-integral');
@unlink("$D/checklists.json");

echo "== Nada se perdió en todo el recorrido\n";
$final = inventario($D, true);
$faltan = array_diff($antesTodo, $final);
t('todo documento original sigue existiendo (en docs o en la papelera)', !$faltan, count($faltan) . ' faltan');

echo "RESUMEN ok=$ok mal=$mal\n";
exec('rm -rf ' . escapeshellarg($D));
exit($mal ? 1 : 0);
