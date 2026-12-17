<?php
declare(strict_types=1);

// Catálogo provisional. Los valores históricos existentes se conservan.
function cert_catalogo_grupos(): array {
    return [
        'Certificaciones corporativas' => ['Policía activo', 'Policía inactivo', 'MNJ activo', 'MNJ inactivo', 'SIACAP', 'Certificación de Tiempos de Labores (Acciones de Personal)'],
        'Planilla' => ['Desglose salarial', 'DRP', 'Ficha CSS', 'Prestaciones CSS', 'Hoja Mecanizada'],
        'Evaluación' => ['Certificación de puntajes — Activos', 'Certificación de puntajes — Inactivos', 'Copias de Formato de Evaluación'],
        'Vacaciones y Jubilación' => ['Vacaciones por jubilación enviadas', 'Vacaciones pendientes por jubilación', 'Pago de Vacaciones Acumuladas'],
        'Archivo y documentación' => ['Copias Autenticadas'],
    ];
}
function cert_catalogo_tipos(): array {
    return array_merge(...array_values(cert_catalogo_grupos()));
}

/** Acepta variantes históricas de capitalización, sin modificar registros. */
function cert_es_hoja_mecanizada(string $tipo): bool {
    return strcasecmp(trim($tipo),'Hoja Mecanizada')===0;
}
