<?php
declare(strict_types=1);
$lib = dirname(__DIR__, 3) . '/lib';
if (is_file($lib . '/bootstrap.php')) require_once $lib . '/bootstrap.php';
require_once $lib . '/banco_panel.php';

$f = [
    'q' => trim((string)($_GET['q'] ?? '')),
    'empresa' => trim((string)($_GET['empresa'] ?? '')),
    'sexo' => trim((string)($_GET['sexo'] ?? '')),
    'campana' => trim((string)($_GET['campana'] ?? '')),
];
$tel = preg_replace('/\D/', '', (string)($_GET['tel'] ?? ''));
try {
    $pdo = banco_pdo();
    $listo = banco_listo($pdo);
} catch (Throwable $e) {
    error_log('fasim-panel participantes: ' . $e->getMessage());
    $listo = false; $pdo = null;
}
if ($listo && ($_GET['csv'] ?? '') === '1') {
    $filas = [];
    foreach (banco_participantes($pdo, $f) as $r) {
        $filas[] = [$r['numero'], $r['nombre_completo'], $r['empresa'], $r['sexo'], $r['campana'], $r['numero_linea'],
            banco_local($r['fecha_registro']), $r['estado'], $r['contestadas'], $r['malas'], $r['alerta_riesgo'] ? 'sí' : '', $r['atencion'], $r['perfil_whatsapp'], banco_cierre_txt($r['cierre'] ?? null)];
    }
    banco_csv('participantes-encuesta.csv', ['telefono', 'nombre completo', 'empresa', 'sexo', 'campaña', 'línea', 'registro', 'estado',
        'contestadas', 'respuestas malas', 'alerta', 'atención', 'perfil WhatsApp', 'cierre'], $filas);
}

banco_layout_inicio('Participantes', 'Datos que dan los trabajadores al iniciar la encuesta', 'participantes');
if (!$listo) {
    echo '<section class="card"><h2>Aún no hay datos</h2><p class="desc">El banco de preguntas todavía no se activa en el bot.</p></section>';
    banco_layout_fin();
    exit;
}

