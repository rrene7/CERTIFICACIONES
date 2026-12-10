<?php
require_once __DIR__.'/cert_session.php';
cert_session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: /rendicion_cuentas/login.php');exit;
}

// Las sesiones institucionales son independientes, pero requieren personal vigente.
if(in_array(($_SESSION['cert_auth_source']??''),['institutional_token','rrhh2029'],true)){
    require_once __DIR__.'/../recursos_humanos/modulos/certificaciones/accesos.php';
    try{$vigente=cert_directory_role_eligible((int)($_SESSION['cert_employee_id']??0));}
    catch(Throwable $ex){error_log('Certificaciones: estado institucional no disponible');http_response_code(503);exit('No se pudo comprobar la vigencia institucional.');}
    if(!$vigente){$_SESSION=[];session_destroy();header('Location: /rendicion_cuentas/login.php?expirada=1');exit;}
}
