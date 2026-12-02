<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/lib/bootstrap.php';
require_once dirname(__DIR__, 2) . '/lib/sidebar.php';
require_once dirname(__DIR__, 2) . '/lib/stats.php';
require_once dirname(__DIR__, 2) . '/lib/granja.php';
require_once dirname(__DIR__, 2) . '/lib/becas.php';
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
$voto = fasim_panel_votacion_stats();
$conf = fasim_panel_confirmaciones_stats();
$granja = null;
try { $granja = fasim_granja_counts(fasim_granja_pdo()); } catch (Throwable $e) { error_log('fasim-panel granja: ' . $e->getMessage()); }
$becas = null;
try { $becas = fasim_becas_panel_counts(fasim_becas_panel_pdo()); } catch (Throwable $e) { error_log('fasim-panel becas: ' . $e->getMessage()); }
$now = fasim_panel_now();
?><!DOCTYPE html>
<html lang="es-MX">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Panel FASIM</title>
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="/panel/assets/panel.css?v=20261124s">
</head>
<body>
<?php fasim_panel_shell_open('dash'); ?>
<header class="topbar">
      <button type="button" class="menu-toggle" id="menuBtn" aria-label="Abrir menú">☰</button>
      <div>
        <h1>Panel FASIM</h1>
        <p class="sub">Sistema interno · accesos rápidos</p>
      </div>
      <div class="spacer"></div>
      <a class="btn btn-ghost" href="https://fasim.com.mx/" target="_blank" rel="noopener">Sitio público</a>
    </header>
    <main class="content">
      <div class="grid">
        <article class="card">
          <div class="eyebrow">Fin de año</div>
          <h2>Votación de regalo</h2>
          <p class="desc">Resultados del detalle para compañeras y compañeros. Regalo parejo vs mega rifa.</p>
          <?php if ($voto['ok']): ?>
          <div class="stats">
            <div class="stat accent"><p class="lbl">Total</p><p class="num"><?= (int)$voto['total'] ?></p></div>
            <div class="stat"><p class="lbl">Regalo</p><p class="num"><?= (int)$voto['regalo'] ?></p></div>
            <div class="stat"><p class="lbl">Rifa</p><p class="num"><?= (int)$voto['rifa'] ?></p></div>
          </div>
          <?php else: ?>
          <p class="desc">No se pudieron cargar contadores<?= $voto['error'] ? ': ' . fasim_panel_h($voto['error']) : '.' ?></p>
          <?php endif; ?>
          <div class="linkbox">
            <code id="votoLink"><?= fasim_panel_h($voto['form_url']) ?></code>
            <button type="button" class="btn btn-ghost" data-copy="votoLink">Copiar</button>
          </div>
          <div class="actions">
            <a class="btn btn-rojo" href="<?= fasim_panel_h($voto['panel_url']) ?>">Ver resultados</a>
            <a class="btn btn-ghost" href="<?= fasim_panel_h($voto['form_url']) ?>" target="_blank" rel="noopener">Abrir formulario</a>
          </div>
        </article>

        <article class="card">
          <div class="eyebrow">Congreso</div>
          <h2>Confirmaciones de invitados</h2>
          <p class="desc">Asistencia de invitados especiales (Sí / No / Pendiente).</p>
          <?php if ($conf['ok']): ?>
          <div class="stats">
            <div class="stat accent"><p class="lbl">Sí</p><p class="num"><?= (int)$conf['si'] ?></p></div>
            <div class="stat"><p class="lbl">No</p><p class="num"><?= (int)$conf['no'] ?></p></div>
            <div class="stat"><p class="lbl">Pendiente</p><p class="num"><?= (int)$conf['pendiente'] ?></p></div>
          </div>
          <p class="desc">Lista: <?= (int)$conf['total_lista'] ?> invitados</p>
          <?php else: ?>
          <p class="desc">No se pudieron cargar contadores<?= $conf['error'] ? ': ' . fasim_panel_h($conf['error']) : '.' ?></p>
          <?php endif; ?>
          <div class="actions">
            <a class="btn btn-rojo" href="<?= fasim_panel_h($conf['panel_url']) ?>">Abrir confirmaciones</a>
          </div>
        </article>

        <article class="card">
          <div class="eyebrow">WhatsApp</div>
          <h2>Granja de números</h2>
          <p class="desc">Conversaciones de la encuesta en tiempo real, filtradas por número de la granja. Un asesor puede tomar el chat y responder desde aquí.</p>
          <?php if ($granja !== null): ?>
          <div class="stats">
            <div class="stat accent"><p class="lbl">Conversaciones</p><p class="num"><?= (int)$granja['total'] ?></p></div>
            <div class="stat"><p class="lbl">Por tomar</p><p class="num"><?= (int)$granja['por_tomar'] ?></p></div>
            <div class="stat"><p class="lbl">Alertas</p><p class="num"><?= (int)$granja['alertas'] ?></p></div>
          </div>
          <?php else: ?>
          <p class="desc">No se pudieron cargar contadores.</p>
          <?php endif; ?>
          <div class="actions">
            <a class="btn btn-rojo" href="/panel/granja/">Abrir Granja</a>
          </div>
        </article>

        <?php /* [banco-resumen] las más respondidas */
        $bancoTop = null;
        try {
            if (is_file(dirname(__DIR__, 2) . '/lib/banco_panel.php')) {
                require_once dirname(__DIR__, 2) . '/lib/banco_panel.php';
                $bpdo = banco_pdo();
                if (banco_listo($bpdo)) { $bm = banco_metricas($bpdo, []); $bancoTop = banco_mas_respondidas($bm['rows'], 5); }
            }
        } catch (Throwable $e) { error_log('fasim-panel banco: ' . $e->getMessage()); }
        ?>
        <article class="card" id="mas-respondidas">
          <div class="eyebrow">Encuesta</div>
          <h2>Las más respondidas</h2>
          <p class="desc">Preguntas del banco con más respuestas y su % de respuesta.</p>
          <?php if ($bancoTop): ?>
          <ol class="dash-top" style="margin:6px 0 12px;padding-left:20px;font-size:14px;line-height:1.35">
            <?php foreach ($bancoTop as $t): ?>
            <li style="margin:6px 0"><?= fasim_panel_h($t['texto']) ?><br><span style="color:#777;font-size:12.5px"><?= fasim_panel_h($t['tema']) ?> · <b><?= (int)$t['respondidas'] ?></b> respuestas · <?= fasim_panel_h(banco_fmt_pct($t['tasa_respuesta'])) ?> responde</span></li>
            <?php endforeach; ?>
          </ol>
          <?php else: ?>
          <p class="desc">Todavía no hay respuestas del banco.</p>
          <?php endif; ?>
          <div class="actions">
            <a class="btn btn-rojo" href="/panel/preguntas/#mas-respondidas">Ver ranking completo</a>
          </div>
        </article>

        <article class="card">
          <div class="eyebrow">Becas</div>
          <h2>Rifa de becas</h2>
          <p class="desc">Registros del formulario del QR: nombre, empresa, celular y ciudad.</p>
          <?php if ($becas !== null): ?>
          <div class="stats">
            <div class="stat accent"><p class="lbl">Registros</p><p class="num"><?= (int)$becas['total'] ?></p></div>
            <div class="stat"><p class="lbl">Hoy</p><p class="num"><?= (int)$becas['hoy'] ?></p></div>
            <div class="stat"><p class="lbl">Empresas</p><p class="num"><?= (int)$becas['empresas'] ?></p></div>
          </div>
          <?php else: ?>
          <p class="desc">No se pudieron cargar contadores.</p>
          <?php endif; ?>
          <div class="linkbox">
            <code id="becasLink">https://fasim.com.mx/becas/</code>
            <button type="button" class="btn btn-ghost" data-copy="becasLink">Copiar</button>
          </div>
          <div class="actions">
            <a class="btn btn-rojo" href="/panel/becas/">Ver registros</a>
            <a class="btn btn-ghost" href="/panel/becas/export.php">Excel</a>
          </div>
        </article>

        <article class="card" style="opacity:.75">
          <div class="eyebrow">Sistema</div>
          <h2>Más módulos</h2>
          <p class="desc">Aquí irán afiliados, reportes, usuarios y lo que vayamos sumando al sistema interno FASIM.</p>
          <div class="actions">
            <span class="btn btn-ghost" style="opacity:.6;cursor:not-allowed">En construcción</span>
          </div>
        </article>
      </div>
    </main>
  </div>
</div>
<div class="toast" id="toast">Copiado</div>
<script>
(function(){
  document.querySelectorAll('[data-copy]').forEach(function(b){
    b.addEventListener('click',function(){
      var el=document.getElementById(b.getAttribute('data-copy'));
      if(!el) return;
      var t=el.textContent||'';
      if(navigator.clipboard&&navigator.clipboard.writeText){ navigator.clipboard.writeText(t); }
      else { var a=document.createElement('textarea'); a.value=t; document.body.appendChild(a); a.select(); document.execCommand('copy'); a.remove(); }
      var toast=document.getElementById('toast'); toast.classList.add('show'); setTimeout(function(){toast.classList.remove('show');},1600);
    });
  });
})();
</script>
<?php fasim_panel_sidebar_script(); ?>
</body>
</html>
