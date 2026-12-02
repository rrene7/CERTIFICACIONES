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
$error='';$auditRows=[];$registered=[];$rows=[];$rrhh=[];$cargoUnavailable=false;$q=trim((string)($_GET['q']??''));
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
    $auditRows=$conn->query("SELECT employee_id,usuario_admin,accion,sha256,fecha FROM cert_firmantes_auditoria WHERE accion='eliminar' ORDER BY id DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);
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
<style>
.fs-panel{max-width:1050px;margin:auto;color:#18324d}
.fs-panel .fs-card{border:1px solid #dce5ef;border-radius:14px;overflow:hidden;background:#fff;box-shadow:0 3px 14px rgba(18,49,80,.045)}
.fs-panel .fs-head{display:flex;align-items:center;gap:12px;padding:16px 18px;background:#f6f9fc;border-bottom:1px solid #e5edf5}
.fs-panel .fs-avatar{width:42px;height:42px;flex:0 0 42px;border-radius:12px;background:#e1ebf8;color:#124d87;display:grid;place-items:center;font-size:19px}
.fs-panel .fs-status{margin-left:auto;font-size:11px;font-weight:600;border-radius:20px;padding:5px 10px;background:#e9eef4;color:#536779;white-space:nowrap}
.fs-panel .fs-active{background:#e5f4eb;color:#216b43}
.fs-panel .fs-inactive{background:#fff2dd;color:#845b13}
.fs-panel .fs-body{padding:16px 18px}
.fs-panel .fs-fields{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);gap:16px}
.fs-panel .fs-label{font-size:12px;font-weight:600;margin-bottom:5px;display:block}
.fs-panel .fs-hint{font-size:11px;color:#536779;line-height:1.45;margin-top:5px}
.fs-panel .fs-foot{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;padding:12px 18px;background:#f8fafc;border-top:1px solid #e5edf5}
.fs-panel .fs-actions{display:flex;align-items:center;flex-wrap:wrap;gap:8px}
.fs-panel .btn{border-radius:7px;font-weight:500}
.fs-panel .form-control{border-color:#d6e0eb;border-radius:7px}
.fs-panel .form-control[readonly]{background:#f5f8fc}
.fs-panel .fs-confirm{display:block;font-size:11px;color:#77313b;margin-top:8px}
.fs-panel .fs-delete{margin:0}
.fs-panel .fs-delete summary{list-style:none;cursor:pointer}
.fs-panel .fs-delete summary::-webkit-details-marker{display:none}
@media(max-width:700px){.fs-panel .fs-fields{grid-template-columns:1fr}.fs-panel .fs-head{flex-wrap:wrap}.fs-panel .fs-status{margin-left:0}.fs-panel .fs-foot{align-items:flex-start}.fs-panel .fs-body,.fs-panel .fs-head,.fs-panel .fs-foot{padding:12px}}
</style>
<div class="container py-3 fs-panel">
<div class="d-flex justify-content-between align-items-center mb-3"><div><div class="fw-bold">Administración de firmas</div><small class="text-muted">Gestiona las firmas autorizadas. La emisión requiere autorización adicional.</small></div><a class="btn btn-sm btn-outline-secondary" href="dashboard.php">Volver</a></div>
<?php if($error):?><div class="alert alert-warning"><?=fs_e($error)?></div><?php elseif(($_GET['resultado']??'')==='desactivar'):?><div class="alert alert-success">Firma desactivada.</div><?php elseif(($_GET['resultado']??'')==='eliminar'):?><div class="alert alert-success">Firma eliminada definitivamente. La operación quedó auditada.</div><?php elseif(isset($_GET['guardado'])):?><div class="alert alert-success">Configuración guardada.</div><?php endif;?>
<form method="get" class="d-flex gap-2 mb-3"><input class="form-control form-control-sm" name="q" value="<?=fs_e($q)?>" placeholder="Buscar funcionario por posición o nombre para registrar firma"><button class="btn btn-sm btn-primary">Buscar / registrar</button><a class="btn btn-sm btn-outline-secondary" href="cert_firmantes.php">Registradas</a></form>
<?php foreach($rows as $r):if(!isset($rrhh[(int)$r['employee_id']]))continue;if($q!==''&&stripos((string)$r['nombre'],$q)===false&&(string)$r['posicion']!==$q)continue;$eid=(int)$r['employee_id'];$cfg=cert_sign_config($conn,$eid);if(!$cfg&&$q==='')continue;$cargoRRHH=trim((string)($rrhh[$eid]['cargo']??''));?>
<article class="fs-card mb-3">
<div class="fs-head">
<div class="fs-avatar" aria-hidden="true"><svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="8" r="3.5"/><path d="M5 20v-2a7 7 0 0 1 14 0v2"/></svg></div>
<div class="flex-grow-1"><strong><?=fs_e($r['nombre'])?></strong><div class="small text-muted"><?=fs_e($rrhh[$eid]['rango']??'')?> · Posición <?=fs_e($r['posicion'])?></div></div>
<span class="fs-status <?=$cfg?(!empty($cfg['habilitado'])?'fs-active':'fs-inactive'):''?>"><?=$cfg?(!empty($cfg['habilitado'])?'Activa':'Desactivada'):'Sin firma'?></span>
</div>
<form id="fs-save-<?=$eid?>" method="post" enctype="multipart/form-data" class="fs-body mb-0">
<?=csrf_input()?><input type="hidden" name="employee_id" value="<?=$eid?>">
<div class="fs-fields">
<div><label class="fs-label" for="fs-cargo-<?=$eid?>">Cargo institucional</label><input id="fs-cargo-<?=$eid?>" class="form-control form-control-sm" name="cargo" required maxlength="180" value="<?=fs_e($cargoRRHH!==''?$cargoRRHH:($cfg['cargo']??''))?>" <?=$cargoRRHH!==''?'readonly':''?>>
<div class="fs-hint"><?=$cargoRRHH!==''?'RRHH2029 · Acción 18 · '.fs_e($rrhh[$eid]['cargo_fecha']??'').' · Verifique vigencia.':'Cargo manual guardado solo en Certificaciones.'?><?php if($cargoUnavailable&&$cargoRRHH===''):?> Consulta de cargo no disponible.<?php endif;?></div></div>
<div><label class="fs-label" for="fs-file-<?=$eid?>">Firma PNG · Máx. 2 MB</label><input id="fs-file-<?=$eid?>" type="file" name="firma" accept="image/png" class="form-control form-control-sm" <?=$cfg?'':'required'?>>
<div class="fs-hint"><?=$cfg?'Imagen registrada en bóveda privada. Seleccione otro PNG para reemplazarla.':'Seleccione la imagen autorizada.'?></div></div>
</div>
<label class="form-check small mt-3 mb-0"><input type="checkbox" name="habilitado" class="form-check-input" <?=$cfg&&!empty($cfg['habilitado'])?'checked':''?>> Habilitar configuración</label>
</form>
<div class="fs-foot">
<div class="fs-actions">
<form method="post" class="m-0"><?=csrf_input()?><input type="hidden" name="employee_id" value="<?=$eid?>"><button name="accion" value="desactivar" class="btn btn-sm btn-outline-secondary" <?=!empty($cfg['habilitado'])?'':'disabled'?>>Desactivar</button></form>
<?php if($cfg):?>
<details class="fs-delete"><summary class="btn btn-sm btn-outline-danger">Eliminar firma</summary><form method="post" class="mt-2 mb-0"><?=csrf_input()?><input type="hidden" name="employee_id" value="<?=$eid?>"><label class="fs-confirm"><input type="checkbox" name="confirmar_eliminar" value="1" required> Confirmo borrar definitivamente la firma y su configuración</label><button name="accion" value="eliminar" class="btn btn-sm btn-danger mt-1">Eliminar definitivamente</button></form></details>
<?php else:?><button type="button" class="btn btn-sm btn-outline-danger" disabled>Eliminar</button><?php endif;?>
</div>
<button type="submit" form="fs-save-<?=$eid?>" class="btn btn-sm btn-primary px-4">Guardar</button>
</div>
</article>
<?php endforeach;?>
<?php foreach($registered as $reg):$eid=(int)$reg['employee_id'];if(isset($rrhh[$eid]))continue;?>
<div class="border rounded p-3 mb-3"><strong>Firma registrada · ID interno <?=$eid?></strong><div class="small"><?=fs_e($reg['cargo'])?> · <?=$reg['habilitado']?'Activa':'Desactivada'?> · Funcionario no disponible en el directorio actual</div>
<form method="post" class="d-inline-block me-2 mt-2"><?=csrf_input()?><input type="hidden" name="employee_id" value="<?=$eid?>"><button name="accion" value="desactivar" class="btn btn-sm btn-outline-secondary" <?=$reg['habilitado']?'':'disabled'?>>Desactivar firma</button></form>
<form method="post" class="d-inline-block mt-2"><?=csrf_input()?><input type="hidden" name="employee_id" value="<?=$eid?>"><label class="small me-2"><input type="checkbox" name="confirmar_eliminar" value="1" required> Confirmo eliminar la imagen registrada</label><button name="accion" value="eliminar" class="btn btn-sm btn-outline-danger">Eliminar firma</button></form></div>
<?php endforeach;?>
<?php if(!$registered&&$q===''):?><div class="border rounded p-3 text-muted small mb-3">No hay firmas registradas. Busque un funcionario por nombre o posición para registrar una nueva firma.</div><?php endif;?>
<details class="fs-card mb-3"><summary class="fs-head" style="cursor:pointer">Historial de eliminaciones · últimas 50</summary><div class="fs-body">
<?php if(!$auditRows):?><p class="small text-muted mb-0">No hay eliminaciones registradas.</p><?php else:?>
<div class="table-responsive"><table class="table table-sm small mb-0"><thead><tr><th>Fecha</th><th>Funcionario (ID)</th><th>Administrador (ID)</th><th>Acción</th><th>Huella SHA-256</th></tr></thead><tbody>
<?php foreach($auditRows as $event):?><tr><td><?=fs_e($event['fecha'])?></td><td><?=fs_e($event['employee_id'])?></td><td><?=fs_e($event['usuario_admin'])?></td><td>Eliminada</td><td><code style="overflow-wrap:anywhere"><?=fs_e($event['sha256'])?></code></td></tr><?php endforeach;?>
</tbody></table></div><?php endif;?></div></details>
<p class="small text-muted">Para nuevas configuraciones solo aparecen funcionarios activos con rol de firmante. La autenticación adicional y la emisión definitiva permanecen pendientes.</p>
</div>
<?php $contenido=ob_get_clean();include __DIR__.'/plantilla.php';?>
