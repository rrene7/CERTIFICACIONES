<?php
declare(strict_types=1);
require_once __DIR__.'/includes/institutional_auth.php';
header('Cache-Control: no-store');
try{
    cert_institutional_diag('session_attempt');
    require __DIR__.'/db.php';
    if(!isset($_COOKIE['RRHH2029SESSID'])||!is_string($_COOKIE['RRHH2029SESSID'])||!preg_match('/^[A-Za-z0-9,-]{16,256}$/D',$_COOKIE['RRHH2029SESSID'])){
        cert_institutional_diag('cookie_missing_or_invalid');
        throw new DomainException('El navegador no está enviando una sesión de RRHH2029. Abra RRHH2029 en este mismo navegador, inicie sesión y vuelva a intentar. Si ya inició sesión, compruebe que ambos sistemas usan el mismo dominio y que la cookie permite el acceso.');
    }
    $url=trim((string)CERT_INSTITUTIONAL_AUTH_URL);
    if($url===''||parse_url($url,PHP_URL_SCHEME)!=='https'||!function_exists('curl_init')){cert_institutional_diag('config_invalid');throw new RuntimeException('Configuración del servicio institucional incompleta.');}
    $token=cert_institutional_session_token();
    if(!$token)throw new DomainException('RRHH2029 no confirmó la sesión institucional. Vuelva a iniciar sesión en RRHH2029 o ingrese con sus credenciales institucionales.');
    if(!cert_institutional_login($conn,$token))throw new DomainException('La identidad institucional no pudo validarse. Consulte al administrador para verificar la vigencia y la configuración de confianza.');
    session_write_close();
    header('Location: /rendicion_cuentas/admin/dashboard.php');exit;
}catch(DomainException $e){http_response_code(403);$msg=$e->getMessage();}
catch(Throwable $e){error_log('Cert SSO: '.get_class($e));http_response_code(503);$msg='No se pudo validar el acceso institucional. Consulte al administrador.';}
?><!doctype html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Acceso institucional</title><style>body{margin:0;background:#f3f6fa;font:16px Arial,sans-serif;color:#263648}.card{max-width:540px;margin:12vh auto;padding:28px;background:white;border:1px solid #dce4ed;border-radius:12px}h2{color:#003366}p{line-height:1.6}a{display:inline-block;padding:10px 16px;background:#003366;color:white;border-radius:6px;text-decoration:none}</style></head><body><main class="card"><h2>Acceso institucional</h2><p><?=htmlspecialchars($msg,ENT_QUOTES,'UTF-8')?></p><?php if($diagnostic=cert_institutional_local_diagnostic()):?><p style="font:13px monospace;overflow-wrap:anywhere;color:#526277"><?=htmlspecialchars($diagnostic,ENT_QUOTES,'UTF-8')?></p><?php endif;?><a href="login.php">Volver al acceso</a></main></body></html>
