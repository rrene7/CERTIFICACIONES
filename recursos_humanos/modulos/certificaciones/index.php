<?php
include __DIR__ . '/../../../includes/check_auth.php';
require_once __DIR__ . '/../../../includes/security.php';
require_once __DIR__ . '/../../../db.php';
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

      <form action="generar_pdf.php" method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
        <?php echo csrf_input(); ?>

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
              <option value="Pago de Vacaciones Acumuladas">Pago de Vacaciones Acumuladas</option>
              <option value="Copias Autenticadas">Copias Autenticadas</option>
              <option value="Hoja Mecanizada">Hoja Mecanizada</option>
              <option value="Copias de Formato de Evaluación">Copias de Formato de Evaluación</option>
              <option value="Certificación de Puntajes de Evaluación">Certificación de Puntajes de Evaluación</option>
              <option value="Certificación de Tiempos de Labores (Acciones de Personal)">Certificación de Tiempos de Labores (Acciones de Personal)</option>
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

          <div class="row g-2">
            <div class="col-md-6">
              <label class="form-label">Nombre y Apellido</label>
              <input type="text" name="nombre" class="form-control" required>
            </div>
            <div class="col-md-3">
              <label class="form-label">Cédula</label>
              <input type="text" name="cedula" class="form-control" required>
            </div>
            <div class="col-md-3">
              <label class="form-label">N° Seguro Social</label>
              <input type="text" name="nss" class="form-control">
            </div>

            <div class="col-md-3">
              <label class="form-label">Rango</label>
              <select name="rango" class="form-select" required>
                <option value="">Seleccione...</option>
                <option>MNJ</option>
                <option>Agente</option>
                <option>Cabo Segundo</option>
                <option>Cabo Primero</option>
                <option>Sargento Segundo</option>
                <option>Sargento Primero</option>
                <option>Subteniente</option>
                <option>Teniente</option>
                <option>Capitán</option>
                <option>Mayor</option>
                <option>Subcomisionado</option>
                <option>Comisionado</option>
                <option>Subdirector</option>
                <option>Director</option>
              </select>
            </div>

            <div class="col-md-3">
              <label class="form-label">Posición</label>
              <input type="text" name="posicion" class="form-control">
            </div>
            <div class="col-md-3">
              <label class="form-label">Planilla</label>
              <input type="text" name="planilla" class="form-control">
            </div>
            <div class="col-md-3">
              <label class="form-label">Estado</label>
              <select id="cert-estado" name="estado" class="form-select" required>
                <option value="">Seleccione...</option>
                <option>Activo</option>
                <option>Jubilado</option>
                <option>Inactivo</option>
                <option>Q.E.P.D.</option>
                <option>Parentesco</option>
              </select>
            </div>

            <div class="col-md-4" id="cert-parentesco-wrap" hidden>
              <label class="form-label">Parentesco</label>
              <input type="text" name="parentesco" class="form-control">
            </div>
            <div class="col-md-4">
              <label class="form-label">Lugar Actual de Trabajo</label>
              <input type="text" name="lugar_trabajo" class="form-control">
            </div>
            <div class="col-md-4" id="cert-jubilacion-wrap" hidden>
              <label class="form-label">Fecha de Jubilación</label>
              <input type="date" name="fecha_jubilacion" class="form-control">
            </div>
            <div class="col-md-4">
              <label class="form-label">Teléfono Localizable</label>
              <input type="tel" name="telefono" class="form-control" maxlength="30" required>
            </div>
            
          </div>
        </fieldset>

        <fieldset><legend><i class="fa-solid fa-paperclip me-1"></i> Documentos de respaldo</legend><p class="small text-muted mb-2">Adjuntar cédula u otros documentos de respaldo (PDF, JPG, PNG). El almacenamiento de adjuntos aún no está habilitado.</p><input type="file" name="archivos[]" class="form-control" multiple accept=".pdf,.jpg,.jpeg,.png" disabled></fieldset>
        <div class="d-flex flex-wrap justify-content-end gap-2 mt-3">
          <button type="submit" class="btn btn-dnrh" style="background-color:#002B7F;color:#fff;border:none;"><i class="fa-solid fa-check me-1"></i> Registrar solicitud</button>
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
