<?php
declare(strict_types=1);
$lib = dirname(__DIR__, 3) . '/lib';
if (is_file($lib . '/bootstrap.php')) require_once $lib . '/bootstrap.php';
require_once $lib . '/banco_panel.php';

$f = [
    'campana' => trim((string)($_GET['campana'] ?? '')),
    'desde' => trim((string)($_GET['desde'] ?? '')),
    'hasta' => trim((string)($_GET['hasta'] ?? '')),
    'linea' => trim((string)($_GET['linea'] ?? '')),
    'extras' => !empty($_GET['extras']),
];
try {
    $pdo = banco_pdo();
    $listo = banco_listo($pdo);
} catch (Throwable $e) {
    error_log('fasim-panel preguntas: ' . $e->getMessage());
    $listo = false; $pdo = null;
}

if ($listo && ($_GET['csv'] ?? '') === 'metricas') {
    $m = banco_metricas($pdo, $f);
    $filas = [];
    foreach ($m['rows'] as $r) {
        $filas[] = [$r['id'], $r['tema'], $r['texto'], $r['activa'] ? 'sí' : 'no', $r['enviadas'], $r['respondidas'], $r['omitidas'],
            $r['abandonadas'], $r['esperando'], banco_fmt_pct($r['tasa_respuesta']), banco_fmt_pct($r['abandono']),
            banco_fmt_pct($r['uso_detalle']), $r['mediana_seg'], banco_fmt_pct($r['arde']), banco_fmt_pct($r['dolor_1o2']),
            banco_fmt_pct($r['pidio_asesor']), $r['posicion_prom'], $r['enganche'] === null ? '' : round($r['enganche'], 3),
            $r['puntaje'] === null ? '' : round($r['puntaje'], 3), $r['ganadora'] ? 'sí' : ''];
    }
    banco_csv('preguntas-metricas.csv', ['id', 'tema', 'pregunta', 'activa', 'enviadas', 'respondidas', 'omitidas', 'abandonadas', 'esperando',
        '% respuesta', '% abandono', '% detalle', 'mediana seg', '% arde', '% dolor (regular o mal)', '% pidió asesor', 'posición prom.',
        'enganche', 'puntaje', 'ganadora sugerida'], $filas);
}
if ($listo && ($_GET['csv'] ?? '') === 'respuestas') {
    $p = []; $where = banco_where(array_merge($f, ['extras' => true]), $p);
    $st = $pdo->prepare("SELECT r.*, pa.nombre_completo, pa.empresa, pa.sexo FROM respuestas r LEFT JOIN participantes pa ON pa.telefono=r.telefono WHERE $where ORDER BY r.id");
    $st->execute($p);
    $filas = [];
    foreach ($st as $r) {
        $filas[] = [$r['id'], ($r['wa_id'] ?: $r['telefono']), $r['nombre_completo'], $r['empresa'], $r['sexo'], $r['campana'], $r['intento'], $r['posicion'],
            $r['pregunta_id'], $r['tema'], $r['es_seguimiento'], $r['extra'], banco_local($r['enviada_en']), banco_local($r['entregado_en']),
            banco_local($r['leido_en']), banco_local($r['respondida_en']), $r['opcion_id'], $r['opcion_titulo'], $r['dolor'], $r['via'],
            $r['detalle'], $r['omitida'], $r['segundos'], $r['pidio_asesor_despues']];
    }
    banco_csv('respuestas-encuesta.csv', ['id', 'telefono', 'nombre', 'empresa', 'sexo', 'campaña', 'intento', 'posicion', 'pregunta', 'tema',
        'seguimiento', 'extra', 'enviada', 'entregada', 'leida', 'respondida', 'opcion_id', 'opcion', 'dolor', 'via', 'detalle', 'omitida',
        'segundos', 'pidio_asesor_despues'], $filas);
}

