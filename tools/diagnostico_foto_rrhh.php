<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../includes/rrhh_profile_photo.php';
$eid=filter_var($argv[1]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$eid){fwrite(STDERR,"Uso: php tools/diagnostico_foto_rrhh.php ID_INTERNO\n");exit(1);}
try{
    $pdo=cert_directory_db();
    $account=(string)$pdo->query('SELECT CURRENT_USER()')->fetchColumn();
    echo 'Cuenta de lectura efectiva: '.$account.PHP_EOL;
    try{
        $result=cert_profile_photo($pdo,$eid);
        echo 'Estado foto: '.$result['status'].PHP_EOL;
        if($result['status']==='ok')echo 'Formato: '.$result['mime'].' | Bytes: '.$result['size'].PHP_EOL;
    }catch(PDOException $e){
        $number=(int)($e->errorInfo[1]??0);
        echo 'Error de consulta: SQLSTATE '.$e->getCode().' | MySQL '.$number.PHP_EOL;
        if(in_array($number,[1142,1143],true)){
            echo "Falta permiso de lectura de employee_photos. No se modificaron permisos.\n";
            $at=strrpos($account,'@');
            if($at!==false){
                $user=substr($account,0,$at);$host=substr($account,$at+1);
                if(preg_match('/^[A-Za-z0-9_.-]+$/D',$user)&&preg_match('/^[A-Za-z0-9_.:%-]+$/D',$host)){
                    echo "SQL propuesto para un administrador MySQL, solo si autoriza esta lectura:\n";
                    echo "GRANT SELECT (employee_id, source_path) ON rrhh2029.employee_photos TO '".$user."'@'".$host."';\n";
                }
            }
        }
        exit(2);
    }
}catch(Throwable $e){
    echo 'Fallo: '.get_class($e).' | codigo '.(string)$e->getCode().PHP_EOL;exit(2);
}
