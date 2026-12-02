<?php
declare(strict_types=1);
$lib = dirname(__DIR__, 3) . '/lib';
if (is_file($lib . '/bootstrap.php')) require_once $lib . '/bootstrap.php';
require_once $lib . '/banco_panel.php';

$f = [
    'q' => trim((string)($_GET['q'] ?? '')),
    'empresa' => trim((string)($_GET['empresa'] ?? '')),
    'estado' => trim((string)($_GET['estado'] ?? '')),
];
$wa = preg_replace('/\D/', '', (string)($_GET['wa'] ?? ''));
try {
    $pdo = banco_pdo();
    $listo = banco_tabla($pdo, 'contactos') && banco_tabla($pdo, 'chats') && banco_tabla($pdo, 'intentos');
} catch (Throwable $e) {
    error_log('fasim-panel contactos: ' . $e->getMessage());
    $listo = false; $pdo = null;
}
if ($listo && ($_GET['csv'] ?? '') === '1') {
    $filas = [];
    foreach (banco_contactos($pdo, $f) as $r) {
        $filas[] = [$r['wa_id'], $r['nombre_completo'], $r['empresa'], $r['sexo'], $r['perfil_whatsapp'],
            implode(' | ', array_map('banco_linea_txt', $r['lineas'])), (int)$r['n_lineas'], (int)$r['n_hablo'], (int)$r['plantillas'],
            banco_local($r['primera']), banco_local($r['ultima']), (int)$r['completadas'] > 0 ? 'sí' : 'no', (int)$r['completadas'], $r['origen']];
    }
    banco_csv('contactos-encuesta.csv', ['número', 'nombre completo', 'empresa', 'sexo', 'perfil WhatsApp', 'líneas', 'líneas en total',
        'líneas con las que habló', 'plantillas enviadas', 'primera fecha', 'última fecha', 'completó', 'veces completada', 'origen'], $filas);
}

banco_layout_inicio('Contactos', 'Todas las personas a las que les escribimos o que nos escribieron, por número', 'contactos');
if (!$listo) {
    echo '<section class="card"><h2>Aún no hay datos</h2><p class="desc">La base de contactos se crea cuando el bot con el parche nuevo arranca.</p></section>';
    banco_layout_fin();
    exit;
}