if ($tel !== '') {
    $st = $pdo->prepare('SELECT p.*, COALESCE(p.wa_id, p.telefono) AS numero, e.estado, e.alerta_riesgo, e.atencion, e.nombre AS perfil_whatsapp FROM participantes p LEFT JOIN encuestas e ON e.telefono=p.telefono WHERE p.telefono=?');
    $st->execute([$tel]);
    $p = $st->fetch();
    $resp = banco_respuestas_de($pdo, $tel);
    $cierre = banco_cierre_de($pdo, $tel);
    echo '<p><a class="btn btn-ghost" href="/panel/participantes/">← Todos</a> <a class="btn btn-ghost" href="/panel/granja/">Abrir Granja</a></p>';
    if (!$p) {
        echo '<section class="card"><p class="desc">No hay datos de ese teléfono.</p></section>';
    } else { ?>
      <section class="card">
        <h2><?= fasim_panel_h($p['nombre_completo'] ?: '(sin nombre todavía)') ?></h2>
        <p class="desc">Tel. <a href="/panel/contactos/?wa=<?= fasim_panel_h($p['numero']) ?>"><?= fasim_panel_h(banco_fmt_tel((string)$p['numero'])) ?></a> · línea <?= fasim_panel_h($p['numero_linea'] ? banco_fmt_tel((string)$p['numero_linea']) : $p['phone_number_id']) ?> · <?= fasim_panel_h($p['empresa'] ?: 'sin empresa') ?> · <?= fasim_panel_h($p['sexo'] ?: 'sin sexo') ?> ·
          campaña <?= fasim_panel_h($p['campana']) ?> · registro <?= fasim_panel_h(banco_local($p['fecha_registro'])) ?> · estado <?= fasim_panel_h($p['estado']) ?>
          <?= $p['alerta_riesgo'] ? ' · <b class="alerta">⚠ alerta</b>' : '' ?> <?= $p['atencion'] ? '· atención: ' . fasim_panel_h($p['atencion']) : '' ?></p>
        <?php if ($cierre && ($cierre['resumen'] || $cierre['eleccion'])): ?>
        <div class="bk-cierre">
          <p><b>Cierre:</b> <?= fasim_panel_h(banco_cierre_txt($cierre['eleccion']) ?: ((int)$cierre['completada'] ? 'aún no elige' : 'sin terminar')) ?>
            <?= (int)$cierre['incumplimiento'] === 1 ? ' · <b class="alerta">señala incumplimiento</b>' : '' ?>
            <?= $cierre['resumen_via'] ? ' · resumen: ' . fasim_panel_h($cierre['resumen_via'] === 'ia' ? 'redactado por IA' : 'plantilla') : '' ?></p>
          <?php if ($cierre['resumen']): ?><details><summary>Mensaje de cierre que se le envió</summary><p class="pre"><?= fasim_panel_h($cierre['resumen']) ?></p></details><?php endif; ?>
        </div>
        <?php endif; ?>
        <table class="bk-table small"><thead><tr><th>#</th><th>Pregunta</th><th>Respuesta</th><th>Detalle</th><th>Vía</th><th>Tiempo</th><th>Enviada</th></tr></thead><tbody>
        <?php foreach ($resp as $r): ?>
          <tr class="<?= ((int)$r['dolor'] >= 2) ? 'mala' : '' ?>">
            <td><?= (int)$r['intento'] ?>.<?= (int)$r['posicion'] ?><?= $r['es_seguimiento'] ? 's' : '' ?><?= $r['extra'] ? ' +' : '' ?></td>
            <td><?= fasim_panel_h($r['pregunta_id']) ?> <?= fasim_panel_h($r['es_seguimiento'] ? '(seguimiento)' : (string)$r['texto']) ?></td>
            <td><?= $r['omitida'] ? '<i>omitida</i>' : ($r['respondida_en'] ? fasim_panel_h($r['opcion_titulo']) : '<i>sin respuesta</i>') ?></td>
            <td><?= fasim_panel_h($r['detalle']) ?></td>
            <td><?= fasim_panel_h($r['via']) ?></td>
            <td><?= banco_fmt_seg($r['segundos'] === null ? null : (float)$r['segundos']) ?></td>
            <td><?= fasim_panel_h(banco_local($r['enviada_en'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table>
      </section>
    <?php }
    banco_layout_fin();
    exit;
}

$lista = banco_participantes($pdo, $f);
$empresas = $pdo->query("SELECT DISTINCT empresa FROM participantes WHERE empresa IS NOT NULL ORDER BY empresa")->fetchAll(PDO::FETCH_COLUMN);
$sexos = ['Mujer', 'Hombre', 'Otro'];
$cuenta = ['Mujer' => 0, 'Hombre' => 0, 'Otro' => 0];
foreach ($lista as $r) { if (isset($cuenta[$r['sexo']])) $cuenta[$r['sexo']]++; }
$q = array_filter($f);
?>
<section class="bk-stats">
  <div class="stat accent"><p class="lbl">Participantes</p><p class="num"><?= count($lista) ?></p></div>
  <div class="stat"><p class="lbl">Mujeres</p><p class="num"><?= $cuenta['Mujer'] ?></p></div>
  <div class="stat"><p class="lbl">Hombres</p><p class="num"><?= $cuenta['Hombre'] ?></p></div>
  <div class="stat"><p class="lbl">Otro</p><p class="num"><?= $cuenta['Otro'] ?></p></div>
  <div class="stat"><p class="lbl">Empresas</p><p class="num"><?= count($empresas) ?></p></div>
</section>
<form class="bk-filters" method="get">
  <input type="search" name="q" value="<?= fasim_panel_h($f['q']) ?>" placeholder="Buscar nombre, empresa o teléfono">
  <select name="empresa"><option value="">Todas las empresas</option><?php foreach ($empresas as $e): ?><option <?= $e === $f['empresa'] ? 'selected' : '' ?>><?= fasim_panel_h($e) ?></option><?php endforeach; ?></select>
  <select name="sexo"><option value="">Todos</option><?php foreach ($sexos as $s): ?><option <?= $s === $f['sexo'] ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
  <button class="btn btn-rojo" type="submit">Filtrar</button>
  <a class="btn btn-ghost" href="?<?= fasim_panel_h(http_build_query(array_merge($q, ['csv' => '1']))) ?>">Descargar CSV</a>
</form>
<section class="card">
  <div class="bk-scroll">
  <table class="bk-table">
    <thead><tr><th>Nombre completo</th><th>Empresa</th><th>Sexo</th><th>Teléfono</th><th>Línea</th><th>Registro</th><th>Estado</th><th>Contestadas</th><th>Malas</th><th>Cierre</th><th></th></tr></thead>
    <tbody>
    <?php if (!$lista): ?><tr><td colspan="11" class="desc">Todavía no hay participantes.</td></tr><?php endif; ?>
    <?php foreach ($lista as $r): ?>
      <tr>
        <td><a href="?tel=<?= fasim_panel_h($r['telefono']) ?>"><?= fasim_panel_h($r['nombre_completo'] ?: '(pendiente)') ?></a><?= $r['alerta_riesgo'] ? ' <b class="alerta" title="Alerta">⚠</b>' : '' ?></td>
        <td><?= fasim_panel_h($r['empresa']) ?></td>
        <td><?= fasim_panel_h($r['sexo']) ?></td>
        <td><a href="/panel/contactos/?wa=<?= fasim_panel_h($r['numero']) ?>"><?= fasim_panel_h(banco_fmt_tel((string)$r['numero'])) ?></a></td>
        <td><?= fasim_panel_h($r['numero_linea'] ? banco_fmt_tel((string)$r['numero_linea']) : $r['phone_number_id']) ?></td>
        <td><?= fasim_panel_h(banco_local($r['fecha_registro'])) ?></td>
        <td><?= fasim_panel_h($r['estado']) ?><?= $r['atencion'] === 'por_tomar' ? ' <span class="tag">por tomar</span>' : '' ?></td>
        <td><?= (int)$r['contestadas'] ?></td>
        <td><?= (int)$r['malas'] ?></td>
        <td><?= fasim_panel_h(banco_cierre_txt($r['cierre'] ?? null)) ?></td>
        <td><a href="?tel=<?= fasim_panel_h($r['telefono']) ?>">Ver</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php banco_layout_fin();
