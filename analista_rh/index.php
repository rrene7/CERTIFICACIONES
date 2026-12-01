<?php
session_start();
if (!isset($_SESSION['usuario_rol']) || $_SESSION['usuario_rol'] !== 'analista') {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/../db.php';

// KPIs por estado
$estados = ['pendiente'=>0,'en_proceso'=>0,'completada'=>0,'rechazada'=>0];
$q = $conn->query("SELECT estado, COUNT(*) c FROM solicitudes_certificaciones GROUP BY estado");
if ($q) { while($r=$q->fetch_assoc()){ $est = $r['estado']; if(isset($estados[$est])){ $estados[$est]=(int)$r['c']; } } }

$titulo = "Panel Analista - Policía Nacional de Panamá";
$contenido = "
  <div class='mt-3'>
    <div class='row g-3'>
      <div class='col-md-3'>
        <div class='card text-center shadow-sm'>
          <div class='card-body'>
            <div class='text-muted'>Pendientes</div>
            <div class='display-6'>".number_format($estados['pendiente'])."</div>
            <a class='btn btn-sm btn-outline-primary mt-2' href='../recursos_humanos/modulos/certificaciones/panel.php?estado=pendiente'>Ver</a>
          </div>
        </div>
      </div>
      <div class='col-md-3'>
        <div class='card text-center shadow-sm'>
          <div class='card-body'>
            <div class='text-muted'>En proceso</div>
            <div class='display-6'>".number_format($estados['en_proceso'])."</div>
            <a class='btn btn-sm btn-outline-info mt-2' href='../recursos_humanos/modulos/certificaciones/panel.php?estado=en_proceso'>Ver</a>
          </div>
        </div>
      </div>
      <div class='col-md-3'>
        <div class='card text-center shadow-sm'>
          <div class='card-body'>
            <div class='text-muted'>Completadas</div>
            <div class='display-6'>".number_format($estados['completada'])."</div>
            <a class='btn btn-sm btn-outline-success mt-2' href='../recursos_humanos/modulos/certificaciones/panel.php?estado=completada'>Ver</a>
          </div>
        </div>
      </div>
      <div class='col-md-3'>
        <div class='card text-center shadow-sm'>
          <div class='card-body'>
            <div class='text-muted'>Rechazadas</div>
            <div class='display-6'>".number_format($estados['rechazada'])."</div>
            <a class='btn btn-sm btn-outline-danger mt-2' href='../recursos_humanos/modulos/certificaciones/panel.php?estado=rechazada'>Ver</a>
          </div>
        </div>
      </div>
    </div>

    <div class='mt-4 d-flex gap-2'>
      <a class='btn btn-primary' href='../recursos_humanos/modulos/certificaciones/panel.php'>Ir al Panel de Certificaciones</a>
      <a class='btn btn-outline-secondary' href='../recursos_humanos/certificaciones.php?estado=pendiente'>Gestionar (RRHH)</a>
    </div>
  </div>
";

include __DIR__ . "/../admin/plantilla.php";
?>
