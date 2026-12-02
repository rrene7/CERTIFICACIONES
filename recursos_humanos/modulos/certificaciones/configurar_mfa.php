<?php
require_once __DIR__.'/../../../includes/check_auth.php';
require_once __DIR__.'/../../../includes/security.php';
require_once __DIR__.'/../../../db.php';
require_once __DIR__.'/firma_mfa.php';
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
function mf_e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$actor=cert_actor($conn);
$eid=(int)($actor['employee_id']??0);
if(($_SESSION['cert_auth_source']??'')!=='rrhh2029'||(int)($_SESSION['cert_employee_id']??0)!==$eid||!cert_actor_has($actor,'firmante')||!cert_directory_role_eligible($eid)){http_response_code(403);exit('Ingrese con su cuenta institucional de firmante.');}
$error='';$row=null;$seed='';$ready=false;
try{
    cert_sign_install($conn);cert_mfa_key();cert_mfa_install($conn);cert_mfa_audit_install($conn);
    $cfg=cert_sign_config($conn,$eid);
    if(!$cfg||!$cfg['habilitado']||!cert_sign_verify_file($cfg))throw new DomainException('La administración debe registrar y habilitar su firma primero.');
    $ready=true;
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Sesión expirada');}
        $action=(string)($_POST['accion']??'');
        $conn->begin_transaction();
        try{
            $s=$conn->prepare('SELECT * FROM cert_firmantes_mfa WHERE employee_id=? FOR UPDATE');$s->bind_param('i',$eid);$s->execute();$row=$s->get_result()->fetch_assoc();$s->close();
            if($action==='iniciar'&&!$row){
                [$cipher,$nonce,$tag]=cert_mfa_encrypt(random_bytes(20),$eid);
                $s=$conn->prepare('INSERT INTO cert_firmantes_mfa(employee_id,secreto,nonce,etiqueta) VALUES (?,?,?,?)');$s->bind_param('isss',$eid,$cipher,$nonce,$tag);$s->execute();$s->close();
                cert_mfa_audit($conn,$eid,(int)$actor['usuario_id'],'iniciar');
            }elseif($action==='regenerar'&&$row&&!$row['confirmado']){
                if((int)$row['bloqueado_hasta']>time())throw new DomainException('Espere a que termine el bloqueo.');
                [$cipher,$nonce,$tag]=cert_mfa_encrypt(random_bytes(20),$eid);
                $s=$conn->prepare('UPDATE cert_firmantes_mfa SET secreto=?,nonce=?,etiqueta=?,ultimo_paso=-1 WHERE employee_id=? AND confirmado=0');$s->bind_param('sssi',$cipher,$nonce,$tag,$eid);$s->execute();$s->close();
                cert_mfa_audit($conn,$eid,(int)$actor['usuario_id'],'regenerar');
            }elseif($action==='confirmar'&&$row&&!$row['confirmado']){
                $now=time();
                if((int)$row['bloqueado_hasta']>$now)throw new DomainException('Demasiados intentos. Intente nuevamente después de cinco minutos.');
                $step=cert_mfa_match(cert_mfa_decrypt($row,$eid),(string)($_POST['codigo']??''),$now,(int)$row['ultimo_paso']);
                if($step===null){
                    $attempts=(int)$row['intentos']+1;$until=$attempts>=5?$now+300:0;if($until)$attempts=0;
                    $s=$conn->prepare('UPDATE cert_firmantes_mfa SET intentos=?,bloqueado_hasta=? WHERE employee_id=?');$s->bind_param('iii',$attempts,$until,$eid);$s->execute();$s->close();$error='Código incorrecto o vencido. Verifique que sea la cuenta recién agregada y que la hora del celular y servidor esté sincronizada.';
                }else{
                    $s=$conn->prepare('UPDATE cert_firmantes_mfa SET confirmado=1,ultimo_paso=?,intentos=0,bloqueado_hasta=0 WHERE employee_id=?');$s->bind_param('ii',$step,$eid);$s->execute();$s->close();cert_mfa_audit($conn,$eid,(int)$actor['usuario_id'],'confirmar');
                }
            }else throw new DomainException('Operación no disponible.');
            $conn->commit();
        }catch(Throwable $e){$conn->rollback();throw $e;}
        if(!$error){header('Location: configurar_mfa.php');exit;}
    }
}catch(DomainException $e){$error=$e->getMessage();}catch(Throwable $e){error_log('Certificaciones MFA: '.get_class($e));$error='No se pudo configurar MFA.';$ready=false;}
if($ready){
    try{$s=$conn->prepare('SELECT * FROM cert_firmantes_mfa WHERE employee_id=?');$s->bind_param('i',$eid);$s->execute();$row=$s->get_result()->fetch_assoc();$s->close();
    if($row&&!$row['confirmado'])$seed=cert_mfa_base32(cert_mfa_decrypt($row,$eid));
    }catch(Throwable $e){$ready=false;$error='No se pudo consultar MFA.';}
}
$qr='';
if($ready&&$seed!==''){
    $autoload=__DIR__.'/vendor/autoload.php';
    if(is_file($autoload)){
        try{
            require_once $autoload;
            $uri='otpauth://totp/'.rawurlencode('Certificaciones:'.$eid).'?secret='.$seed.'&issuer=Certificaciones&algorithm=SHA1&digits=6&period=30';
            $qr=(new \chillerlan\QRCode\QRCode())->render($uri);
            if(!str_starts_with($qr,'data:image/'))$qr='';
        }catch(Throwable $e){$qr='';error_log('Certificaciones: QR local no disponible');}
    }
}
// No se ejecutan scripts de terceros en una página que muestra secretos.
$certSensitivePage=true;
include __DIR__.'/../../../header.php';
?>
<style>
.mfa-wrap{max-width:680px;margin:0 auto;color:#18324d}
.mfa-card{padding:24px;background:#fff;border:1px solid #dce5ef;border-radius:14px;box-shadow:0 4px 20px #1234560b}
.mfa-card .otp{width:220px;max-width:100%;letter-spacing:.4em;font:24px monospace;text-align:center}
.mfa-card code{display:block;overflow-wrap:anywhere;background:#eef3f9;padding:12px;margin-top:10px;font-size:15px}
.mfa-card summary{cursor:pointer;color:#125baf;font-weight:600}
.mfa-card .error{color:#992c35;background:#fff0f1;padding:12px;border-radius:8px}
.mfa-card .qr{text-align:center;background:#f6f9fc;border-radius:12px;padding:16px}
.mfa-card .qr img{width:230px;max-width:100%;height:auto}
.mfa-card .muted{color:#536779;font-size:13px}
.mfa-card .success{background:#e9f5ed;color:#216b43;padding:16px;border-radius:10px}
.mfa-card .actions{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.mfa-card hr{border:0;border-top:1px solid #dce5ef;margin:18px 0}
</style>
<div class="container py-3 mfa-wrap">
<div class="d-flex justify-content-between align-items-center mb-3"><div><h4 style="color:#003366">Seguridad de firma</h4><small class="text-muted">Autenticación personal institucional</small></div><a href="panel.php?tab=firmante" class="btn btn-sm btn-outline-secondary">Volver</a></div>
<div class="mfa-card">
<?php if($error):?><p class="error"><?=mf_e($error)?></p><?php endif;?>
<?php if($ready&&$row&&!empty($row['confirmado'])):?><div class="success"><strong>Autenticador configurado</strong><p>Su segundo factor está registrado. Si pierde el dispositivo, solicite un restablecimiento a la administración con verificación de identidad.</p></div>
<?php elseif($ready&&$seed!==''):?>
<p><strong>1. Agregue su cuenta</strong></p>
<?php if($qr!==''):?><div class="qr"><img src="<?=mf_e($qr)?>" alt="Código QR privado del autenticador"><div class="muted">Escanee desde la opción Agregar cuenta de su autenticador. No use la cámara normal.</div></div><?php else:?><p class="muted">QR local no instalado. Puede configurar la cuenta manualmente.</p><?php endif;?>
<details><summary>Mostrar clave manual</summary><p class="muted">Cuenta basada en tiempo, 6 dígitos, 30 segundos. No comparta la clave ni el QR.</p><code><?=mf_e($seed)?></code></details>
<hr><form method="post"><?=csrf_input()?><p><strong>2. Confirme el código</strong></p><label for="codigo" class="muted">Código de seis dígitos</label><div class="actions"><input class="form-control otp" id="codigo" name="codigo" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code" placeholder="000000"><button class="btn btn-primary" name="accion" value="confirmar">Confirmar</button></div></form>
<hr><form method="post"><?=csrf_input()?><p class="muted">Si la clave fue expuesta o necesita empezar nuevamente, genere otra. La anterior dejará de funcionar.</p><button class="btn btn-outline-primary" name="accion" value="regenerar">Regenerar clave</button></form>
<?php elseif($ready):?><form method="post"><?=csrf_input()?><button class="btn btn-primary" name="accion" value="iniciar">Configurar mi autenticador</button></form><?php endif;?>
<p class="muted">La emisión de documentos continúa deshabilitada hasta completar la autorización individual.</p></div></div>
<?php include __DIR__.'/../../../footer.php';?>
