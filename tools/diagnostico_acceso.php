<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$eid=filter_var($argv[1]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$eid){fwrite(STDERR,"Uso: php tools/diagnostico_acceso.php ID_INTERNO\n");exit(1);}
function diag(string $label,mixed $value):void{echo $label.': '.json_encode($value,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL;}
try{
 require __DIR__.'/../db.php';
 require_once __DIR__.'/../includes/institutional_auth.php';
 diag('Base Certificaciones',$conn->query('SELECT DATABASE()')->fetch_row()[0]);
 $pdo=cert_directory_db();
 diag('Base RRHH',$pdo->query('SELECT DATABASE()')->fetchColumn());
 $s=$pdo->prepare("SELECT e.id,e.legacy_position,s.is_active,s.is_vacant,e.is_position_placeholder FROM employees e JOIN statuses s ON s.id=e.status_id WHERE e.id=?");$s->execute([$eid]);diag('Funcionario',$s->fetch());
 diag('Elegible',cert_directory_role_eligible($eid));
 diag('Acceso Certificaciones',cert_access_get($conn,$eid));
 $s=$conn->prepare('SELECT i.usuario_id,u.activo FROM cert_identidades i LEFT JOIN usuarios u ON u.id=i.usuario_id WHERE i.employee_id=?');$s->bind_param('i',$eid);$s->execute();diag('Identidad local',$s->get_result()->fetch_assoc());$s->close();
 try{
   $cols=$pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
   $safe=array_values(array_intersect(['id','employee_id','is_active','active','enabled','activo','role_id'],$cols));
   if(in_array('employee_id',$safe,true)){
     $q=$pdo->prepare('SELECT '.implode(',',$safe).' FROM users WHERE employee_id=?');$q->execute([$eid]);diag('Cuentas RRHH asociadas',$q->fetchAll());
   }else diag('Cuentas RRHH','No se reconoce columna employee_id');
 }catch(PDOException $ex){
   diag('Cuentas RRHH asociadas',['estado'=>'No consultables mediante la conexion de directorio','sqlstate'=>$ex->getCode(),'codigo_mysql'=>$ex->errorInfo[1]??null]);
   echo "Se conserva el aislamiento de la tabla de autenticacion. Continuando diagnostico...\n";
 }
 $root=getenv('CERT_RRHH_ROOT')?:dirname(__DIR__,2).'/rrhh2029';
 diag('RRHH local disponible',is_file($root.'/public/index.php'));
 if(is_file($root.'/config/app.php')){
   $cfg=require $root.'/config/app.php';
   diag('Ruta cookie RRHH',$cfg['session_cookie_path']??'(predeterminada por RRHH)');
   diag('Tiempo de inactividad',$cfg['session_idle_timeout']??null);
   $front=$root.'/public/index.php';
   if(is_readable($front)){$src=file_get_contents($front);diag('RRHH front controller menciona certificaciones',stripos($src,'certificaciones')!==false);}
   unset($cfg,$src);
 }
 $url=trim((string)CERT_INSTITUTIONAL_AUTH_URL);
 diag('Servicio configurado',$url!=='');
 diag('Servicio destino',['host'=>parse_url($url,PHP_URL_HOST),'puerto'=>parse_url($url,PHP_URL_PORT),'ruta'=>parse_url($url,PHP_URL_PATH)]);
 diag('HTTPS',parse_url($url,PHP_URL_SCHEME)==='https');
 diag('Extension cURL',function_exists('curl_init'));
 try{diag('Clave publica valida',cert_institutional_public_key()!==false);}catch(Throwable $ex){diag('Clave publica valida',false);}
 $ca=trim((string)CERT_INSTITUTIONAL_CA_FILE);
 diag('CA personalizada', $ca===''?'No configurada':(is_file($ca)?'Disponible':'Archivo no encontrado'));
 if($url!==''&&parse_url($url,PHP_URL_SCHEME)==='https'&&function_exists('curl_init')&&($ca===''||is_file($ca))){
   // Solicitud sin credenciales ni cookies: comprueba transporte, no autentica usuarios.
   $ch=curl_init($url);
   curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['grant_type'=>'session','audience'=>'certificaciones']),CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Accept: application/json']]);
   if($ca!=='')curl_setopt($ch,CURLOPT_CAINFO,$ca);
   $body=curl_exec($ch);diag('Transporte HTTPS',['http'=>curl_getinfo($ch,CURLINFO_RESPONSE_CODE),'curl_errno'=>curl_errno($ch),'json'=>is_string($body)&&is_array(json_decode($body,true))]);curl_close($ch);
 }
 echo "Diagnostico finalizado. No se consultaron hashes, claves privadas ni tokens.\n";
}catch(Throwable $e){diag('Fallo',['tipo'=>get_class($e),'codigo'=>$e->getCode()]);exit(2);}
