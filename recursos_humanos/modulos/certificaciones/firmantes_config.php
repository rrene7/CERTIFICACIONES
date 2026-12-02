<?php
declare(strict_types=1);
require_once __DIR__.'/accesos.php';

function cert_sign_install(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS cert_firmantes_config (
        employee_id BIGINT UNSIGNED PRIMARY KEY,cargo VARCHAR(180) NOT NULL,
        imagen CHAR(68) NOT NULL,sha256 CHAR(64) NOT NULL,
        habilitado TINYINT NOT NULL DEFAULT 0,actualizado_por BIGINT UNSIGNED NOT NULL,
        actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->query("CREATE TABLE IF NOT EXISTS cert_firmantes_auditoria (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,employee_id BIGINT UNSIGNED NOT NULL,
        usuario_admin BIGINT UNSIGNED NOT NULL,accion VARCHAR(30) NOT NULL,
        sha256 CHAR(64) NOT NULL,fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function cert_sign_config(mysqli $db,int $eid): ?array {
    $s=$db->prepare('SELECT * FROM cert_firmantes_config WHERE employee_id=?');
    $s->bind_param('i',$eid);$s->execute();$r=$s->get_result()->fetch_assoc();$s->close();return $r?:null;
}
function cert_sign_vault(): string {
    $path=getenv('CERT_SIGNATURE_VAULT')?:'C:/certificaciones_privado/firmas';
    $root=realpath($path);$web=realpath((string)($_SERVER['DOCUMENT_ROOT']??''));
    if(!$root||!$web||!is_dir($root)||!is_writable($root))throw new DomainException('Bóveda privada no disponible.');
    $norm=static fn($p)=>strtolower(rtrim(str_replace('\\','/',$p),'/')).'/';
    if(str_starts_with($norm($root),$norm($web))||str_starts_with($norm($root),$norm(dirname(__DIR__,3))))throw new DomainException('La bóveda no puede estar dentro del sitio web.');
    return $root;
}
function cert_sign_store(array $upload): array {
    if(($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($upload['tmp_name']??'')||($upload['size']??0)>2097152)throw new DomainException('Seleccione un PNG válido de máximo 2 MB.');
    $tmp=$upload['tmp_name'];$info=@getimagesize($tmp);
    if(!$info||$info[2]!==IMAGETYPE_PNG||$info[0]<1||$info[1]<1||$info[0]>3000||$info[1]>1500||$info[0]*$info[1]>3000000)throw new DomainException('Dimensiones o formato de firma inválidos.');
    if(!function_exists('imagecreatefrompng'))throw new DomainException('La extensión GD de PHP es necesaria.');
    $im=@imagecreatefrompng($tmp);
    if(!$im)throw new DomainException('No se pudo leer el PNG.');
    imagealphablending($im,false);imagesavealpha($im,true);
    $name=bin2hex(random_bytes(32)).'.png';$path=cert_sign_vault().DIRECTORY_SEPARATOR.$name;
    try{if(!imagepng($im,$path,6))throw new DomainException('No se pudo almacenar la firma.');}finally{imagedestroy($im);}
    @chmod($path,0600);
    $hash=hash_file('sha256',$path);
    if(!$hash){@unlink($path);throw new DomainException('No se pudo verificar la firma.');}
    return ['imagen'=>$name,'sha256'=>$hash];
}
function cert_sign_verify_file(array $config): bool {
    if(!preg_match('/^[a-f0-9]{64}\.png$/D',(string)($config['imagen']??'')))return false;
    $root=cert_sign_vault();$path=realpath($root.DIRECTORY_SEPARATOR.$config['imagen']);
    if(!$path||dirname($path)!==$root||!is_file($path))return false;
    $hash=hash_file('sha256',$path);return is_string($hash)&&hash_equals($config['sha256'],$hash);
}
