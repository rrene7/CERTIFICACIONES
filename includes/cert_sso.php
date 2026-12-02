<?php
declare(strict_types=1);
require_once __DIR__.'/../recursos_humanos/modulos/certificaciones/accesos.php';

/* La sesión institucional se valida usando el código original de RRHH.
 * No leer hashes ni aceptar identidad desde GET/POST. */
function cert_institutional_user(): ?array {
    if(session_status()===PHP_SESSION_ACTIVE) throw new RuntimeException('Cerrar sesión local antes de consultar RRHH');
    $root=getenv('CERT_RRHH_ROOT') ?: dirname(__DIR__,2).'/rrhh2029';
    $cfg=require $root.'/config/app.php';
    $cookie=$_COOKIE['RRHH2029SESSID']??'';
    if(!is_string($cookie)||!preg_match('/^[a-zA-Z0-9,-]{16,256}$/D',$cookie))return null;
    $oldName=session_name();$oldId=session_id();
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
        $_SESSION=[];session_id($oldId);session_name($oldName);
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
