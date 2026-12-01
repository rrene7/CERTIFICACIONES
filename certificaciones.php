<?php
$titulo = "Certificaciones - SIST_RH";
$contenido = "
<p>Gestione las certificaciones del personal.</p>
<table class='table table-striped'>
    <thead>
        <tr>
            <th>#</th>
            <th>Empleado</th>
            <th>Certificación</th>
            <th>Fecha</th>
            <th>Estado</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>1</td>
            <td>Juan Pérez</td>
            <td>Antiguedad</td>
            <td>2025-09-15</td>
            <td><span class='badge bg-success'>Completada</span></td>
        </tr>
        <tr>
            <td>2</td>
            <td>María López</td>
            <td>Vacaciones acumuladas</td>
            <td>2025-10-01</td>
            <td><span class='badge bg-warning'>Pendiente</span></td>
        </tr>
        <tr>
            <td>3</td>
            <td>Carlos Ruiz</td>
            <td>Hoja mecanizada</td>
            <td>2025-09-30</td>
            <td><span class='badge bg-danger'>Vencida</span></td>
        </tr>
    </tbody>
</table>
";

include "plantilla.php";

