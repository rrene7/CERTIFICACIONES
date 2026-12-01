<?php
require_once __DIR__.'/../../config/db.php';
$id = (int)($_GET['id_empleado'] ?? 0);
if ($id <= 0) { http_response_code(400); exit('ID inválido'); }
// Datos básicos
$st = $pdo->prepare("SELECT e.*, cr.nombre AS rango_nombre
                     FROM empleados e
                     LEFT JOIN cat_rangos cr ON cr.id = e.rango_id
                     WHERE e.id_empleado = ?");
$st->execute([$id]);
$empleado = $st->fetch();
if (!$empleado) { http_response_code(404); exit('Empleado no encontrado'); }
// Última acción (zona / rango vigentes)
$st = $pdo->prepare("SELECT ua.*, cz.nombre AS zona_nombre,
                            cr.nombre AS rango_accion
                     FROM v_ultima_accion ua
                     LEFT JOIN cat_unidades cu ON cu.id = ua.unidad_id
                     LEFT JOIN cat_zonas cz ON cz.id = cu.zona_id
                     LEFT JOIN cat_rangos cr ON cr.id = COALESCE(ua.rango_destino_id, ua.rango_origen_id)
                     WHERE ua.empleado_id = ?");
$st->execute([$id]);
$ultima = $st->fetch();
// Estudios
$st = $pdo->prepare("SELECT es.*, cc.nombre AS curso, ce.nombre AS especialidad
                     FROM estudios es
                     LEFT JOIN cat_cursos cc ON cc.id = es.curso_id
                     LEFT JOIN cat_especialidades ce ON ce.id = es.especialidad_id
                     WHERE es.empleado_id = ?
                     ORDER BY es.fecha DESC");
$st->execute([$id]);
$estudios = $st->fetchAll();
// Evaluaciones (zona)
$st = $pdo->prepare("SELECT ev.*, cz.nombre AS zona, cr.nombre AS rango
                     FROM evaluaciones ev
                     LEFT JOIN cat_unidades cu ON cu.id = ev.unidad_id
                     LEFT JOIN cat_zonas cz ON cz.id = cu.zona_id
                     LEFT JOIN cat_rangos cr ON cr.id = ev.rango_id
                     WHERE ev.empleado_id = ?
                     ORDER BY ev.fecha DESC");
$st->execute([$id]);
$evaluaciones = $st->fetchAll();
// Acciones (línea de tiempo)
$st = $pdo->prepare("SELECT ap.*, ca.codigo, ca.nombre AS accion_nombre, cz.nombre AS zona_nombre
                     FROM acciones_personal ap
                     LEFT JOIN cat_acciones ca ON ca.id = ap.tipo_accion_id
                     LEFT JOIN cat_unidades cu ON cu.id = ap.unidad_id
                     LEFT JOIN cat_zonas cz ON cz.id = cu.zona_id
                     WHERE ap.empleado_id = ?
                     ORDER BY ap.fecha DESC, ap.id_accion DESC");
$st->execute([$id]);
$acciones = $st->fetchAll();
// Placas y Turnos
$st = $pdo->prepare("SELECT * FROM placas_movimientos WHERE cedula = ? ORDER BY fecha_accion DESC");
$st->execute([$empleado['cedula']]);
$placas_mov = $st->fetchAll();
$st = $pdo->prepare("SELECT * FROM turnos WHERE cedula = ? ORDER BY fecha DESC");
$st->execute([$empleado['cedula']]);
$turnos = $st->fetchAll();
$info = db_info($pdo);
$cedula = (string)($empleado['cedula'] ?? '');
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Ficha de Personal</title>
  <style>
    body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;margin:0;background:#f6f7f9;color:#222}
    header{background:#0b5ed7;color:#fff;padding:16px 20px}
    .wrap{max-width:1000px;margin:0 auto;padding:20px}
    .card{background:#fff;border:1px solid #eef1f4;border-radius:10px;padding:16px;margin-bottom:16px}
    .grid{display:grid;grid-template-columns:140px 1fr;gap:16px;align-items:start}
    .muted{color:#6b7280}
    .badge{display:inline-block;padding:2px 8px;border-radius:999px;background:#eef2ff;color:#3730a3;font-size:.85em}
    table{width:100%;border-collapse:collapse}
    th,td{padding:8px 10px;border-bottom:1px solid #eef1f4;text-align:left}
    th{background:#f8fafc}
    img.photo{width:140px;height:180px;object-fit:cover;border:1px solid #e5e7eb;border-radius:6px;background:#f9fafb}
    a{color:#0b5ed7;text-decoration:none}
  </style>
</head>
<body>
<header><div class="wrap"><h1>Ficha de Personal</h1><div class="noprint" style="margin-top:6px"><a href="http://localhost/rendicion_cuentas/recursos_humanos/consultasdepersonal/index.php" style="color:#0b5ed7;text-decoration:none">Ir a Consultas de Personal</a></div><?php include __DIR__ . "/_toolbar_reportes.php"; ?></div></header>
<div class="wrap">
  </div>\n  <div class="noprint" style="text-align:right;margin-bottom:10px"><a href="hoja_vida_laboral.php?id_empleado=<?=urlencode($id)?>" target="_blank">Imprimir Hoja Mecanizada</a></div>
  <div class="card grid">
    <div><img class="photo" src="ver_foto.php?cedula=<?=urlencode($cedula)?>" alt="Foto"></div>
    <div>
      <h2 style="margin:.2em 0">
        <?=htmlspecialchars(($empleado['nombre']??'').' '.($empleado['apellido']??''))?>
      </h2>
      <div class="muted">Cédula: <?=htmlspecialchars($cedula)?> · Rango base: <?=htmlspecialchars($empleado['rango_nombre'] ?? '—')?></div>
      <div style="margin-top:6px">
        <span class="badge"><?=htmlspecialchars($ultima['rango_accion'] ?? ($empleado['rango_nombre'] ?? '—'))?></span>
        <span class="muted"> · Zona actual: <?=htmlspecialchars($ultima['zona_nombre'] ?? '—')?></span>
      </div>
    </div>
  </div>
  <div class="card">
    <h3>Acciones de Personal</h3>
    <table>
      <thead><tr><th>Fecha</th><th>Código</th><th>Acción</th><th>Zona</th><th>Descripción</th></tr></thead>
      <tbody>
      <?php if(!$acciones): ?><tr><td colspan="5" class="muted">Sin movimientos.</td></tr>
      <?php else: foreach($acciones as $a): ?>
        <tr>
          <td><?=htmlspecialchars($a['fecha'] ?? '')?></td>
          <td><?=htmlspecialchars($a['codigo'] ?? '')?></td>
          <td><?=htmlspecialchars($a['accion_nombre'] ?? '')?></td>
          <td><?=htmlspecialchars($a['zona_nombre'] ?? '—')?></td>
          <td><?=htmlspecialchars($a['descripcion'] ?? '')?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <div class="card">
    <h3>Estudios</h3>
    <table>
      <thead><tr><th>Fecha</th><th>Curso</th><th>Especialidad</th><th>Estado</th></tr></thead>
      <tbody>
      <?php if(!$estudios): ?><tr><td colspan="4" class="muted">Sin registros.</td></tr>
      <?php else: foreach($estudios as $e): ?>
        <tr>
          <td><?=htmlspecialchars($e['fecha'] ?? '')?></td>
          <td><?=htmlspecialchars($e['curso'] ?? '')?></td>
          <td><?=htmlspecialchars($e['especialidad'] ?? '')?></td>
          <td><?=htmlspecialchars($e['estado'] ?? '')?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <div class="card">
    <h3>Evaluaciones</h3>
    <table>
      <thead><tr><th>Fecha</th><th>Zona</th><th>Rango</th><th>Examen</th><th>Calificación</th></tr></thead>
      <tbody>
      <?php if(!$evaluaciones): ?><tr><td colspan="5" class="muted">Sin registros.</td></tr>
      <?php else: foreach($evaluaciones as $ev): ?>
        <tr>
          <td><?=htmlspecialchars($ev['fecha'] ?? '')?></td>
          <td><?=htmlspecialchars($ev['zona'] ?? '')?></td>
          <td><?=htmlspecialchars($ev['rango'] ?? '')?></td>
          <td><?=htmlspecialchars($ev['examen_final'] ?? '')?></td>
          <td><?=htmlspecialchars($ev['calificacion_anual'] ?? '')?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <div class="card">
    <h3>Placas y Turnos</h3>
    <div class="muted">Movimientos de placas y turnos asociados a la cédula.</div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:10px">
      <div>
        <h4>Placas</h4>
        <table>
          <thead><tr><th>Fecha</th><th>Placa</th><th>Acción</th><th>Descripción</th></tr></thead>
          <tbody>
          <?php if(!$placas_mov): ?><tr><td colspan="4" class="muted">Sin registros.</td></tr>
          <?php else: foreach($placas_mov as $pm): ?>
            <tr>
              <td><?=htmlspecialchars($pm['fecha_accion'] ?? '')?></td>
              <td><?=htmlspecialchars($pm['placa'] ?? '')?></td>
              <td><?=htmlspecialchars($pm['accion'] ?? '')?></td>
              <td><?=htmlspecialchars($pm['descripcion'] ?? '')?></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
      <div>
        <h4>Turnos</h4>
        <table>
          <thead><tr><th>Fecha</th><th>Días</th><th>Lejos</th><th>Orden</th></tr></thead>
          <tbody>
          <?php if(!$turnos): ?><tr><td colspan="4" class="muted">Sin registros.</td></tr>
          <?php else: foreach($turnos as $t): ?>
            <tr>
              <td><?=htmlspecialchars($t['fecha'] ?? '')?></td>
              <td><?=htmlspecialchars($t['dias'] ?? '')?></td>
              <td><?=htmlspecialchars($t['lejos'] ?? '')?></td>
              <td><?=htmlspecialchars($t['orden'] ?? '')?></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <p><a href="index.php">&larr; Volver</a></p>
  <footer class="muted">DB: <?=htmlspecialchars($info['db'])?> · USER: <?=htmlspecialchars($info['u'])?> · CURRENT_USER: <?=htmlspecialchars($info['cu'])?></footer>
</div>
<?php include __DIR__ . "/_toolbar_reportes.php"; ?>
<div class="noprint" style="text-align:center;margin:16px 0">
  <a href="http://localhost/rendicion_cuentas/recursos_humanos/consultasdepersonal/index.php" style="color:#0b5ed7;text-decoration:none">Ir a Consultas de Personal</a>
</div></body>
</html>








