<?php
include __DIR__ . '/../../../includes/check_auth.php';
require_once __DIR__ . '/../../../includes/security.php';
require_once __DIR__ . '/../../../db.php';
include __DIR__ . '/../../../header.php';
?>

<div class="container py-4">
  <div class="card">
    <div class="card-body">
      <h4 class="text-center mb-3 text-primary fw-bold">Dirección Nacional de Recursos Humanos</h4>
      <h6 class="text-center text-muted mb-4">Formulario de Solicitud Institucional</h6>

      <form action="generar_pdf.php" method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
        <?php echo csrf_input(); ?>

        <fieldset>
          <legend>Datos Generales</legend>
          <div class="row g-3 mb-2">
            <div class="col-md-4">
              <label class="form-label">Fecha</label>
              <input type="date" name="fecha" class="form-control" required>
            </div>
            <div class="col-md-8">
              <label class="form-label">Lugar</label>
              <input type="text" name="lugar" class="form-control" placeholder="Ej: Panamá" required>
            </div>
          </div>

          <div class="mt-3">
            <label class="form-label">Tipo de Certificación Solicitada</label>
            <select name="tipo" class="form-select" required>
              <option value="">Seleccione...</option>
              <option value="Pago de Vacaciones Acumuladas">Pago de Vacaciones Acumuladas</option>
              <option value="Copias Autenticadas">Copias Autenticadas</option>
              <option value="Hoja Mecanizada">Hoja Mecanizada</option>
              <option value="Copias de Formato de Evaluación">Copias de Formato de Evaluación</option>
              <option value="Certificación de Puntajes de Evaluación">Certificación de Puntajes de Evaluación</option>
              <option value="Certificación de Tiempos de Labores (Acciones de Personal)">Certificación de Tiempos de Labores (Acciones de Personal)</option>
            </select>
          </div>

          <div class="mt-3">
            <label class="form-label">Otros (especifique)</label>
            <textarea name="otros" class="form-control" rows="2"></textarea>
          </div>
        </fieldset>

        <fieldset>
          <legend>Saludo Institucional</legend>
          <div class="saludo-box" style="background:#f0f4ff;border-left:5px solid #002B7F;padding:10px 12px;border-radius:6px;font-style:italic;">
            Señor Director:<br>
            Con muestras de respeto solicito de no mediar inconveniente la siguiente certificación:
            <span class="fw-bold text-primary">(Tipo de solicitud seleccionada arriba)</span>.
          </div>
        </fieldset>

        <fieldset>
          <legend>Datos del Peticionario</legend>

          <div class="row g-3">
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
              <select name="estado" class="form-select" required>
                <option value="">Seleccione...</option>
                <option>Activo</option>
                <option>Jubilado</option>
                <option>Inactivo</option>
                <option>Q.E.P.D.</option>
              </select>
            </div>

            <div class="col-md-4">
              <label class="form-label">Parentesco</label>
              <input type="text" name="parentesco" class="form-control">
            </div>
            <div class="col-md-4">
              <label class="form-label">Lugar Actual de Trabajo</label>
              <input type="text" name="lugar_trabajo" class="form-control">
            </div>
            <div class="col-md-4">
              <label class="form-label">Fecha de Jubilación</label>
              <input type="date" name="fecha_jubilacion" class="form-control">
            </div>
            <div class="col-md-4">
              <label class="form-label">Teléfono Localizable</label>
              <input type="text" name="telefono" class="form-control">
            </div>
            <div class="col-md-8">
              <label class="form-label">Adjuntar Cédula / Documentos</label>
              <input type="file" name="archivos[]" class="form-control" multiple accept=".pdf,.jpg,.jpeg,.png">
            </div>
          </div>
        </fieldset>

        <div class="mt-4 text-end">
          <button type="submit" class="btn btn-dnrh px-4" style="background-color:#002B7F;color:#fff;border:none;">📄 Generar PDF</button>
          <button type="reset" class="btn btn-secondary px-4">🧹 Limpiar</button>
        </div>

      </form>
    </div>
  </div>
</div>

<script>
(() => {
  const forms = document.querySelectorAll('.needs-validation');
  Array.from(forms).forEach(form => {
    form.addEventListener('submit', event => {
      if (!form.checkValidity()) {
        event.preventDefault();
        event.stopPropagation();
      }
      form.classList.add('was-validated');
    }, false);
  });
})();
</script>

<?php include __DIR__ . '/../../../footer.php'; ?>
