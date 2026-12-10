<?php
require_once __DIR__.'/../../../includes/check_auth.php';
require_once __DIR__.'/../../../includes/security.php';
require_once __DIR__.'/../../../db.php';
require_once __DIR__.'/firma_pin.php';
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
function mf_e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$actor=cert_actor($conn);$eid=(int)($actor['employee_id']??0);
if(!in_array(($_SESSION['cert_auth_source']??''),['rrhh2029','institutional_token'],true)||(int)($_SESSION['cert_employee_id']??0)!==$eid||!cert_actor_has($actor,'firmante')||!cert_directory_role_eligible($eid)){http_response_code(403);exit('Ingrese con su cuenta institucional de firmante.');}
$error='';$ready=false;$row=null;
try{
    cert_sign_install($conn);cert_pin_install($conn);cert_mfa_key();
    $cfg=cert_sign_config($conn,$eid);
    if(!$cfg||!$cfg['habilitado']||!cert_sign_verify_file($cfg))throw new DomainException('La administración debe habilitar su firma primero.');
    $ready=true;
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Sesión expirada');}
        $pin=(string)($_POST['pin']??'');$confirm=(string)($_POST['confirmar_pin']??'');
        if(!cert_pin_valid($pin)||!hash_equals($pin,$confirm))throw new DomainException('Ingrese un PIN válido de 6 a 8 dígitos y repítalo correctamente. Evite secuencias y dígitos iguales.');
        $conn->begin_transaction();
        try{
            $s=$conn->prepare('SELECT * FROM cert_firmantes_config WHERE employee_id=? FOR UPDATE');$s->bind_param('i',$eid);$s->execute();$cfg=$s->get_result()->fetch_assoc();$s->close();
            if(!$cfg||!$cfg['habilitado']||!cert_sign_verify_file($cfg))throw new DomainException('La firma ya no está habilitada.');
            $row=cert_pin_get($conn,$eid,true);
            $mode=(string)($_POST['accion']??'');
            if(($row&&$mode!=='cambiar')||(!$row&&$mode!=='crear'))throw new DomainException('La configuración cambió. Recargue la página.');
            if($row&&!cert_pin_verify_locked($conn,$eid,(string)($_POST['pin_anterior']??''),$row)){
                cert_mfa_audit($conn,$eid,(int)$actor['usuario_id'],'pin_fallo');
                $error='PIN anterior incorrecto.';
            }else{
                $hash=cert_pin_hash($pin,$eid);
                $s=$conn->prepare('INSERT INTO cert_firmantes_pin(employee_id,pin_hash) VALUES (?,?) ON DUPLICATE KEY UPDATE pin_hash=VALUES(pin_hash),intentos=0,bloqueado_hasta=0');$s->bind_param('is',$eid,$hash);$s->execute();$s->close();
                $s=$conn->prepare('DELETE FROM cert_firmantes_mfa WHERE employee_id=?');$s->bind_param('i',$eid);$s->execute();$s->close();
                cert_mfa_audit($conn,$eid,(int)$actor['usuario_id'],$row?'pin_cambiar':'pin_crear');
            }
            $conn->commit();
        }catch(Throwable $e){$conn->rollback();throw $e;}
        if(!$error){header('Location: configurar_mfa.php?guardado=1');exit;}
    }
}catch(DomainException $e){$error=$e->getMessage();}catch(Throwable $e){error_log('Certificaciones PIN: '.get_class($e));$error='No se pudo configurar el PIN.';$ready=false;}
if($ready){try{$row=cert_pin_get($conn,$eid);}catch(Throwable $e){$ready=false;$error='No se pudo consultar el PIN.';}}
$certSensitivePage=true;include __DIR__.'/../../../header.php';
?>
<style>
.pin-wrap{max-width:540px;margin:auto;color:#18324d}.pin-card{border:1px solid #dce5ef;border-radius:14px;background:white;padding:24px;box-shadow:0 4px 20px #1234560b}.pin-card .form-control{border-radius:8px}.pin-card label{font-size:13px;font-weight:600}.pin-card .btn{border-radius:8px}
</style>
<div class="container py-3 pin-wrap"><div class="d-flex justify-content-between align-items-center mb-3"><div><h4 style="color:#003366">PIN de firma</h4><small class="text-muted">Clave personal de autorización</small></div><a class="btn btn-sm btn-outline-secondary" href="panel.php?tab=firmante">Volver</a></div>
<div class="pin-card">
<?php if($error):?><div class="alert alert-warning small"><?=mf_e($error)?></div><?php elseif($row&&isset($_GET['guardado'])):?><div class="alert alert-success small">PIN guardado correctamente.</div><?php endif;?>
<?php if($ready):?>
<?php if($row):?><p class="small text-success fw-semibold">PIN configurado</p><?php endif;?>
<?php if($row&&(int)$row['bloqueado_hasta']>time()):?><p class="small text-danger">PIN temporalmente bloqueado. Espere a que termine el bloqueo.</p><?php else:?>
<form method="post" autocomplete="off"><?=csrf_input()?>
<?php if($row):?><label for="pin-anterior" class="form-label">PIN actual</label><input id="pin-anterior" name="pin_anterior" type="password" inputmode="numeric" pattern="[0-9]{6,8}" maxlength="8" required autocomplete="current-password" class="form-control mb-3"><?php endif;?>
<label for="pin" class="form-label">Nuevo PIN</label><input id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{6,8}" maxlength="8" required autocomplete="new-password" class="form-control mb-3">
<label for="pin-confirm" class="form-label">Confirmar PIN</label><input id="pin-confirm" name="confirmar_pin" type="password" inputmode="numeric" pattern="[0-9]{6,8}" maxlength="8" required autocomplete="new-password" class="form-control mb-2">
<p class="small text-muted">Entre 6 y 8 dígitos. Evite secuencias, números repetidos y datos personales. No necesita celular.</p>
<button class="btn btn-primary w-100" name="accion" value="<?=$row?'cambiar':'crear'?>"><?=$row?'Cambiar PIN':'Guardar PIN'?></button></form>
<?php endif;?>
<p class="small text-muted mt-3 mb-0">Si olvida su PIN, solicite a la administración un restablecimiento con verificación de identidad.</p>
<?php endif;?>
</div><p class="small text-muted mt-3">La emisión definitiva permanece deshabilitada hasta completar la autorización por documento.</p></div>
<?php include __DIR__.'/../../../footer.php';?>