if ($wa !== '') {
    $st = $pdo->prepare('SELECT * FROM contactos WHERE wa_id=?');
    $st->execute([$wa]);
    $c = $st->fetch();
    $st = $pdo->prepare("SELECT h.*, e.estado, e.atencion, e.alerta_riesgo, p.nombre_completo AS p_nombre, p.empresa AS p_empresa, p.sexo AS p_sexo,
                           (SELECT COUNT(*) FROM intentos i WHERE i.clave=h.clave AND i.completada=1) AS banco_completadas,
                           (SELECT COUNT(*) FROM intentos i WHERE i.clave=h.clave) AS banco_intentos,
                           " . banco_sql_eleccion($pdo, 'i.clave=h.clave') . " AS cierre
                         FROM chats h LEFT JOIN encuestas e ON e.telefono=h.clave LEFT JOIN participantes p ON p.telefono=h.clave
                         WHERE h.wa_id=? ORDER BY h.creado");
    $st->execute([$wa]);
    $chats = $st->fetchAll();
    echo '<p><a class="btn btn-ghost" href="/panel/contactos/">← Todos</a> <a class="btn btn-ghost" href="/panel/granja/">Abrir Granja</a></p>';
    if (!$c && !$chats) {
        echo '<section class="card"><p class="desc">No hay datos de ese número.</p></section>';
    } else { ?>
      <section class="card">
        <h2><?= fasim_panel_h(($c['nombre_completo'] ?? '') ?: (($c['perfil_whatsapp'] ?? '') ?: '(sin nombre)')) ?></h2>
        <p class="desc"><?= fasim_panel_h(banco_fmt_tel($wa)) ?> · <?= fasim_panel_h(($c['empresa'] ?? '') ?: 'sin empresa') ?> · <?= fasim_panel_h(($c['sexo'] ?? '') ?: 'sin sexo') ?>
          <?= !empty($c['perfil_whatsapp']) ? '· perfil WhatsApp: ' . fasim_panel_h($c['perfil_whatsapp']) : '' ?></p>
        <p class="desc">Cada línea es una conversación aparte: el bot no usa en una línea lo que la persona dijo en otra.</p>
        <div class="bk-scroll"><table class="bk-table small">
          <thead><tr><th>Línea</th><th>Origen</th><th>Desde</th><th>Último entrante</th><th>Último saliente</th><th>Plantillas</th><th>Estado</th><th>Datos dados en esa línea</th><th>Banco</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($chats as $h): ?>
            <tr>
              <td><?= fasim_panel_h($h['numero_linea'] ? banco_fmt_tel((string)$h['numero_linea']) : $h['phone_number_id']) ?></td>
              <td><?= fasim_panel_h($h['origen']) ?></td>
              <td><?= fasim_panel_h(banco_local($h['creado'])) ?></td>
              <td><?= fasim_panel_h(banco_local($h['ultimo_in'])) ?: '<i>no ha contestado</i>' ?></td>
              <td><?= fasim_panel_h(banco_local($h['ultimo_out'])) ?></td>
              <td><?= (int)$h['plantillas'] ?></td>
              <td><?= fasim_panel_h($h['estado'] ?: '—') ?><?= $h['alerta_riesgo'] ? ' <b class="alerta">⚠</b>' : '' ?></td>
              <td><?= fasim_panel_h(implode(' · ', array_filter([$h['p_nombre'], $h['p_empresa'], $h['p_sexo']]))) ?></td>
              <td><?= (int)$h['banco_completadas'] ?> de <?= (int)$h['banco_intentos'] ?><?= !empty($h['cierre']) ? '<br><span class="tag">' . fasim_panel_h(banco_cierre_txt($h['cierre'])) . '</span>' : '' ?></td>
              <td><?php if ($h['p_nombre'] !== null || (int)$h['banco_intentos'] > 0): ?><a href="/panel/participantes/?tel=<?= fasim_panel_h($h['clave']) ?>">Respuestas</a><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      </section>
    <?php }
    banco_layout_fin();
    exit;
}

$lista = banco_contactos($pdo, $f);
$empresas = $pdo->query("SELECT DISTINCT empresa FROM contactos WHERE empresa IS NOT NULL AND empresa<>'' ORDER BY empresa")->fetchAll(PDO::FETCH_COLUMN);
$tot = count($lista);
$conDatos = count(array_filter($lista, function ($r) { return (string)$r['nombre_completo'] !== ''; }));
$compl = count(array_filter($lista, function ($r) { return (int)$r['completadas'] > 0; }));
$sinResp = count(array_filter($lista, function ($r) { return (int)$r['n_hablo'] === 0; }));
$q = array_filter($f, function ($v) { return $v !== ''; });
?>
<section class="bk-stats">
  <div class="stat accent"><p class="lbl">Contactos</p><p class="num"><?= $tot ?></p></div>
  <div class="stat"><p class="lbl">Con nombre</p><p class="num"><?= $conDatos ?></p></div>
  <div class="stat"><p class="lbl">Completaron</p><p class="num"><?= $compl ?></p></div>
  <div class="stat"><p class="lbl">Sin contestar (solo plantilla)</p><p class="num"><?= $sinResp ?></p></div>
</section>
<form class="bk-filters" method="get">
  <input type="search" name="q" value="<?= fasim_panel_h($f['q']) ?>" placeholder="Buscar número, nombre, empresa o línea">
  <select name="empresa"><option value="">Todas las empresas</option><?php foreach ($empresas as $e): ?><option <?= $e === $f['empresa'] ? 'selected' : '' ?>><?= fasim_panel_h($e) ?></option><?php endforeach; ?></select>
  <select name="estado">
    <option value="">Todos</option>
    <option value="completo" <?= $f['estado'] === 'completo' ? 'selected' : '' ?>>Completaron</option>
    <option value="sin_contestar" <?= $f['estado'] === 'sin_contestar' ? 'selected' : '' ?>>No han contestado</option>
  </select>
  <button class="btn btn-rojo" type="submit">Filtrar</button>
  <a class="btn btn-ghost" href="?<?= fasim_panel_h(http_build_query(array_merge($q, ['csv' => '1']))) ?>">Descargar CSV</a>
</form>
<section class="card">
  <div class="bk-scroll">
  <table class="bk-table">
    <thead><tr><th>Número</th><th>Nombre completo</th><th>Empresa</th><th>Sexo</th><th>Líneas</th><th>Primera</th><th>Última</th><th>Completó</th><th>Cierre</th><th></th></tr></thead>
    <tbody>
    <?php if (!$lista): ?><tr><td colspan="10" class="desc">Todavía no hay contactos.</td></tr><?php endif; ?>
    <?php foreach ($lista as $r): ?>
      <tr>
        <td><a href="?wa=<?= fasim_panel_h($r['wa_id']) ?>"><?= fasim_panel_h(banco_fmt_tel($r['wa_id'])) ?></a></td>
        <td><?= fasim_panel_h($r['nombre_completo']) ?><?= (!$r['nombre_completo'] && $r['perfil_whatsapp']) ? '<br><span class="tema">' . fasim_panel_h('perfil: ' . $r['perfil_whatsapp']) . '</span>' : '' ?></td>
        <td><?= fasim_panel_h($r['empresa']) ?></td>
        <td><?= fasim_panel_h($r['sexo']) ?></td>
        <td class="lin"><?php foreach ($r['lineas'] as $l): ?><div><?= fasim_panel_h(banco_linea_txt($l)) ?></div><?php endforeach; ?></td>
        <td><?= fasim_panel_h(banco_local($r['primera'])) ?></td>
        <td><?= fasim_panel_h(banco_local($r['ultima'])) ?></td>
        <td><?= (int)$r['completadas'] > 0 ? 'Sí · ' . (int)$r['completadas'] . ((int)$r['completadas'] === 1 ? ' vez' : ' veces') : 'No' ?></td>
        <td><?= fasim_panel_h(banco_cierre_txt($r['cierre'] ?? null)) ?></td>
        <td><a href="?wa=<?= fasim_panel_h($r['wa_id']) ?>">Ver</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php banco_layout_fin();
