<?php
require_once __DIR__.'/../includes/check_auth.php';
require_once __DIR__.'/../includes/security.php';
require_once __DIR__.'/../db.php';
require_once __DIR__.'/../recursos_humanos/modulos/certificaciones/firmantes_config.php';
$uid=(int)($_SESSION['usuario_id']??0);
if(!$uid||($_SESSION['usuario_rol']??'')!=='admin'){http_response_code(403);exit('Acceso denegado');}
$s=$conn->prepare("SELECT u.id FROM usuarios u JOIN roles r ON r.id=u.rol_id WHERE u.id=? AND u.activo=1 AND r.nombre='admin'");
$s->bind_param('i',$uid);$s->execute();$ok=$s->get_result()->fetch_assoc();$s->close();
if(!$ok){http_response_code(403);exit('Acceso denegado');}
header('Cache-Control: private, no-store');
function fs_e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$error='';$registered=[];$rows=[];$rrhh=[];$cargoUnavailable=false;$q=trim((string)($_GET['q']??''));
try{
    cert_sign_install($conn);
    if($_SERVER['REQUEST_METHOD']==='POST'&&in_array($_POST['accion']??'',['desactivar','eliminar'],true)){
        if(!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Sesión expirada');}
        $eid=(int)($_POST['employee_id']??0);$action=$_POST['accion'];
        if($action==='eliminar'&&($_POST['confirmar_eliminar']??'')!=='1')throw new DomainException('Confirme la eliminación de la firma.');
        $conn->begin_transaction();
        try{
            $s=$conn->prepare('SELECT * FROM cert_firmantes_config WHERE employee_id=? FOR UPDATE');
            $s->bind_param('i',$eid);$s->execute();$prev=$s->get_result()->fetch_assoc();$s->close();
            if(!$prev)throw new DomainException('No existe una firma registrada.');
            $s=$conn->prepare('UPDATE cert_firmantes_config SET habilitado=0,actualizado_por=? WHERE employee_id=?');
            $s->bind_param('ii',$uid,$eid);$s->execute();$s->close();
            $hash=$prev['sha256'];$audit='desactivar';
            $s=$conn->prepare('INSERT INTO cert_firmantes_auditoria(employee_id,usuario_admin,accion,sha256) VALUES (?,?,?,?)');
            $s->bind_param('iiss',$eid,$uid,$audit,$hash);$s->execute();$s->close();
            $conn->commit();
        }catch(Throwable $ex){$conn->rollback();throw $ex;}
        if($action==='eliminar'){
            // La revocación ya es persistente incluso si falla la limpieza del archivo.
            $conn->begin_transaction();
            try{
                $s=$conn->prepare('SELECT * FROM cert_firmantes_config WHERE employee_id=? FOR UPDATE');
                $s->bind_param('i',$eid);$s->execute();$current=$s->get_result()->fetch_assoc();$s->close();
                if(!$current||$current['habilitado']||$current['imagen']!==$prev['imagen']||$current['sha256']!==$hash)throw new DomainException('La configuración cambió. Recargue y vuelva a confirmar.');
                $name=$current['imagen'];
                if(!preg_match('/^[a-f0-9]{64}\\.png$/D',$name))throw new DomainException('Firma desactivada. Nombre de archivo inválido; requiere revisión administrativa.');
                $root=cert_sign_vault();$file=$root.DIRECTORY_SEPARATOR.$name;
                if(is_link($file))throw new DomainException('Firma desactivada. Ruta de archivo no válida.');
                if(file_exists($file)){
                    $real=realpath($file);
                    if(!$real||dirname($real)!==$root||!is_file($real)||!@unlink($file))throw new DomainException('Firma desactivada. No se pudo borrar el archivo privado; puede reintentar.');
                }
                $s=$conn->prepare('DELETE FROM cert_firmantes_config WHERE employee_id=?');
                $s->bind_param('i',$eid);$s->execute();$s->close();
                $s=$conn->prepare('INSERT INTO cert_firmantes_auditoria(employee_id,usuario_admin,accion,sha256) VALUES (?,?,?,?)');
                $s->bind_param('iiss',$eid,$uid,$action,$hash);$s->execute();$s->close();
                $conn->commit();
            }catch(Throwable $ex){$conn->rollback();throw $ex;}
        }
        header('Location: cert_firmantes.php?resultado='.$action);exit;
    }
    $registered=$conn->query('SELECT employee_id,cargo,habilitado FROM cert_firmantes_config ORDER BY employee_id')->fetch_all(MYSQLI_ASSOC);
    $rows=cert_directory_role($conn,'firmante');
    if($rows){
        $pdo=cert_directory_db();
        foreach(array_chunk(array_column($rows,'employee_id'),200) as $ids){
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $qf=$pdo->prepare("SELECT e.id,r.name AS rango FROM employees e LEFT JOIN ranks r ON r.id=e.rank_id WHERE e.id IN ($marks)");
            $qf->execute($ids);
            foreach($qf->fetchAll(PDO::FETCH_ASSOC) as $person){
                $person['cargo']=null;
                $rrhh[(int)$person['id']]=$person;
            }
            try{
                // Solo columnas autorizadas por la cuenta de lectura RRHH.
                // La fecha de acción no permite verificar por sí sola el fin del cargo.
                $qa=$pdo->prepare("SELECT ea.employee_id,ea.id AS action_id,ea.action_date,j.description AS cargo
                    FROM employee_actions ea JOIN action_types t ON t.id=ea.action_type_id
                    LEFT JOIN job_catalog j ON j.id=ea.job_catalog_id
                    WHERE t.legacy_code='18' AND ea.deleted_at IS NULL
                    AND ea.action_date<=?
                    AND ea.employee_id IN ($marks)
                    ORDER BY ea.employee_id,ea.action_date DESC,ea.id DESC");
                $today=(new DateTimeImmutable('now',new DateTimeZone('America/Panama')))->format('Y-m-d');
                $qa->execute(array_merge([$today],$ids));
                $seen=[];
                while($person=$qa->fetch(PDO::FETCH_ASSOC)){
                    $key=(int)$person['employee_id'];
                    if(isset($seen[$key]))continue;
                    $seen[$key]=true;
                    if(!isset($rrhh[$key]))continue;
                    $cargo=trim((string)($person['cargo']??''));
                    if($cargo==='')continue;
                    $rrhh[$key]['cargo']=$cargo;
                    $rrhh[$key]['cargo_fecha']=$person['action_date'];
                }
            }catch(PDOException $ex){
                $cargoUnavailable=true;
                error_log('Certificaciones: consulta opcional de cargo RRHH no disponible; código '.(string)$ex->getCode());
            }
        }
    }
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Sesión expirada');}
        $eid=(int)($_POST['employee_id']??0);
        $a=cert_access_get($conn,$eid);
        if(!$a['habilitado']||!in_array('firmante',$a['roles'],true)||!cert_directory_role_eligible($eid))throw new DomainException('Firmante no habilitado en RRHH.');
        if(!isset($rrhh[$eid]))throw new DomainException('No se pudo verificar la asignación vigente en RRHH2029.');
        $cargoRRHH=trim((string)($rrhh[$eid]['cargo']??''));
        $cargo=$cargoRRHH!==''?$cargoRRHH:trim((string)($_POST['cargo']??''));
        if($cargo===''||mb_strlen($cargo)>180||preg_match('/[\r\n{}]/u',$cargo))throw new DomainException('Ingrese el cargo autorizado.');
        $enabled=isset($_POST['habilitado'])?1:0;$file=null;
        if(($_FILES['firma']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$file=cert_sign_store($_FILES['firma']);
        $conn->begin_transaction();
        try{
            $s=$conn->prepare('SELECT * FROM cert_firmantes_config WHERE employee_id=? FOR UPDATE');
            $s->bind_param('i',$eid);$s->execute();$prev=$s->get_result()->fetch_assoc();$s->close();
            $data=$file??$prev;
            if(!$data||!cert_sign_verify_file($data))throw new DomainException('Registre una imagen de firma válida.');
            $name=$data['imagen'];$hash=$data['sha256'];
            $s=$conn->prepare('INSERT INTO cert_firmantes_config(employee_id,cargo,imagen,sha256,habilitado,actualizado_por) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE cargo=VALUES(cargo),imagen=VALUES(imagen),sha256=VALUES(sha256),habilitado=VALUES(habilitado),actualizado_por=VALUES(actualizado_por)');
            $s->bind_param('isssii',$eid,$cargo,$name,$hash,$enabled,$uid);$s->execute();$s->close();
            $action=$enabled?'configurar':'desactivar';
            $s=$conn->prepare('INSERT INTO cert_firmantes_auditoria(employee_id,usuario_admin,accion,sha256) VALUES (?,?,?,?)');
            $s->bind_param('iiss',$eid,$uid,$action,$hash);$s->execute();$s->close();
            $conn->commit();
        }catch(Throwable $e){$conn->rollback();throw $e;}
        header('Location: cert_firmantes.php?guardado=1');exit;
    }
}catch(DomainException $e){$error=$e->getMessage();}catch(Throwable $e){error_log('Certificaciones: configuración firma '.get_class($e));$error='No se pudo cargar o guardar la configuración.';}
$titulo='Firmantes institucionales';ob_start();
?>
<div class="container py-3" style="max-width:1000px">
<div class="d-flex justify-content-between align-items-center mb-3"><div><h5 class="text-primary">Firmantes institucionales</h5><small class="text-muted">Registro administrativo. No autoriza por sí solo la emisión de documentos.</small></div><a class="btn btn-sm btn-outline-secondary" href="dashboard.php">Volver</a></div>
<?php if($error):?><div class="alert alert-warning"><?=fs_e($error)?></div><?php elseif(($_GET['resultado']??'')==='desactivar'):?><div class="alert alert-success">Firma desactivada.</div><?php elseif(($_GET['resultado']??'')==='eliminar'):?><div class="alert alert-success">Firma eliminada.</div><?php elseif(isset($_GET['guardado'])):?><div class="alert alert-success">Configuración guardada.</div><?php endif;?>
<form method="get" class="d-flex gap-2 mb-3"><input class="form-control form-control-sm" name="q" value="<?=fs_e($q)?>" placeholder="Buscar por posición o nombre"><button class="btn btn-sm btn-primary">Buscar</button></form>
<?php foreach($rows as $r):if(!isset($rrhh[(int)$r['employee_id']]))continue;if($q!==''&&stripos((string)$r['nombre'],$q)===false&&(string)$r['posicion']!==$q)continue;$eid=(int)$r['employee_id'];$cfg=cert_sign_config($conn,$eid);$cargoRRHH=trim((string)($rrhh[$eid]['cargo']??''));?>
<form method="post" enctype="multipart/form-data" class="card mb-3"><div class="card-body">
<?=csrf_input()?><input type="hidden" name="employee_id" value="<?=$eid?>">
<strong><?=fs_e($r['nombre'])?></strong><div class="small text-muted"><?=fs_e($rrhh[$eid]['rango']??'')?> · Posición <?=fs_e($r['posicion'])?></div>
<label class="form-label small mt-2">Cargo institucional autorizado</label><input class="form-control form-control-sm" name="cargo" required maxlength="180" value="<?=fs_e($cargoRRHH!==''?$cargoRRHH:($cfg['cargo']??''))?>" <?=$cargoRRHH!==''?'readonly':''?>>
<small class="text-muted d-block"><?=$cargoRRHH!==''?'Cargo de la última acción 18 registrada en RRHH2029. Verifique su vigencia antes de habilitar.':'No hay cargo disponible mediante la consulta autorizada. Puede registrar el cargo autorizado manualmente.'?></small>
<?php if($cargoUnavailable&&$cargoRRHH===''):?><small class="text-muted d-block">Consulta de acciones de cargo no disponible. El cargo manual se guarda solamente en Certificaciones.</small><?php endif;?>
<?php if($cargoRRHH!==''):?><small class="text-muted d-block">Acción 18 · <?=fs_e($rrhh[$eid]['cargo_fecha']??'')?></small><?php endif;?>
<label class="form-label small mt-2">Firma PNG (máximo 2 MB)</label><input type="file" name="firma" accept="image/png" class="form-control form-control-sm" <?=$cfg?'':'required'?>>
<p class="small text-muted mt-1"><?=$cfg?'Existe una imagen registrada. No se expone su archivo.':'Sin imagen registrada.'?></p>
<label class="form-check small"><input type="checkbox" name="habilitado" class="form-check-input" <?=$cfg&&!empty($cfg['habilitado'])?'checked':''?>> Habilitar configuración</label>
<div class="text-end"><button class="btn btn-sm btn-primary">Guardar</button></div></div></form>
<div class="border rounded p-2 mb-3">
<div class="small mb-2">Estado: <?=$cfg?(!empty($cfg['habilitado'])?'Activa':'Desactivada'):'Sin firma registrada'?></div>
<form method="post" class="d-inline-block me-2"><?=csrf_input()?><input type="hidden" name="employee_id" value="<?=$eid?>"><button name="accion" value="desactivar" class="btn btn-sm btn-outline-secondary" <?=!empty($cfg['habilitado'])?'':'disabled'?>>Desactivar firma</button></form>
<form method="post" class="d-inline-block"><?=csrf_input()?><input type="hidden" name="employee_id" value="<?=$eid?>"><label class="small me-2"><input type="checkbox" name="confirmar_eliminar" value="1" required <?=$cfg?'':'disabled'?>> Confirmo eliminar la imagen registrada</label><button name="accion" value="eliminar" class="btn btn-sm btn-outline-danger" <?=$cfg?'':'disabled'?>>Eliminar firma</button></form>
</div>
<?php endforeach;?>
<?php foreach($registered as $reg):$eid=(int)$reg['employee_id'];if(isset($rrhh[$eid]))continue;?>
<div class="border rounded p-3 mb-3"><strong>Firma registrada · ID interno <?=$eid?></strong><div class="small"><?=fs_e($reg['cargo'])?> · <?=$reg['habilitado']?'Activa':'Desactivada'?> · Funcionario no disponible en el directorio actual</div>
<form method="post" class="d-inline-block me-2 mt-2"><?=csrf_input()?><input type="hidden" name="employee_id" value="<?=$eid?>"><button name="accion" value="desactivar" class="btn btn-sm btn-outline-secondary" <?=$reg['habilitado']?'':'disabled'?>>Desactivar firma</button></form>
<form method="post" class="d-inline-block mt-2"><?=csrf_input()?><input type="hidden" name="employee_id" value="<?=$eid?>"><label class="small me-2"><input type="checkbox" name="confirmar_eliminar" value="1" required> Confirmo eliminar la imagen registrada</label><button name="accion" value="eliminar" class="btn btn-sm btn-outline-danger">Eliminar firma</button></form></div>
<?php endforeach;?>
<p class="small text-muted">Para nuevas configuraciones solo aparecen funcionarios activos con rol de firmante. La autenticación adicional y la emisión definitiva permanecen pendientes.</p>
</div>
<?php $contenido=ob_get_clean();include __DIR__.'/plantilla.php';?>
