<?php
declare(strict_types=1);
require_once __DIR__.'/includes/institutional_auth.php';
header('Cache-Control: no-store');
try{
    require __DIR__.'/db.php';
    $token=cert_institutional_session_token();
    if(!$token || !cert_institutional_login($conn,$token)) throw new DomainException('No hay una sesión institucional vigente o su acceso no está habilitado.');
    session_write_close();
    header('Location: /rendicion_cuentas/recursos_humanos/modulos/certificaciones/panel.php');exit;
}catch(DomainException $e){http_response_code(403);$msg=$e->getMessage();}
catch(Throwable $e){error_log('Cert SSO: '.get_class($e));http_response_code(503);$msg='No se pudo validar el acceso institucional. Consulte al administrador.';}
?><!doctype html><html lang="es"><meta charset="UTF-8"><title>Acceso institucional</title><p><?=htmlspecialchars($msg,ENT_QUOTES,'UTF-8')?></p><a href="login.php">Volver al acceso</a></html>
