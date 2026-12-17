<?php
declare(strict_types=1);
require_once __DIR__.'/includes/check_auth.php';
require_once __DIR__.'/db.php';
require_once __DIR__.'/includes/rrhh_profile_photo.php';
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
    $photo=cert_profile_photo(cert_directory_db(),$eid);
    if($photo['status']!=='ok'){
        error_log('Certificaciones foto RRHH: '.$photo['status']);
        profile_photo_placeholder();
    }
    header('Content-Type: '.$photo['mime']);
    header('Content-Length: '.$photo['size']);
    readfile($photo['path']);exit;
}catch(Throwable $ex){
    error_log('Certificaciones foto RRHH: '.get_class($ex).' codigo '.(string)$ex->getCode());
    profile_photo_placeholder();
}
