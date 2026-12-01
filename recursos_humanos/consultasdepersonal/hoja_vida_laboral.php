<?php
require_once __DIR__.'/../../config/db.php';
$id = (int)($_GET['id_empleado'] ?? 0);
if ($id <= 0) { http_response_code(400); exit('ID inválido'); }

// ========= Helpers =========
function fetchOne($pdo, $sql, $params=[]) { $st=$pdo->prepare($sql); $st->execute($params); return $st->fetch(); }
function fetchAll($pdo, $sql, $params=[]) { $st=$pdo->prepare($sql); $st->execute($params); return $st->fetchAll(); }
function fmt($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function pad($s){ return $s!==null && $s!=='' ? fmt($s) : '—'; }
function fdate($d){ if(!$d) return ''; if($d instanceof DateTime) return $d->format('d/m/Y'); return date('d/m/Y', strtotime($d)); }
function diff_ymd($from, $to=null){ if(!$from) return ''; try{ $a=$from instanceof DateTime?$from:new DateTime(is_string($from)?$from:date('c',$from)); $b=$to?($to instanceof DateTime?$to:new DateTime(is_string($to)?$to:date('c',$to))):new DateTime(); $iv=$a->diff($b); return sprintf('%02dA%02dM%02dD', $iv->y,$iv->m,$iv->d);}catch(Exception $e){return '';} }

// ========= Datos base =========
$emp = fetchOne($pdo, "SELECT e.*, ctp.nombre AS tipo_personal, cts.nombre AS tipo_sangre, cr.nombre AS rango_base
                       FROM empleados e
                       LEFT JOIN cat_tipos_personal ctp ON ctp.id = e.tipo_id
                       LEFT JOIN cat_tipos_sangre cts ON cts.id = e.tipo_sangre_id
                       LEFT JOIN cat_rangos cr ON cr.id = e.rango_id
                       WHERE e.id_empleado = ?", [$id]);
if (!$emp) { http_response_code(404); exit('Empleado no encontrado'); }

$ua = fetchOne($pdo, "SELECT ua.*, cu.nombre AS unidad_nombre, cz.nombre AS zona_nombre, cr2.nombre AS rango_actual
                      FROM v_ultima_accion ua
                      LEFT JOIN cat_unidades cu ON cu.id = ua.unidad_id
                      LEFT JOIN cat_zonas cz ON cz.id = cu.zona_id
                      LEFT JOIN cat_rangos cr2 ON cr2.id = COALESCE(ua.rango_destino_id, ua.rango_origen_id)
                      WHERE ua.empleado_id = ?", [$id]);

$nombreCompleto = trim(($emp['nombre'] ?? '').' '.($emp['apellido'] ?? ''));
$cedula = (string)($emp['cedula'] ?? '');

// ========= Línea de tiempo y métricas =========
$timeline = fetchAll($pdo, "SELECT ap.*, ap.id_accion, ap.fecha, ap.unidad_id, ap.rango_origen_id, ap.rango_destino_id,
                               cu.nombre AS unidad_nombre, cz.nombre AS zona_nombre
                         FROM acciones_personal ap
                         LEFT JOIN cat_unidades cu ON cu.id = ap.unidad_id
                         LEFT JOIN cat_zonas cz ON cz.id = cu.zona_id
                        WHERE ap.empleado_id = ?
                     ORDER BY ap.fecha ASC, ap.id_accion ASC", [$id]);
$originById = [];
$lastUnit = null; $lastUnitChangeDate = null;
$effectiveRank = $emp['rango_id'] ?? null; $lastRankChangeDate = null;
foreach ($timeline as $row) {
  $unitNow = $row['zona_nombre'] ?: $row['unidad_nombre'];
  $originById[$row['id_accion']] = $lastUnit ?: '';
  if ($unitNow && $unitNow !== $lastUnit) { $lastUnitChangeDate = $row['fecha']; $lastUnit = $unitNow; }
  $newRank = $row['rango_destino_id'] ?: null;
  if ($newRank && $newRank != $effectiveRank) { $lastRankChangeDate = $row['fecha']; $effectiveRank = $newRank; }
}

$fechaNombramiento = fetchOne($pdo, "SELECT fecha FROM acciones_personal ap JOIN cat_acciones ca ON ca.id = ap.tipo_accion_id
                                      WHERE empleado_id=? AND ca.codigo='01' ORDER BY fecha ASC LIMIT 1", [$id])['fecha'] ?? null;
$fechaAscenso      = fetchOne($pdo, "SELECT fecha FROM acciones_personal ap JOIN cat_acciones ca ON ca.id = ap.tipo_accion_id
                                      WHERE empleado_id=? AND ca.codigo='03' ORDER BY fecha DESC LIMIT 1", [$id])['fecha'] ?? $lastRankChangeDate;
$fechaTraslado     = fetchOne($pdo, "SELECT fecha FROM acciones_personal ap JOIN cat_acciones ca ON ca.id = ap.tipo_accion_id
                                      WHERE empleado_id=? AND ca.codigo='02' ORDER BY fecha DESC LIMIT 1", [$id])['fecha'] ?? $lastUnitChangeDate;
$fechaVacacion     = fetchOne($pdo, "SELECT fecha FROM acciones_personal ap JOIN cat_acciones ca ON ca.id = ap.tipo_accion_id
                                      WHERE empleado_id=? AND ca.codigo IN ('05','18','19','36','37') ORDER BY fecha DESC LIMIT 1", [$id])['fecha'] ?? null;
$tiempoServicioTotal = diff_ymd($fechaNombramiento);
$tiempoDependencia   = diff_ymd($fechaTraslado);
$tiempoRango         = diff_ymd($fechaAscenso);

// ========= Secciones de movimientos =========
function acciones($pdo, $id, $codigos, $originById){
  $in = implode(',', array_fill(0,count($codigos),'?'));
  $sql = "SELECT ap.*, ca.codigo, ca.nombre AS accion_nombre, cu.nombre AS unidad_nombre, cz.nombre AS zona_nombre,
                 crd.nombre AS rango_destino, cro.nombre AS rango_origen
          FROM acciones_personal ap
          JOIN cat_acciones ca ON ca.id = ap.tipo_accion_id
          LEFT JOIN cat_unidades cu ON cu.id = ap.unidad_id
          LEFT JOIN cat_zonas cz ON cz.id = cu.zona_id
          LEFT JOIN cat_rangos crd ON crd.id = ap.rango_destino_id
          LEFT JOIN cat_rangos cro ON cro.id = ap.rango_origen_id
         WHERE ap.empleado_id = ? AND ca.codigo IN ($in)
      ORDER BY ap.fecha DESC, ap.id_accion DESC";
  $rows = fetchAll($pdo, $sql, array_merge([$id], $codigos));
  foreach($rows as &$r){ $r['origen_nombre'] = $originById[$r['id_accion']] ?? ''; }
  return $rows;
}
function accionesCategoria($pdo, $id, $categoria, $originById){
  $sql = "SELECT ap.*, ca.codigo, ca.nombre AS accion_nombre, cu.nombre AS unidad_nombre, cz.nombre AS zona_nombre
          FROM acciones_personal ap
          JOIN cat_acciones ca ON ca.id = ap.tipo_accion_id
          LEFT JOIN cat_unidades cu ON cu.id = ap.unidad_id
          LEFT JOIN cat_zonas cz ON cz.id = cu.zona_id
         WHERE ap.empleado_id = ? AND ca.categoria = ?
      ORDER BY ap.fecha DESC, ap.id_accion DESC";
  $rows = fetchAll($pdo, $sql, [$id, $categoria]);
  foreach($rows as &$r){ $r['origen_nombre'] = $originById[$r['id_accion']] ?? ''; }
  return $rows;
}
$traslados   = acciones($pdo, $id, ['02'], $originById);
$rotaciones  = acciones($pdo, $id, ['06'], $originById);
$ascensos    = acciones($pdo, $id, ['03'], $originById);
$permisos    = accionesCategoria($pdo, $id, 'Licencias', $originById);
$vacTomadas  = acciones($pdo, $id, ['05','18','19','36','37'], $originById);
$vacPend     = acciones($pdo, $id, ['10'], $originById);
$sanciones   = accionesCategoria($pdo, $id, 'RRLL', $originById);
$asignCargo  = acciones($pdo, $id, ['17'], $originById);
$sobreUni    = acciones($pdo, $id, ['31'], $originById);
$incapac     = acciones($pdo, $id, ['50'], $originById);
$cambioDep   = acciones($pdo, $id, ['57'], $originById);

// Estudios y evaluaciones (resumen)
$educFormal = fetchAll($pdo, "SELECT es.fecha, cc.nombre AS curso, ce.nombre AS especialidad
                               FROM estudios es
                               LEFT JOIN cat_cursos cc ON cc.id = es.curso_id
                               LEFT JOIN cat_especialidades ce ON ce.id = es.especialidad_id
                              WHERE es.empleado_id = ? ORDER BY es.fecha DESC", [$id]);

$benef = fetchAll($pdo, "SELECT f.*, cp.nombre AS parentesco
                          FROM familiares f
                          LEFT JOIN cat_parentescos cp ON cp.id = f.parentesco_id
                         WHERE f.empleado_id = ? ORDER BY f.nombre, f.apellido", [$id]);
$totalPorc = 0.0; foreach ($benef as $b) { $totalPorc += (float)($b['porcentaje'] ?? 0); }
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Hoja de Vida Laboral</title>
  <style>
    page { margin: 15mm 15mm 20mm 20mm; }
    body{ font-family: Arial, Helvetica, sans-serif; font-size: 11px; color:#000; }
    .page{ width:100%; min-height:260mm; position:relative; page-break-after:always; }
    .header-centro{ text-align:center; font-size:12px; font-weight:bold; margin-bottom:10px; }
    .title{ margin-top:4px; text-decoration:underline; }
    .fila{ display:flex; justify-content:space-between; margin-bottom:2px; gap:12px; }
    .label{ font-weight:bold; }
    .section-title{ text-align:center; font-weight:bold; margin:8px 0 4px; text-decoration:underline; }
    table{ width:100%; border-collapse:collapse; margin-top:4px; margin-bottom:6px; }
    th, td{ border:1px solid #000; padding:2px 3px; }
    th{ font-weight:bold; text-align:left; }
    .right{ text-align:right; }
    .center{ text-align:center; }
    .small{ font-size:9px; }
    .footer{ position:absolute; bottom:0; width:100%; font-size:9px; }
    .footer .fila{ justify-content:space-between; }
    .foto{ position:absolute; right:10mm; top:30mm; width:32mm; height:38mm; border:1px solid #000; text-align:center; line-height:38mm; font-size:9px; }
    img.photo{ width:32mm; height:38mm; object-fit:cover; }
  </style>
<style>
  :root{ --page-w:210mm; --page-h:297mm; }
  body{ background:#f3f4f6; margin:0; }
  .page{ width:var(--page-w); min-height:var(--page-h); margin:10mm auto; background:#fff; position:relative; page-break-after:always; box-shadow:0 0 8px rgba(0,0,0,.08); padding:0 10mm 16mm 10mm; box-sizing:border-box; }
  .page:last-child{ page-break-after:auto; }
  table, tr, td, th { page-break-inside: avoid; }
  .actions{ position:sticky; bottom:0; background:#fff; border-top:1px solid #e5e7eb; padding:12px; display:flex; gap:10px; justify-content:center; }
  .btn{ padding:10px 14px; border-radius:6px; border:1px solid #cbd5e1; background:#0b5ed7; color:#fff; cursor:pointer; font-size:14px; text-decoration:none; }
  .btn.secondary{ background:#334155; }
  .btn.ghost{ background:#fff; color:#0b5ed7; border-color:#0b5ed7; }
  @page{ size:A4; margin:12mm; }
  @media print{
    body{ background:#fff; }
    .actions, .noprint{ display:none !important; }
    .page{ margin:0; box-shadow:none; padding:0; width:auto; min-height:auto; }
  }
</style>
</head>
<body>

<!-- =================== PAGINA 1 =================== -->
<div class="page">
  <div class="header-centro">
    MINISTERIO DE SEGURIDAD PÚBLICA<br>
    POLICÍA NACIONAL DE PANAMÁ<br>
    DIRECCIÓN NACIONAL DE RECURSOS HUMANOS<br>
    <span class="title">HOJA DE VIDA LABORAL</span>
  </div>

  <div class="foto">
    <?php if($cedula): ?><img class="photo" src="ver_foto.php?cedula=<?=urlencode($cedula)?>" alt="Foto"><?php else: ?>FOTO<?php endif; ?>
  </div>

  <!-- DATOS GENERALES -->
  <div class="section-title">DATOS GENERALES</div>
  <div class="fila">
    <div><span class="label">Nombre:</span> <?=pad($nombreCompleto)?></div>
    <div><span class="label">Cédula:</span> <?=pad($cedula)?></div>
  </div>
  <div class="fila">
    <div><span class="label">Rango:</span> <?=pad($ua['rango_actual'] ?? $emp['rango_base'] ?? '')?></div>
    <div><span class="label">Posición:</span> <?=pad($emp['nemp'] ?? '')?></div>
  </div>
  <div class="fila">
    <div><span class="label">Ubicación:</span> <?=pad($ua['zona_nombre'] ?? $ua['unidad_nombre'] ?? '')?></div>
    <div><span class="label">Asignado:</span> <?=pad('')?></div>
  </div>
  <div class="fila">
    <div><span class="label">Fecha de nacimiento:</span> <?=pad('')?></div>
    <div><span class="label">Seguro Social:</span> <?=pad('')?></div>
    <div><span class="label">Tipo de Sangre:</span> <?=pad($emp['tipo_sangre'] ?? '')?></div>
  </div>
  <div class="fila">
    <div style="flex:1"><span class="label">Dirección Residencial:</span> <?=pad('')?></div>
  </div>
  <div class="fila">
    <div><span class="label">Teléfono:</span> <?=pad('')?></div>
  </div>

  <!-- DATOS DE SERVICIO -->
  <div class="section-title">DATOS DE SERVICIO</div>
  <div class="fila"><div><span class="label">Estado:</span> <?=pad('')?></div></div>
  <div class="fila">
    <div><span class="label">Tiempo de Servicio Total:</span> <?=pad($tiempoServicioTotal)?></div>
    <div><span class="label">Rango Actual:</span> <?=pad($ua['rango_actual'] ?? $emp['rango_base'] ?? '')?></div>
  </div>
  <div class="fila">
    <div><span class="label">Última Fecha de Ingreso:</span> <?=pad(fdate($fechaNombramiento))?></div>
    <div><span class="label">Tiempo en la Dependencia:</span> <?=pad($tiempoDependencia)?></div>
  </div>
  <div class="fila">
    <div><span class="label">Fecha de último ascenso:</span> <?=pad(fdate($fechaAscenso))?></div>
    <div><span class="label">Tiempo en el Rango:</span> <?=pad($tiempoRango)?></div>
  </div>
  <div class="fila">
    <div><span class="label">Fecha de último traslado:</span> <?=pad(fdate($fechaTraslado))?></div>
    <div><span class="label">Último Periodo continuo:</span> <?=pad('')?></div>
  </div>
  <div class="fila">
    <div><span class="label">Fecha de Última Vacaciones:</span> <?=pad(fdate($fechaVacacion))?></div>
  </div>

  <!-- DATOS DE CONTRATACION -->
  <div class="section-title">DATOS DE CONTRATACION</div>
  <div class="fila"><div><span class="label">Fecha de Nombramiento:</span> <?=pad(fdate($fechaNombramiento))?></div></div>
  <div class="fila"><div><span class="label">Rango:</span> <?=pad($emp['rango_base'] ?? '')?></div></div>
  <div class="fila"><div style="flex:1"><span class="label">Dependencia:</span> <?=pad($ua['zona_nombre'] ?? $ua['unidad_nombre'] ?? '')?></div></div>

  <!-- NIVEL EDUCATIVO -->
  <div class="section-title">NIVEL EDUCATIVO</div>
  <table>
    <tr><th style="width:18%">NIVEL</th><th style="width:12%">FECHA</th><th style="width:70%">TITULO / INSTITUCIÓN</th></tr>
    <?php if(!$educFormal): ?>
      <tr><td colspan="3" class="center">Sin registros</td></tr>
    <?php else: foreach($educFormal as $ne): ?>
      <tr>
        <td><?=pad('')?></td>
        <td><?=pad(fdate($ne['fecha'] ?? ''))?></td>
        <td><?=pad($ne['curso'] ?? '')?><br><?=pad($ne['especialidad'] ?? '')?></td>
      </tr>
    <?php endforeach; endif; ?>
  </table>

  <!-- EDUCACION CONTINUA -->
  <div class="section-title">EDUCACION CONTINUA</div>
  <table>
    <tr><th style="width:15%">TIPO</th><th style="width:12%">FECHA</th><th style="width:55%">ESPECIALIDAD</th><th style="width:18%">HORAS / DIAS</th></tr>
    <tr><td colspan="4" class="center">—</td></tr>
  </table>

  <div class="footer">
    <div class="fila">
      <div>Pagina 1 de 4</div>
      <div>Usuario: _________________________</div>
      <div>Ubicación: DIREH/TRAMITE Y ACCION.PERSONA &nbsp;&nbsp; Fecha: ____/____/______</div>
    </div>
  </div>
</div>

<!-- =================== PAGINA 2 =================== -->
<div class="page">
  <div class="header-centro">HOJA DE VIDA LABORAL</div>
  <div class="small">Posición: <?=pad($emp['nemp'] ?? '')?> &nbsp;&nbsp;&nbsp; <?=pad($nombreCompleto)?> &nbsp;&nbsp;&nbsp; Cédula: <?=pad($cedula)?></div>

  <!-- TRASLADOS -->
  <div class="section-title" style="text-align:left">TRASLADOS</div>
  <table>
    <tr><th style="width:10%">RANGO</th><th style="width:12%">FECHA</th><th style="width:8%">OGD</th><th style="width:35%">DESTINO</th><th style="width:35%">ORIGEN</th></tr>
    <?php if(!$traslados): ?><tr><td colspan="5" class="center">—</td></tr><?php endif; ?>
    <?php foreach($traslados as $t): ?>
      <tr>
        <td><?=pad($t['rango_destino'] ?? $t['rango_origen'] ?? '')?></td>
        <td><?=pad(fdate($t['fecha'] ?? ''))?></td>
        <td><?=pad($t['decreto_numero'] ?? $t['acta_numero'] ?? '')?></td>
        <td><?=pad($t['unidad_nombre'] ?? $t['zona_nombre'] ?? '')?></td>
        <td><?=pad($t['origen_nombre'] ?? '')?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <!-- ROTACION -->
  <div class="section-title" style="text-align:left">ROTACION</div>
  <table>
    <tr><th style="width:10%">RANGO</th><th style="width:12%">FECHA</th><th style="width:8%">OGD</th><th style="width:35%">DESTINO</th><th style="width:35%">ORIGEN</th></tr>
    <?php if(!$rotaciones): ?><tr><td colspan="5" class="center">—</td></tr><?php endif; ?>
    <?php foreach($rotaciones as $r): ?>
      <tr>
        <td><?=pad($r['rango_destino'] ?? $r['rango_origen'] ?? '')?></td>
        <td><?=pad(fdate($r['fecha'] ?? ''))?></td>
        <td><?=pad($r['decreto_numero'] ?? $r['acta_numero'] ?? '')?></td>
        <td><?=pad($r['unidad_nombre'] ?? $r['zona_nombre'] ?? '')?></td>
        <td><?=pad($r['origen_nombre'] ?? '')?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <!-- ASCENSO -->
  <div class="section-title" style="text-align:left">ASCENSO</div>
  <table>
    <tr><th style="width:27%">ASCENDIDO A:</th><th style="width:35%">DEPENDENCIA</th><th style="width:12%">FECHA</th><th style="width:10%">OGD</th></tr>
    <?php if(!$ascensos): ?><tr><td colspan="4" class="center">—</td></tr><?php endif; ?>
    <?php foreach($ascensos as $a): ?>
      <tr>
        <td><?=pad($a['rango_destino'] ?? '')?></td>
        <td><?=pad($a['unidad_nombre'] ?? $a['zona_nombre'] ?? '')?></td>
        <td><?=pad(fdate($a['fecha'] ?? ''))?></td>
        <td><?=pad($a['decreto_numero'] ?? $a['acta_numero'] ?? '')?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <!-- PERMISOS (primer bloque) -->
  <div class="section-title" style="text-align:left">PERMISOS</div>
  <table>
    <tr><th style="width:10%">RANGO</th><th style="width:35%">DEPENDENCIA</th><th style="width:12%">FECHA</th><th style="width:8%">OGD</th><th style="width:10%">TIEMPO</th></tr>
    <?php if(!$permisos): ?><tr><td colspan="5" class="center">—</td></tr><?php endif; ?>
    <?php foreach($permisos as $p): ?>
      <tr>
        <td><?=pad($p['rango_destino'] ?? $p['rango_origen'] ?? '')?></td>
        <td><?=pad($p['unidad_nombre'] ?? $p['zona_nombre'] ?? '')?></td>
        <td><?=pad(fdate($p['fecha'] ?? ''))?></td>
        <td><?=pad($p['decreto_numero'] ?? $p['acta_numero'] ?? '')?></td>
        <td><?=pad($p['dias'] ?? '')?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <div class="footer">
    <div class="fila">
      <div>Pagina 2 de 4</div>
      <div>Usuario: _________________________</div>
      <div>Ubicación: DIREH/TRAMITE Y ACCION.PERSONA &nbsp;&nbsp; Fecha: ____/____/______</div>
    </div>
  </div>
</div>

<!-- =================== PAGINA 3 =================== -->
<div class="page">
  <div class="header-centro">HOJA DE VIDA LABORAL</div>
  <div class="small">Posición: <?=pad($emp['nemp'] ?? '')?> &nbsp;&nbsp;&nbsp; <?=pad($nombreCompleto)?> &nbsp;&nbsp;&nbsp; Cédula: <?=pad($cedula)?></div>

  <!-- VACACIONES TOMADAS -->
  <div class="section-title" style="text-align:left">VACACIONES TOMADAS</div>
  <table>
    <tr><th style="width:10%">RANGO</th><th style="width:35%">DEPENDENCIA</th><th style="width:12%">FECHA</th><th style="width:8%">OGD</th><th style="width:10%">TIEMPO</th></tr>
    <?php if(!$vacTomadas): ?><tr><td colspan="5" class="center">—</td></tr><?php endif; ?>
    <?php foreach($vacTomadas as $v): ?>
      <tr>
        <td><?=pad($v['rango_destino'] ?? $v['rango_origen'] ?? '')?></td>
        <td><?=pad($v['unidad_nombre'] ?? $v['zona_nombre'] ?? '')?></td>
        <td><?=pad(fdate($v['fecha'] ?? ''))?></td>
        <td><?=pad($v['decreto_numero'] ?? $v['acta_numero'] ?? '')?></td>
        <td><?=pad($v['dias'] ?? '')?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <!-- VACACIONES PENDIENTES TOMADAS -->
  <div class="section-title" style="text-align:left">VACACIONES PENDIENTES TOMADAS</div>
  <table>
    <tr><th style="width:10%">RANGO</th><th style="width:35%">DEPENDENCIA</th><th style="width:12%">FECHA</th><th style="width:8%">OGD</th><th style="width:10%">TIEMPO</th></tr>
    <?php if(!$vacPend): ?><tr><td colspan="5" class="center">—</td></tr><?php endif; ?>
    <?php foreach($vacPend as $vp): ?>
      <tr>
        <td><?=pad($vp['rango_destino'] ?? $vp['rango_origen'] ?? '')?></td>
        <td><?=pad($vp['unidad_nombre'] ?? $vp['zona_nombre'] ?? '')?></td>
        <td><?=pad(fdate($vp['fecha'] ?? ''))?></td>
        <td><?=pad($vp['decreto_numero'] ?? $vp['acta_numero'] ?? '')?></td>
        <td><?=pad($vp['dias'] ?? '')?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <!-- SANCIONES -->
  <div class="section-title" style="text-align:left">SANCIONES</div>
  <table>
    <tr><th style="width:10%">RANGO</th><th style="width:28%">DEPENDENCIA</th><th style="width:12%">FECHA</th><th style="width:8%">OGD</th><th style="width:8%">DIAS</th><th style="width:6%">TIPO</th><th style="width:28%">SANCIÓN</th></tr>
    <?php if(!$sanciones): ?><tr><td colspan="7" class="center">—</td></tr><?php endif; ?>
    <?php foreach($sanciones as $s): ?>
      <tr>
        <td><?=pad($s['rango_destino'] ?? $s['rango_origen'] ?? '')?></td>
        <td><?=pad($s['unidad_nombre'] ?? $s['zona_nombre'] ?? '')?></td>
        <td><?=pad(fdate($s['fecha'] ?? ''))?></td>
        <td><?=pad($s['decreto_numero'] ?? $s['acta_numero'] ?? '')?></td>
        <td><?=pad($s['dias'] ?? '')?></td>
        <td><?=pad('')?></td>
        <td><?=pad($s['descripcion'] ?? '')?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <div class="footer">
    <div class="fila">
      <div>Pagina 3 de 4</div>
      <div>Usuario: _________________________</div>
      <div>Ubicación: DIREH/TRAMITE Y ACCION.PERSONA &nbsp;&nbsp; Fecha: ____/____/______</div>
    </div>
  </div>
</div>

<!-- =================== PAGINA 4 =================== -->
<div class="page">
  <div class="header-centro">HOJA DE VIDA LABORAL</div>
  <div class="small">Posición: <?=pad($emp['nemp'] ?? '')?> &nbsp;&nbsp;&nbsp; <?=pad($nombreCompleto)?> &nbsp;&nbsp;&nbsp; Cédula: <?=pad($cedula)?></div>

  <!-- ASIGNACION DEL CARGO -->
  <div class="section-title" style="text-align:left">ASIGNACION DEL CARGO</div>
  <table>
    <tr><th style="width:10%">RANGO</th><th style="width:35%">DEPENDENCIA</th><th style="width:12%">FECHA</th><th style="width:8%">OGD</th><th style="width:35%">CARGO</th></tr>
    <?php if(!$asignCargo): ?><tr><td colspan="5" class="center">—</td></tr><?php endif; ?>
    <?php foreach($asignCargo as $ac): ?>
      <tr>
        <td><?=pad($ac['rango_destino'] ?? $ac['rango_origen'] ?? '')?></td>
        <td><?=pad($ac['unidad_nombre'] ?? $ac['zona_nombre'] ?? '')?></td>
        <td><?=pad(fdate($ac['fecha'] ?? ''))?></td>
        <td><?=pad($ac['decreto_numero'] ?? $ac['acta_numero'] ?? '')?></td>
        <td><?=pad($ac['descripcion'] ?? '')?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <!-- SOB.SUEL.T.UNIVERSITARIO -->
  <div class="section-title" style="text-align:left">SOB.SUEL.T.UNIVERSITARIO</div>
  <table>
    <tr><th style="width:10%">RANGO</th><th style="width:40%">DEPENDENCIA</th><th style="width:12%">FECHA</th><th style="width:8%">TIPO</th><th style="width:15%">RESUELTO</th></tr>
    <?php if(!$sobreUni): ?><tr><td colspan="5" class="center">—</td></tr><?php endif; ?>
    <?php foreach($sobreUni as $su): ?>
      <tr>
        <td><?=pad($su['rango_destino'] ?? $su['rango_origen'] ?? '')?></td>
        <td><?=pad($su['unidad_nombre'] ?? $su['zona_nombre'] ?? '')?></td>
        <td><?=pad(fdate($su['fecha'] ?? ''))?></td>
        <td><?=pad('')?></td>
        <td><?=pad($su['decreto_numero'] ?? $su['acta_numero'] ?? '')?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <!-- INCAPACIDAD -->
  <div class="section-title" style="text-align:left">INCAPACIDAD</div>
  <table>
    <tr><th style="width:10%">RANGO</th><th style="width:40%">DEPENDENCIA</th><th style="width:12%">FECHA</th><th style="width:8%">OGD</th><th style="width:10%">TIEMPO</th></tr>
    <?php if(!$incapac): ?><tr><td colspan="5" class="center">—</td></tr><?php endif; ?>
    <?php foreach($incapac as $i): ?>
      <tr>
        <td><?=pad($i['rango_destino'] ?? $i['rango_origen'] ?? '')?></td>
        <td><?=pad($i['unidad_nombre'] ?? $i['zona_nombre'] ?? '')?></td>
        <td><?=pad(fdate($i['fecha'] ?? ''))?></td>
        <td><?=pad($i['decreto_numero'] ?? $i['acta_numero'] ?? '')?></td>
        <td><?=pad($i['dias'] ?? '')?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <!-- CAMBIO DE DEPENDENCIA -->
  <div class="section-title" style="text-align:left">CAMBIO DE DEPENDENCIA</div>
  <table>
    <tr><th style="width:10%">RANGO</th><th style="width:12%">FECHA</th><th style="width:8%">OGD</th><th style="width:35%">DESTINO</th><th style="width:35%">ORIGEN</th></tr>
    <?php if(!$cambioDep): ?><tr><td colspan="5" class="center">—</td></tr><?php endif; ?>
    <?php foreach($cambioDep as $cd): ?>
      <tr>
        <td><?=pad($cd['rango_destino'] ?? $cd['rango_origen'] ?? '')?></td>
        <td><?=pad(fdate($cd['fecha'] ?? ''))?></td>
        <td><?=pad($cd['decreto_numero'] ?? $cd['acta_numero'] ?? '')?></td>
        <td><?=pad($cd['unidad_nombre'] ?? $cd['zona_nombre'] ?? '')?></td>
        <td><?=pad($cd['origen_nombre'] ?? '')?></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <!-- BENEFICIARIOS -->
  <div class="section-title" style="text-align:left">BENEFICIARIOS</div>
  <table>
    <tr><th style="width:25%">NOMBRE</th><th style="width:25%">APELLIDO</th><th style="width:30%">PARENTESCO</th><th style="width:10%">%</th></tr>
    <?php if(!$benef): ?><tr><td colspan="4" class="center">—</td></tr><?php endif; ?>
    <?php foreach($benef as $b): ?>
      <tr>
        <td><?=pad($b['nombre'] ?? '')?></td>
        <td><?=pad($b['apellido'] ?? '')?></td>
        <td><?=pad($b['parentesco'] ?? '')?></td>
        <td class="right"><?=pad(number_format((float)($b['porcentaje'] ?? 0), 2, ',', ''))?></td>
      </tr>
    <?php endforeach; ?>
    <tr>
      <td colspan="3" class="right"><strong>TOTAL</strong></td>
      <td class="right"><strong><?=pad(number_format($totalPorc, 2, ',', ''))?></strong></td>
    </tr>
  </table>

  <div class="footer">
    <div class="fila">
      <div>Pagina 4 de 4</div>
      <div>Usuario: _________________________</div>
      <div>Ubicación: DIREH/TRAMITE Y ACCION.PERSONA &nbsp;&nbsp; Fecha: ____/____/______</div>
    </div>
  </div>
</div>

<div class="actions noprint">
  <button class="btn" onclick="window.print()">Imprimir</button>
  <button class="btn secondary" onclick="descargarPDF()">Descargar</button>
  <a class="btn ghost" href="<?= 'detalle.php?id_empleado=' . urlencode((int)($_GET['id_empleado'] ?? 0)) ?>">Volver</a>
</div>
<script>
function descargarHTML(){
  try{
    var ced = <?= json_encode(isset($cedula) ? $cedula : 'empleado') ?> || 'empleado';
    var html = '<!doctype html>' + document.documentElement.outerHTML;
    var blob = new Blob([html], {type:'text/html;charset=utf-8'});
    var a = document.createElement("a");
    a.href = URL.createObjectURL(blob);
    a.download = 'hoja_vida_laboral_'+ced+'.html';
    document.body.appendChild(a);
    a.click();
    setTimeout(function(){ URL.revokeObjectURL(a.href); a.remove(); }, 500);
  }catch(e){ alert("No se pudo descargar: "+e); }
}
function descargarPDF(){
  try{
    var params = new URLSearchParams(window.location.search);
    var id = params.get('id_empleado');
    if(!id){ alert('Falta id_empleado'); return; }
    window.location.href = 'descargar_pdf.php?id_empleado=' + encodeURIComponent(id);
  }catch(e){ alert('No se pudo iniciar la descarga: '+e); }
}
</script>
<div class="noprint" style="text-align:center;margin:16px 0">
  <a href="http://localhost/rendicion_cuentas/recursos_humanos/consultasdepersonal/index.php" style="color:#0b5ed7;text-decoration:none">Ir a Consultas de Personal</a>
</div></body>
</html>