banco_layout_inicio('Preguntas', 'Banco de preguntas de la encuesta: enganche y "las que arden"', 'preguntas');
if (!$listo) {
    echo '<section class="card"><h2>Aún no hay datos</h2><p class="desc">El banco de preguntas todavía no se activa en el bot o no hay respuestas guardadas.</p></section>';
    banco_layout_fin();
    exit;
}
$m = banco_metricas($pdo, $f);
$rows = $m['rows'];
$dist = banco_distribucion($pdo, $f);
$distS = banco_distribucion($pdo, $f, true);
$det = banco_detalles($pdo, $f);
$pos = banco_por_posicion($pdo, $f);
$res = banco_resumen($pdo, $f);
$preg = banco_preguntas($pdo);
$cfg = banco_config($pdo);
$campanas = banco_campanas($pdo);
$orden = (string)($_GET['orden'] ?? 'puntaje');
$validos = ['puntaje', 'enganche', 'arde', 'tasa_respuesta', 'abandono', 'uso_detalle', 'enviadas', 'id'];
if (!in_array($orden, $validos, true)) $orden = 'puntaje';
uasort($rows, function ($a, $b) use ($orden) {
    if ($orden === 'id') return strcmp($a['id'], $b['id']);
    $x = $a[$orden]; $y = $b[$orden];
    if ($x === $y) return strcmp($a['id'], $b['id']);
    if ($x === null) return 1;
    if ($y === null) return -1;
    return ($orden === 'abandono') ? ($x <=> $y) : ($y <=> $x);
});
$qs = function (array $extra) use ($f) {
    $b = array_filter(['campana' => $f['campana'], 'desde' => $f['desde'], 'hasta' => $f['hasta'], 'linea' => $f['linea'], 'extras' => $f['extras'] ? '1' : '']);
    return '?' . http_build_query(array_merge($b, $extra));
};
?>
<section class="bk-stats">
  <div class="stat accent"><p class="lbl">Participantes</p><p class="num"><?= (int)$res['participantes'] ?></p></div>
  <div class="stat"><p class="lbl">Encuestas iniciadas</p><p class="num"><?= (int)($res['encuestas'] ?? 0) ?></p></div>
  <div class="stat"><p class="lbl">Completadas</p><p class="num"><?= (int)$res['completadas'] ?></p></div>
  <div class="stat"><p class="lbl">Preguntas enviadas</p><p class="num"><?= (int)($res['enviadas'] ?? 0) ?></p></div>
  <div class="stat"><p class="lbl">Respondidas</p><p class="num"><?= (int)($res['respondidas'] ?? 0) ?></p></div>
</section>

<?php $top = banco_mas_respondidas($rows, 10); $ci = banco_cierres($pdo); ?>
<section class="card" id="mas-respondidas">
  <h2>Las más respondidas</h2>
  <p class="desc">Preguntas con más respuestas (con los filtros de abajo). % resp. = respondidas entre las que ya se cerraron (contestó, la saltó o pasaron 24 h).</p>
  <?= banco_html_mas_respondidas($top) ?>
  <?php if ($ci['completadas'] > 0): ?>
  <p class="desc" style="margin-top:10px"><b>Cierre</b> de <?= (int)$ci['completadas'] ?> encuestas completas: asesor <?= (int)$ci['asesor'] ?> · grupo <?= (int)$ci['grupo'] ?> · ahora no <?= (int)$ci['ahora_no'] ?> · sin elegir <?= (int)$ci['sin_elegir'] ?> · con incumplimiento <?= (int)$ci['incumplimiento'] ?></p>
  <?php endif; ?>
</section>

<form class="bk-filters" method="get">
  <select name="campana"><option value="">Todas las campañas</option>
    <?php foreach ($campanas as $c): ?><option <?= $c === $f['campana'] ? 'selected' : '' ?>><?= fasim_panel_h($c) ?></option><?php endforeach; ?>
  </select>
  <label>Desde <input type="date" name="desde" value="<?= fasim_panel_h($f['desde']) ?>"></label>
  <label>Hasta <input type="date" name="hasta" value="<?= fasim_panel_h($f['hasta']) ?>"></label>
  <label class="ck"><input type="checkbox" name="extras" value="1" <?= $f['extras'] ? 'checked' : '' ?>> Incluir preguntas extra</label>
  <input type="hidden" name="orden" value="<?= fasim_panel_h($orden) ?>">
  <button class="btn btn-rojo" type="submit">Filtrar</button>
  <a class="btn btn-ghost" href="<?= fasim_panel_h($qs(['csv' => 'metricas'])) ?>">CSV métricas</a>
  <a class="btn btn-ghost" href="<?= fasim_panel_h($qs(['csv' => 'respuestas'])) ?>">CSV respuestas</a>
</form>

