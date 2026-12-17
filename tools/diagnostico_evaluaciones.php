<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../recursos_humanos/modulos/certificaciones/accesos.php';
require_once __DIR__.'/../recursos_humanos/modulos/certificaciones/rrhh_evaluacion.php';
$pos=filter_var($argv[1]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$pos){echo "Uso: php tools/diagnostico_evaluaciones.php POSICION\n";exit(1);}
try{
 $pdo=cert_directory_db();
 $q=$pdo->prepare('SELECT id FROM employees WHERE legacy_position=? AND is_position_placeholder=0 LIMIT 2');$q->execute([$pos]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
 if(count($ids)!==1){echo "Posición sin correspondencia única.\n";exit(2);}
 $eid=(int)$ids[0];echo "ID interno: $eid\n";
 $source=cert_eval_source($pdo,$eid);
 echo 'Estado de fuente: '.$source['status'].PHP_EOL;
 if($source['status']!=='ok'){
   $account=(string)$pdo->query('SELECT CURRENT_USER()')->fetchColumn();
   echo 'Cuenta de consulta: '.$account.PHP_EOL;
   try{$pdo->prepare('SELECT evaluation_year,performance_score,service_score,conduct_score FROM employee_evaluations WHERE employee_id=?')->execute([$eid]);}catch(PDOException $e){echo 'SQLSTATE: '.$e->getCode().' | MySQL: '.($e->errorInfo[1]??0).PHP_EOL;}
   exit(2);
 }
 echo 'Años con puntajes completos: '.json_encode(array_column($source['rows'],0)).PHP_EOL;
 echo 'Años ambiguos o incompletos: '.json_encode($source['unresolved']).PHP_EOL;
 echo "No se modificaron registros.\n";
}catch(Throwable $e){echo 'Fallo: '.get_class($e).' | '.(string)$e->getCode().PHP_EOL;exit(2);}
