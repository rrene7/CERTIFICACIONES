<?php
declare(strict_types=1);
require_once __DIR__.'/firma_mfa.php';

function cert_pin_install(mysqli $db): void {
    cert_mfa_install($db);cert_mfa_audit_install($db);
    $db->query("CREATE TABLE IF NOT EXISTS cert_firmantes_pin (
        employee_id BIGINT UNSIGNED PRIMARY KEY,
        pin_hash VARCHAR(255) NOT NULL,
        intentos INT UNSIGNED NOT NULL DEFAULT 0,
        bloqueado_hasta BIGINT NOT NULL DEFAULT 0,
        actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function cert_pin_valid(string $pin): bool {
    if(!preg_match('/^[0-9]{6,8}$/D',$pin))return false;
    if(preg_match('/^([0-9])\1+$/D',$pin))return false;
    if(str_contains('01234567890123456789',$pin)||str_contains('98765432109876543210',$pin))return false;
    return true;
}
function cert_pin_material(string $pin,int $eid): string {
    return hash_hmac('sha256','cert-pin-v1:'.$eid.':'.$pin,cert_mfa_key());
}
function cert_pin_hash(string $pin,int $eid): string {
    if(!cert_pin_valid($pin))throw new DomainException('Use entre 6 y 8 dígitos, sin secuencias ni números repetidos.');
    return password_hash(cert_pin_material($pin,$eid),PASSWORD_DEFAULT);
}
function cert_pin_get(mysqli $db,int $eid,bool $lock=false): ?array {
    $s=$db->prepare('SELECT * FROM cert_firmantes_pin WHERE employee_id=?'.($lock?' FOR UPDATE':''));
    $s->bind_param('i',$eid);$s->execute();$row=$s->get_result()->fetch_assoc();$s->close();return $row?:null;
}
// Debe llamarse dentro de una transacción que conserve el bloqueo hasta el commit.
// El llamador debe confirmar también los intentos fallidos, sin autorizar documentos.
function cert_pin_verify_locked(mysqli $db,int $eid,string $pin,array $row): bool {
    $now=time();
    if((int)$row['bloqueado_hasta']>$now)throw new DomainException('PIN bloqueado temporalmente. Intente más tarde.');
    $ok=preg_match('/^[0-9]{6,8}$/D',$pin)&&password_verify(cert_pin_material($pin,$eid),$row['pin_hash']);
    $attempts=$ok?0:(int)$row['intentos']+1;$until=0;
    if(!$ok&&$attempts>=5){$until=$now+300;$attempts=0;}
    $s=$db->prepare('UPDATE cert_firmantes_pin SET intentos=?,bloqueado_hasta=? WHERE employee_id=?');
    $s->bind_param('iii',$attempts,$until,$eid);$s->execute();$s->close();return (bool)$ok;
}
function cert_pin_revoke(mysqli $db,int $eid): bool {
    $s=$db->prepare('DELETE FROM cert_firmantes_pin WHERE employee_id=?');$s->bind_param('i',$eid);$s->execute();$n=$s->affected_rows;$s->close();
    $s=$db->prepare('DELETE FROM cert_firmantes_mfa WHERE employee_id=?');$s->bind_param('i',$eid);$s->execute();$n+=$s->affected_rows;$s->close();return $n>0;
}
