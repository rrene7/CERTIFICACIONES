<?php
declare(strict_types=1);
require_once __DIR__.'/../recursos_humanos/modulos/certificaciones/accesos.php';

/** Read only the registered photo, inside RRHH's existing protected photo directory. */
function cert_profile_photo(PDO $pdo,int $eid): array {
    if($eid<1)return ['status'=>'identity_missing'];
    $q=$pdo->prepare('SELECT source_path FROM employee_photos WHERE employee_id=? LIMIT 1');
    $q->execute([$eid]);$source=$q->fetchColumn();
    if(!is_string($source)||trim($source)==='')return ['status'=>'photo_not_registered'];
    $base=getenv('CERT_RRHH_ROOT')?:dirname(__DIR__,2).'/rrhh2029';
    $root=realpath($base.'/storage/employee_photos');
    if(!$root)return ['status'=>'photo_root_missing'];
    // Older records may contain a path relative to the RRHH installation.
    $path=realpath($source);
    if(!$path&&!preg_match('~^(?:[A-Za-z]:|[/\\\\])~',$source))$path=realpath($base.'/'.$source);
    if(!$path)return ['status'=>'photo_file_missing'];
    $prefix=rtrim(str_replace('\\','/',$root),'/').'/';
    $normalized=str_replace('\\','/',$path);
    if(DIRECTORY_SEPARATOR==='\\'){$prefix=strtolower($prefix);$normalized=strtolower($normalized);}
    if(!str_starts_with($normalized,$prefix))return ['status'=>'photo_outside_storage'];
    if(!is_file($path)||!is_readable($path))return ['status'=>'photo_file_unreadable'];
    $size=filesize($path);
    if(!$size||$size>12*1024*1024)return ['status'=>'photo_size_invalid'];
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
    if(!in_array($mime,['image/jpeg','image/png','image/webp'],true))return ['status'=>'photo_format_invalid'];
    return ['status'=>'ok','path'=>$path,'mime'=>$mime,'size'=>$size];
}
