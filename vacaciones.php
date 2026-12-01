<?php
$titulo = "Vacaciones - SIST_RH";
$contenido = "
<p>Aquí podrá gestionar las solicitudes de vacaciones.</p>
<table class='table table-bordered'>
    <thead>
        <tr>
            <th>#</th>
            <th>Empleado</th>
            <th>Fecha Inicio</th>
            <th>Fecha Fin</th>
            <th>Estado</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>1</td>
            <td>Juan Pérez</td>
            <td>2025-10-05</td>
            <td>2025-10-15</td>
            <td><span class='badge bg-success'>Aprobada</span></td>
        </tr>
        <tr>
            <td>2</td>
            <td>María López</td>
            <td>2025-11-01</td>
            <td>2025-11-10</td>
            <td><span class='badge bg-warning'>Pendiente</span></td>
        </tr>
        <tr>
            <td>3</td>
            <td>Carlos Ruiz</td>
            <td>2025-12-05</td>
            <td>2025-12-12</td>
            <td><span class='badge bg-danger'>Rechazada</span></td>
        </tr>
    </tbody>
</table>
";

include "plantilla.php";
