<?php
declare(strict_types=1);
$lib = dirname(__DIR__, 3) . '/lib';
if (is_file($lib . '/bootstrap.php')) {
    require_once $lib . '/bootstrap.php';
}
if (is_file($lib . '/banco_panel.php')) {
    require_once $lib . '/banco_panel.php';
}
require_once $lib . '/calendario.php';

$tz = fasim_cal_tz();
$hoy = new DateTimeImmutable('now', $tz);
$vista = (($_GET['vista'] ?? '') === 'semana') ? 'semana' : 'mes';
$cursor = trim((string)($_GET['fecha'] ?? $hoy->format('Y-m-d')));
$cur = DateTimeImmutable::createFromFormat('Y-m-d', $cursor, $tz) ?: $hoy;

if ($vista === 'semana') {
    $dow = (int)$cur->format('N'); // 1=lun
    $desde = $cur->modify('-' . ($dow - 1) . ' days')->setTime(0, 0, 0);
    $hasta = $desde->modify('+6 days');
    $tituloRango = 'Semana del ' . $desde->format('j') . ' al ' . $hasta->format('j') . ' de ' . [
        1=>'enero',2=>'febrero',3=>'marzo',4=>'abril',5=>'mayo',6=>'junio',
        7=>'julio',8=>'agosto',9=>'septiembre',10=>'octubre',11=>'noviembre',12=>'diciembre'
    ][(int)$hasta->format('n')] . ' de ' . $hasta->format('Y');
    $prev = $desde->modify('-7 days')->format('Y-m-d');
    $next = $desde->modify('+7 days')->format('Y-m-d');
} else {
    $desde = $cur->modify('first day of this month')->setTime(0, 0, 0);
    $hasta = $cur->modify('last day of this month');
    $meses = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',
        7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];
    $tituloRango = $meses[(int)$desde->format('n')] . ' de ' . $desde->format('Y');
    $prev = $desde->modify('-1 month')->format('Y-m-d');
    $next = $desde->modify('+1 month')->format('Y-m-d');
}

$eventos = [];
$calendarios = [];
$usuarios = [];
$error = null;
try {
    $eventos = fasim_cal_eventos($desde->modify('-7 days')->format('Y-m-d'), $hasta->modify('+14 days')->format('Y-m-d'));
    $meta = fasim_cal_meta();
    $calendarios = $meta['calendarios'];
    $usuarios = $meta['usuarios'];
} catch (Throwable $e) {
    error_log('fasim-calendario panel: ' . $e->getMessage());
    $error = $e->getMessage();
}

if (function_exists('banco_layout_inicio')) {
    banco_layout_inicio('Calendario', 'Eventos de la Federación, sincronizados con Calendario de Apple', 'calendario');
} else {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="es-MX"><head><meta charset="UTF-8"><title>Calendario · Panel FASIM</title>'
        . '<link rel="stylesheet" href="/panel/assets/panel.css?v=20261105a">'
        . '<link rel="stylesheet" href="/panel/assets/calendario.css?v=20261202a"></head><body><main class="content">';
}