<section class="card">
  <p class="desc">
    <b>Enganche</b> = % respuesta × (1 − % abandono) + 0.1 × % detalle. <b>Arde</b> = % que eligió la opción más negativa.
    <b>Ganadora sugerida</b> ★ = las 6 con mejor promedio de enganche y arde, con al menos <?= (int)$m['min_resp'] ?> respuestas y máx. 2 por tema.
    Abandono = se mandó, no contestó y ya pasaron 24 h. Modo del bot: <b><?= fasim_panel_h((string)($cfg['modo'] ?? '?')) ?></b> ·
    preguntas por persona: <b><?= fasim_panel_h((string)($cfg['n_preguntas'] ?? '?')) ?></b>.
  </p>
  <div class="bk-scroll">
  <table class="bk-table">
    <thead><tr>
      <?php
      $cols = [['id', 'Pregunta'], ['enviadas', 'Enviadas'], ['tasa_respuesta', '% resp.'], ['abandono', '% aband.'], ['uso_detalle', '% detalle'],
               [null, 'Tiempo med.'], ['arde', '% arde'], [null, '% asesor'], [null, 'Pos.'], ['enganche', 'Enganche'], ['puntaje', 'Puntaje']];
      foreach ($cols as $c) {
          if ($c[0] === null) { echo '<th>' . fasim_panel_h($c[1]) . '</th>'; continue; }
          echo '<th><a href="' . fasim_panel_h($qs(['orden' => $c[0]])) . '"' . ($orden === $c[0] ? ' class="on"' : '') . '>' . fasim_panel_h($c[1]) . '</a></th>';
      }
      ?>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $q = $preg[$r['id']]; ?>
      <tr class="<?= $r['ganadora'] ? 'win' : '' ?><?= $r['activa'] ? '' : ' off' ?>">
        <td class="q">
          <details>
            <summary><b><?= $r['ganadora'] ? '★ ' : '' ?><?= fasim_panel_h($r['id']) ?></b> · <span class="tema"><?= fasim_panel_h($r['tema']) ?></span><?= $r['activa'] ? '' : ' <span class="tag">apagada</span>' ?><br><?= fasim_panel_h($r['texto']) ?></summary>
            <div class="dist">
              <?php
              $tot = 0; foreach (($dist[$r['id']] ?? []) as $d) $tot += (int)$d['n'];
              foreach ($q['opciones'] as $o):
                  $n = (int)($dist[$r['id']][$o['id']]['n'] ?? 0); $w = $tot ? round(100 * $n / $tot) : 0; ?>
                <div class="bar"><span class="lbl"><?= fasim_panel_h($o['titulo']) ?></span><span class="track"><span class="fill d<?= (int)($o['dolor'] ?? 9) ?>" style="width:<?= $w ?>%"></span></span><span class="n"><?= $n ?> (<?= $w ?>%)</span></div>
              <?php endforeach; ?>
              <?php if ($q['seguimiento']): $ds = $distS[$r['id'] . '.s'] ?? []; $ts = 0; foreach ($ds as $d) $ts += (int)$d['n']; ?>
                <p class="mini">Seguimiento: <?= fasim_panel_h($q['seguimiento']['texto']) ?></p>
                <?php foreach ($q['seguimiento']['opciones'] as $o): $n = (int)($ds[$o['id']]['n'] ?? 0); $w = $ts ? round(100 * $n / $ts) : 0; ?>
                  <div class="bar"><span class="lbl"><?= fasim_panel_h($o['titulo']) ?></span><span class="track"><span class="fill s" style="width:<?= $w ?>%"></span></span><span class="n"><?= $n ?> (<?= $w ?>%)</span></div>
                <?php endforeach; ?>
              <?php endif; ?>
              <?php if (!empty($det[$r['id']])): ?>
                <p class="mini">Detalles escritos (últimos):</p>
                <ul class="dets"><?php foreach ($det[$r['id']] as $d): ?><li><span class="op"><?= fasim_panel_h($d['opcion_titulo']) ?></span> <?= fasim_panel_h($d['detalle']) ?> <a class="tel" href="/panel/participantes/?tel=<?= fasim_panel_h($d['telefono']) ?>">ver</a></li><?php endforeach; ?></ul>
              <?php endif; ?>
              <p class="mini">Omitidas: <?= $r['omitidas'] ?> · Sin respuesta (&gt;24 h): <?= $r['abandonadas'] ?> · Esperando (&lt;24 h): <?= $r['esperando'] ?> · Leídas: <?= banco_fmt_pct($r['leidas']) ?> · Tiempo desde leído: <?= banco_fmt_seg($r['mediana_seg_leido']) ?></p>
            </div>
          </details>
        </td>
        <td><?= $r['enviadas'] ?></td>
        <td><?= banco_fmt_pct($r['tasa_respuesta']) ?></td>
        <td><?= banco_fmt_pct($r['abandono']) ?></td>
        <td><?= banco_fmt_pct($r['uso_detalle']) ?></td>
        <td><?= banco_fmt_seg($r['mediana_seg']) ?></td>
        <td><?= banco_fmt_pct($r['arde']) ?></td>
        <td><?= banco_fmt_pct($r['pidio_asesor']) ?></td>
        <td><?= $r['posicion_prom'] === null ? '–' : fasim_panel_h((string)$r['posicion_prom']) ?></td>
        <td><?= $r['enganche'] === null ? '–' : (string)round($r['enganche'] * 100) ?></td>
        <td><?= $r['puntaje'] === null ? '–' : (string)round($r['puntaje'] * 100) ?><?= $r['elegible'] ? '' : ' <span class="tag" title="Menos de ' . (int)$m['min_resp'] . ' respuestas">pocas</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>

<section class="card">
  <h2>Abandono por posición</h2>
  <p class="desc">Para ver si la gente se cansa conforme avanzan las preguntas (el orden es al azar).</p>
  <table class="bk-table small"><thead><tr><th>Posición</th><th>Enviadas</th><th>Respondidas</th><th>Sin respuesta &gt;24 h</th></tr></thead><tbody>
  <?php foreach ($pos as $p): ?><tr><td><?= (int)$p['posicion'] ?></td><td><?= (int)$p['enviadas'] ?></td><td><?= (int)$p['respondidas'] ?></td><td><?= (int)$p['abandonadas'] ?></td></tr><?php endforeach; ?>
  </tbody></table>
</section>
<?php banco_layout_fin();
