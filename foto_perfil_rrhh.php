<?php
declare(strict_types=1);
require_once __DIR__.'/includes/check_auth.php';
require_once __DIR__.'/db.php';
require_once __DIR__.'/recursos_humanos/modulos/certificaciones/accesos.php';
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
function profile_photo_placeholder(): never {
    header('Content-Type: image/svg+xml');
    echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><rect width="120" height="120" fill="#edf2f7"/><circle cx="60" cy="43" r="22" fill="#9aabba"/><path d="M19 112v-9a41 41 0 0 1 82 0v9" fill="#9aabba"/></svg>';
    exit;
}
try{
    // Only the authenticated user's own photograph; never accept employee IDs from the URL.
    $actor=cert_actor($conn);
    $eid=(int)($actor['employee_id']??0);
    if($eid<1||!cert_directory_role_eligible($eid))profile_photo_placeholder();
    if(in_array($_SESSION['cert_auth_source']??'',['institutional_token','rrhh2029'],true)&&(int)($_SESSION['cert_employee_id']??0)!==$eid)profile_photo_placeholder();
    $pdo=cert_directory_db();
    $q=$pdo->prepare('SELECT source_path FROM employee_photos WHERE employee_id=? LIMIT 1');
    $q->execute([$eid]);$source=$q->fetchColumn();
    if(!is_string($source)||$source==='')profile_photo_placeholder();
    $base=getenv('CERT_RRHH_ROOT')?:dirname(__DIR__).'/rrhh2029';
    $root=realpath($base.'/storage/employee_photos');
    $path=realpath($source);
    if(!$root||!$path||!is_file($path)||!is_readable($path))profile_photo_placeholder();
    $prefix=rtrim(str_replace('\\','/',$root),'/').'/';
    $normalized=str_replace('\\','/',$path);
    if(DIRECTORY_SEPARATOR==='\\'){$prefix=strtolower($prefix);$normalized=strtolower($normalized);}
    if(!str_starts_with($normalized,$prefix))profile_photo_placeholder();
    $size=filesize($path);
    if(!$size||$size>12*1024*1024)profile_photo_placeholder();
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
    if(!in_array($mime,['image/jpeg','image/png','image/webp'],true))profile_photo_placeholder();
    header('Content-Type: '.$mime);
    header('Content-Length: '.$size);
    readfile($path);exit;
}catch(Throwable $ex){
    error_log('Certificaciones foto RRHH: '.get_class($ex).' codigo '.(string)$ex->getCode());
    profile_photo_placeholder();
}
