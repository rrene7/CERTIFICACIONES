<?php
declare(strict_types=1);

/**
 * Resuelve la cabecera institucional más cercana sin modificar RRHH2029.
 * La conexión PDO debe usar una cuenta con permisos exclusivos de lectura.
 * Si no hay cabecera reconocida, devuelve null para revisión.
 */
function cert_rrhh_dependencia(PDO $rrhh, int $unidadId): ?string
{
    $query = $rrhh->prepare(
        'SELECT id, parent_id, official_name, unit_type
         FROM organization_units_current WHERE id = ? LIMIT 1'
    );
    $visitadas = [];
    $tipos = ['direccion_nacional', 'direccion', 'zona_policial', 'zona', 'servicio', 'servicio_policial', 'servicio_nacional'];
    for ($nivel = 0; $unidadId > 0 && $nivel < 25; $nivel++) {
        if (isset($visitadas[$unidadId])) {
            return null;
        }
        $visitadas[$unidadId] = true;
        $query->execute([$unidadId]);
        $unidad = $query->fetch(PDO::FETCH_ASSOC);
        $query->closeCursor();
        if (!$unidad) {
            return null;
        }
        $tipo = strtolower(trim((string)$unidad['unit_type']));
        $nombre = trim((string)$unidad['official_name']);
        if (in_array($tipo, $tipos, true) && $nombre !== ''
            && !preg_match('/^direcci[oó]n\s+(general|superior)\b/iu', $nombre)) {
            return $nombre;
        }
        $unidadId = (int)($unidad['parent_id'] ?? 0);
    }
    return null;
}
