<?php
require_once __DIR__.'/../includes/check_auth.php';
require_once __DIR__.'/../includes/security.php';
require_once __DIR__.'/../db.php';
require_once __DIR__.'/../recursos_humanos/modulos/certificaciones/accesos.php';
$uid=(int)($_SESSION['usuario_id']??0);
if (!$uid || ($_SESSION['usuario_rol']??'')!=='admin') { http_response_code(403); exit('Acceso denegado'); }
$auth=$conn->prepare("SELECT u.id FROM usuarios u JOIN roles r ON r.id=u.rol_id WHERE u.id=? AND u.activo=1 AND r.nombre='admin'");
$auth->bind_param('i',$uid);$auth->execute();$ok=$auth->get_result()->fetch_assoc();$auth->close();
if (!$ok) { http_response_code(403);exit('Acceso denegado'); }
header('Cache-Control: private, no-store');
function ca_e($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
$roles=cert_roles();$error='';$rows=[];$q=trim((string)($_GET['q']??''));$q=mb_substr($q,0,100);
try {
    cert_access_install($conn);
    $pdo=cert_directory_db();
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!csrf_verify($_POST['csrf_token']??'')) {http_response_code(403);exit('Sesión expirada');}
        $id=filter_var($_POST['employee_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $selected=$_POST['roles']??[];
        if (!$id || !is_array($selected) || array_diff($selected,array_keys($roles))) throw new RuntimeException('Solicitud inválida');
        $local=trim((string)($_POST['usuario_local']??''));
        if ($local!=='' && !preg_match('/^[1-9][0-9]{0,9}$/D',$local)) throw new RuntimeException('Cuenta inválida');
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
            if ($local!=='') {
                $localId=(int)$local;
                $s=$conn->prepare('SELECT id FROM usuarios WHERE id=? AND activo=1 FOR UPDATE');
                $s->bind_param('i',$localId);$s->execute();$localOk=$s->get_result()->fetch_assoc();$s->close();
                if (!$localOk) throw new RuntimeException('Cuenta local no activa');
                $s=$conn->prepare('SELECT usuario_id,employee_id FROM cert_identidades WHERE usuario_id=? OR employee_id=? FOR UPDATE');
                $s->bind_param('ii',$localId,$id);$s->execute();$links=$s->get_result()->fetch_all(MYSQLI_ASSOC);$s->close();
                foreach($links as $link) if ((int)$link['usuario_id']!==$localId || (int)$link['employee_id']!==$id) throw new RuntimeException('La identidad ya está vinculada');
                if (!$links) {
                    $s=$conn->prepare('INSERT INTO cert_identidades(usuario_id,employee_id,vinculado_por) VALUES (?,?,?)');
                    $s->bind_param('iii',$localId,$id,$uid);$s->execute();$s->close();
                    $linkAudit=json_encode(['usuario_local'=>$localId]);
                    $s=$conn->prepare('INSERT INTO cert_accesos_auditoria(employee_id,actor_id,nuevo) VALUES (?,?,?)');
                    $s->bind_param('iis',$id,$uid,$linkAudit);$s->execute();$s->close();
                }
            }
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
} catch(Throwable $e){error_log('Certificaciones: gestión de accesos no disponible: '.get_class($e));$error='No se pudo completar la operación. Verifique la configuración, permisos y roles seleccionados.';}
$titulo='Gestión de usuarios y accesos';ob_start();
?>
<div class="container py-3" style="max-width:1100px">
<div class="d-flex justify-content-between align-items-center mb-3"><div><h5 class="text-primary mb-1">Directorio institucional RRHH2029</h5><small class="text-muted">Habilitación de funcionarios y asignación de roles. No se crean contraseñas.</small></div><a class="btn btn-sm btn-outline-secondary" href="dashboard.php">Volver</a></div>
<?php if($error):?><div class="alert alert-warning"><?=ca_e($error)?></div><?php elseif(isset($_GET['guardado'])):?><div class="alert alert-success py-2">Acceso actualizado y auditado.</div><?php endif;?>
<form method="get" class="d-flex gap-2 mb-3"><input class="form-control form-control-sm" name="q" value="<?=ca_e($q)?>" placeholder="Posición, cédula exacta o nombre" required><button class="btn btn-sm btn-primary">Buscar</button></form>
<?php foreach($rows as $row): $a=cert_access_get($conn,(int)$row['id']);$dep=cert_rrhh_dependencia($pdo,(int)$row['current_moi_unit_id']);?>
<form method="post" class="card mb-2"><div class="card-body p-3">
<?=csrf_input()?><input type="hidden" name="employee_id" value="<?=(int)$row['id']?>">
<div class="d-flex flex-wrap justify-content-between gap-2"><div><strong><?=ca_e($row['nombre'])?></strong><div class="small text-muted"><?=ca_e($row['rango'])?> · Posición <?=ca_e($row['posicion'])?> · <?=ca_e($dep??'Dependencia por verificar')?></div></div><label class="form-check form-switch"><input class="form-check-input" type="checkbox" name="habilitado" <?=$a['habilitado']?'checked':''?>> Habilitado</label></div>
<hr class="my-2"><div class="d-flex flex-wrap gap-3 small"><?php foreach($roles as $key=>$label):?><label><input type="checkbox" name="roles[]" value="<?=ca_e($key)?>" <?=in_array($key,$a['roles'],true)?'checked':''?>> <?=ca_e($label)?></label><?php endforeach;?></div><div class="mt-2"><label class="form-label small">Vincular cuenta existente (ID local, solo durante la transición)</label><input type="number" min="1" name="usuario_local" class="form-control form-control-sm" placeholder="Opcional; no crea cuenta ni contraseña"><small class="text-muted">Verifique la identidad antes de vincular. No se reemplazan vínculos existentes.</small></div><div class="text-end mt-2"><button class="btn btn-sm btn-primary">Guardar acceso</button></div>
</div></form>
<?php endforeach;?>
<?php if(!$rows&&!$error):?><p class="text-muted small"><?=$q===''?'Busque un funcionario para administrar su acceso.':'No se encontraron funcionarios.'?></p><?php endif;?>
<p class="small text-muted mt-3">La vinculación local es temporal hasta integrar el acceso único. Los paneles nuevos usan los roles del módulo; las pantallas antiguas todavía requieren migración.</p>
</div>
<?php $contenido=ob_get_clean();include __DIR__.'/plantilla.php';?>
