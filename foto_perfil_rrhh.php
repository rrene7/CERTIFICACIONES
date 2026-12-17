<?php
declare(strict_types=1);
// Capture accidental output from local configuration before sending image bytes.
ob_start();
ini_set('display_errors','0');
require_once __DIR__.'/includes/check_auth.php';
require_once __DIR__.'/db.php';
require_once __DIR__.'/includes/rrhh_profile_photo.php';
function profile_photo_send(string $bytes,string $mime,string $status): never {
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    while(ob_get_level()>0){if(!@ob_end_clean())break;}
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Content-Type: '.$mime);
    // Let Apache handle framing/compression rather than declaring a potentially wrong length.
    header_remove('Content-Length');
    if(in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true))header('X-Cert-Photo-Status: '.$status);
    echo $bytes;exit;
}
function profile_photo_placeholder(string $status='unavailable'): never {
    profile_photo_send('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><rect width="120" height="120" fill="#edf2f7"/><circle cx="60" cy="43" r="22" fill="#9aabba"/><path d="M19 112v-9a41 41 0 0 1 82 0v9" fill="#9aabba"/></svg>','image/svg+xml',$status);
}
try{
    $actor=cert_actor($conn);
    $eid=(int)($actor['employee_id']??0);
    if($eid<1||!cert_directory_role_eligible($eid))profile_photo_placeholder('identity_missing');
    if(in_array($_SESSION['cert_auth_source']??'',['institutional_token','rrhh2029'],true)&&(int)($_SESSION['cert_employee_id']??0)!==$eid)profile_photo_placeholder('identity_mismatch');
    $photo=cert_profile_photo(cert_directory_db(),$eid);
    if($photo['status']!=='ok')profile_photo_placeholder($photo['status']);
    $bytes=@file_get_contents($photo['path'],false,null,0,12*1024*1024+1);
    if(!is_string($bytes)||strlen($bytes)!==$photo['size']||strlen($bytes)>12*1024*1024)profile_photo_placeholder('photo_read_failed');
    $info=@getimagesizefromstring($bytes);
    if(!$info||($info['mime']??'')!==$photo['mime'])profile_photo_placeholder('photo_invalid_image');
    profile_photo_send($bytes,$photo['mime'],'ok');
}catch(Throwable $ex){
    error_log('Certificaciones foto RRHH: '.get_class($ex).' codigo '.(string)$ex->getCode());
    profile_photo_placeholder('query_or_read_error');
}
