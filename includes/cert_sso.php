<?php
declare(strict_types=1);
require_once __DIR__.'/../recursos_humanos/modulos/certificaciones/accesos.php';

/* La sesión institucional se valida usando el código original de RRHH.
 * No leer hashes ni aceptar identidad desde GET/POST. */
function cert_institutional_user(): ?array {
    if(session_status()===PHP_SESSION_ACTIVE) throw new RuntimeException('Cerrar sesión local antes de consultar RRHH');
    $root=getenv('CERT_RRHH_ROOT') ?: dirname(__DIR__,2).'/rrhh2029';
    if(!is_file($root.'/config/app.php'))throw new RuntimeException('RRHH no disponible');
    $cfg=require $root.'/config/app.php';
    $cookie=$_COOKIE['RRHH2029SESSID']??'';
    if(!is_string($cookie)||!preg_match('/^[a-zA-Z0-9,-]{16,256}$/D',$cookie))return null;
    $oldName=session_name();$oldId=session_id();$oldSession=$_SESSION??[];
    $oldCookies=ini_get('session.use_cookies');$oldStrict=ini_get('session.use_strict_mode');
    $loader=static function(string $class)use($root):void{
        if(!str_starts_with($class,'App\\'))return;
        $path=$root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';
        if(is_file($path))require_once $path;
    };
    spl_autoload_register($loader);
    try{
        session_name('RRHH2029SESSID');session_id($cookie);
        if(!session_start(['read_and_close'=>true,'use_strict_mode'=>true,'use_cookies'=>false]))return null;
        $last=(int)($_SESSION['last_activity_at']??0);
        $timeout=(int)($cfg['session_idle_timeout']??900);
        if(($_SESSION['auth_source']??'')!=='rrhh2029'||$last<1||($timeout>0&&time()-$last>=$timeout))return null;
        $u=\App\Support\Auth::user();
        return is_array($u)&&(int)($u['employee_id']??0)>0?$u:null;
    }finally{
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
        $_SESSION=$oldSession;session_id($oldId);session_name($oldName);
        ini_set('session.use_cookies',(string)$oldCookies);ini_set('session.use_strict_mode',(string)$oldStrict);
        spl_autoload_unregister($loader);
    }
}
function cert_sso_reference(mysqli $db,array $u): int {
    $eid=(int)$u['employee_id'];$a=cert_access_get($db,$eid);
    if(!$a['habilitado']||!$a['roles'])throw new DomainException('Funcionario no habilitado en Certificaciones.');
    $db->begin_transaction();
    try{
      $s=$db->prepare('SELECT employee_id FROM cert_accesos WHERE employee_id=? AND habilitado=1 FOR UPDATE');
      $s->bind_param('i',$eid);$s->execute();$ok=$s->get_result()->fetch_assoc();$s->close();
      if(!$ok)throw new DomainException('Acceso no habilitado.');
      $s=$db->prepare('SELECT i.usuario_id,u.activo FROM cert_identidades i JOIN usuarios u ON u.id=i.usuario_id WHERE i.employee_id=? FOR UPDATE');
      $s->bind_param('i',$eid);$s->execute();$r=$s->get_result()->fetch_assoc();$s->close();
      if($r){
        if(!(int)$r['activo'])throw new DomainException('Referencia local inactiva.');
        $uid=(int)$r['usuario_id'];
      }else{
        $role=$db->query("SELECT id FROM roles WHERE nombre='usuario' LIMIT 1")->fetch_assoc();
        if(!$role)throw new RuntimeException('Rol base no disponible');
        $rid=(int)$role['id'];$name=(string)$u['name'];$email='rrhh-'.$eid.'@identity.invalid';
        $hash=password_hash(bin2hex(random_bytes(48)),PASSWORD_DEFAULT);
        $s=$db->prepare("INSERT INTO usuarios(nombre,email,rol_id,password,activo) VALUES (?,?,?,?,1)");
        $s->bind_param('ssis',$name,$email,$rid,$hash);$s->execute();$uid=(int)$db->insert_id;$s->close();
        $s=$db->prepare('INSERT INTO cert_identidades(usuario_id,employee_id,vinculado_por) VALUES (?,?,?)');
        $s->bind_param('iii',$uid,$eid,$uid);$s->execute();$s->close();
      }
      $db->commit();return $uid;
    }catch(Throwable $e){$db->rollback();throw $e;}
}

