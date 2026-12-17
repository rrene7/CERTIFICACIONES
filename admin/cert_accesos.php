<?php
require_once __DIR__.'/../includes/check_auth.php';
require_once __DIR__.'/../includes/security.php';
require_once __DIR__.'/../db.php';
require_once __DIR__.'/../recursos_humanos/modulos/certificaciones/accesos.php';
require_once __DIR__.'/../includes/cert_sso.php';
$uid=(int)($_SESSION['usuario_id']??0);
if(!cert_general_admin($conn)){http_response_code(403);exit('Acceso denegado');}
header('Cache-Control: private, no-store');
function ca_e($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
$roles=cert_roles();$roles['administrador']='Administrador del módulo';$error='';$rows=[];$q=trim((string)($_GET['q']??''));$q=mb_substr($q,0,100);
try {
    cert_access_install($conn);cert_sso_admin_install($conn);
    $pdo=cert_directory_db();
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!csrf_verify($_POST['csrf_token']??'')) {http_response_code(403);exit('Sesión expirada');}
        $id=filter_var($_POST['employee_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $action=(string)($_POST['accion']??'roles');
        if(in_array($action,['general_grant','general_revoke'],true)){
            if(!$id||($_POST['confirmar_general']??'')!=='1')throw new DomainException('Confirme expresamente el cambio de administración general.');
            $conn->begin_transaction();
            try{
                $qg=$conn->prepare("SELECT i.usuario_id,u.email,u.activo,r.nombre AS rol FROM cert_identidades i JOIN usuarios u ON u.id=i.usuario_id JOIN roles r ON r.id=u.rol_id WHERE i.employee_id=? FOR UPDATE");
                $qg->bind_param('i',$id);$qg->execute();$target=$qg->get_result()->fetch_assoc();$qg->close();
                if(!$target||(int)$target['usuario_id']===$uid)throw new DomainException('Se requiere una identidad vinculada distinta de su propia cuenta.');
                $targetUid=(int)$target['usuario_id'];$synthetic=$target['email']==='rrhh-'.$id.'@identity.invalid';
                $qg=$conn->prepare('SELECT usuario_id FROM cert_admin_institucional WHERE employee_id=? FOR UPDATE');$qg->bind_param('i',$id);$qg->execute();$previous=$qg->get_result()->fetch_assoc();$qg->close();
                if($action==='general_grant'){
                    $access=cert_access_get($conn,$id);
                    if(!$target['activo']||!cert_directory_role_eligible($id)||!$access['habilitado']||!in_array('administrador',$access['roles'],true))throw new DomainException('El funcionario debe estar activo, habilitado y ser administrador del módulo.');
                    if($target['rol']!=='admin'){
                        if(!$synthetic||$target['rol']!=='usuario')throw new DomainException('La cuenta vinculada tiene un rol local previo que requiere revisión independiente.');
                        $qg=$conn->prepare("UPDATE usuarios SET rol_id=(SELECT id FROM roles WHERE nombre='admin' LIMIT 1) WHERE id=?");
                        $qg->bind_param('i',$targetUid);$qg->execute();$qg->close();
                    }
                    if($previous&&(int)$previous['usuario_id']!==$targetUid)throw new DomainException('La autorización anterior no coincide con la identidad vinculada.');
                    $qg=$conn->prepare('INSERT IGNORE INTO cert_admin_institucional(employee_id,usuario_id) VALUES (?,?)');$qg->bind_param('ii',$id,$targetUid);$qg->execute();$qg->close();
                    // Do not call an installer/DDL within this transaction.
                    $qg=$conn->prepare("SELECT 1 FROM cert_admin_institucional a JOIN cert_identidades i ON i.employee_id=a.employee_id AND i.usuario_id=a.usuario_id JOIN usuarios u ON u.id=i.usuario_id JOIN roles r ON r.id=u.rol_id WHERE a.employee_id=? AND a.usuario_id=? AND u.activo=1 AND r.nombre='admin'");
                    $qg->bind_param('ii',$id,$targetUid);$qg->execute();$verified=(bool)$qg->get_result()->fetch_assoc();$qg->close();if(!$verified)throw new DomainException('No se pudo verificar la autorización general.');
                }else{
                    if(!$previous||(int)$previous['usuario_id']!==$targetUid)throw new DomainException('No hay una autorización general coincidente.');
                    $qg=$conn->prepare('DELETE FROM cert_admin_institucional WHERE employee_id=? AND usuario_id=?');$qg->bind_param('ii',$id,$targetUid);$qg->execute();$qg->close();
                    if($synthetic&&$target['rol']==='admin'){
                        $qg=$conn->prepare("UPDATE usuarios SET rol_id=(SELECT id FROM roles WHERE nombre='usuario' LIMIT 1) WHERE id=?");$qg->bind_param('i',$targetUid);$qg->execute();$qg->close();
                    }
                }
                $before=json_encode(['administracion_general'=>(bool)$previous]);$after=json_encode(['administracion_general'=>$action==='general_grant','accion'=>$action]);
                $qg=$conn->prepare('INSERT INTO cert_accesos_auditoria(employee_id,actor_id,anterior,nuevo) VALUES (?,?,?,?)');$qg->bind_param('iiss',$id,$uid,$before,$after);$qg->execute();$qg->close();$conn->commit();
            }catch(Throwable $ex){$conn->rollback();throw $ex;}
            header('Location: cert_accesos.php?q='.urlencode($q).'&guardado=1');exit;
        }
        if($action!=='roles')throw new DomainException('Acción no válida.');
        $selected=$_POST['roles']??[];
        if (!$id || !is_array($selected) || array_diff($selected,array_keys($roles))) throw new RuntimeException('Solicitud inválida');
        if (array_key_exists('usuario_local',$_POST)) throw new RuntimeException('La vinculación manual ya no está disponible. Recargue la página.');
        $selected=array_values(array_unique($selected));$enabled=isset($_POST['habilitado'])?1:0;
        if ($enabled && !$selected) throw new RuntimeException('Seleccione al menos un rol');
        $s=$pdo->prepare('SELECT id FROM employees WHERE id=? AND is_position_placeholder=0 AND document_number IS NOT NULL AND document_number<>\'\'');
        $s->execute([$id]);if (!$s->fetch()) throw new RuntimeException('Funcionario no válido');
        $conn->begin_transaction();
        try {
            $s=$conn->prepare('INSERT IGNORE INTO cert_accesos(employee_id,habilitado,roles_json,actualizado_por) VALUES (?,0,\'[]\',?)');
            $s->bind_param('ii',$id,$uid);$s->execute();$s->close();
            $s=$conn->prepare('SELECT habilitado,roles_json FROM cert_accesos WHERE employee_id=? FOR UPDATE');
            $s->bind_param('i',$id);$s->execute();$prev=$s->get_result()->fetch_assoc();$s->close();
            $json=json_encode($selected,JSON_THROW_ON_ERROR);
            $s=$conn->prepare('UPDATE cert_accesos SET habilitado=?,roles_json=?,actualizado_por=? WHERE employee_id=?');
            $s->bind_param('isii',$enabled,$json,$uid,$id);$s->execute();$s->close();
            $before=json_encode($prev);$after=json_encode(['habilitado'=>$enabled,'roles'=>$selected]);
            $s=$conn->prepare('INSERT INTO cert_accesos_auditoria(employee_id,actor_id,anterior,nuevo) VALUES (?,?,?,?)');
            $s->bind_param('iiss',$id,$uid,$before,$after);$s->execute();$s->close();
            $conn->commit();
        } catch(Throwable $e){$conn->rollback();throw $e;}
        header('Location: cert_accesos.php?q='.urlencode($q).'&guardado=1');exit;
    }
    if ($q!=='') {
        $like='%'.$q.'%';
        $s=$pdo->prepare("SELECT e.id,e.legacy_position AS posicion,CONCAT_WS(' ',e.first_name,e.last_name) AS nombre,r.name AS rango,e.current_moi_unit_id
        FROM employees e LEFT JOIN ranks r ON r.id=e.rank_id WHERE e.is_position_placeholder=0
        AND (e.legacy_position=? OR e.document_number=? OR CONCAT_WS(' ',e.first_name,e.last_name) LIKE ?) ORDER BY e.first_name,e.last_name LIMIT 50");
        $s->execute([ctype_digit($q)?$q:0,$q,$like]);$rows=$s->fetchAll();
    }
} catch(DomainException $e){$error=$e->getMessage();} catch(Throwable $e){error_log('Certificaciones: gestión de accesos no disponible: '.get_class($e));$error='No se pudo completar la operación. Verifique la configuración, permisos y roles seleccionados.';}
$titulo='Gestión de usuarios y accesos';ob_start();
?>
<div class="container py-3" style="max-width:1100px">
<div class="d-flex justify-content-between align-items-center mb-3"><div><h5 class="text-primary mb-1">Directorio institucional RRHH2029</h5><small class="text-muted">Habilitación de funcionarios y asignación de roles. Acceso mediante identidad institucional.</small></div><a class="btn btn-sm btn-outline-secondary" href="dashboard.php">Volver</a></div>
<?php if($error):?><div class="alert alert-warning"><?=ca_e($error)?></div><?php elseif(isset($_GET['guardado'])):?><div class="alert alert-success py-2">Acceso actualizado y auditado.</div><?php endif;?>
<form method="get" class="d-flex gap-2 mb-3"><input class="form-control form-control-sm" name="q" value="<?=ca_e($q)?>" placeholder="Posición, cédula exacta o nombre" required><button class="btn btn-sm btn-primary">Buscar</button></form>
<?php foreach($rows as $row): $a=cert_access_get($conn,(int)$row['id']);$dep=cert_rrhh_dependencia($pdo,(int)$row['current_moi_unit_id']);$rowId=(int)$row['id'];$qg=$conn->prepare("SELECT i.usuario_id,u.activo,r.nombre AS rol,ca.usuario_id AS admin_id FROM cert_identidades i JOIN usuarios u ON u.id=i.usuario_id JOIN roles r ON r.id=u.rol_id LEFT JOIN cert_admin_institucional ca ON ca.employee_id=i.employee_id AND ca.usuario_id=i.usuario_id WHERE i.employee_id=?");$qg->bind_param('i',$rowId);$qg->execute();$identity=$qg->get_result()->fetch_assoc();$qg->close();$general=$identity&&!empty($identity['admin_id'])&&$identity['rol']==='admin'&&$identity['activo'];?>
<form method="post" class="card mb-2"><div class="card-body p-3">
<?=csrf_input()?><input type="hidden" name="employee_id" value="<?=(int)$row['id']?>">
<div class="d-flex flex-wrap justify-content-between gap-2"><div><strong><?=ca_e($row['nombre'])?></strong><div class="small text-muted"><?=ca_e($row['rango'])?> · Posición <?=ca_e($row['posicion'])?> · <?=ca_e($dep??'Dependencia por verificar')?></div></div><label class="form-check form-switch"><input class="form-check-input" type="checkbox" name="habilitado" <?=$a['habilitado']?'checked':''?>> Habilitado</label></div>
<hr class="my-2"><div class="d-flex flex-wrap gap-3 small"><?php foreach($roles as $key=>$label):?><label><input type="checkbox" name="roles[]" value="<?=ca_e($key)?>" <?=in_array($key,$a['roles'],true)?'checked':''?>> <?=ca_e($label)?></label><?php endforeach;?></div><div class="text-end mt-2"><button class="btn btn-sm btn-primary">Guardar acceso</button></div>
</div></form>
<div class="card mb-3"><div class="card-body p-3"><div class="d-flex justify-content-between align-items-center"><strong class="small">Administración general del sistema</strong><span class="badge <?=$general?'bg-success':'bg-secondary'?>"><?=$general?'Autorizada':'No autorizada'?></span></div>
<p class="small text-muted mt-2 mb-2">Permite administrar usuarios, firmantes y configuración. Es independiente del rol Administrador del módulo. Requiere autorización expresa.</p>
<?php if(!$identity):?><p class="small mb-0">Pendiente de primer ingreso institucional.</p><?php elseif((int)$identity['usuario_id']===$uid):?><p class="small mb-0">No puede modificar su propia autorización general.</p><?php else:?>
<form method="post"><?=csrf_input()?><input type="hidden" name="employee_id" value="<?=$rowId?>"><label class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="confirmar_general" value="1" required> Confirmo el cambio de privilegios generales.</label>
<button class="btn btn-sm <?=$general?'btn-outline-danger':'btn-outline-primary'?>" name="accion" value="<?=$general?'general_revoke':'general_grant'?>"><?=$general?'Revocar administración general':'Autorizar administración general'?></button></form>
<?php endif;?></div></div>
<?php endforeach;?>
<?php if(!$rows&&!$error):?><p class="text-muted small"><?=$q===''?'Busque un funcionario para administrar su acceso.':'No se encontraron funcionarios.'?></p><?php endif;?>
<p class="small text-muted mt-3">El funcionario ingresa con su identidad institucional de RRHH2029. La vinculación se realiza automáticamente al validar el token institucional. No se requiere una cuenta ni contraseña adicional.</p>
</div>
<?php $contenido=ob_get_clean();include __DIR__.'/plantilla.php';?>
