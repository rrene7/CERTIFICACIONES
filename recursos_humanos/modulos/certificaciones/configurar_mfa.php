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
    cert_sign_install($conn);cert_mfa_key();cert_mfa_install($conn);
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
            }elseif($action==='confirmar'&&$row&&!$row['confirmado']){
                $now=time();
                if((int)$row['bloqueado_hasta']>$now)throw new DomainException('Demasiados intentos. Intente nuevamente después de cinco minutos.');
                $step=cert_mfa_match(cert_mfa_decrypt($row,$eid),(string)($_POST['codigo']??''),$now,(int)$row['ultimo_paso']);
                if($step===null){
                    $attempts=(int)$row['intentos']+1;$until=$attempts>=5?$now+300:0;if($until)$attempts=0;
                    $s=$conn->prepare('UPDATE cert_firmantes_mfa SET intentos=?,bloqueado_hasta=? WHERE employee_id=?');$s->bind_param('iii',$attempts,$until,$eid);$s->execute();$s->close();$error='Código incorrecto o vencido.';
                }else{
                    $s=$conn->prepare('UPDATE cert_firmantes_mfa SET confirmado=1,ultimo_paso=?,intentos=0,bloqueado_hasta=0 WHERE employee_id=?');$s->bind_param('ii',$step,$eid);$s->execute();$s->close();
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
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Seguridad de firma</title><style>body{font:15px system-ui,sans-serif;background:#f2f6fa;color:#18324d;margin:0}main{max-width:540px;margin:40px auto;padding:24px;background:white;border:1px solid #dce5ef;border-radius:14px}button{background:#125baf;color:white;border:0;border-radius:7px;padding:10px 16px;cursor:pointer}input{padding:10px;border:1px solid #9cacc0;border-radius:6px}code{display:block;overflow-wrap:anywhere;background:#eef3f9;padding:12px;font-size:17px}a{color:#125baf}.error{color:#992c35}@media(max-width:600px){main{margin:15px}}</style></head><body><main><a href="panel.php?tab=firmante">Volver a mis firmas</a><h1>Seguridad de firma</h1><p>Configuración personal de autenticación adicional. No autoriza la emisión de documentos.</p>
<?php if($error):?><p class="error"><?=mf_e($error)?></p><?php endif;?>
<?php if($ready&&$row&&!empty($row['confirmado'])):?><p><strong>MFA configurado.</strong> La autorización de documentos se habilitará en una etapa posterior.</p>
<?php elseif($ready&&$seed!==''):?><p>En su aplicación de autenticación agregue una cuenta manual, basada en tiempo, de seis dígitos y 30 segundos. Introduzca esta clave privada y no la comparta:</p><code><?=mf_e($seed)?></code><form method="post"><?=csrf_input()?><p><label for="codigo">Código de seis dígitos</label></p><input id="codigo" name="codigo" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code"><button name="accion" value="confirmar">Confirmar</button></form>
<?php elseif($ready):?><form method="post"><?=csrf_input()?><button name="accion" value="iniciar">Configurar mi autenticador</button></form><?php endif;?>
</main></body></html>
