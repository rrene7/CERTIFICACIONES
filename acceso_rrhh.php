<?php
declare(strict_types=1);
require_once __DIR__.'/includes/cert_sso.php';
header('Cache-Control: no-store');
try{
    // Read the institutional session before starting the local session.
    $u=cert_institutional_user();
    if(!$u){
        header('Location: /rrhh2029/public/?route=/login&redirect='.rawurlencode('/rendicion_cuentas/acceso_rrhh.php'));exit;
    }
    require __DIR__.'/db.php';
    cert_access_install($conn);
    $uid=cert_sso_reference($conn,$u);
    session_start();
    session_regenerate_id(true);$_SESSION=[];
    $_SESSION['usuario_id']=$uid;
    $_SESSION['usuario_nombre']=(string)$u['name'];
    // El rol administrativo exige una autorización institucional local explícita.
    $_SESSION['usuario_rol']=cert_sso_role($conn,(int)$u['employee_id'],$uid);
    $_SESSION['cert_auth_source']='rrhh2029';
    $_SESSION['cert_employee_id']=(int)$u['employee_id'];
    $_SESSION['cert_rrhh_user_id']=(int)$u['id'];
    session_write_close();
    header('Location: /rendicion_cuentas/recursos_humanos/modulos/certificaciones/panel.php');exit;
}catch(DomainException $e){http_response_code(403);$msg='Su cuenta institucional no está habilitada en Certificaciones.';}
catch(Throwable $e){error_log('Cert SSO: '.get_class($e));http_response_code(503);$msg='No se pudo validar el acceso institucional. Consulte al administrador.';}
?><!doctype html><html lang="es"><meta charset="UTF-8"><title>Acceso institucional</title><p><?=htmlspecialchars($msg,ENT_QUOTES,'UTF-8')?></p><a href="login.php">Volver al acceso</a></html>
