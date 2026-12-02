<?php
declare(strict_types=1);
require_once __DIR__.'/firmantes_config.php';

// Preparación local de MFA. No autoriza documentos ni modifica RRHH2029.
function cert_mfa_key(): string {
    $path=getenv('CERT_MFA_KEY_FILE')?:'C:/certificaciones_privado/claves/firma-mfa-certificaciones.key';
    $real=realpath($path);$web=realpath((string)($_SERVER['DOCUMENT_ROOT']??''));$project=realpath(dirname(__DIR__,3));
    $norm=static fn($p)=>strtolower(rtrim(str_replace('\\','/',$p),'/')).'/';
    if(!$real||!$web||!$project||!is_file($real)||is_link($path)||str_starts_with($norm($real),$norm($web))||str_starts_with($norm($real),$norm($project)))throw new DomainException('Clave privada MFA no disponible.');
    $key=@file_get_contents($real);
    if(!is_string($key)||strlen($key)!==32||!extension_loaded('openssl'))throw new DomainException('Clave MFA inválida o extensión OpenSSL no disponible.');
    return $key;
}
function cert_mfa_install(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS cert_firmantes_mfa (
        employee_id BIGINT UNSIGNED PRIMARY KEY, secreto VARBINARY(80) NOT NULL,
        nonce BINARY(12) NOT NULL, etiqueta BINARY(16) NOT NULL,
        confirmado TINYINT NOT NULL DEFAULT 0, ultimo_paso BIGINT NOT NULL DEFAULT -1,
        intentos INT UNSIGNED NOT NULL DEFAULT 0, bloqueado_hasta BIGINT NOT NULL DEFAULT 0,
        actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function cert_mfa_audit_install(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS cert_mfa_auditoria (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,employee_id BIGINT UNSIGNED NOT NULL,
        usuario_id BIGINT UNSIGNED NOT NULL,accion VARCHAR(30) NOT NULL,
        motivo VARCHAR(500) NOT NULL DEFAULT '',fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function cert_mfa_audit(mysqli $db,int $eid,int $uid,string $action,string $reason=''): void {
    $s=$db->prepare('INSERT INTO cert_mfa_auditoria(employee_id,usuario_id,accion,motivo) VALUES (?,?,?,?)');
    $s->bind_param('iiss',$eid,$uid,$action,$reason);$s->execute();$s->close();
}
function cert_mfa_encrypt(string $secret,int $eid): array {
    $nonce=random_bytes(12);$tag='';
    $cipher=openssl_encrypt($secret,'aes-256-gcm',cert_mfa_key(),OPENSSL_RAW_DATA,$nonce,$tag,'cert-mfa-v1:'.$eid,16);
    if($cipher===false||strlen($tag)!==16)throw new RuntimeException('No se pudo cifrar MFA.');
    return [$cipher,$nonce,$tag];
}
function cert_mfa_decrypt(array $r,int $eid): string {
    $secret=openssl_decrypt($r['secreto'],'aes-256-gcm',cert_mfa_key(),OPENSSL_RAW_DATA,$r['nonce'],$r['etiqueta'],'cert-mfa-v1:'.$eid);
    if(!is_string($secret)||strlen($secret)!==20)throw new RuntimeException('No se pudo verificar MFA.');
    return $secret;
}
function cert_mfa_base32(string $s): string {
    $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$buffer=0;$bits=0;$out='';
    foreach(unpack('C*',$s) as $byte){
        $buffer=($buffer<<8)|$byte;$bits+=8;
        while($bits>=5){$bits-=5;$out.=$alphabet[($buffer>>$bits)&31];}
        $buffer&=(1<<$bits)-1;
    }
    if($bits)$out.=$alphabet[($buffer<<(5-$bits))&31];
    return $out;
}
function cert_mfa_code(string $secret,int $step): string {
    $h=hash_hmac('sha1',pack('N2',intdiv($step,4294967296),$step%4294967296),$secret,true);
    $offset=ord($h[19])&15;$v=unpack('N',substr($h,$offset,4))[1]&0x7fffffff;
    return str_pad((string)($v%1000000),6,'0',STR_PAD_LEFT);
}
function cert_mfa_match(string $secret,string $code,int $now,int $last): ?int {
    if(!preg_match('/^[0-9]{6}$/D',$code))return null;
    $step=intdiv($now,30);
    foreach([$step,$step-1,$step+1] as $candidate){
        if($candidate>$last&&hash_equals(cert_mfa_code($secret,$candidate),$code))return $candidate;
    }
    return null;
}
