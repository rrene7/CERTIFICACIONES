<?php
declare(strict_types=1);
function cert_solicitud_datos_install(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS cert_solicitud_datos (
        solicitud_id BIGINT UNSIGNED PRIMARY KEY,
        motivo VARCHAR(300) NOT NULL DEFAULT '',
        revisor_preferido BIGINT UNSIGNED NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function cert_solicitud_datos_get(mysqli $db,int $id): array {
    $s=$db->prepare('SELECT motivo,revisor_preferido FROM cert_solicitud_datos WHERE solicitud_id=?');
    $s->bind_param('i',$id);$s->execute();$r=$s->get_result()->fetch_assoc();$s->close();return $r?:[];
}
function cert_solicitud_motivo(mysqli $db,int $id,string $motivo): void {
    $s=$db->prepare('INSERT INTO cert_solicitud_datos(solicitud_id,motivo) VALUES (?,?) ON DUPLICATE KEY UPDATE motivo=VALUES(motivo)');
    $s->bind_param('is',$id,$motivo);$s->execute();$s->close();
}
function cert_solicitud_revisor(mysqli $db,int $id,?int $revisor): void {
    $s=$db->prepare('INSERT INTO cert_solicitud_datos(solicitud_id,revisor_preferido) VALUES (?,?) ON DUPLICATE KEY UPDATE revisor_preferido=VALUES(revisor_preferido)');
    $s->bind_param('ii',$id,$revisor);$s->execute();$s->close();
}
