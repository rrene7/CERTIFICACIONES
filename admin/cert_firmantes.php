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
$error='';$rows=[];$rrhh=[];$cargoUnavailable=false;$q=trim((string)($_GET['q']??''));
try{
    cert_sign_install($conn);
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
                // Acción 18: seleccionar la última asignación efectiva, incluso si ya terminó
                // o no tiene catálogo, para no recuperar por error un cargo anterior.
                $qa=$pdo->prepare("SELECT ea.employee_id,ea.id AS action_id,ea.action_date,ea.start_date,ea.end_date,ea.ogd_number,j.description AS cargo
                    FROM employee_actions ea JOIN action_types t ON t.id=ea.action_type_id
                    LEFT JOIN job_catalog j ON j.id=ea.job_catalog_id
                    WHERE t.legacy_code='18' AND ea.deleted_at IS NULL
                    AND COALESCE(ea.start_date,ea.action_date)<=?
                    AND ea.employee_id IN ($marks)
                    ORDER BY ea.employee_id,COALESCE(ea.start_date,ea.action_date) DESC,ea.action_date DESC,ea.id DESC");
                $today=(new DateTimeImmutable('now',new DateTimeZone('America/Panama')))->format('Y-m-d');
                $qa->execute(array_merge([$today],$ids));
                $seen=[];
                while($person=$qa->fetch(PDO::FETCH_ASSOC)){
                    $key=(int)$person['employee_id'];
                    if(isset($seen[$key]))continue;
                    $seen[$key]=true;
                    if(!isset($rrhh[$key]))continue;
                    if($person['end_date']!==null&&$person['end_date']<$today)continue;
                    $cargo=trim((string)($person['cargo']??''));
                    if($cargo==='')continue;
                    $rrhh[$key]['cargo']=$cargo;
                    $rrhh[$key]['cargo_fecha']=$person['start_date']??$person['action_date'];
                    $rrhh[$key]['cargo_ogd']=$person['ogd_number'];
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
<?php if($error):?><div class="alert alert-warning"><?=fs_e($error)?></div><?php elseif(isset($_GET['guardado'])):?><div class="alert alert-success">Configuración guardada.</div><?php endif;?>
<form method="get" class="d-flex gap-2 mb-3"><input class="form-control form-control-sm" name="q" value="<?=fs_e($q)?>" placeholder="Buscar por posición o nombre"><button class="btn btn-sm btn-primary">Buscar</button></form>
<?php foreach($rows as $r):if(!isset($rrhh[(int)$r['employee_id']]))continue;if($q!==''&&stripos((string)$r['nombre'],$q)===false&&(string)$r['posicion']!==$q)continue;$eid=(int)$r['employee_id'];$cfg=cert_sign_config($conn,$eid);$cargoRRHH=trim((string)($rrhh[$eid]['cargo']??''));?>
<form method="post" enctype="multipart/form-data" class="card mb-3"><div class="card-body">
<?=csrf_input()?><input type="hidden" name="employee_id" value="<?=$eid?>">
<strong><?=fs_e($r['nombre'])?></strong><div class="small text-muted"><?=fs_e($rrhh[$eid]['rango']??'')?> · Posición <?=fs_e($r['posicion'])?></div>
<label class="form-label small mt-2">Cargo institucional autorizado</label><input class="form-control form-control-sm" name="cargo" required maxlength="180" value="<?=fs_e($cargoRRHH!==''?$cargoRRHH:($cfg['cargo']??''))?>" <?=$cargoRRHH!==''?'readonly':''?>>
<small class="text-muted d-block"><?=$cargoRRHH!==''?'Cargo recuperado de la última acción 18 efectiva en RRHH2029.':'No hay cargo disponible mediante la consulta autorizada. Puede registrar el cargo autorizado manualmente.'?></small>
<?php if($cargoUnavailable&&$cargoRRHH===''):?><small class="text-muted d-block">Consulta de acciones de cargo no disponible. El cargo manual se guarda solamente en Certificaciones.</small><?php endif;?>
<?php if($cargoRRHH!==''):?><small class="text-muted d-block">Acción 18 · <?=fs_e($rrhh[$eid]['cargo_fecha']??'')?> · OGD <?=fs_e($rrhh[$eid]['cargo_ogd']??'—')?></small><?php endif;?>
<label class="form-label small mt-2">Firma PNG (máximo 2 MB)</label><input type="file" name="firma" accept="image/png" class="form-control form-control-sm" <?=$cfg?'':'required'?>>
<p class="small text-muted mt-1"><?=$cfg?'Existe una imagen registrada. No se expone su archivo.':'Sin imagen registrada.'?></p>
<label class="form-check small"><input type="checkbox" name="habilitado" class="form-check-input" <?=$cfg&&!empty($cfg['habilitado'])?'checked':''?>> Habilitar configuración</label>
<div class="text-end"><button class="btn btn-sm btn-primary">Guardar</button></div></div></form>
<?php endforeach;?>
<p class="small text-muted">Solo aparecen funcionarios activos con rol de firmante. La autenticación adicional y la emisión definitiva permanecen pendientes.</p>
</div>
<?php $contenido=ob_get_clean();include __DIR__.'/plantilla.php';?>