$eventosJson = json_encode($eventos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$calsJson = json_encode($calendarios, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$usersJson = json_encode($usuarios, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
<link rel="stylesheet" href="/panel/assets/calendario.css?v=20261202a">
<div class="cal" data-vista="<?= fasim_panel_h($vista) ?>" data-fecha="<?= fasim_panel_h($cur->format('Y-m-d')) ?>" data-hoy="<?= fasim_panel_h($hoy->format('Y-m-d')) ?>">
  <?php if ($error): ?>
    <section class="card"><h2>No se pudo leer el calendario</h2><p class="desc"><?= fasim_panel_h($error) ?></p></section>
  <?php else: ?>
  <div class="cal-tabs" role="tablist">
    <button type="button" class="cal-tab active" data-tab="agenda">Calendario</button>
    <button type="button" class="cal-tab" data-tab="personas">Personas y accesos</button>
  </div>

  <section class="cal-pane active" id="tab-agenda">
    <div class="cal-toolbar">
      <div class="cal-toolbar-left">
        <a class="btn btn-ghost" href="?vista=<?= fasim_panel_h($vista) ?>&amp;fecha=<?= fasim_panel_h($hoy->format('Y-m-d')) ?>">Hoy</a>
        <a class="btn btn-ghost cal-arrow" href="?vista=<?= fasim_panel_h($vista) ?>&amp;fecha=<?= fasim_panel_h($prev) ?>" aria-label="Anterior">‹</a>
        <a class="btn btn-ghost cal-arrow" href="?vista=<?= fasim_panel_h($vista) ?>&amp;fecha=<?= fasim_panel_h($next) ?>" aria-label="Siguiente">›</a>
        <h2 class="cal-titulo"><?= fasim_panel_h($tituloRango) ?></h2>
      </div>
      <div class="cal-toolbar-right">
        <div class="cal-seg" role="group" aria-label="Vista">
          <a class="<?= $vista==='mes'?'on':'' ?>" href="?vista=mes&amp;fecha=<?= fasim_panel_h($cur->format('Y-m-d')) ?>">Mes</a>
          <a class="<?= $vista==='semana'?'on':'' ?>" href="?vista=semana&amp;fecha=<?= fasim_panel_h($cur->format('Y-m-d')) ?>">Semana</a>
        </div>
        <button type="button" class="btn btn-rojo" id="calNuevo">Nuevo evento</button>
      </div>
    </div>
    <div id="calBoard" class="cal-board"></div>
    <p class="cal-hint">Los eventos se guardan en el servidor CalDAV. Si alguien los agrega o cambia en su Mac o iPhone, aquí aparecen al actualizar. Arrastre un evento a otro día (o a otra hora en la vista Semana) para cambiarle la fecha; en el celular, manténgalo presionado un momento y arrastre.</p>
  </section>

  <section class="cal-pane" id="tab-personas">
    <div class="cal-grid-2">
      <article class="card">
        <p class="eyebrow">Personas</p>
        <h2>Quién puede ver o editar</h2>
        <p class="desc">Al dar de alta a alguien se genera una contraseña, un perfil para iPhone y un <strong>link de acceso Android</strong>. El link de Android no vence; envíelo en privado, nunca por un chat de grupo. Si alguien más lo vio, cancélelo o genere uno nuevo.</p>
        <p style="margin:0 0 10px"><button type="button" class="btn btn-rojo" id="btnTodosAndroid">Generar todos los links de Android</button></p>
        <div id="listaLinksAndroid" class="cal-once" hidden></div>
        <form id="formAlta" class="cal-form-alta" autocomplete="off">
          <label>Usuario (minúsculas, sin espacios)
            <input type="text" name="user" required pattern="[a-z][a-z0-9._-]{1,31}" placeholder="juan.perez">
          </label>
          <label>Nombre
            <input type="text" name="nombre" required placeholder="Juan Pérez">
          </label>
          <label>Permiso en Federación FASIM
            <select name="permiso">
              <option value="edit">Puede editar</option>
              <option value="view">Solo ver</option>
            </select>
          </label>
          <button type="submit" class="btn btn-rojo">Dar de alta</button>
        </form>
        <div id="altaOnce" class="cal-once" hidden></div>
        <div class="bk-scroll" style="margin-top:12px">
          <table class="bk-table small" id="tablaUsuarios">
            <thead><tr><th>Persona</th><th>Usuario</th><th>Federación</th><th></th></tr></thead>
            <tbody></tbody>
          </table>
        </div>
      </article>
      <article class="card">
        <p class="eyebrow">Instalación</p>
        <h2>Cómo se une cada persona</h2>
        <ol class="cal-pasos">
          <li>En la tabla, use <strong>Descargar perfil</strong> (se abre un archivo <code>.mobileconfig</code>).</li>
          <li>Para <strong>Android</strong>, use <strong>Link de acceso Android</strong>. Ese enlace no vence: la persona abre la página «Calendario FASIM para Android», copia sus datos y los pega en DAVx⁵.</li>
          <li>Para el iPhone, use <strong>Link para el celular</strong> y ábralo en <strong>Safari</strong> (no en Chrome ni en WhatsApp). El enlace del perfil dura 15 minutos y se puede abrir más de una vez en ese tiempo. En la página de Android también hay un enlace al perfil de iPhone.</li>
          <li>Safari debe decir «Perfil descargado». Luego vaya a Ajustes → General → VPN y administración de dispositivos (o Perfiles) e instálelo. Después aparece en la app Calendario.</li>
          <li><strong>En la Mac:</strong> ábralo con un doble clic e instálelo en Ajustes del Sistema → Perfiles. Luego abra la app Calendario: ya debe aparecer «FASIM».</li>
        </ol>
        <p class="desc">Si alguien prefiere agregarlo a mano (por ejemplo en DAVx⁵): URL <code>https://fasim.com.mx/caldav/</code>, usuario y contraseña, con SSL.</p>
        <p class="eyebrow" style="margin-top:18px">Calendarios</p>
        <h2>Federación y áreas</h2>
        <ul class="cal-cals" id="listaCals"></ul>
        <form id="formCal" class="cal-form-alta" autocomplete="off">
          <label>Id (minúsculas)
            <input type="text" name="id" required pattern="[a-z][a-z0-9-]{1,31}" placeholder="juridico">
          </label>
          <label>Nombre
            <input type="text" name="nombre" required placeholder="Jurídico">
          </label>
          <label>Color
            <input type="color" name="color" value="#595A5A">
          </label>
          <button type="submit" class="btn btn-ghost">Agregar calendario de área</button>
        </form>
      </article>
    </div>
  </section>
  <?php endif; ?>
</div>

<div class="cal-modal" id="calModal" hidden>
  <div class="cal-modal-card">
    <h2 id="modalTitulo">Evento</h2>
    <form id="formEvento">
      <input type="hidden" name="uid">
      <input type="hidden" name="href">
      <label>Título
        <input type="text" name="titulo" required maxlength="200">
      </label>
      <label>Calendario
        <select name="calendario"></select>
      </label>
      <label class="cal-check"><input type="checkbox" name="todo_el_dia"> Todo el día</label>
      <div class="cal-2">
        <label>Inicio
          <input type="datetime-local" name="inicio" required>
        </label>
        <label>Fin
          <input type="datetime-local" name="fin" required>
        </label>
      </div>
      <label>Lugar
        <input type="text" name="lugar" maxlength="200">
      </label>
      <label>Notas
        <textarea name="descripcion" rows="3"></textarea>
      </label>
      <label>Recordatorio
        <select name="recordatorio">
          <option value="">Sin recordatorio</option>
          <option value="5">5 minutos antes</option>
          <option value="15">15 minutos antes</option>
          <option value="30">30 minutos antes</option>
          <option value="60">1 hora antes</option>
          <option value="1440">1 día antes</option>
        </select>
      </label>
      <div class="cal-modal-actions">
        <button type="button" class="btn btn-ghost" id="btnCancelar">Cancelar</button>
        <button type="button" class="btn btn-ghost cal-danger" id="btnBorrar" hidden>Borrar</button>
        <button type="submit" class="btn btn-rojo">Guardar</button>
      </div>
    </form>
  </div>
</div>
<script type="application/json" id="cal-eventos"><?= $eventosJson !== false ? $eventosJson : '[]' ?></script>
<script type="application/json" id="cal-calendarios"><?= $calsJson !== false ? $calsJson : '[]' ?></script>
<script type="application/json" id="cal-usuarios"><?= $usersJson !== false ? $usersJson : '[]' ?></script>
<script src="/panel/assets/calendario.js?v=20261202a"></script>
<?php
if (function_exists('banco_layout_fin')) {
    banco_layout_fin();
} else {
    echo '</main></body></html>';
}
