<?php
$titulo = "Solicitudes - SIST_RH";
$contenido = "
<p>Gestione las solicitudes internas.</p>
<table class='table table-bordered'>
    <thead>
        <tr>
            <th>#</th>
            <th>Empleado</th>
            <th>Tipo de Solicitud</th>
            <th>Fecha</th>
            <th>Estado</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>1</td>
            <td>Juan Pérez</td>
            <td>Permiso</td>
            <td>2025-09-20</td>
            <td><span class='badge bg-success'>Aprobada</span></td>
        </tr>
        <tr>
            <td>2</td>
            <td>María López</td>
            <td>Vacaciones</td>
            <td>2025-10-05</td>
            <td><span class='badge bg-warning'>Pendiente</span></td>
        </tr>
        <tr>
            <td>3</td>
            <td>Carlos Ruiz</td>
            <td>Certificación</td>
            <td>2025-09-25</td>
            <td><span class='badge bg-danger'>Rechazada</span></td>
        </tr>
    </tbody>
</table>
";

include "plantilla.php";
