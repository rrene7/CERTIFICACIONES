<?php
include __DIR__ . '/../../../includes/check_auth.php';
require_once __DIR__ . '/../../../includes/security.php';
require_once __DIR__ . '/../../../db.php';
require_once __DIR__.'/rrhh_peticionario.php';
require_once __DIR__.'/catalogo.php';
header('Cache-Control: private, no-store');
$peticionario = null;
try { $peticionario = cert_rrhh_peticionario($conn); }
catch (Throwable $e) { error_log('Certificaciones: consulta RRHH no disponible'); }
require_once __DIR__.'/atencion_presencial.php';
$presencialAllowed=false;$modo='personal';$resultados=[];$busqueda='';$seleccion=0;$errorPresencial='';
try{
    $presencialAllowed=cert_presencial_allowed($conn);
    if(($_GET['modo']??'')==='presencial'){
        if(!$presencialAllowed){http_response_code(403);exit('Atención presencial no autorizada');}
        $modo='presencial';$peticionario=null;
        $busqueda=mb_substr(trim((string)($_POST['buscar']??'')),0,100);
        $seleccion=filter_var($_POST['beneficiario_id']??0,FILTER_VALIDATE_INT)?:0;
        if($_SERVER['REQUEST_METHOD']==='POST'){
            if(!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Sesión expirada');}
            $pdo=cert_directory_db();
            if($seleccion)$peticionario=cert_presencial_person($pdo,$seleccion);
            elseif($busqueda!=='')$resultados=cert_presencial_search($pdo,$busqueda);
        }
    }
}catch(Throwable $ex){$errorPresencial='No se pudo consultar el directorio. Verifique los permisos de lectura.';if($modo==='presencial')$peticionario=null;}
if($modo==='personal'&&($peticionario['estado']??'')!=='Activo')$peticionario=null;
function cert_val($key) { global $peticionario; return htmlspecialchars((string)($peticionario[$key] ?? ''), ENT_QUOTES, 'UTF-8'); }
include __DIR__ . '/../../../header.php';
?>

<style>
.cert-request{max-width:1000px;margin:auto;color:#25354a}
.cert-request .card{border:1px solid #dce4ed;border-radius:12px;box-shadow:0 3px 15px #0033660b}
.cert-request fieldset{border:1px solid #e0e6ed;border-radius:9px;padding:14px 16px;margin:0 0 14px;min-width:0}
.cert-request legend{float:none;width:auto;font-size:.95rem;font-weight:650;color:#003366;padding:0 7px;margin:0}
.cert-request .form-label{font-size:.83rem;font-weight:600;margin-bottom:4px}
.cert-request .form-control,.cert-request .form-select{font-size:.9rem;min-height:36px;border-color:#cfd9e4}
.cert-request .btn{font-size:.88rem;padding:7px 15px;border-radius:6px}
.cert-request .saludo-box{font-size:.9rem;line-height:1.55}
.cert-request .form-control:focus,.cert-request .form-select:focus{border-color:#527ea8;box-shadow:0 0 0 .16rem #00336618}
@media(max-width:576px){.cert-request fieldset{padding:10px}.cert-request .card-body{padding:12px!important}}
</style>
<div class="container cert-request py-3">
  <div class="card">
    <div class="card-body p-3 p-md-4">
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div><h4 class="mb-1 fw-bold" style="color:#003366">Nueva solicitud de certificación</h4><p class="text-muted small mb-0">Dirección Nacional de Recursos Humanos · Complete los datos del trámite.</p></div>
        <a href="panel.php" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-list me-1"></i> Mis solicitudes</a>
      </div>

      <?php if($presencialAllowed):?><div class="d-flex gap-2 mb-3"><a href="index.php" class="btn btn-sm <?=$modo==='personal'?'btn-primary':'btn-outline-primary'?>">Solicitud personal</a><a href="?modo=presencial" class="btn btn-sm <?=$modo==='presencial'?'btn-primary':'btn-outline-primary'?>">Atención presencial</a><a href="drp_registro.php" class="btn btn-sm btn-outline-primary">Solicitud institucional DRP</a></div><?php endif;?>
      <?php if($modo==='presencial'):?>
      <fieldset><legend>Buscar peticionario por cédula</legend>
      <form method="post" action="?modo=presencial" class="d-flex gap-2"><?=csrf_input()?><input name="buscar" class="form-control" maxlength="100" required placeholder="Número de cédula tal como aparece en RRHH2029" value="<?=htmlspecialchars($busqueda,ENT_QUOTES,'UTF-8')?>"><button class="btn btn-primary">Buscar</button></form>
      <?php if($errorPresencial):?><p class="text-danger small mt-2"><?=htmlspecialchars($errorPresencial,ENT_QUOTES,'UTF-8')?></p><?php endif;?>
      <?php foreach($resultados as $b):?><form method="post" action="?modo=presencial" class="d-flex align-items-center justify-content-between border-bottom py-2 small"><?=csrf_input()?><input type="hidden" name="beneficiario_id" value="<?=(int)$b['id']?>"><span><?=htmlspecialchars($b['nombre'].' · Cédula: '.$b['cedula'].' · Posición registrada: '.$b['posicion'].' · '.$b['estado_rrhh'],ENT_QUOTES,'UTF-8')?></span><button class="btn btn-sm btn-outline-primary">Seleccionar</button></form><?php endforeach;?>
      <?php if($busqueda!==''&&!$resultados&&!$errorPresencial):?><p class="small text-muted mt-2">No se encontró esa cédula en RRHH2029. Verifique el número y los guiones.</p><?php endif;?>
      </fieldset><?php endif;?>
      <form action="generar_pdf.php" method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
        <?php echo csrf_input(); ?><input type="hidden" name="modo" value="<?=htmlspecialchars($modo,ENT_QUOTES,'UTF-8')?>"><?php if($modo==='presencial'):?><input type="hidden" name="beneficiario_id" value="<?=(int)($peticionario['id']??0)?>"><?php endif;?>

        <fieldset>
          <legend><i class="fa-solid fa-file-lines me-1"></i> Información de la solicitud</legend>
          <div class="row g-2 mb-2">
            <div class="col-md-4">
              <label class="form-label">Fecha</label>
              <input type="date" name="fecha" class="form-control" value="<?= htmlspecialchars((new DateTimeImmutable('now', new DateTimeZone('America/Panama')))->format('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div class="col-md-8">
              <label class="form-label">Lugar</label>
              <input type="text" name="lugar" class="form-control" placeholder="Ej: Panamá" value="Panamá" required>
            </div>
          </div>

          <div class="mt-3">
            <label class="form-label">Tipo de Certificación Solicitada</label>
            <select id="cert-tipo" name="tipo" class="form-select" required>
              <option value="">Seleccione...</option>
              <?php foreach (cert_catalogo_grupos() as $grupo => $tipos): ?>
              <optgroup label="<?= htmlspecialchars($grupo, ENT_QUOTES, 'UTF-8') ?>">
                <?php foreach ($tipos as $opcion): if($opcion==='DRP')continue; ?>
                  <option value="<?= htmlspecialchars($opcion, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($opcion, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
              </optgroup>
              <?php endforeach; ?>
              <option value="Otros">Otros</option>
            </select>
          </div>
          <div class="mt-2" id="cert-otro-wrap" hidden>
            <label class="form-label" for="cert-otro">Especifique la certificación *</label>
            <input id="cert-otro" name="otro_tipo" class="form-control" maxlength="120">
          </div>
          <div class="mt-2">
            <label class="form-label" for="cert-motivo">Motivo o uso de la solicitud</label>
            <textarea id="cert-motivo" name="otros" class="form-control" rows="2" maxlength="300" placeholder="Ej.: trámite laboral, bancario o jubilación"></textarea>
          </div>
        
          <div class="saludo-box" style="background:#f4f7fb;border-left:3px solid #003366;padding:10px 12px;border-radius:5px;margin-top:12px;">
            Señor Director:<br>
            Con muestras de respeto solicito de no mediar inconveniente la siguiente certificación:
            <span id="cert-narrativa" class="fw-semibold">[Seleccione una certificación]</span><span id="cert-uso"></span>.
          </div>
        </fieldset>

        <fieldset>
          <legend><i class="fa-solid fa-id-card me-1"></i> Datos generales del peticionario</legend>

          <?php if ($peticionario): ?>
          <p class="small text-success mb-2"><i class="fa-solid fa-check-circle me-1"></i> Datos verificados en RRHH2029</p>
          <?php else: ?>
          <div class="alert alert-warning py-2 small"><?=$modo==='presencial'?'Seleccione un peticionario válido antes de registrar.':'No se pudo verificar su vinculación activa con RRHH2029.'?></div>
          <?php endif; ?>
          <div class="row g-2">
            <div class="col-md-3">
              <label class="form-label">Posición</label>
              <input type="text" name="posicion" class="form-control" value="<?= cert_val('posicion') ?>" readonly>
            </div>
            <div class="col-md-9">
              <label class="form-label">Nombre y Apellido</label>
              <input type="text" name="nombre" class="form-control" value="<?= cert_val('nombre') ?>" readonly>
            </div>
            <div class="col-md-3">
              <label class="form-label">Cédula</label>
              <input type="text" name="cedula" class="form-control" value="<?= cert_val('cedula') ?>" readonly>
            </div>
            <div class="col-md-3">
              <label class="form-label">N° Seguro Social</label>
              <input type="text" name="nss" class="form-control" value="<?= cert_val('nss') ?>" readonly>
            </div>

            <div class="col-md-3">
              <label class="form-label">Rango</label>
              <input name="rango" class="form-control" value="<?= cert_val('rango') ?>" readonly>
            </div>

            <div class="col-md-3">
              <label class="form-label">Planilla</label>
              <input type="text" name="planilla" class="form-control" placeholder="Si aplica" maxlength="20">
            </div>
            <div class="col-md-3">
              <label class="form-label">Estado</label>
              <input id="cert-estado" name="estado" class="form-control" value="<?= cert_val('estado') ?>" readonly>
            </div>

            <div class="col-md-4" id="cert-parentesco-wrap" hidden>
              <label class="form-label">Parentesco</label>
              <input type="text" name="parentesco" class="form-control">
            </div>
            <div class="col-md-4">
              <label class="form-label">Dirección, Zona o Servicio</label>
              <input type="text" name="lugar_trabajo" class="form-control" value="<?= cert_val('lugar_trabajo') ?>" readonly>
            </div>
            <div class="col-md-4" id="cert-jubilacion-wrap" hidden>
              <label class="form-label">Fecha de Jubilación</label>
              <input type="date" name="fecha_jubilacion" class="form-control" value="<?= cert_val('fecha_jubilacion') ?>" readonly>
            </div>
            <div class="col-md-4">
              <label class="form-label">Teléfono Localizable</label>
              <input type="tel" name="telefono" class="form-control" value="<?= cert_val('telefono') ?>" maxlength="30" required>
            </div>
            
          </div>
        </fieldset>

        <?php if($modo==='presencial'):?><fieldset><legend>Contacto y entrega</legend><div class="row g-2"><div class="col-md-7"><label class="form-label">Correo electrónico</label><input type="email" name="correo_entrega" maxlength="254" class="form-control"></div><div class="col-md-5"><label class="form-label">Medio preferido</label><select name="medio_entrega" class="form-select"><option value="presencial">Retiro presencial</option><option value="correo">Correo electrónico</option><option value="whatsapp">WhatsApp</option></select></div></div><label class="form-check small mt-2"><input class="form-check-input" type="checkbox" name="consentimiento" value="1" required> Identidad y contacto verificados; el peticionario autoriza el medio de entrega seleccionado.</label></fieldset><?php endif;?>
        <fieldset><legend><i class="fa-solid fa-paperclip me-1"></i> Documentos de respaldo</legend><p class="small text-muted mb-2">Adjuntar cédula u otros documentos de respaldo (PDF, JPG, PNG). El almacenamiento de adjuntos aún no está habilitado.</p><input type="file" name="archivos[]" class="form-control" multiple accept=".pdf,.jpg,.jpeg,.png" disabled></fieldset>
        <div class="d-flex flex-wrap justify-content-end gap-2 mt-3">
          <button type="submit" <?= $peticionario ? '' : 'disabled' ?> class="btn btn-dnrh" style="background-color:#002B7F;color:#fff;border:none;"><i class="fa-solid fa-check me-1"></i> Registrar solicitud</button>
          <button type="reset" class="btn btn-outline-secondary">Limpiar</button>
        </div>

      </form>
    </div>
  </div>
</div>

<script>
(() => {
  const tipo = document.getElementById('cert-tipo');
  const otro = document.getElementById('cert-otro');
  const motivo = document.getElementById('cert-motivo');
  const estado = document.getElementById('cert-estado');
  function actualizar() {
    const esOtro = tipo.value === 'Otros';
    document.getElementById('cert-otro-wrap').hidden = !esOtro;
    otro.required = esOtro;
    otro.disabled = !esOtro;
    document.getElementById('cert-narrativa').textContent = (esOtro ? otro.value.trim() : tipo.value) || '[Seleccione una certificación]';
    document.getElementById('cert-uso').textContent = motivo.value.trim() ? ', para efectos de ' + motivo.value.trim() : '';
    const parentesco = estado.value === 'Q.E.P.D.' || estado.value === 'Parentesco';
    document.getElementById('cert-parentesco-wrap').hidden = !parentesco;
    document.querySelector('[name=parentesco]').disabled = !parentesco;
    document.getElementById('cert-jubilacion-wrap').hidden = estado.value !== 'Jubilado';
    document.querySelector('[name=fecha_jubilacion]').disabled = estado.value !== 'Jubilado';
  }
  [tipo,otro,motivo,estado].forEach(el => el.addEventListener('input', actualizar));
  actualizar();
  document.querySelector('.needs-validation').addEventListener('reset', () => setTimeout(actualizar,0));
  const forms = document.querySelectorAll('.needs-validation');
  Array.from(forms).forEach(form => {
    form.addEventListener('submit', event => {
      if (!form.checkValidity()) {
        event.preventDefault();
        event.stopPropagation();
      }
      form.classList.add('was-validated');
      if (form.checkValidity() && tipo.value === 'Otros') { motivo.value = 'Certificación requerida: ' + otro.value.trim() + (motivo.value.trim() ? '. Motivo: ' + motivo.value.trim() : ''); }
    }, false);
  });
})();
</script>

<?php include __DIR__ . '/../../../footer.php'; ?>