/** Administración SSO explícita, exclusivamente configurada en Certificaciones. */
function cert_sso_admin_install(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS cert_admin_institucional (
        employee_id BIGINT UNSIGNED PRIMARY KEY,
        usuario_id BIGINT UNSIGNED NOT NULL UNIQUE,
        autorizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function cert_sso_role(mysqli $db,int $eid,int $uid): string {
    cert_sso_admin_install($db);
    $s=$db->prepare("SELECT 1 FROM cert_admin_institucional a JOIN cert_identidades i ON i.employee_id=a.employee_id AND i.usuario_id=a.usuario_id JOIN usuarios u ON u.id=i.usuario_id JOIN roles r ON r.id=u.rol_id WHERE a.employee_id=? AND a.usuario_id=? AND u.activo=1 AND r.nombre='admin'");
    $s->bind_param('ii',$eid,$uid);$s->execute();$ok=(bool)$s->get_result()->fetch_assoc();$s->close();
    return $ok?'admin':'usuario';
}
/** Administración general: comprobar autorización vigente, no solo el rol de sesión. */
function cert_general_admin(mysqli $db): bool {
    $uid=(int)($_SESSION['usuario_id']??0);
    if($uid<1)return false;
    if(in_array($_SESSION['cert_auth_source']??'', ['institutional_token','rrhh2029'],true)){
        $eid=(int)($_SESSION['cert_employee_id']??0);
        if($eid<1||!cert_directory_role_eligible($eid))return false;
        $a=cert_access_get($db,$eid);
        return $a['habilitado']&&cert_sso_role($db,$eid,$uid)==='admin';
    }
    if(($_SESSION['usuario_rol']??'')!=='admin')return false;
    $s=$db->prepare("SELECT 1 FROM usuarios u JOIN roles r ON r.id=u.rol_id WHERE u.id=? AND u.activo=1 AND r.nombre='admin'");
    $s->bind_param('i',$uid);$s->execute();$ok=(bool)$s->get_result()->fetch_assoc();$s->close();
    return $ok;
}
/** No promover roles históricos ni confiar en la identidad enviada por el cliente. */
function cert_sso_access(mysqli $db,array $u,int $uid): bool {
    $eid=(int)$u['employee_id'];
    $a=cert_access_get($db,$eid);
    if(!$a['habilitado']||!$a['roles'])return false;
    $s=$db->prepare('SELECT i.usuario_id FROM cert_identidades i JOIN usuarios u ON u.id=i.usuario_id WHERE i.employee_id=? AND i.usuario_id=? AND u.activo=1');
    $s->bind_param('ii',$eid,$uid);$s->execute();$ok=(bool)$s->get_result()->fetch_assoc();$s->close();return $ok;
}
function cert_sso_revalidate(): bool {
    if(($_SESSION['cert_auth_source']??'')!=='rrhh2029')return true;
    $uid=(int)($_SESSION['usuario_id']??0);$eid=(int)($_SESSION['cert_employee_id']??0);$rid=(int)($_SESSION['cert_rrhh_user_id']??0);
    $localId=session_id();$freshRole='usuario';session_write_close();
    try{
        $u=cert_institutional_user();
        if(!$u||(int)$u['id']!==$rid||(int)$u['employee_id']!==$eid)return false;
        // db.php is included in this scope if not yet loaded.
        global $conn;
        if(!($conn instanceof mysqli))require __DIR__.'/../db.php';
        if(!cert_sso_access($conn,$u,$uid))return false;
        $freshRole=cert_sso_role($conn,$eid,$uid);return true;
    }catch(Throwable $e){error_log('Cert SSO revalidation: '.get_class($e));return false;}
    finally{session_id($localId);session_start();$_SESSION['usuario_rol']=$freshRole;}
}
