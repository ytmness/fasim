<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/lib/bootstrap.php';
require_once dirname(__DIR__, 3) . '/lib/sidebar.php';
require_once dirname(__DIR__, 3) . '/lib/granja.php';
require_once dirname(__DIR__, 3) . '/lib/identidad.php';
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
$now = fasim_panel_now();
$zohoUsuario = fasim_panel_usuario_actual();   // null = sin sesión Zoho (Basic Auth): campo de asesor editable como antes
$lineas = fasim_granja_lineas();
?><!DOCTYPE html>
<html lang="es-MX">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Granja de números · Panel FASIM</title>
<meta name="robots" content="noindex,nofollow">
<link rel="stylesheet" href="/panel/assets/panel.css?v=20261124s">
<link rel="stylesheet" href="/panel/assets/granja.css?v=20261201a">
</head>
<body>
<?php fasim_panel_shell_open('granja'); ?>
<header class="topbar">
      <button type="button" class="menu-toggle" id="menuBtn" aria-label="Abrir menú">☰</button>
      <div>
        <h1>Granja de números</h1>
        <p class="sub">Conversaciones de la encuesta por WhatsApp · <span class="live" id="live">en vivo</span></p>
      </div>
      <div class="spacer"></div>
      <?php if ($zohoUsuario !== null): ?>
      <label class="asesor-box asesor-zoho" title="Sesión Zoho: <?= fasim_panel_h($zohoUsuario['email']) ?>">Asesor <input id="asesor" type="text" maxlength="50" readonly data-zoho="1" value="<?= fasim_panel_h(mb_substr($zohoUsuario['nombre'], 0, 50)) ?>"><small class="asesor-mail"><?= fasim_panel_h($zohoUsuario['email']) ?></small></label>
      <?php else: ?>
      <label class="asesor-box">Asesor <input id="asesor" type="text" maxlength="50" placeholder="Tu nombre"></label>
      <?php endif; ?>
    </header>
    <main class="content gj">
      <section class="gj-stats" id="stats">
        <div class="stat accent"><p class="lbl">Conversaciones</p><p class="num" data-k="total">–</p></div>
        <div class="stat"><p class="lbl">En curso</p><p class="num" data-k="en_curso">–</p></div>
        <div class="stat"><p class="lbl">Completadas</p><p class="num" data-k="completadas">–</p></div>
        <div class="stat"><p class="lbl">Bajas</p><p class="num" data-k="bajas">–</p></div>
        <div class="stat warn"><p class="lbl">Por tomar</p><p class="num" data-k="por_tomar">–</p></div>
        <div class="stat"><p class="lbl">En atención</p><p class="num" data-k="en_atencion">–</p></div>
        <div class="stat"><p class="lbl">Alertas ⚠</p><p class="num" data-k="alertas">–</p></div>
      </section>

      <section class="gj-filters">
        <input id="q" type="search" placeholder="Buscar teléfono o nombre">
        <select id="fLinea" title="Líneas de la granja. Las pendientes se marcan solas cuando Meta las activa."><option value="">Todas las líneas</option>
          <?php foreach ($lineas as $l): ?><option value="<?= fasim_panel_h($l['id']) ?>" data-numero="<?= fasim_panel_h($l['numero']) ?>" title="Phone Number ID <?= fasim_panel_h($l['id']) ?>"><?= fasim_panel_h($l['numero'] . ($l['estado'] === 'CONNECTED' ? '' : ' (pendiente)')) ?></option><?php endforeach; ?>
        </select>
        <select id="fEstado">
          <option value="">Todos los estados</option>
          <option value="pendiente">Pendiente</option><option value="en_curso">En curso</option>
          <option value="completada">Completada</option><option value="omitida">Omitida</option><option value="baja">Baja</option>
        </select>
        <select id="fAtencion">
          <option value="">Toda la atención</option>
          <option value="por_tomar">Por tomar (piden contacto)</option>
          <option value="en_atencion">En atención</option>
          <option value="atendida">Atendidas</option>
        </select>
        <label class="ck"><input type="checkbox" id="fAlerta"> Solo con alerta ⚠</label>
      </section>

      <section class="gj-split" id="split">
        <div class="card gj-list">
          <div class="gj-list-head"><strong id="nShown">0</strong> conversaciones</div>
          <div id="list" class="rows"><p class="desc pad">Cargando…</p></div>
        </div>
        <div class="card gj-thread" id="threadCard">
          <div class="empty" id="threadEmpty"><p class="desc">Elige una conversación para ver el hilo completo.</p></div>
          <div id="thread" hidden>
            <div class="th-head">
              <button type="button" class="btn btn-ghost back" id="backBtn">←</button>
              <div class="th-who"><h2 id="thName"></h2><p class="desc" id="thMeta"></p></div>
              <div class="th-actions">
                <button type="button" class="btn btn-rojo" id="takeBtn">Tomar chat</button>
                <button type="button" class="btn btn-ghost" id="releaseBtn" hidden>Devolver al bot</button>
              </div>
            </div>
            <div class="th-flags" id="thFlags"></div>
            <details class="resumen" id="resumen" open>
              <summary>Resumen para el asesor</summary>
              <div class="answers" id="answers"></div>
            </details>
            <div class="msgs" id="msgs" aria-live="polite"></div>
            <form class="composer" id="composer">
              <p class="desc small" id="composerNote"></p>
              <div class="row">
                <textarea id="texto" rows="2" maxlength="4000" placeholder="Escribe la respuesta que saldrá por WhatsApp…" disabled></textarea>
                <button type="submit" class="btn btn-rojo" id="sendBtn" disabled>Enviar</button>
              </div>
            </form>
          </div>
        </div>
      </section>
    </main>
  </div>
</div>
<div class="toast" id="toast"></div>
<script src="/panel/assets/granja.js?v=20261201a"></script>
<?php fasim_panel_sidebar_script(); ?>
</body>
</html>
