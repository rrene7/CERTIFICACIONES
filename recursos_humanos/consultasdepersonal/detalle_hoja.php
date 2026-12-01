<?php
require_once __DIR__.'/../../config/db.php';
$id = (int)($_GET['id_empleado'] ?? 0);
if ($id <= 0) { http_response_code(400); exit('ID inválido'); }
// Datos base
$st = $pdo->prepare("SELECT e.*, ctp.nombre AS tipo_personal, cts.nombre AS tipo_sangre, cr.nombre AS rango_base
                     FROM empleados e
                     LEFT JOIN cat_tipos_personal ctp ON ctp.id = e.tipo_id
                     LEFT JOIN cat_tipos_sangre cts ON cts.id = e.tipo_sangre_id
                     LEFT JOIN cat_rangos cr ON cr.id = e.rango_id
                     WHERE e.id_empleado = ?");
$st->execute([$id]);
$e = $st->fetch();
if (!$e) { http_response_code(404); exit('Empleado no encontrado'); }
// Última acción -> zona y rango
$st = $pdo->prepare("SELECT ua.*, cz.nombre AS zona_actual, cr2.nombre AS rango_actual
                     FROM v_ultima_accion ua
                     LEFT JOIN cat_unidades cu ON cu.id = ua.unidad_id
                     LEFT JOIN cat_zonas cz ON cz.id = cu.zona_id
                     LEFT JOIN cat_rangos cr2 ON cr2.id = COALESCE(ua.rango_destino_id, ua.rango_origen_id)
                     WHERE ua.empleado_id = ?");
$st->execute([$id]);
$ua = $st->fetch();
// Estudios y evaluaciones resumidas
$estudios = $pdo->prepare("SELECT es.fecha, cc.nombre curso, ce.nombre esp
                            FROM estudios es
                            LEFT JOIN cat_cursos cc ON cc.id = es.curso_id
                            LEFT JOIN cat_especialidades ce ON ce.id = es.especialidad_id
                            WHERE es.empleado_id = ? ORDER BY es.fecha DESC LIMIT 5");
$estudios->execute([$id]);
$estudios = $estudios->fetchAll();
$evals = $pdo->prepare("SELECT fecha, examen_final, calificacion_anual FROM evaluaciones WHERE empleado_id = ? ORDER BY fecha DESC LIMIT 5");
$evals->execute([$id]);
$evals = $evals->fetchAll();
$cedula = (string)($e['cedula'] ?? '');
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Hoja Mecanizada</title>
<style>
  body{font-family:Arial,Helvetica,sans-serif;margin:40px;color:#111}
  h1{font-size:20px;margin:0 0 10px}
  h2{font-size:16px;margin:20px 0 8px}
  .row{display:flex;gap:16px}
  .photo{width:120px;height:160px;object-fit:cover;border:1px solid #ddd}
  table{width:100%;border-collapse:collapse}
  th,td{padding:6px 8px;border-bottom:1px solid #eee;text-align:left}
  .muted{color:#666}
  @media print{ @page{size:A4;margin:12mm} }
</style>
</head>
<body>
  <h1>Hoja Mecanizada - Recursos Humanos</h1>
  <div class="row">
    <img class="photo" src="ver_foto.php?cedula=<?=urlencode($cedula)?>" alt="Foto">
    <div>
      <div><strong>Nombre:</strong> <?=htmlspecialchars(($e['nombre']??'').' '.($e['apellido']??''))?></div>
      <div><strong>Cédula:</strong> <?=htmlspecialchars($cedula)?> · <strong>NEMP:</strong> <?=htmlspecialchars($e['nemp'] ?? '')?></div>
      <div><strong>Tipo:</strong> <?=htmlspecialchars($e['tipo_personal'] ?? '—')?> · <strong>Sangre:</strong> <?=htmlspecialchars($e['tipo_sangre'] ?? '—')?></div>
      <div><strong>Rango actual:</strong> <?=htmlspecialchars($ua['rango_actual'] ?? ($e['rango_base'] ?? '—'))?></div>
      <div><strong>Zona actual:</strong> <?=htmlspecialchars($ua['zona_actual'] ?? '—')?><?=isset($ua['fecha'])?' · <span class="muted">(últ. acción: '.htmlspecialchars($ua['fecha']).')</span>':''?></div>
    </div>
  </div>

  <h2>Estudios</h2>
  <table>
    <thead><tr><th>Fecha</th><th>Curso</th><th>Especialidad</th></tr></thead>
    <tbody>
      <?php if(!$estudios): ?><tr><td colspan="3" class="muted">Sin registros.</td></tr>
      <?php else: foreach($estudios as $s): ?>
        <tr>
          <td><?=htmlspecialchars($s['fecha'] ?? '')?></td>
          <td><?=htmlspecialchars($s['curso'] ?? '')?></td>
          <td><?=htmlspecialchars($s['esp'] ?? '')?></td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>

  <h2>Evaluaciones</h2>
  <table>
    <thead><tr><th>Fecha</th><th>Examen</th><th>Calificación</th></tr></thead>
    <tbody>
      <?php if(!$evals): ?><tr><td colspan="3" class="muted">Sin registros.</td></tr>
      <?php else: foreach($evals as $ev): ?>
        <tr>
          <td><?=htmlspecialchars($ev['fecha'] ?? '')?></td>
          <td><?=htmlspecialchars($ev['examen_final'] ?? '')?></td>
          <td><?=htmlspecialchars($ev['calificacion_anual'] ?? '')?></td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</body>
</html>
