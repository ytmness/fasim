<?php
// Une respuestas del formulario con la lista de invitados (/etc/fasim-export/invitados.json)
function fasim_datos(){
  $cfg = require '/etc/fasim-export/db.php';
  $db = new mysqli($cfg['host'], $cfg['user'], $cfg['pass'], $cfg['name']);
  if ($db->connect_errno) { http_response_code(500); exit('DB error'); }
  $db->set_charset('utf8mb4');
  $res = $db->query("SELECT s.id, s.created_at_gmt, s.referer,
    MAX(CASE WHEN v.`key`='invitado' THEN v.value END) invitado,
    MAX(CASE WHEN v.`key`='email' THEN v.value END) email,
    MAX(CASE WHEN v.`key`='message' THEN v.value END) mensaje
    FROM Fa_e_submissions s LEFT JOIN Fa_e_submissions_values v ON v.submission_id=s.id
    WHERE s.form_name='Confirmación Congreso' AND s.status<>'trash' GROUP BY s.id ORDER BY s.created_at_gmt, s.id");
  $inv = []; $lista = json_decode(@file_get_contents('/etc/fasim-export/invitados.json'), true) ?: [];
  foreach ($lista as $g) $inv[(string)$g['id']] = $g;
  $tz = new DateTimeZone('America/Monterrey'); $env = [];
  while ($r = $res->fetch_assoc()) {
    $d = new DateTime($r['created_at_gmt'], new DateTimeZone('UTC')); $d->setTimezone($tz);
    $p = parse_url((string)$r['referer']); $k = trim((string)$r['invitado']);
    $g = $inv[$k] ?? null;
    $env[] = ['id'=>(int)$r['id'], 'fecha'=>$d->format('Y-m-d H:i'), 'invitado'=>$k,
      'nombre'=>$g ? $g['nombre'] : '', 'correo'=>$g ? $g['correo'] : (string)$r['email'],
      'respuesta'=>(string)$r['mensaje'], 'nota'=>$k==='' ? 'sin id' : ($g ? '' : 'id no en lista'),
      'pagina'=>($p['path'] ?? '').(isset($p['query']) ? '?'.$p['query'] : '')];
  }
  // Una fila por invitado de la lista (Pendiente si no ha respondido) + respuestas fuera de la lista
  $last = []; $cnt = [];
  foreach ($env as $e) { $k = $e['invitado'] !== '' ? $e['invitado'] : 'sin-id-'.$e['id']; $last[$k] = $e; $cnt[$k] = ($cnt[$k] ?? 0) + 1; }
  $conf = [];
  foreach ($lista as $g) { $k = (string)$g['id'];
    if (isset($last[$k])) { $e = $last[$k]; $conf[] = ['invitado'=>$k,'nombre'=>$g['nombre'],'correo'=>$g['correo'],'respuesta'=>$e['respuesta'],'fecha'=>$e['fecha'],'veces'=>$cnt[$k],'nota'=>'','pagina'=>$e['pagina'],'id'=>$e['id']]; unset($last[$k]); }
    else $conf[] = ['invitado'=>$k,'nombre'=>$g['nombre'],'correo'=>$g['correo'],'respuesta'=>'Pendiente','fecha'=>'','veces'=>0,'nota'=>'','pagina'=>'','id'=>''];
  }
  foreach ($last as $k => $e) $conf[] = ['invitado'=>$e['invitado'],'nombre'=>'','correo'=>$e['correo'],'respuesta'=>$e['respuesta'],'fecha'=>$e['fecha'],'veces'=>$cnt[$k],'nota'=>$e['nota'],'pagina'=>$e['pagina'],'id'=>$e['id']];
  return ['generado'=>(new DateTime('now',$tz))->format('Y-m-d H:i:s'), 'total_lista'=>count($lista), 'confirmaciones'=>$conf, 'envios'=>$env];
}
