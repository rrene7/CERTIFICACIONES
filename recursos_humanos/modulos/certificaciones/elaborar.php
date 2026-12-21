<?php
require_once __DIR__.'/../../../includes/check_auth.php';
require_once __DIR__.'/../../../includes/security.php';
require_once __DIR__.'/../../../db.php';
require_once __DIR__.'/flujo.php';
require_once __DIR__.'/catalogo.php';
require_once __DIR__.'/atencion_presencial.php';
require_once __DIR__.'/drp.php';
require_once __DIR__.'/rrhh_ficha_css.php';
require_once __DIR__.'/rrhh_prestaciones_css.php';
require_once __DIR__.'/solicitud_datos.php';
require_once __DIR__.'/rrhh_calculo_vigente.php';
require_once __DIR__.'/rrhh_vacaciones.php';
require_once __DIR__.'/rrhh_mnj_ultimo.php';
require_once __DIR__.'/rrhh_narrativa.php';
require_once __DIR__.'/../../../includes/fpdf/fpdf.php';
header('Cache-Control: private, no-store');
function el_e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
require_once __DIR__.'/plantilla_maestra.php';
require_once __DIR__.'/formatos_certificacion.php';
function el_pdf(array $r,string $body): string {
    return cert_master_pdf($r,$body);
}
$id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$id){http_response_code(400);exit('Solicitud inválida');}
try {
 cert_presencial_install($conn);
 cert_solicitud_datos_install($conn);
 $actor=cert_actor($conn);
 if(!$actor){http_response_code(403);exit('Acceso denegado');}
 $eid=(int)$actor['employee_id'];
 $conn->query("CREATE TABLE IF NOT EXISTS cert_borradores (
 solicitud_id BIGINT UNSIGNED PRIMARY KEY, contenido TEXT NOT NULL, pdf MEDIUMBLOB NOT NULL,
 version INT UNSIGNED NOT NULL DEFAULT 1, autor_id BIGINT UNSIGNED NOT NULL,
 actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $load=function(bool $lock=false)use($conn,$id){
    $s=$conn->prepare("SELECT s.id,s.posicion,s.tipo_certificacion,s.estado,s.usuario_id,u.nombre,f.etapa,f.analista_id,f.revisor_id,f.firmante_id FROM solicitudes_certificaciones s JOIN usuarios u ON u.id=s.usuario_id JOIN cert_flujo f ON f.solicitud_id=s.id WHERE s.id=?".($lock?' FOR UPDATE':''));
    $s->bind_param('i',$id);$s->execute();$r=$s->get_result()->fetch_assoc();$s->close();return $r;
 };
 $r=$load();
 $presencial=$r?cert_presencial_get($conn,$id):null;
 if($presencial)$r['nombre']=$presencial['beneficiario_nombre'];
 $canEdit=$r&&$r['estado']==='pendiente'&&$r['etapa']==='asignada'&&cert_actor_has($actor,'analista')&&(int)$r['analista_id']===$eid;
 $canReview=$r&&$r['estado']==='pendiente'&&$r['etapa']==='revision'&&cert_actor_has($actor,'revisor')&&(int)$r['revisor_id']===$eid;
 $canSign=$r&&$r['estado']==='pendiente'&&$r['etapa']==='firma'&&cert_actor_has($actor,'firmante')&&(int)$r['firmante_id']===$eid;
 if(!$canEdit&&!$canReview&&!$canSign){http_response_code(403);exit('Solicitud no autorizada');}
 if(cert_es_hoja_mecanizada($r['tipo_certificacion'])){header('Location: hoja_mecanizada.php?id='.$id);exit;}
 $modeQuery=$conn->prepare('SELECT contenido FROM cert_borradores WHERE solicitud_id=?');
 $modeQuery->bind_param('i',$id);$modeQuery->execute();$modeRow=$modeQuery->get_result()->fetch_assoc();$modeQuery->close();
 $manualSaved=cert_editor_extract($modeRow['contenido']??null);
 $manual=$manualSaved!==null;
 if($canEdit){
    $requested=$_SERVER['REQUEST_METHOD']==='POST'?($_POST['modalidad_editor']??null):($_GET['modalidad_editor']??null);
    if(in_array($requested,['manual','automatico'],true))$manual=$requested==='manual';
 }
 $drp=$r['tipo_certificacion']==='DRP';$drpMeta=null;
 if($drp){cert_drp_install($conn);$drpMeta=cert_drp_get($conn,$id);if(!$drpMeta||!$presencial){http_response_code(422);exit('DRP requiere una solicitud institucional vinculada.');}$manual=true;}
 $ficha=$r['tipo_certificacion']==='Ficha CSS';$prestaciones=$r['tipo_certificacion']==='Prestaciones CSS';if($ficha||$prestaciones)$manual=true;
 $datosSolicitud=cert_solicitud_datos_get($conn,$id);
 $siacap=$r['tipo_certificacion']==='SIACAP';
 $payroll=$r['tipo_certificacion']==='Desglose salarial';
 $evaluation=cert_eval_type($r['tipo_certificacion']);if($evaluation)$manual=false;
 $editAutomatic=$canEdit&&!$payroll&&!$evaluation&&$_SERVER['REQUEST_METHOD']==='POST'&&($_POST['accion']??'')==='editar_documento'&&($_POST['modalidad_editor']??'')==='automatico';
 if($editAutomatic){
    if(!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Acceso denegado');}
    $manual=true;
 }
 $inactive=$siacap||in_array($r['tipo_certificacion'],['Policía inactivo','MNJ inactivo'],true);
 $structured=$siacap||in_array($r['tipo_certificacion'],['Policía activo','Policía inactivo','MNJ activo','MNJ inactivo'],true);
 $isMnj=in_array($r['tipo_certificacion'],['MNJ activo','MNJ inactivo'],true);
 $ultimo=false;$narrativa=false;
 if($structured&&!$siacap){
    $conn->query("CREATE TABLE IF NOT EXISTS cert_mnj_alcance (solicitud_id BIGINT UNSIGNED PRIMARY KEY,alcance ENUM('completo','ultimo') NOT NULL,actor_id BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS cert_validacion_datos (solicitud_id BIGINT UNSIGNED PRIMARY KEY,version INT UNSIGNED NOT NULL,datos_json TEXT NOT NULL,hash_datos CHAR(64) NOT NULL,analista_id BIGINT UNSIGNED NOT NULL,fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS cert_labor_alcance (solicitud_id BIGINT UNSIGNED PRIMARY KEY,alcance VARCHAR(20) NOT NULL,actor_id BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['accion']??'')==='cambiar_alcance'){
        if(!$canEdit||!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Acceso denegado');}
        $mode=(string)($_POST['alcance']??'');
        if(!in_array($mode,$isMnj?['completo','ultimo','narrativa']:['completo','narrativa'],true)){http_response_code(422);exit('Modalidad inválida');}
        $conn->begin_transaction();
        try{
            $fresh=$load(true);
            if(!$fresh||$fresh['etapa']!=='asignada'||$fresh['estado']!=='pendiente'||(int)$fresh['analista_id']!==$eid||!cert_actor_has(cert_actor($conn),'analista'))throw new DomainException('Asignación cambió.');
            $q=$conn->prepare("INSERT INTO cert_labor_alcance(solicitud_id,alcance,actor_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE alcance=VALUES(alcance),actor_id=VALUES(actor_id)");
            $q->bind_param('isi',$id,$mode,$eid);$q->execute();$q->close();
            $note='Modalidad laboral: '.$mode.'; requiere guardar y validar nuevamente.';
            $q=$conn->prepare("INSERT INTO cert_flujo_auditoria(solicitud_id,actor_id,accion,anterior,nuevo,destino_id,observacion) VALUES (?,?,'cambiar_alcance','asignada','asignada',NULL,?)");
            $q->bind_param('iis',$id,$eid,$note);$q->execute();$q->close();
            $q=$conn->prepare('DELETE FROM cert_validacion_datos WHERE solicitud_id=?');
            $q->bind_param('i',$id);$q->execute();$q->close();$conn->commit();
        }catch(Throwable $ex){$conn->rollback();throw $ex;}
        header('Location: elaborar.php?id='.$id);exit;
    }
    $q=$conn->prepare('SELECT alcance FROM cert_labor_alcance WHERE solicitud_id=?');
    $q->bind_param('i',$id);$q->execute();$mode=$q->get_result()->fetch_assoc()['alcance']??null;$q->close();
    if($mode===null&&$isMnj){
        $q=$conn->prepare('SELECT alcance FROM cert_mnj_alcance WHERE solicitud_id=?');
        $q->bind_param('i',$id);$q->execute();$mode=$q->get_result()->fetch_assoc()['alcance']??'completo';$q->close();
    }
    $ultimo=$isMnj&&$mode==='ultimo';$narrativa=$mode==='narrativa';
 }
 $persona=null;$bajaCandidata=null;$bajaConfirmada=null;
 // No deducir identidad del solicitante a partir de una posición histórica sin vinculación estable.
 if($presencial){$link=['employee_id'=>(int)$presencial['beneficiario_id']];}else{$s=$conn->prepare('SELECT employee_id FROM cert_identidades WHERE usuario_id=?');$owner=(int)$r['usuario_id'];$s->bind_param('i',$owner);$s->execute();$link=$s->get_result()->fetch_assoc();$s->close();}
 if($link){
   $pdo=cert_directory_db();$q=$pdo->prepare("SELECT CONCAT_WS(' ',e.first_name,e.last_name) nombre,e.legacy_position posicion,r.name rango,r.rank_group,s.name AS estado_rrhh,s.is_active,s.is_inactive,s.is_vacant,e.document_number cedula,e.social_security seguro_soc,e.sex,e.hire_date,e.rehire_date,e.recognized_service_start_date,e.current_moi_unit_id".(($payroll||$ficha)?',e.salary AS salario_actual':'')." FROM employees e LEFT JOIN ranks r ON r.id=e.rank_id LEFT JOIN statuses s ON s.id=e.status_id WHERE e.id=? AND e.is_position_placeholder=0");
   $q->execute([$link['employee_id']]);$persona=$q->fetch();
   if($persona){
      $persona['dependencia']=cert_rrhh_dependencia($pdo,(int)$persona['current_moi_unit_id']);
      if($drp){$persona['drp_institucional']=$drpMeta;$persona['drp_accion']=cert_drp_action($pdo,(int)$link['employee_id'],(new DateTimeImmutable('now',new DateTimeZone('America/Panama')))->format('Y-m-d'));}
      if($evaluation){$persona['evaluacion_fuente']=cert_eval_source($pdo,(int)$link['employee_id']);}
      if($payroll||$ficha)$persona['planilla_sugerida']=cert_payroll_number($pdo,(int)$link['employee_id']);
      $hire=$persona['hire_date']??'';
      if(is_string($hire)&&preg_match('/^\d{4}-\d{2}-\d{2}$/D',$hire)){
          [$y,$m,$d]=array_map('intval',explode('-',$hire));
          if(checkdate($m,$d,$y))$persona['fecha_inicio']=sprintf('%02d/%02d/%04d',$d,$m,$y);
      }
      // Policía inactivo: consultar estado y jubilación sin inferir la fecha de baja.
      if($inactive){
          $qStatus=$pdo->prepare("SELECT s.name AS estado_rrhh,s.is_active,s.is_inactive,s.is_vacant,e.official_retirement_date AS fecha_jubilacion FROM employees e LEFT JOIN statuses s ON s.id=e.status_id WHERE e.id=? AND e.is_position_placeholder=0");
          $qStatus->execute([$link['employee_id']]);$statusRow=$qStatus->fetch(PDO::FETCH_ASSOC);
          if($statusRow)$persona=array_merge($persona,$statusRow);
          require_once __DIR__.'/rrhh_historial_laboral.php';
          try{
              $persona['historial_laboral']=cert_labor_history($pdo,(int)$link['employee_id']);
              if(empty($persona['posicion'])&&!empty($persona['historial_laboral']['ultima_posicion']))$persona['posicion']=$persona['historial_laboral']['ultima_posicion'];
          }catch(Throwable $ex){$persona['historial_laboral']=['advertencias'=>['Historial no disponible con la conexión de consulta.']];error_log('Certificaciones: historial laboral no disponible');}

      }
      if($inactive&&!$narrativa&&$presencial&&cert_labor_category_valid($persona,$siacap? (cert_labor_kind($persona['rank_group']??null)==='mnj'?'MNJ inactivo':'Policía inactivo'):$r['tipo_certificacion'])){
          $todayB=(new DateTimeImmutable('now',new DateTimeZone('America/Panama')))->format('Y-m-d');
          $stateDate=$persona['historial_laboral']['fecha_estado']??null;
          // La última separación registrada prevalece sobre la fecha administrativa del estado.
          $bq=$pdo->prepare("SELECT a.id,a.action_date,t.legacy_code AS codigo,t.name AS accion,t.is_deactivation,t.is_reactivation FROM employee_actions a JOIN action_types t ON t.id=a.action_type_id WHERE a.employee_id=? AND a.deleted_at IS NULL AND a.action_date<=? AND (t.is_deactivation=1 OR t.is_reactivation=1 OR t.legacy_code IN ('01','11','65')) ORDER BY a.action_date DESC,a.id DESC LIMIT 2");
          $bq->execute([$link['employee_id'],$todayB]);$rows=$bq->fetchAll(PDO::FETCH_ASSOC);
          $last=$rows[0]??null;
          if($last&&(int)$last['is_deactivation']===1&&(int)$last['is_reactivation']===0&&cert_labor_date($last['action_date'])&&($rows[1]['action_date']??null)!==$last['action_date']){
              $bajaCandidata=['accion_id'=>(int)$last['id'],'fecha_baja'=>$last['action_date'],'fecha_estado'=>$stateDate,'accion'=>$last['accion'],'fuente'=>'accion_rrhh'];
              $bajaConfirmada=$bajaCandidata;
              $persona['baja_fuente']=$bajaCandidata;
          }
      }
      // El motor institucional calcula en memoria; no se actualizan tablas de RRHH.
      try {
          $service=($ultimo||$narrativa||$payroll||$evaluation||($manual&&!$structured))?null:cert_rrhh_calculo_vigente($pdo,(int)$link['employee_id']);
          if($service){
             $persona['medicion_servicio']=$service;
             $days=(int)$service['total_days'];
             if($days>0 && (int)$service['continuous_days']>=0 && (int)$service['discontinuous_days']>=0 && (int)$service['discontinuity_count']>=0){
                // El motor es la única fuente de días; el formato respeta el calendario real.
                if((int)$service['discontinuity_count']>0)$persona['tipo_servicios']='discontinuos';
                elseif((int)$service['discontinuous_days']===0 && (int)$service['continuous_days']===$days)$persona['tipo_servicios']='continuos';
                cert_legacy_time_load();
                $parts=\App\Support\LegacyTime::calendarFromDays($days);
                if(($persona['tipo_servicios']??null)==='continuos'){
                    $periods=$service['periods'];
                    $first=reset($periods);$last=end($periods);
                    $from=cert_labor_date($first['start_date']??null);
                    $to=cert_labor_date($last['end_date']??($inactive?null:$service['calculated_at']));
                    if(!$from||!$to||$from>$to||$to>$service['calculated_at']||(int)(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days!==$days){
                        throw new RuntimeException('El intervalo continuo no coincide con los días del motor.');
                    }
                    $parts=\App\Support\LegacyTime::betweenDates($from,$to);
                    $persona['fecha_inicio']=cert_mnj_fecha($from);
                }
                $persona['tiempo_laborado']=cert_time_words($parts);
             }
          }
      }catch(Throwable $ex){$persona['error_calculo']='No se pudo obtener el cálculo vigente. Verifique el motor local, los permisos de lectura y si el expediente requiere revisión histórica.';error_log('Certificaciones cálculo: '.get_class($ex).' '.$ex->getMessage());}
   }
 }
 if($persona){
    $r['persona']=$persona;
 }
 if($persona&&$inactive&&!$ultimo&&!$narrativa){
    $persona['fechas_baja']=cert_labor_inactive_dates($persona,(new DateTimeImmutable('now',new DateTimeZone('America/Panama')))->format('Y-m-d'),($r['tipo_certificacion']==='MNJ inactivo'||($siacap&&cert_labor_kind($persona['rank_group']??null)==='mnj'))?'mnj':'police',$bajaConfirmada);
    $r['persona']=$persona;
 }

 // El ingreso MNJ debe corresponder al periodo calculado, no a un empleo previo.
 if($persona&&!$ultimo&&!$narrativa&&$r['tipo_certificacion']==='MNJ activo'){
    $periods=$persona['medicion_servicio']['periods']??[];
    $start=cert_labor_date($periods[0]['start_date']??null);
    $persona['fecha_inicio']=$start?substr($start,8,2).'/'.substr($start,5,2).'/'.substr($start,0,4):null;
    $r['persona']=$persona;
 }
 if($ultimo&&$persona){
    $persona['alcance_mnj']='ultimo';
    try{$persona['ultimo_nombramiento']=cert_mnj_ultimo($pdo,(int)$link['employee_id'],$persona,$r['tipo_certificacion'],(new DateTimeImmutable('now',new DateTimeZone('America/Panama')))->format('Y-m-d'),$bajaConfirmada);}
    catch(Throwable $ex){$persona['ultimo_nombramiento']=null;error_log('Certificaciones último nombramiento: '.get_class($ex));}
    $r['persona']=$persona;
 }
 if($narrativa&&$persona){
    $persona['alcance_laboral']='narrativa';
    try{$persona['narrativa_laboral']=cert_labor_narrative($pdo,(int)$link['employee_id'],$persona,$r['tipo_certificacion'],(new DateTimeImmutable('now',new DateTimeZone('America/Panama')))->format('Y-m-d'));}
    catch(Throwable $ex){$persona['narrativa_laboral']=null;error_log('Certificaciones narrativa: '.get_class($ex));}
    $r['persona']=$persona;
 }
 if($persona&&$inactive&&!$ultimo&&!$narrativa){
    $persona['fecha_inicio']=$persona['fechas_baja']['desde']??null;
    if(empty($persona['fechas_baja']))unset($persona['tiempo_laborado'],$persona['tipo_servicios']);
    $r['persona']=$persona;
 }
 if($siacap&&$persona){
    $baja=$persona['fechas_baja']['baja']??[];
    $sex=mb_strtolower(trim((string)($persona['sex']??'')),'UTF-8');
    $retired=($baja['codigo']??null)==='07'&&cert_labor_date($persona['fecha_jubilacion']??null)===($baja['action_date']??null)&&!empty($persona['fecha_jubilacion']);
    if($retired){
        if(in_array($sex,['m','masculino','hombre'],true))$persona['siacap_jubilado']='jubilado';
        elseif(in_array($sex,['f','femenino','mujer'],true))$persona['siacap_jubilado']='jubilada';
        else $persona['siacap_jubilado']='jubilado(a)';
    }else{unset($persona['fechas_baja'],$persona['fecha_inicio'],$persona['tiempo_laborado'],$persona['tipo_servicios']);}
    $r['persona']=$persona;
 }
 if($persona&&$canEdit&&in_array($r['tipo_certificacion'],['Vacaciones por jubilación enviadas','Vacaciones pendientes por jubilación'],true)){
    try{
        $vacSource=cert_rrhh_vacaciones($pdo,(int)$link['employee_id']);
        $persona['vacaciones_campos']=$r['tipo_certificacion']==='Vacaciones pendientes por jubilación'?cert_vacaciones_pendientes_fields($vacSource):cert_vacaciones_enviadas_fields($vacSource);
    }catch(Throwable $ex){
        error_log('Certificaciones vacaciones: '.get_class($ex).' '.$ex->getMessage());
    }
    $r['persona']=$persona;
 }
 $initial=$narrativa?cert_labor_narrative_text($persona??[],$persona['narrativa_laboral']??null):($ultimo?cert_mnj_ultimo_texto($persona??[],$persona['ultimo_nombramiento']??null):cert_formato_inicial($r['tipo_certificacion'],$persona));
 $today=(new DateTimeImmutable('now',new DateTimeZone('America/Panama')))->format('Y-m-d');
 $cutoff=$narrativa?(string)($persona['narrativa_laboral']['corte']??''):($ultimo?(string)($persona['ultimo_nombramiento']['corte']??''):substr((string)($persona['medicion_servicio']['calculated_at']??''),0,10));
 $stale=$cutoff!==$today;
 $medicionValida=cert_labor_date($cutoff)!==null&&$cutoff<=$today&&!empty($persona['tiempo_laborado'])&&!empty($persona['tipo_servicios'])&&(!$inactive||($presencial&&!empty($persona['fechas_baja'])))&&cert_labor_category_valid($persona??[],$siacap?(cert_labor_kind($persona['rank_group']??null)==='mnj'?'MNJ inactivo':'Policía inactivo'):$r['tipo_certificacion']);
 if($siacap)$medicionValida=$medicionValida&&!empty($persona['siacap_jubilado'])&&!empty($persona['seguro_soc']);
 if($ultimo)$medicionValida=!empty($persona['ultimo_nombramiento'])&&(!$inactive||$presencial)&&cert_labor_category_valid($persona??[],$r['tipo_certificacion']);
 if($narrativa)$medicionValida=!empty($persona['narrativa_laboral'])&&(!$inactive||$presencial)&&cert_labor_category_valid($persona??[],$r['tipo_certificacion']);
 if($structured&&$initial!==null&&!$ultimo&&!$narrativa&&!$siacap){
    $sex=mb_strtolower(trim((string)($persona['sex']??'')),'UTF-8');
    if(in_array($sex,['m','masculino','hombre'],true))$initial=str_replace('funcionario(a) activo(a)','funcionario activo',$initial);
    elseif(in_array($sex,['f','femenino','mujer'],true))$initial=str_replace('funcionario(a) activo(a)','funcionaria activa',$initial);
    if($inactive){
        if(in_array($sex,['m','masculino','hombre'],true))$initial=str_replace('exfuncionario(a)','exfuncionario',$initial);
        elseif(in_array($sex,['f','femenino','mujer'],true))$initial=str_replace('exfuncionario(a)','exfuncionaria',$initial);
    }
    if($cutoff!=='')$initial=str_replace(' en la institución.',' en la institución, según cálculo de RRHH al '.substr($cutoff,8,2).'/'.substr($cutoff,5,2).'/'.substr($cutoff,0,4).'.',$initial);
 }
 $build=function(array $post,bool $previewOnly=false,bool $fromAutomatic=false)use($structured,$initial,$today,$siacap,$payroll,$persona,$manual,$drp,$drpMeta,$prestaciones,$evaluation,$r): string {
    $ref=strtoupper(trim((string)($post['referencia']??'')));
    if($ref!==''&&(!preg_match('~^[A-Z0-9]{1,20}/[A-Z0-9]{1,20}-[0-9]{1,10}/[0-9]{4}$~D',$ref)||substr($ref,-4)!==substr($today,0,4)))throw new DomainException('Referencia inválida. Use DIRECCION/DEP-006/AÑO actual.');
    $prefix=$ref!==''?'[[REF:'.$ref."]]\n\n":'';
    if($manual&&!$fromAutomatic){
        $raw=(string)($post['contenido']??'');
        if($drp){$data=cert_editor_clean($raw,$previewOnly);$data['control']=$drpMeta['numero_control'];$raw=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
        if($prestaciones){$data=cert_editor_clean($raw,$previewOnly);$data['patronal']=$data['patronal']??'{{patronal}}';$raw=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
        return $prefix.cert_editor_body($raw,$previewOnly);
    }
    if($evaluation){if(!$persona)throw new DomainException('Identidad RRHH no disponible.');return $prefix.cert_eval_body($persona,$r['tipo_certificacion'],(string)($post['contenido']??''),$previewOnly);}
    if($payroll){
        if(!$persona)throw new DomainException('Identidad RRHH no disponible.');
        $raw=(string)($post['contenido']??'');
        return $prefix.cert_payroll_body($persona,$previewOnly?cert_payroll_preview_data($raw):cert_payroll_clean($raw),$previewOnly);
    }
    if(!$structured){
        $content=trim((string)($post['contenido']??''));
        if(str_starts_with($content,'[[REF:')||str_contains($content,'[[EDITOR:'))throw new DomainException('Use el campo de referencia de correspondencia.');
        if(in_array($r['tipo_certificacion'],['Vacaciones por jubilación enviadas','Vacaciones pendientes por jubilación'],true)){
            $initials=trim((string)($post['iniciales']??''));
            if(mb_strlen($initials)>40||!preg_match('~^[\p{L}/ .-]*$~u',$initials))throw new DomainException('Revise las iniciales de control.');
            $content=trim(preg_replace('/^Iniciales de control:.*$/m','',$content));
            $content.="\n\nIniciales de control: ".($initials!==''?$initials:'{{iniciales}}');
        }
        return $prefix.$content;
    }
    $reason=$siacap?'SIACAP':trim((string)($post['motivo']??''));
    $initials=trim((string)($post['iniciales']??''));
    if(mb_strlen($reason)>300||preg_match('/[\r\n{}]/u',$reason)||mb_strlen($initials)>40||!preg_match('~^[\p{L}/ .-]*$~u',$initials))throw new DomainException('Revise el motivo y las iniciales.');
    $body=str_replace('{{tipo_tramite}}',$reason!==''?$reason:'{{tipo_tramite}}',(string)$initial);
    return $prefix.$body."\n\nAtentamente,\n\nFirmante institucional pendiente de asignación.\n\nIniciales de control: ".($initials!==''?$initials:'{{iniciales}}');
 };
 $snapshot=$persona?hash('sha256',json_encode($persona,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)):'';
 $conn->query("CREATE TABLE IF NOT EXISTS cert_validacion_datos (
 solicitud_id BIGINT UNSIGNED PRIMARY KEY, version INT UNSIGNED NOT NULL,
 datos_json TEXT NOT NULL, hash_datos CHAR(64) NOT NULL, analista_id BIGINT UNSIGNED NOT NULL,
 fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 // Vista previa efímera: mismo motor PDF, sin guardar ni cambiar estado.
 if(isset($_GET['preview'])){
    if($_SERVER['REQUEST_METHOD']!=='POST'||!$canEdit||!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Acceso denegado');}
    try{$preview=$build($_POST,true);}catch(DomainException $e){http_response_code(422);exit($e->getMessage());}
    if(!is_string($preview)||!mb_check_encoding($preview,'UTF-8')||mb_strlen($preview)>($manual?40000:($payroll?6500:3500))){http_response_code(422);exit('Contenido inválido');}
    try{$bytes=el_pdf($r,trim($preview));}catch(DomainException $e){http_response_code(422);exit($e->getMessage());}catch(Throwable $e){error_log('Certificaciones vista previa: '.get_class($e));http_response_code(500);exit('No se pudo generar el PDF.');}
    header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');header('Content-Disposition: inline; filename="vista-previa.pdf"');
    echo $bytes;exit;
 }
 $s=$conn->prepare('SELECT contenido,pdf,version FROM cert_borradores WHERE solicitud_id=?');$s->bind_param('i',$id);$s->execute();$draft=$s->get_result()->fetch_assoc();$s->close();
 $signerIdentity=null;$pinReady=false;$signaturePreview=null;$previewError='';$testContext='';$draftHash='';$testSuccess=false;
 if($canSign){
    require_once __DIR__.'/firma_autorizacion.php';
    try{
        cert_sign_install($conn);cert_pin_install($conn);cert_signed_install($conn);
        $cfg=cert_sign_config($conn,$eid);
        $pinReady=cert_pin_get($conn,$eid)!==null;
        $sp=cert_directory_db();
        $sq=$sp->prepare("SELECT CONCAT_WS(' ',e.first_name,e.last_name) nombre,e.legacy_position posicion,r.name rango FROM employees e LEFT JOIN ranks r ON r.id=e.rank_id WHERE e.id=? AND e.is_position_placeholder=0");
        $sq->execute([$eid]);$signerIdentity=$sq->fetch(PDO::FETCH_ASSOC);
        if(!$cfg||!$cfg['habilitado']||!$signerIdentity||!cert_directory_role_eligible($eid))throw new DomainException('Configuración de firmante no disponible.');
        $signerIdentity['cargo']=$cfg['cargo'];
        if($draft&&(($manual&&(!$structured||($medicionValida&&!$stale)))||($structured&&$medicionValida&&!$stale)||($payroll&&cert_payroll_extract($draft['contenido']))||($evaluation&&cert_eval_extract($draft['contenido'])))&&substr_count($draft['contenido'],'Firmante institucional pendiente de asignación.')===1){
            $signaturePreview=cert_master_pdf($r,$draft['contenido'],$signerIdentity);
            $draftHash=hash('sha256',$draft['pdf']);
            $testContext=cert_sign_test_context($id,(int)$draft['version'],$draftHash,$draft['contenido'],$signerIdentity,$cfg);
        }
    }catch(Throwable $ex){$previewError='No se pudo preparar la vista del firmante. Verifique su configuración.';error_log('Certificaciones: vista firmante '.get_class($ex));}
 }
 if(isset($_GET['vista_firmante'])){
    if(!$canSign||!$signaturePreview){http_response_code(403);exit('Vista no disponible');}
    header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');header('Content-Disposition: inline; filename="vista-firmante-'.$id.'.pdf"');echo $signaturePreview;exit;
 }
 if(isset($_GET['vista'])){
    if(!$draft){http_response_code(404);exit('Guarde un borrador primero');}
    header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');header('Content-Disposition: inline; filename="borrador-'.$id.'.pdf"');echo $draft['pdf'];exit;
 }
 $error='';
 if($_SERVER['REQUEST_METHOD']==='POST'&&$canSign){
    if(!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Acceso denegado');}
    try{
       if(($_POST['accion']??'')==='firmar'){
           if(!$pinReady||!$signaturePreview||$testContext===''||($_POST['autorizado']??'')!=='1')throw new DomainException('Revise el documento y confirme su autorización.');
           if($structured&&(!$medicionValida||$stale))throw new DomainException('No se pudo verificar el cálculo vigente. Devuelva al revisor.');
           if(!hash_equals($testContext,(string)($_POST['contexto']??'')))throw new DomainException('La vista cambió. Recargue y revise nuevamente.');
           $testSuccess=cert_sign_test($conn,$id,(int)($_POST['version']??0),(string)($_POST['hash_pdf']??''),$testContext,$snapshot,(string)($_POST['pin']??''),$signerIdentity,$cfg,true);
           if(!$testSuccess)$error='PIN incorrecto. No se firmó el documento.';
           else{header('Location: panel.php?tab=firmante&ok=1');exit;}
       }else{
       if(($_POST['accion']??'')!=='devolver_firma')throw new DomainException('Acción de firma no disponible.');
       cert_work_sign_return($conn,$id,(int)($_POST['version']??0),(string)($_POST['nota']??''));
       header('Location: panel.php?tab=firmante&ok=1');exit;
       }
    }catch(DomainException $e){$error=$e->getMessage();}catch(Throwable $e){error_log('Certificaciones: devolución firma '.get_class($e));$error='No se pudo registrar la devolución.';}
 }
 if($_SERVER['REQUEST_METHOD']==='POST'&&$canReview){
    if(!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Acceso denegado');}
    try{
       $act=(string)($_POST['accion']??'');
       if($act==='remitir_firma'&&$structured&&(!$medicionValida||$stale))throw new DomainException('El cálculo laboral no está actualizado. Devuelva al analista.');
       if($act==='remitir_firma'&&($_POST['aprobado']??'')!=='1')throw new DomainException('Confirme la revisión del documento.');
       cert_work_review($conn,$id,(int)($_POST['version']??0),$act,(int)($_POST['firmante']??0),trim((string)($_POST['nota']??'')),$snapshot);
       header('Location: panel.php?tab=revisor&ok=1');exit;
    }catch(DomainException $e){$error=$e->getMessage();}catch(Throwable $e){error_log('Certificaciones: revisión '.get_class($e));$error='No se pudo registrar la revisión.';}
 }
 if($_SERVER['REQUEST_METHOD']==='POST'&&$canEdit&&!$editAutomatic){
    if(!$canEdit||!csrf_verify($_POST['csrf_token']??'')){http_response_code(403);exit('Acceso denegado');}
    $body='';$action=(string)($_POST['accion']??'');$target=(int)($_POST['revisor']??0);$version=(int)($_POST['version']??0);
    $saveAndSend=($prestaciones||in_array($r['tipo_certificacion'],['Vacaciones por jubilación enviadas','Vacaciones pendientes por jubilación'],true))&&$action==='guardar_enviar';$sending=$action==='enviar'||$saveAndSend;
    try{
      $body=$build($_POST);
      if(!$persona||!$snapshot)throw new DomainException('No se pudo verificar la identidad en RRHH2029.');
      if(!hash_equals($snapshot,(string)($_POST['hash_datos']??'')))throw new DomainException('Los datos de RRHH cambiaron. Recargue y valide nuevamente.');
      if((!in_array($action,['guardar','enviar'],true)&&!$saveAndSend)||mb_strlen($body)<20||mb_strlen($body)>($manual?40000:($payroll?6500:3500))||!mb_check_encoding($body,'UTF-8'))throw new DomainException('Ingrese un contenido válido de 20 a 3500 caracteres.');
      $pdf=el_pdf($r,$body);
      $conn->begin_transaction();
      try{
        $fresh=$load(true);$a=cert_actor($conn);
        if(!$fresh||$fresh['estado']!=='pendiente'||$fresh['etapa']!=='asignada'||(int)$fresh['analista_id']!==$eid||!cert_actor_has($a,'analista'))throw new DomainException('La asignación cambió. Actualice la página.');
        $s=$conn->prepare('SELECT version FROM cert_borradores WHERE solicitud_id=? FOR UPDATE');$s->bind_param('i',$id);$s->execute();$current=$s->get_result()->fetch_assoc();$s->close();
        if((int)($current['version']??0)!==$version)throw new DomainException('Existe una versión más reciente. Actualice la página.');
        if($sending){
          if($inactive&&(!$presencial||(!$ultimo&&!$narrativa&&empty($persona['fechas_baja']))))throw new DomainException('Verifique la atención presencial y la fecha efectiva de baja.');
          if($structured&&!$medicionValida)throw new DomainException('No hay una medición laboral válida para revisar.');
          if($structured&&$stale)throw new DomainException('No se pudo verificar el cálculo vigente de RRHH2029.');
          if(($structured||$payroll||$manual||$evaluation)&&trim((string)($_POST['referencia']??''))==='')throw new DomainException('Ingrese la referencia de correspondencia.');
          if(cert_formato_pendiente($body))throw new DomainException('Complete todos los campos pendientes de la plantilla antes de enviar.');
          $access=cert_access_get($conn,$target);
          if(!$access['habilitado']||!in_array('revisor',$access['roles'],true)||!cert_directory_role_eligible($target))throw new DomainException('Seleccione un revisor habilitado.');
          if($saveAndSend){
            if(($_POST['validado']??'')!=='1')throw new DomainException('Marque la verificación de los datos y respaldo antes de enviar.');
          }else{
          $s=$conn->prepare('SELECT version,hash_datos,analista_id FROM cert_validacion_datos WHERE solicitud_id=? FOR UPDATE');
          $s->bind_param('i',$id);$s->execute();$validation=$s->get_result()->fetch_assoc();$s->close();
          if(!$validation||(int)$validation['version']!==$version||$validation['hash_datos']!==$snapshot||(int)$validation['analista_id']!==$eid||($_POST['validado']??'')!=='1')throw new DomainException('Valide los datos de RRHH y guarde el borrador actualizado antes de enviarlo.');
          if(!$current||$body!==($draft['contenido']??null))throw new DomainException('Guarde y revise el borrador antes de enviarlo.');
          }
        }
        if(!$sending||$saveAndSend){
          $s=$conn->prepare('INSERT INTO cert_borradores(solicitud_id,contenido,pdf,autor_id) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE contenido=VALUES(contenido),pdf=VALUES(pdf),autor_id=VALUES(autor_id),version=version+1');
          $s->bind_param('issi',$id,$body,$pdf,$eid);$s->execute();$s->close();
          if($target>0){$ra=cert_access_get($conn,$target);if(!$ra['habilitado']||!in_array('revisor',$ra['roles'],true)||!cert_directory_role_eligible($target))throw new DomainException('Seleccione un revisor habilitado.');}
          cert_solicitud_revisor($conn,$id,$target>0?$target:null);
          $newVersion=$version+1;$json=json_encode($persona,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
          if(($_POST['validado']??'')==='1'){
            $s=$conn->prepare('INSERT INTO cert_validacion_datos(solicitud_id,version,datos_json,hash_datos,analista_id) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE version=VALUES(version),datos_json=VALUES(datos_json),hash_datos=VALUES(hash_datos),analista_id=VALUES(analista_id)');
            $s->bind_param('iissi',$id,$newVersion,$json,$snapshot,$eid);$s->execute();$s->close();
          }else{$s=$conn->prepare('DELETE FROM cert_validacion_datos WHERE solicitud_id=?');$s->bind_param('i',$id);$s->execute();$s->close();}
        }
        $next=$sending?'revision':'asignada';
        if($sending){
          $s=$conn->prepare("UPDATE cert_flujo SET etapa='revision',revisor_id=? WHERE solicitud_id=?");$s->bind_param('ii',$target,$id);$s->execute();$s->close();
        }
        $event=$sending?'elaborar':'guardar_borrador';$dest=$sending?$target:null;
        $s=$conn->prepare("INSERT INTO cert_flujo_auditoria(solicitud_id,actor_id,accion,anterior,nuevo,destino_id,observacion) VALUES (?,?,?,'asignada',?,?,?)");
        $note=$sending&&$structured&&$stale?'Enviado a revisión con corte laboral registrado al '.$cutoff.'; requiere actualización antes de remitir a firma.':'Borrador de certificación';$s->bind_param('iissis',$id,$eid,$event,$next,$dest,$note);$s->execute();$s->close();$conn->commit();
      }catch(Throwable $e){$conn->rollback();throw $e;}
      header('Location: '.($sending?'panel.php?tab=analista&ok=1':'elaborar.php?id='.$id.'&ok=1'));exit;
    }catch(DomainException $e){$error=$e->getMessage();}catch(Throwable $e){error_log('Certificaciones: borrador '.get_class($e));$error='No se pudo guardar el documento.';}
 }
 $validated=false;
 if($draft&&$snapshot){
   $s=$conn->prepare('SELECT version,hash_datos,analista_id FROM cert_validacion_datos WHERE solicitud_id=?');
   $s->bind_param('i',$id);$s->execute();$v=$s->get_result()->fetch_assoc();$s->close();
   $validated=$v&&(int)$v['version']===(int)$draft['version']&&$v['hash_datos']===$snapshot&&(int)$v['analista_id']===$eid;
 }
 $savedReference='';$savedContent=$draft['contenido']??null;
 if(is_string($savedContent)&&preg_match('~^\[\[REF:([A-Z0-9]{1,20}/[A-Z0-9]{1,20}-[0-9]{1,10}/[0-9]{4})\]\]\n\n~',$savedContent,$rm)){
    $savedReference=$rm[1];$savedContent=substr($savedContent,strlen($rm[0]));
 }
 $manualData=$manualSaved??($drp&&$persona?cert_drp_seed($persona,$drpMeta):null)??($ficha&&$persona?cert_ficha_seed($persona):null)??($prestaciones&&$persona?cert_prestaciones_seed($persona):null)??['initials'=>'','paragraphs'=>[['text'=>'','align'=>'J','style'=>'','size'=>11]]];
 if($manual&&$error){try{$manualData=cert_editor_clean((string)($_POST['contenido']??''),true);}catch(DomainException $ex){}}
 $evalSaved=$evaluation?cert_eval_extract($draft['contenido']??null):null;
 $evalDefaultRows=$persona['evaluacion_fuente']['rows']??[];
 usort($evalDefaultRows,static fn($a,$b)=>(int)$a[0]<=>(int)$b[0]);
 $evalData=$evalSaved??['destino'=>$persona['dependencia']??'','respaldo'=>'','iniciales'=>'','rows'=>array_slice($evalDefaultRows,-5)];
 if($evaluation&&$error){$tmp=json_decode((string)($_POST['contenido']??''),true);if(is_array($tmp))$evalData=$tmp;}
 $payrollSaved=$payroll?cert_payroll_extract($draft['contenido']??null):null;
 $payrollData=$payrollSaved??[];
 if($payroll&&$error){$tmp=json_decode((string)($_POST['contenido']??''),true);if(is_array($tmp))$payrollData=$tmp;}
 if($payroll){$payrollData['salario_texto']=cert_payroll_salary_words($persona['salario_actual']??null);if(!$payrollSaved&&!$error)$payrollData['planilla']=$persona['planilla_sugerida']['numero']??'';}
 if($manual!==($manualSaved!==null))$validated=false;
 $reference=$error?(string)($_POST['referencia']??''):$savedReference;
 $motivo=trim(preg_replace('/[\r\n{}]+/u',' ',(string)($datosSolicitud['motivo']??'')));$iniciales='';
 $revisorPreferido=(int)($error?($_POST['revisor']??0):($datosSolicitud['revisor_preferido']??0));
 if($structured&&$draft){
    if(preg_match('/^Para uso exclusivo: (.*)\.$/m',$draft['contenido'],$m)&&!cert_formato_pendiente($m[1]))$motivo=$m[1];
    if(preg_match('/^Iniciales de control: (.*)$/m',$draft['contenido'],$m)&&!cert_formato_pendiente($m[1]))$iniciales=$m[1];
 }
 if($structured&&$error){$motivo=(string)($_POST['motivo']??'');$iniciales=(string)($_POST['iniciales']??'');}
 if($editAutomatic){
    // Transferir el texto que se está viendo, sin guardar ni modificar la solicitud.
    try{
       $seedPost=$_POST;$seedPost['referencia']='';
       $seed=$build($seedPost,true,true);
       $seed=preg_replace('/\n\nAtentamente,\n\nFirmante institucional pendiente de asignación\.\n\nIniciales de control: [^\n]*$/u','',$seed);
       $paragraphs=[];
       if($siacap)$paragraphs[]=['text'=>'SIACAP','align'=>'C','style'=>'B','size'=>12];
       elseif(!$structured&&!in_array($r['tipo_certificacion'],['Vacaciones por jubilación enviadas','Vacaciones pendientes por jubilación','DRP','Ficha CSS','Prestaciones CSS'],true)&&!preg_match('/^Certificación de puntajes/u',$r['tipo_certificacion']))$paragraphs[]=['text'=>$r['tipo_certificacion'],'align'=>'C','style'=>'B','size'=>12];
       foreach(preg_split('/\R{2,}/u',trim($seed)) as $paragraph){
          $text=trim($paragraph);if($text==='')continue;
          $center=in_array(mb_strtoupper($text,'UTF-8'),['A QUIEN CONCIERNE:','CERTIFICA:'],true);
          $paragraphs[]=['text'=>$text,'align'=>$center?'C':'J','style'=>$center?'B':'','size'=>11];
       }
       if(!$paragraphs)$paragraphs[]=['text'=>'','align'=>'J','style'=>'','size'=>11];
       $manualData=cert_editor_clean(json_encode(['initials'=>trim((string)($_POST['iniciales']??'')),'paragraphs'=>$paragraphs],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),true);
       $reference=trim((string)($_POST['referencia']??''));
       $revisorPreferido=(int)($_POST['revisor']??0);
       $validated=false;
    }catch(DomainException $ex){$error='No se pudo trasladar el documento: '.$ex->getMessage();$validated=false;}
 }
 $revisores=$canEdit?cert_directory_role($conn,'revisor'):[];
 $firmantes=$canReview?array_values(array_filter(cert_directory_role($conn,'firmante'),static fn($f)=>(int)$f['employee_id']!==$eid&&(int)$f['employee_id']!==(int)$r['analista_id'])):[];
 $history=[];
 $s=$conn->prepare("SELECT actor_id,accion,observacion,fecha FROM cert_flujo_auditoria WHERE solicitud_id=? ORDER BY id DESC LIMIT 30");
 $s->bind_param('i',$id);$s->execute();$history=$s->get_result()->fetch_all(MYSQLI_ASSOC);$s->close();
 $actorNames=[];
 $ids=array_values(array_unique(array_map(static fn($h)=>(int)$h['actor_id'],$history)));
 if($ids){try{$hp=cert_directory_db();$hq=$hp->prepare("SELECT id,CONCAT_WS(' ',first_name,last_name) nombre FROM employees WHERE id IN (".implode(',',array_fill(0,count($ids),'?')).")");$hq->execute($ids);foreach($hq->fetchAll(PDO::FETCH_ASSOC) as $h)$actorNames[(int)$h['id']]=$h['nombre'];}catch(Throwable $ex){error_log('Certificaciones: responsables de historial no disponibles');}}


}catch(Throwable $e){error_log('Certificaciones: elaboración '.get_class($e));http_response_code(503);exit('Área de elaboración no disponible');}
if($canSign)$certSensitivePage=true;
include __DIR__.'/../../../header.php';
?>
<div class="container py-3" style="max-width:1500px">
<div class="d-flex justify-content-between align-items-center mb-3"><div><h4 style="color:#003366"><?= $canEdit?'Elaborar certificación':($canSign?'Revisar para firma':'Revisar borrador') ?></h4><small class="text-muted">Solicitud #<?=$id?> · <?=el_e($r['tipo_certificacion'])?></small></div><div class="d-flex gap-2 align-items-center"><?php if($canEdit&&!$manual&&!$payroll&&!$evaluation):?><button type="submit" form="cert-editor" name="accion" value="editar_documento" formnovalidate class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-pen me-1"></i>Editar</button><?php endif;?><a href="panel.php?tab=<?=$canEdit?'analista':($canSign?'firmante':'revisor')?>" class="btn btn-sm btn-outline-secondary">Volver</a></div></div>
<?php if($error):?><div class="alert alert-warning py-2"><?=el_e($error)?></div><?php elseif(isset($_GET['ok'])):?><div class="alert alert-success py-2">Borrador guardado.</div><?php endif;?>
<div class="row g-3"><div class="<?=$manual&&$canEdit?'col-lg-3 order-lg-2':'col-lg-4'?>"><div class="row g-3"><div class="col-12"><div class="card mb-3"><?php if($manual&&$canEdit):?><details><summary class="p-2 bg-light small fw-semibold">Datos del funcionario y solicitud</summary><?php endif;?><div class="card-header bg-primary text-white py-2">Solicitud original</div><div class="card-body small"><strong><?=el_e($r['nombre'])?></strong><p><?=el_e($r['tipo_certificacion'])?></p><div class="small text-muted mb-2"><?=$drp?'Solicitud institucional DRP':($presencial?'Atención presencial · Registrado por ID '.(int)$presencial['registrado_por'].' · Entrega: '.el_e($presencial['medio']):'Solicitud personal')?></div><a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="documento.php?id=<?=$id?>">Ver solicitud PDF</a><hr><strong>Datos actuales RRHH2029</strong><?php if($persona):?><p class="mt-2 mb-1"><?=el_e($persona['nombre'])?></p><p class="mb-1"><?=el_e($persona['rango'])?> · <?=el_e($persona['posicion'])?></p><p><?=el_e($persona['dependencia']??'Dependencia por verificar')?></p><hr><strong>Información laboral</strong><?php if($inactive):?><p class="mb-1">Estado RRHH: <?=el_e($persona['estado_rrhh']??'No disponible')?></p><p class="mb-1">Fecha de jubilación registrada: <?=el_e($persona['fecha_jubilacion']??'No disponible')?></p><small class="text-muted d-block mb-2">La fecha de jubilación no equivale necesariamente a la fecha efectiva de baja.</small><?php $hl=$persona['historial_laboral']??[];?><p class="mb-1">Salida registrada: <?=el_e($persona['fechas_baja']['hasta']??(isset($bajaCandidata['fecha_baja'])?cert_mnj_fecha($bajaCandidata['fecha_baja']):'Pendiente de verificar'))?></p><?php if(empty($persona['fechas_baja'])&&empty($persona['ultimo_nombramiento'])&&!$narrativa):?><p class="text-warning small">La fecha de salida se toma de la última acción válida de separación; el cálculo debe cerrar en esa fecha.</p><?php endif;?><p class="mb-1">Categoría: <?=el_e(match($hl['categoria']??null){'police'=>'Policial','mnj'=>'MNJ',default=>'Por verificar'})?></p><p class="mb-1">Fecha del estado: <?=el_e($hl['fecha_estado']??'No disponible')?></p><?php foreach(($hl['advertencias']??[]) as $av):?><?php if($av==='Sin períodos laborales registrados o accesibles; revisar historial.'&&(!empty($persona['fechas_baja'])&&!empty($persona['medicion_servicio']['periods'])||!empty($persona['ultimo_nombramiento'])))continue;?><p class="small text-warning mb-1"><?=el_e($av)?></p><?php endforeach;?><details class="mb-2"><summary>Historial laboral (referencial)</summary><?php foreach(($hl['periodos']??[]) as $periodo):?><div class="border-bottom py-1"><?=el_e($periodo['employment_kind'])?> · <?=el_e($periodo['start_date'])?> — <?=el_e($periodo['end_date']??'Abierto')?> · <?=el_e($periodo['accion']??'Sin acción vinculada')?></div><?php endforeach;?><?php foreach(($hl['acciones']??[]) as $accion):?><div class="border-bottom py-1"><?=el_e($accion['action_date'])?> · <?=el_e($accion['codigo'])?> · <?=el_e($accion['accion'])?></div><?php endforeach;?></details><?php endif;?><?php if($payroll):?><p class="mb-1">Salario actual: B/. <?=el_e($persona['salario_actual']??'Pendiente')?></p><small class="text-muted">Detalle mensual según respaldo de Planillas.</small><?php elseif($narrativa):?><p class="mb-1">Narrativa documental: <?=count($persona['narrativa_laboral']['acciones']??[])?> acciones esenciales.</p><p class="small text-muted">No determina tiempo efectivo ni continuidad.</p><?php elseif($ultimo):?><p class="mb-1">Último nombramiento: <?=el_e(isset($persona['ultimo_nombramiento']['inicio'])?cert_mnj_fecha($persona['ultimo_nombramiento']['inicio']):'Pendiente')?></p><p class="small text-muted">Intervalo calendario; no equivale a servicio efectivo.</p><?php if(!empty($persona['ultimo_nombramiento'])):?><p class="mb-1">Duración calendario: <strong><?=el_e($persona['ultimo_nombramiento']['duracion_calendario'])?></strong></p><?php endif;?><?php else:?><p class="mb-1">Ingreso: <?=el_e($persona['fecha_inicio']??'Pendiente')?></p><p class="mb-1">Tiempo calculado: <?=el_e($persona['tiempo_laborado']??'Pendiente')?></p><p class="mb-1">Servicio: <?=el_e($persona['tipo_servicios']??'Pendiente')?></p><p class="mb-1">Fecha del cálculo: <?=el_e($persona['medicion_servicio']['calculated_at']??'Sin medición disponible')?></p><?php if(!empty($persona['error_calculo'])):?><div class="alert alert-warning small py-2"><?=el_e($persona['error_calculo'])?></div><?php else:?><small class="text-success">Cálculo en tiempo real desde RRHH2029 · Solo lectura.</small><?php endif;?><?php endif;?><?php else:?><p class="text-muted mt-2">Identidad del solicitante no vinculada. Verifique el documento original.</p><?php endif;?><small>Adjuntos: integración pendiente.</small></div><?php if($manual&&$canEdit):?></details><?php endif;?></div></div>
<div class="col-12"><div class="card"><div class="card-header bg-primary text-white py-2"><?=$canSign?'Control de firma':($canReview?'Control de revisión':'Borrador de certificación')?></div><div class="card-body">
<?php if($canSign):?>
<?php if($draft):?>
<p class="small text-muted">Documento aprobado · Versión <?=(int)$draft['version']?>. Revise el PDF sin modificar su contenido.</p>
<?php if($signerIdentity):?><div class="small border rounded p-2 mb-2"><strong><?=el_e($signerIdentity['nombre'])?></strong><div><?=el_e($signerIdentity['rango'])?> · <?=el_e($signerIdentity['posicion'])?></div></div><?php endif;?>
<?php if($savedReference!==''):?><p class="small mb-2"><strong>Correspondencia:</strong> <?=el_e($savedReference)?></p><?php endif;?>
<details class="small mb-2"><summary>Huella SHA-256 del borrador</summary><code style="overflow-wrap:anywhere"><?=el_e(hash('sha256',$draft['pdf']))?></code></details>
<div class="border rounded p-3 mb-3"><strong class="small">PIN personal de firma</strong><p class="small mb-2 <?=$pinReady?'text-success':'text-muted'?>"><?=$pinReady?'PIN configurado':'Configure su PIN personal'?></p><a class="btn btn-sm btn-outline-primary" href="configurar_mfa.php"><?=$pinReady?'Cambiar PIN':'Configurar PIN'?></a></div>
<?php if($previewError):?><p class="small text-warning"><?=el_e($previewError)?></p><?php endif;?>
<?php if($signaturePreview):?><p class="small text-muted">Vista preliminar con nombre, rango y cargo. No contiene firma ni sustituye el borrador aprobado.</p><a class="btn btn-sm btn-outline-secondary mb-2" href="?id=<?=$id?>&amp;vista=1" target="_blank" rel="noopener">Ver borrador aprobado original</a><?php endif;?>
<?php if($testSuccess):?><div class="alert alert-success small">PIN verificado.</div><?php endif;?>
<?php if($pinReady&&$testContext!==''):?>
<form method="post" class="border rounded p-3 mb-3" autocomplete="off"><?=csrf_input()?>
<input type="hidden" name="version" value="<?=(int)$draft['version']?>">
<input type="hidden" name="hash_pdf" value="<?=el_e($draftHash)?>">
<input type="hidden" name="contexto" value="<?=el_e($testContext)?>">
<label class="form-label small fw-semibold" for="firma-pin">PIN personal</label>
<input id="firma-pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{6,8}" maxlength="8" required autocomplete="off" class="form-control form-control-sm mb-2">
<label class="form-check small mb-3"><input class="form-check-input" type="checkbox" name="autorizado" value="1" required> He revisado este documento y autorizo su firma.</label>
<button class="btn btn-primary btn-sm w-100" name="accion" value="firmar">Firmar y enviar al revisor</button>
</form><?php endif;?>
<p class="small text-muted">La firma se incorpora solamente al confirmar el PIN. El documento se envía al revisor para despacho.</p>
<hr><form method="post"><?=csrf_input()?><input type="hidden" name="version" value="<?=(int)$draft['version']?>">
<label class="form-label small">Observaciones para el revisor</label><textarea name="nota" class="form-control form-control-sm mb-2" rows="3" maxlength="1000" required placeholder="Indique las correcciones necesarias"></textarea>
<button name="accion" value="devolver_firma" class="btn btn-sm btn-outline-secondary w-100">Devolver al revisor</button></form>
<?php else:?><p class="small text-muted">No existe un borrador guardado.</p><?php endif;?>
<?php elseif($canReview):?>
<?php if($draft):?>
<p class="small text-muted">Revise el PDF guardado, versión <?=(int)$draft['version']?>. El contenido no puede editarse desde esta etapa.</p>
<?php if($savedReference!==''):?><p class="small mb-2"><strong>Correspondencia:</strong> <?=el_e($savedReference)?></p><?php endif;?>
<form method="post" class="mb-3"><?=csrf_input()?><input type="hidden" name="version" value="<?=(int)$draft['version']?>">
<label class="form-label small">Firmante institucional</label><select name="firmante" class="form-select form-select-sm mb-2" required><option value="">Seleccione firmante</option><?php foreach($firmantes as $f):?><option value="<?=(int)$f['employee_id']?>"><?=el_e($f['nombre'])?> · <?=el_e($f['posicion'])?></option><?php endforeach;?></select>
<?php if(!$firmantes):?><p class="small text-muted">No hay firmantes activos habilitados distintos del analista y revisor.</p><?php endif;?>
<div class="form-check mb-2"><input type="checkbox" name="aprobado" value="1" id="rev-approved" class="form-check-input" required><label for="rev-approved" class="form-check-label small">He revisado y apruebo esta versión.</label></div>
<?php if($structured&&$stale):?><p class="alert alert-warning small py-2">Pendiente de medición laboral del día. Puede revisar el borrador o devolverlo al analista; no puede remitirlo a firma todavía.</p><?php endif;?><button name="accion" value="remitir_firma" class="btn btn-sm btn-primary w-100" <?=(!$firmantes||($structured&&(!$medicionValida||$stale)))?'disabled':''?>>Aprobar y enviar a firma</button></form>
<hr><form method="post"><?=csrf_input()?><input type="hidden" name="version" value="<?=(int)$draft['version']?>">
<label class="form-label small">Observaciones para el analista</label><textarea name="nota" class="form-control form-control-sm mb-2" rows="3" maxlength="1000" required placeholder="Indique las correcciones necesarias"></textarea>
<button name="accion" value="corregir" class="btn btn-sm btn-outline-secondary w-100">Devolver al analista</button></form>
<?php else:?><p class="small text-muted">No existe un borrador guardado.</p><?php endif;?>
<?php else:?><p class="small text-muted">Hoja institucional común. <?php if($initial!==null):?>Formato preliminar cargado automáticamente. Los campos entre dobles llaves requieren información verificada antes de enviar.<?php else:?>Formato específico pendiente de recepción.<?php endif;?> El PDF no tiene validez oficial.</p>
<?php if($canEdit&&!$drp&&!$ficha&&!$prestaciones&&!$evaluation):?><div class="border rounded p-2 mb-3"><label class="small fw-semibold d-block mb-1">Modalidad de elaboración</label><div class="d-flex flex-wrap gap-2"><a class="btn btn-sm <?=$manual?'btn-outline-secondary':'btn-primary'?>" href="?id=<?=$id?>&amp;modalidad_editor=automatico" onclick="return confirm('Los cambios no guardados se perderán. ¿Continuar?')">Plantilla automática</a><a class="btn btn-sm <?=$manual?'btn-primary':'btn-outline-secondary'?>" href="?id=<?=$id?>&amp;modalidad_editor=manual" onclick="return confirm('Los cambios no guardados se perderán. ¿Continuar?')">Editor narrativo</a></div><small class="text-muted">La modalidad queda registrada al guardar. Los controles de revisión y firma se mantienen.</small></div><?php endif;?>
<?php if($structured&&$canEdit&&!$siacap&&!$manual):?><form method="post" class="border rounded p-2 mb-3"><?=csrf_input()?><label class="form-label small fw-semibold">Alcance de certificación laboral</label><div class="d-flex gap-2"><select class="form-select form-select-sm" name="alcance"><option value="completo" <?=(!$ultimo&&!$narrativa)?'selected':''?>>Historial laboral completo</option><?php if($isMnj):?><option value="ultimo" <?=$ultimo?'selected':''?>>Último nombramiento (intervalo calendario)</option><?php endif;?><option value="narrativa" <?=$narrativa?'selected':''?>>Historial laboral narrativo</option></select><button class="btn btn-sm btn-outline-primary" name="accion" value="cambiar_alcance">Aplicar</button></div><small class="text-muted">Al cambiar la modalidad, vuelva a validar y guardar el borrador.</small></form><?php endif;?>
<?php if($narrativa):?><div class="alert <?=$medicionValida?'alert-info':'alert-warning'?> small"><?=$medicionValida?'Narrativa de acciones registradas. Verifique todos los actos y su respaldo antes de validar.':'No se pudo corroborar la trayectoria documental.'?></div><?php endif;?><?php if($ultimo):?><div class="alert <?=$medicionValida?'alert-info':'alert-warning'?> small">Último nombramiento: <?=$medicionValida?'fechas registradas verificadas. No certifica tiempo efectivo ni continuidad.':'No se pudo corroborar el último nombramiento.'?><?php if(!empty($persona['ultimo_nombramiento'])):?> Inicio: <?=el_e(cert_mnj_fecha($persona['ultimo_nombramiento']['inicio']))?>.<?php endif;?></div><?php endif;?>
<?php if($bajaCandidata):?><div class="small text-muted mb-2">Salida según acción RRHH: <strong><?=el_e(cert_mnj_fecha($bajaCandidata['fecha_baja']))?></strong> · <?=el_e($bajaCandidata['accion'])?>.<?php if($bajaCandidata['fecha_estado']!==$bajaCandidata['fecha_baja']):?> Fecha administrativa: <?=el_e($bajaCandidata['fecha_estado']??'No registrada')?>.<?php endif;?></div><?php endif;?>
<form method="post" id="cert-editor"><?=csrf_input()?><input type="hidden" name="modalidad_editor" value="<?=$manual?'manual':'automatico'?>"><input type="hidden" name="version" value="<?=(int)($draft['version']??0)?>"><input type="hidden" name="hash_datos" value="<?=el_e($snapshot)?>"><?php if($canEdit):?><div class="form-check mb-3"><input type="checkbox" class="form-check-input" name="validado" id="cert-validado" value="1" <?=$validated?'checked':''?> <?=$persona?'':'disabled'?>><label class="form-check-label small" for="cert-validado">He verificado los datos de RRHH2029 y el respaldo del documento.</label></div><?php endif;?><?php if($canEdit):?><label class="form-label small">Referencia de correspondencia (propuesta)</label><input name="referencia" class="form-control form-control-sm mb-2" maxlength="57" value="<?=el_e($reference)?>" placeholder="DIREH/DEP-006/<?=el_e(substr($today,0,4))?>" style="text-transform:uppercase"><small class="text-muted d-block mb-2">Dirección / Departamento - número / año. Su asignación oficial requiere control de correspondencia.</small><?php endif;?><?php if($manual&&$canEdit):?>
<p class="small text-muted">Escriba directamente en la hoja de la izquierda. El sistema añade la firma y los elementos institucionales.</p>
<?php if($drp&&$persona):?>
 <details class="border rounded p-2 mb-3" open><summary class="small fw-semibold">Datos verificados de DRP</summary>
 <small class="text-muted d-block my-2">Complete los datos con el expediente u OGD. Aplicar reemplaza solamente los marcadores pendientes; para modificar texto ya aplicado, use la hoja.</small>
 <label class="small">Cédula para impresión</label><input id="drp-cedula" class="form-control form-control-sm mb-2" value="<?=el_e(cert_drp_cedula_candidate((string)$persona['cedula']))?>" maxlength="40">
 <small class="text-muted d-block mb-2">Registro original: <?=el_e($persona['cedula'])?>. Confirme la cédula propuesta con el respaldo.</small>
 <?php if((int)($persona['is_inactive']??0)===1):?>
 <label class="small">Fecha efectiva de baja</label><input id="drp-fecha" type="date" max="<?=el_e($today)?>" class="form-control form-control-sm mb-2" value="<?=el_e($persona['drp_accion']['action_date']??'')?>">
 <label class="small">Motivo de baja</label><input id="drp-motivo" class="form-control form-control-sm mb-2" maxlength="180" value="<?=el_e($persona['drp_accion']['accion']??'')?>">
 <label class="small">Número de OGD</label><input id="drp-ogd" class="form-control form-control-sm mb-2" maxlength="80" value="<?=el_e($persona['drp_accion']['ogd_number']??'')?>">
 <label class="small">Año de OGD</label><input id="drp-anio" type="number" min="1900" max="<?=el_e(substr($today,0,4))?>" class="form-control form-control-sm mb-2">
 <?php endif;?>
 <label class="form-check small mb-2"><input type="checkbox" class="form-check-input" id="drp-confirmar"> Verifiqué estos datos con el respaldo institucional.</label>
 <button type="button" id="drp-aplicar" class="btn btn-sm btn-outline-primary w-100">Aplicar al documento</button><div id="drp-aviso" class="small text-muted mt-1" role="status"></div></details>
 <?php endif;?>
 <?php if($ficha&&$persona):?>
<details class="border rounded p-2 mb-3" open><summary class="small fw-semibold">Datos de licencia y retorno a planilla</summary>
<small class="text-muted d-block my-2">Verifique los datos con Planillas y el expediente. No se presume el pago de cotizaciones.</small>
<?php foreach(['licencias'=>'Tipo de licencia','causa'=>'Causa de licencia','planilla'=>'Planilla (si falta)','referencia_verificada'=>'Referencia normativa vigente verificada'] as $k=>$label):?>
<label class="small"><?=el_e($label)?></label><input id="ficha-<?=$k?>" class="form-control form-control-sm mb-2" maxlength="180" value="<?=$k==='planilla'?el_e($persona['planilla_sugerida']['numero']??''):''?>">
<?php endforeach;?>
<label class="small">Quincena de retorno</label><select id="ficha-quincena" class="form-select form-select-sm mb-2"><option value="">Seleccione</option><option>primera</option><option>segunda</option></select>
<label class="small">Mes de retorno</label><select id="ficha-mes_retorno" class="form-select form-select-sm mb-2"><option value="">Seleccione</option><?php foreach(['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'] as $m):?><option><?=el_e($m)?></option><?php endforeach;?></select>
<label class="small">Año de retorno</label><input id="ficha-anio_retorno" type="number" min="1900" max="<?=el_e(substr($today,0,4))?>" class="form-control form-control-sm mb-2">
<label class="form-check small mb-2"><input id="ficha-confirmar" type="checkbox" class="form-check-input"> Verifiqué el respaldo y la referencia normativa.</label>
<button id="ficha-aplicar" type="button" class="btn btn-sm btn-outline-primary w-100">Aplicar al documento</button><div id="ficha-aviso" class="small text-muted mt-2" role="status"></div></details>
<?php endif;?>
<?php if($prestaciones&&$persona):?>
<details class="border rounded p-2 mb-3" open><summary class="small fw-semibold">Datos verificados de Planillas</summary>
<small class="text-muted d-block my-2">Transcriba las fechas desde el respaldo de Planillas, no desde la fecha de incapacidad.</small>
<label class="small" for="pre-ultimo">Último día pagado</label><input id="pre-ultimo" type="date" max="<?=el_e($today)?>" class="form-control form-control-sm mb-2">
<label class="small" for="pre-descuento">¿Existen días pagados de más?</label><select id="pre-descuento" class="form-select form-select-sm mb-2"><option value="">Seleccione según respaldo</option><option value="si">Sí</option><option value="no">No</option></select>
<div id="pre-periodo" hidden><label class="small" for="pre-desde">Desde</label><input id="pre-desde" type="date" class="form-control form-control-sm mb-2"><label class="small" for="pre-hasta">Hasta</label><input id="pre-hasta" type="date" class="form-control form-control-sm mb-2"></div>
<label class="small" for="pre-patronal">Número patronal verificado</label><input id="pre-patronal" class="form-control form-control-sm mb-2" maxlength="80" value="<?=el_e(($manualData['patronal']??'{{patronal}}')==='{{patronal}}'?'':$manualData['patronal'])?>" placeholder="Según registro institucional">
<label class="form-check small mb-2"><input id="pre-confirmar" type="checkbox" class="form-check-input"> Verifiqué los pagos, descuentos y número patronal con el respaldo institucional.</label>
<button id="pre-aplicar" type="button" class="btn btn-sm btn-outline-primary w-100">Aplicar al documento</button><div id="pre-aviso" class="small text-muted mt-2" role="status"></div></details>
<?php endif;?>
<label class="form-label small" for="editor-initials">Iniciales de control</label>
<input id="editor-initials" class="form-control form-control-sm mb-2" maxlength="40" value="<?=el_e($manualData['initials'])?>">
<input type="hidden" name="contenido" value="">
<?php elseif($structured&&$canEdit):?>
<?php if($stale):?><div class="alert alert-warning small py-2">No se pudo obtener el cálculo vigente de RRHH2029. No se permite enviar a revisión hasta resolverlo.</div><?php endif;?>
<?php if($siacap):?><input type="hidden" name="motivo" value="SIACAP"><p class="small">Uso exclusivo: <strong>SIACAP</strong></p><?php else:?><label class="form-label small">Motivo del trámite</label><input name="motivo" class="form-control form-control-sm mb-2" maxlength="300" value="<?=el_e($motivo)?>" placeholder="Transcribir de la solicitud original"><?php endif;?>
<label class="form-label small">Iniciales de control</label><input name="iniciales" class="form-control form-control-sm mb-2" maxlength="40" value="<?=el_e($iniciales)?>" placeholder="Iniciales autorizadas">
<small class="text-muted">Los datos de RRHH son de solo lectura. El firmante se asignará en la etapa correspondiente.</small>
<input type="hidden" name="contenido" value="">
<?php elseif($evaluation&&$canEdit):?>
<input type="hidden" name="contenido" value="">
<p class="small text-muted">Seleccione hasta cinco años. Los puntajes disponibles en RRHH se cargan por año; los faltantes o ambiguos requieren respaldo oficial verificado.</p>
<?php if(($persona['evaluacion_fuente']['status']??'')!=='ok'):?><div class="alert alert-warning py-2 small">Fuente RRHH no disponible. Verifique permisos de lectura. Puede transcribir desde respaldo oficial.</div><?php endif;?>
<?php foreach(['destino'=>'Dirección o destino del oficio','respaldo'=>'Referencia del respaldo oficial (si transcribe o modifica puntajes)','iniciales'=>'Iniciales de control'] as $k=>$label):?>
<label class="form-label small"><?=el_e($label)?></label><input class="form-control form-control-sm mb-2" data-eval-field="<?=el_e($k)?>" maxlength="<?=$k==='iniciales'?40:($k==='destino'?130:180)?>" value="<?=el_e($evalData[$k]??'')?>">
<?php endforeach;?>

<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Año</th><th>Desempeño</th><th>Servicio</th><th>Conducta</th><th></th></tr></thead><tbody id="eval-rows"></tbody></table></div>
<button type="button" id="eval-add" class="btn btn-sm btn-outline-primary">Agregar año</button> <button type="button" id="eval-latest" class="btn btn-sm btn-outline-primary">Últimos cinco años</button>
<p class="small text-muted mt-2">No se sustituyen datos ausentes por cero. Verifique estado laboral y respaldo antes de guardar.</p>
<?php elseif($payroll&&$canEdit):?>
<p class="small text-muted">Salario actual RRHH: B/. <?=el_e($persona['salario_actual']??'No disponible')?>. Registre únicamente montos respaldados por Planillas.</p>
<input type="hidden" name="contenido" value="">
<?php foreach(['planilla'=>'Número de planilla','salario_texto'=>'Salario actual en letras','respaldo'=>'Referencia del respaldo de Planillas (opcional)','iniciales'=>'Iniciales de control'] as $k=>$label):?>
<label class="form-label small"><?=el_e($label)?></label><input class="form-control form-control-sm mb-2" data-payroll-field="<?=el_e($k)?>" value="<?=el_e($payrollData[$k]??'')?>" <?=$k==='salario_texto'?'readonly':''?>>
<?php if($k==='planilla'):?><small class="text-muted d-block mb-2"><?=el_e($persona['planilla_sugerida']['fuente']??'Sin número único disponible; escriba el número de planilla.')?>. Campo editable.</small><?php endif;?>
<?php endforeach;?>
<label class="form-label small">Período solicitado</label>
<div class="row g-2 mb-2"><div class="col-6"><label class="small" for="payroll-from">Desde</label><input id="payroll-from" type="month" class="form-control form-control-sm" max="<?=el_e(substr($today,0,7))?>"></div><div class="col-6"><label class="small" for="payroll-to">Hasta</label><input id="payroll-to" type="month" class="form-control form-control-sm" max="<?=el_e(substr($today,0,7))?>"></div></div>
<button type="button" id="payroll-generate" class="btn btn-sm btn-primary mb-2">Generar meses</button>
<button type="button" id="payroll-expand" class="btn btn-sm btn-outline-secondary mb-2">Ampliar tabla</button>
<label class="form-label small d-block">Detalle mensual (hasta 12 meses consecutivos)</label>
<div id="payroll-table-wrap" class="table-responsive border rounded mb-2 bg-white"><table class="table table-sm mb-0" style="min-width:1300px"><thead><tr><?php foreach(cert_payroll_columns() as $col):?><th class="small"><?=el_e($col)?></th><?php endforeach;?><th></th></tr></thead><tbody id="payroll-rows"></tbody></table></div>
<button type="button" id="payroll-add" class="btn btn-sm btn-outline-primary mb-2">Agregar mes</button>
<label class="form-label small">Pegar desde Excel (12 columnas, sin encabezado)</label><textarea id="payroll-paste" class="form-control form-control-sm mb-1" rows="2" placeholder="Mes, año y 10 importes separados por tabulaciones"></textarea>
<button type="button" id="payroll-import" class="btn btn-sm btn-outline-secondary mb-2">Cargar filas</button>
<label class="form-label small">Observaciones salariales</label><textarea data-payroll-field="observaciones" class="form-control form-control-sm" rows="3" maxlength="800"><?=el_e($payrollData['observaciones']??'')?></textarea>
<small class="text-muted">Total salario, representación y planilla adicional se transcriben según el respaldo. Ingrese 0 cuando corresponda; no se rellenan montos ausentes.</small>
<?php else:?><label class="form-label small"><?= $r['tipo_certificacion']==='Copias Autenticadas'?'Descripción de documentos y contenido a autenticar':'Contenido de la certificación' ?></label><textarea name="contenido" class="form-control" rows="8" maxlength="3500" required <?=$canEdit?'':'readonly'?>><?=el_e($error&&$canEdit?(string)($_POST['contenido']??''):(in_array($r['tipo_certificacion'],['Vacaciones por jubilación enviadas','Vacaciones pendientes por jubilación'],true)?trim(preg_replace('/^Iniciales de control:.*$/m','',$savedContent??$initial??'')):($savedContent??$initial??'')))?></textarea><?php endif;?>
<?php if($canEdit&&!$manual&&in_array($r['tipo_certificacion'],['Vacaciones por jubilación enviadas','Vacaciones pendientes por jubilación'],true)):?><label class="form-label small mt-2">Iniciales de control</label><input name="iniciales" class="form-control form-control-sm mb-2" maxlength="40" value="<?=el_e($_POST['iniciales']??$iniciales)?>" placeholder="Iniciales autorizadas"><?php endif;?>
<?php if($canEdit):?><label class="form-label small mt-3">Revisor</label><select name="revisor" class="form-select form-select-sm"><option value="">Seleccione revisor</option><?php foreach($revisores as $rev):?><option value="<?=(int)$rev['employee_id']?>" <?=$revisorPreferido===(int)$rev['employee_id']?'selected':''?>><?=el_e($rev['nombre'])?> · <?=el_e($rev['posicion'])?></option><?php endforeach;?></select><?php endif;?>
<?php if($canEdit):?><p id="cert-send-hint" class="small text-muted mt-2" role="status"></p><?php endif;?><div class="d-flex flex-wrap justify-content-end gap-2 mt-3"><?php if($canEdit):?><button name="accion" value="guardar" class="btn btn-sm btn-outline-primary">Guardar borrador</button><?php endif;?><?php if($draft):?><a href="?id=<?=$id?>&amp;vista=1" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">Vista previa</a><?php endif;?><?php if($canEdit&&$inactive&&!$medicionValida):?><small class="text-warning align-self-center">Pendiente de corroborar la baja y el tiempo de servicio.</small><?php endif;?><?php if($canEdit&&($draft||$prestaciones||in_array($r['tipo_certificacion'],['Vacaciones por jubilación enviadas','Vacaciones pendientes por jubilación'],true))):?><button id="cert-send" name="accion" value="<?=($prestaciones||in_array($r['tipo_certificacion'],['Vacaciones por jubilación enviadas','Vacaciones pendientes por jubilación'],true))?'guardar_enviar':'enviar'?>" class="btn btn-sm btn-primary" disabled><?=($prestaciones||in_array($r['tipo_certificacion'],['Vacaciones por jubilación enviadas','Vacaciones pendientes por jubilación'],true))?'Guardar y enviar a revisión':'Enviar a revisión'?></button><?php endif;?></div>
</form><?php endif;?>
<hr><details <?=$canEdit&&($history[0]['accion']??'')==='corregir'?'open':''?>><summary class="small fw-semibold">Historial de la solicitud</summary>
<?php $actions=['prueba_pin_correcta'=>'Prueba de PIN correcta (sin emisión)','prueba_pin_fallida'=>'Prueba de PIN rechazada','devolver_firma'=>'Devuelto al revisor por firmante','corregir'=>'Devuelto al analista','remitir_firma'=>'Aprobado y enviado a firma','guardar_borrador'=>'Borrador guardado','elaborar'=>'Enviado a revisión'];foreach($history as $h):?><div class="small border-bottom py-2"><strong><?=el_e($actions[$h['accion']]??$h['accion'])?></strong><div><?=el_e($actorNames[(int)$h['actor_id']]??('Funcionario #'.$h['actor_id']))?> · <?=el_e($h['fecha'])?></div><?php if(trim($h['observacion'])!==''):?><div style="white-space:pre-wrap"><?=el_e($h['observacion'])?></div><?php endif;?></div><?php endforeach;?></details></div></div></div></div></div>
<div class="<?=$manual&&$canEdit?'col-lg-9 order-lg-1':'col-lg-8'?>">
<?php if($manual&&$canEdit):?>
<style>
.cert-sheet{box-sizing:border-box;width:100%;max-width:816px;min-height:1056px;margin:0 auto;background:white url('assets/plantilla/marca_agua.png') center 42% / 56% auto no-repeat;color:#111;padding:22px 38px 22px;box-shadow:0 2px 12px #0002;display:flex;flex-direction:column;font-family:Arial,sans-serif}
.cert-sheet [contenteditable]{outline:none;min-height:24px;white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.15;margin:0 0 10px;padding:2px 0;border-bottom:1px solid transparent}
.cert-sheet [contenteditable]:focus{border-bottom-color:#b1c9eb}
.cert-sheet [contenteditable]:empty:before{content:attr(data-placeholder);color:#999;pointer-events:none}
@media(max-width:700px){.cert-sheet{min-height:700px;padding:15px}.cert-sheet-title{font-size:16px!important}}
</style>
<div class="card shadow-sm mb-3"><div class="card-header bg-primary text-white">Documento editable</div>
<div class="card-body p-2 bg-light">
<div id="editor-toolbar" class="d-flex flex-wrap align-items-center gap-2 p-2 mb-2 bg-white border rounded sticky-top" style="top:0;z-index:5">
<select id="editor-font" class="form-select form-select-sm w-auto" aria-label="Fuente"><option>Arial</option><option value="Times">Times New Roman</option><option value="Courier">Courier New</option></select>
<select id="editor-spacing" class="form-select form-select-sm w-auto" aria-label="Interlineado"><option value="1">1.0</option><option value="1.15">1.15</option><option value="1.5">1.5</option><option value="2">2.0</option></select>
<select id="editor-after" class="form-select form-select-sm w-auto" aria-label="Espacio posterior"><?php foreach([0,2,4,6] as $n):?><option value="<?=$n?>"><?=$n?> mm después</option><?php endforeach;?></select>
<button type="button" id="editor-indent-less" class="btn btn-sm btn-outline-secondary" title="Reducir sangría">← Sangría</button><button type="button" id="editor-indent-more" class="btn btn-sm btn-outline-secondary" title="Aumentar sangría">Sangría →</button>
<button type="button" id="editor-undo" class="btn btn-sm btn-outline-secondary">Deshacer</button><button type="button" id="editor-redo" class="btn btn-sm btn-outline-secondary">Rehacer</button>
<select id="editor-align" class="form-select form-select-sm w-auto" aria-label="Alineación"><option value="J">Justificado</option><option value="L">Izquierda</option><option value="C">Centrado</option><option value="R">Derecha</option></select>
<select id="editor-size" class="form-select form-select-sm w-auto" aria-label="Tamaño"><?php foreach([10,11,12,14,16] as $sz):?><option value="<?=$sz?>" <?=$sz===11?'selected':''?>><?=$sz?> pt</option><?php endforeach;?></select>
<?php foreach(['B'=>'Negrita','I'=>'Cursiva','U'=>'Subrayado'] as $key=>$label):?><button type="button" class="btn btn-sm btn-outline-secondary" data-editor-style="<?=$key?>" aria-label="<?=$label?>" aria-pressed="false"><?=$label?></button><?php endforeach;?>
<button type="button" id="editor-bullet" class="btn btn-sm btn-outline-secondary">• Viñeta</button><button type="button" id="editor-number" class="btn btn-sm btn-outline-secondary">1. Numerar</button><button type="button" id="editor-page" class="btn btn-sm btn-outline-secondary">Salto de página</button><button type="button" id="editor-add" class="btn btn-sm btn-outline-primary">+ Párrafo</button>
<button type="button" id="editor-remove" class="btn btn-sm btn-outline-secondary">Quitar párrafo</button>
</div>
<div class="cert-sheet">
<div class="cert-sheet-title" style="font-size:20px;border-bottom:6px solid black;padding-bottom:4px">Dirección Nacional de Recursos Humanos</div>
<div class="text-end mt-3 mb-4 small"><div>Panamá, <?=el_e(cert_drp_date_text($today))?></div><div id="editor-sheet-reference"></div><?php if($prestaciones):?><span id="editor-patronal-value" hidden data-value="<?=el_e($manualData['patronal']??'{{patronal}}')?>"></span><?php endif;?><?php if($drp):?><div>Control <?=el_e($drpMeta['numero_control'])?></div><?php endif;?></div>
<div id="editor-paragraphs" style="min-height:160px"></div>
<div style="margin-top:26px;font-size:14px">Atentamente,</div>
<div class="<?=$drp||$prestaciones?'text-start':'text-center'?> text-muted" style="margin:54px 0 20px;font-size:13px">Firmante institucional pendiente de asignación.</div>
<div id="editor-sheet-initials" style="font-size:11px"></div><?php if($prestaciones):?><div id="editor-sheet-patronal" style="font-size:11px"></div><?php endif;?>
<div style="flex:1;min-height:40px"></div>
<img src="assets/plantilla/pie.png" alt="Pie institucional" style="width:100%;height:auto">
</div>
<small class="text-muted d-block mt-2">Escriba sobre la hoja. Enter crea un párrafo; Mayús+Enter conserva el mismo párrafo. Seleccione palabras para aplicar negrita, cursiva o subrayado. Alineación y tipografía se aplican al párrafo activo. Ver PDF comprueba la paginación final.</small>
</div></div>
<?php endif;?>
<div class="card shadow-sm <?=$manual&&$canEdit?'border-0':''?>"><div class="card-header bg-primary text-white d-flex align-items-center justify-content-between flex-wrap gap-2"><span><i class="fa-solid fa-file-pdf me-2"></i><?=$manual&&$canEdit?'Control del PDF':'Vista previa del documento'?></span><?php if($evaluation&&$canEdit):?><button type="button" id="eval-edit-text" class="btn btn-sm btn-light">Editar texto</button><?php endif;?><span class="small" id="cert-preview-status" role="status" aria-live="polite"><?= $canEdit?'Preparando vista previa':'Borrador guardado' ?></span></div>
<div class="card-body p-2" style="background:#e9edf2">
<?php if($evaluation&&$canEdit):?><div id="eval-text-sheet" hidden class="bg-white border p-4 mb-2" style="min-height:550px"><h5>Dirección Nacional de Recursos Humanos</h5><hr><p class="small text-muted">Edite los párrafos sobre la hoja. Los puntajes se mantienen en los campos de la izquierda.</p><div contenteditable="true" data-eval-text="destinatario"></div><div id="eval-sheet-destino"></div><div>E. S. M.</div><p class="mt-2" contenteditable="true" data-eval-text="saludo"></p><p contenteditable="true" data-eval-text="parrafo_completo" style="text-align:justify"></p><table class="table table-bordered table-sm text-center"><thead><tr><th>Año</th><th>Desempeño</th><th>Servicio</th><th>Conducta</th></tr></thead><tbody id="eval-sheet-rows"></tbody></table><?php if($r['tipo_certificacion']==='Certificación de puntajes — Activos'):?><p contenteditable="true" data-eval-text="observacion" class="border-bottom"></p><?php endif;?><p contenteditable="true" data-eval-text="fundamento" class="border-bottom"></p><p contenteditable="true" data-eval-text="cierre" class="border-bottom"></p><p>Atentamente,</p><p class="mt-5">Firmante institucional pendiente de asignación.</p></div><?php endif;?><iframe id="cert-preview-frame" <?=$manual&&$canEdit?'hidden':''?> title="Vista previa PDF de la certificación" referrerpolicy="no-referrer" style="<?=$manual&&$canEdit?'display:none':'display:block'?>;width:100%;height:clamp(560px,85vh,1100px);border:0;background:white" <?php if(!$canEdit&&$draft):?>src="?id=<?=$id?>&amp;<?=$canSign&&$signaturePreview?'vista_firmante':'vista'?>=1#toolbar=0&amp;navpanes=0&amp;view=FitH"<?php endif;?>></iframe>
<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 p-2">
<small class="text-muted">Tamaño carta · Borrador sin validez oficial</small>
<?php if($canEdit):?><button type="button" id="cert-refresh" class="btn btn-sm btn-outline-primary">Actualizar vista</button><a id="cert-open-preview" class="btn btn-sm btn-outline-secondary disabled" target="_blank" rel="noopener" aria-disabled="true"><?=$manual?'Ver PDF':'Abrir PDF'?></a><?php endif;?>
</div></div></div></div></div></div>
<?php if($canEdit):?>
<script>
(() => {
 const form=document.getElementById('cert-editor'), input=form.elements.contenido;
 const frame=document.getElementById('cert-preview-frame'), status=document.getElementById('cert-preview-status');
 const open=document.getElementById('cert-open-preview'), send=document.getElementById('cert-send');
 const checked=document.getElementById('cert-validado');
 const validated=<?= $validated?'true':'false' ?>;
 const structured=<?= ($structured&&!$manual)?'true':'false' ?>;
 const manual=<?= $manual?'true':'false' ?>;
 const evaluation=<?= $evaluation?'true':'false' ?>;
 const evalSaved=<?=json_encode($evalSaved,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?>;
 const saveAndSend=<?= ($prestaciones||in_array($r['tipo_certificacion'],['Vacaciones por jubilación enviadas','Vacaciones pendientes por jubilación'],true))?'true':'false' ?>;
 const isPrestaciones=<?= $prestaciones?'true':'false' ?>;
 const manualSaved=<?=json_encode($manualSaved,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?>;
 const stale=<?= $stale?'true':'false' ?>;
 const medicionValida=<?= $medicionValida?'true':'false' ?>;
 const corte=form.elements.aceptar_corte;
 const reviewer=form.elements.revisor;
 const blockers=()=>{
   const b=[];
   if(!ready)b.push(previewError?'No se pudo generar PDF: '+previewError:'Actualice la vista previa.');
   if(!checked.checked)b.push('Marque la verificación de datos.');
   if(!reviewer.value)b.push('Seleccione el revisor.');
   if((manual||(saveAndSend&&!isPrestaciones))&&/\{\{|\}\}/.test(input.value))b.push('Complete las variables pendientes antes de enviar.');
   if(!saveAndSend&&(!validated||saved===null||!same()))b.push('Guarde el borrador con los datos verificados.');
   if(saveAndSend&&!isPrestaciones&&!manual&&!form.elements.iniciales.value.trim())b.push('Ingrese las iniciales de control.');
   if(saveAndSend&&isPrestaciones){try{const d=JSON.parse(input.value);if(!d.initials||!d.initials.trim())b.push('Ingrese las iniciales de control.');if(!d.patronal||!d.patronal.trim()||d.patronal.includes('{{'))b.push('Ingrese y aplique el número patronal verificado.');}catch(e){b.push('El contenido del documento no es válido.');}}
   if((structured||payroll||manual||evaluation)&&!form.elements.referencia.value.trim())b.push('Ingrese la referencia de correspondencia.');
   if(structured&&(!medicionValida||stale||!form.elements.motivo.value.trim()||!form.elements.iniciales.value.trim()))b.push('Complete y verifique los datos laborales.');
   return b;
 };
 const requirements=()=>blockers().length>0;
 const savedFields=<?=json_encode([$siacap?'SIACAP':$motivo,$iniciales],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
 const savedReference=<?=json_encode($savedReference,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
 const saved=<?=json_encode($savedContent,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?>;
 const payroll=<?= ($payroll&&!$manual)?'true':'false' ?>;
 const payrollSaved=<?=json_encode($payrollSaved,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?>;
 const endpoint=new URL(location.pathname,location.origin);
 endpoint.searchParams.set('id',<?= (int)$id ?>);endpoint.searchParams.set('preview','1');
 let timer, controller, seq=0, url=null, ready=false, previewError='';
 const sameEvaluation=()=>{try{const current=JSON.parse(input.value);const normalize=d=>JSON.stringify({destino:d.destino??'',respaldo:d.respaldo??'',iniciales:d.iniciales??'',rows:d.rows??[],introduccion:d.introduccion??'',cierre:d.cierre??'',fundamento:d.fundamento??'',observacion:d.observacion??'',parrafo_completo:d.parrafo_completo??'',saludo:d.saludo??'',destinatario:d.destinatario??''});return normalize(current)===normalize(evalSaved);}catch(e){return false;}};
 const same=()=>form.elements.referencia.value.trim().toUpperCase()===savedReference&&(manual?manualSaved!==null&&input.value===JSON.stringify(manualSaved):structured?(form.elements.motivo.value.trim()===savedFields[0]&&form.elements.iniciales.value.trim()===savedFields[1]):(evaluation?evalSaved!==null&&sameEvaluation():(payroll?payrollSaved!==null&&input.value===JSON.stringify(payrollSaved):input.value.trim()===saved)));
 const sync=()=>{if(send){send.disabled=requirements();send.title=blockers().join(' ');}const hint=document.getElementById('cert-send-hint');if(hint)hint.textContent=blockers().join(' ');};
 function invalidate(){
   clearTimeout(timer);if(controller)controller.abort();seq++;ready=false;previewError='';sync();
   open.removeAttribute('href');open.classList.add('disabled');open.setAttribute('aria-disabled','true');
   status.textContent='Cambios pendientes de vista previa';
 }
 async function render(){
   invalidate();const ticket=seq;controller=new AbortController();status.textContent='Actualizando PDF…';
   const data=new URLSearchParams({contenido:input.value,csrf_token:form.elements.csrf_token.value,referencia:form.elements.referencia.value,modalidad_editor:form.elements.modalidad_editor.value});if(structured){data.set('motivo',form.elements.motivo.value);}if(form.elements.iniciales)data.set('iniciales',form.elements.iniciales.value);
   try{
     const response=await fetch(endpoint,{method:'POST',body:data,credentials:'same-origin',cache:'no-store',signal:controller.signal});
     if(!response.ok||!(response.headers.get('content-type')||'').startsWith('application/pdf'))throw new Error(response.status===422?(await response.text()).slice(0,250):'PDF no disponible');
     const blob=await response.blob();if(ticket!==seq)return;
     const old=url;url=URL.createObjectURL(blob);frame.src=url+'#toolbar=0&navpanes=0&view=FitH';open.href=url;open.classList.remove('disabled');open.removeAttribute('aria-disabled');
     if(old)URL.revokeObjectURL(old);
     ready=true;status.textContent=same()&&saved!==null?'Vista actualizada · guardada':'Vista actualizada · sin guardar';sync();
   }catch(e){if(ticket!==seq||e.name==='AbortError')return;previewError=e.message||'No disponible';status.textContent='Vista previa: '+previewError;ready=false;sync();}
 }
 checked.addEventListener('change',sync);
 reviewer.addEventListener('change',sync);
 if(corte)corte.addEventListener('change',sync);
 for(const field of [form.elements.referencia,...(structured?[form.elements.motivo,form.elements.iniciales]:[input,...(form.elements.iniciales?[form.elements.iniciales]:[])])])field.addEventListener('input',()=>{invalidate();timer=setTimeout(render,650);});
 document.getElementById('cert-refresh').addEventListener('click',render);
 form.addEventListener('submit',e=>{if(send&&e.submitter===send){if(requirements()){e.preventDefault();return;}if(saveAndSend&&!confirm('Se guardará la versión actual y se enviará al revisor seleccionado. ¿Continuar?'))e.preventDefault();}});
 window.addEventListener('pagehide',()=>{if(url)URL.revokeObjectURL(url);});
 if(manual){
   const root=document.getElementById('editor-paragraphs'),initials=document.getElementById('editor-initials');
   const align=document.getElementById('editor-align'),size=document.getElementById('editor-size'),font=document.getElementById('editor-font'),spacing=document.getElementById('editor-spacing'),after=document.getElementById('editor-after');
   const toggles=[...document.querySelectorAll('[data-editor-style]')];let active=null,selectionRange=null,history=[],cursor=-1;
   function normalizeRuns(el){
     const runs=[];
     function push(text,style){if(!text)return;const last=runs[runs.length-1];if(last&&last.style===style)last.text+=text;else runs.push({text,style});}
     function walk(node,styles){
       if(node.nodeType===3){push(node.nodeValue,styles);return;}
       if(node.nodeType!==1)return;
       if(node.tagName==='BR'){push('\n',styles);return;}
       const set=new Set(styles);if(['B','STRONG'].includes(node.tagName))set.add('B');if(['I','EM'].includes(node.tagName))set.add('I');if(node.tagName==='U')set.add('U');
       if(node.dataset.runStyle!==undefined){set.clear();for(const c of node.dataset.runStyle)set.add(c);}
       const style=['B','I','U'].filter(c=>set.has(c)).join('');
       if(node!==el&&['DIV','P'].includes(node.tagName)&&runs.length&&!runs[runs.length-1].text.endsWith('\n'))push('\n',style);
       for(const child of node.childNodes)walk(child,style);
     }
     for(const child of el.childNodes)walk(child,el.dataset.style);
     while(runs.length){runs[0].text=runs[0].text.trimStart();if(runs[0].text)break;runs.shift();}
     while(runs.length){const last=runs[runs.length-1];last.text=last.text.trimEnd();if(last.text)break;runs.pop();}
     return runs;
   }
   function collectManual(){
     const paragraphs=[...root.children].map(el=>{
       const runs=normalizeRuns(el),text=runs.map(r=>r.text).join('');
       const row={text,align:el.dataset.align,style:el.dataset.style,size:Number(el.dataset.size)};
       for(const k of ['font','spacing','indent','after','page'])if(el.dataset[k]!==undefined)row[k]=['indent','after'].includes(k)?Number(el.dataset[k]):k==='page'?el.dataset[k]==='true':el.dataset[k];
       if(runs.some(r=>r.style!==row.style)||el.dataset.rich==='1')row.runs=runs;
       return row;
     });
     const data={initials:initials.value.trim(),paragraphs};
     <?php if($drp):?>data.control=<?=json_encode($drpMeta['numero_control'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;<?php endif;?>
     <?php if($prestaciones):?>data.patronal=document.getElementById('editor-patronal-value').dataset.value;<?php endif;?>
     input.value=JSON.stringify(data);
     document.getElementById('editor-sheet-initials').textContent=initials.value.trim();
     <?php if($prestaciones):?>document.getElementById('editor-sheet-patronal').textContent='MINSEG No. PATRONAL '+data.patronal;<?php endif;?>
     document.getElementById('editor-sheet-reference').textContent=form.elements.referencia.value.trim().toUpperCase()||'Número de nota pendiente';
   }
   function record(){if(history[cursor]===input.value)return;history=history.slice(0,cursor+1);history.push(input.value);if(history.length>100)history.shift();cursor=history.length-1;}
   function changed(){collectManual();record();input.dispatchEvent(new Event('input'));}
   function activate(el){active=el;align.value=el.dataset.align;size.value=el.dataset.size;font.value=el.dataset.font||'Arial';spacing.value=el.dataset.spacing||'1.15';after.value=el.dataset.after||'2';toggles.forEach(b=>{const on=el.dataset.style.includes(b.dataset.editorStyle);b.classList.toggle('active',on);b.setAttribute('aria-pressed',String(on));});}
   function appearance(el){
     el.style.fontFamily=({Arial:'Arial,sans-serif',Times:'Times New Roman,serif',Courier:'Courier New,monospace'})[el.dataset.font||'Arial'];
     el.style.fontSize=el.dataset.size+'pt';el.style.textAlign=({J:'justify',L:'left',C:'center',R:'right'})[el.dataset.align];el.style.lineHeight=el.dataset.spacing||'1.15';el.style.marginLeft=(el.dataset.indent||0)+'mm';el.style.marginBottom=(el.dataset.after||2)+'mm';el.style.borderTop=el.dataset.page==='true'?'2px dashed #8296ae':'none';
     el.style.fontWeight=el.dataset.style.includes('B')?'bold':'normal';el.style.fontStyle=el.dataset.style.includes('I')?'italic':'normal';el.style.textDecoration='none';
     for(const span of el.querySelectorAll('[data-run-style]'))styleSpan(span);
     if(el.dataset.style.includes('U')&&!el.querySelector('[data-run-style]'))el.style.textDecoration='underline';
   }
   function styleSpan(span){const st=span.dataset.runStyle;span.style.fontWeight=st.includes('B')?'bold':'normal';span.style.fontStyle=st.includes('I')?'italic':'normal';span.style.textDecoration=st.includes('U')?'underline':'none';}
   function setRuns(el,runs){el.replaceChildren();for(const r of runs){const span=document.createElement('span');span.dataset.runStyle=r.style;span.textContent=r.text;styleSpan(span);el.append(span);}el.dataset.rich='1';}
   function add(row={text:'',align:'J',style:'',size:11},anchor=null){
     if(root.children.length>=60)return null;
     const el=document.createElement('div');el.contentEditable='true';el.setAttribute('role','textbox');el.setAttribute('aria-label','Párrafo editable');el.setAttribute('aria-multiline','true');el.dataset.placeholder='Escriba aquí…';
     for(const k of ['align','style','size','font','spacing','indent','after','page'])if(row[k]!==undefined)el.dataset[k]=String(row[k]);
     if(row.runs)setRuns(el,row.runs);else el.textContent=row.text;
     if(anchor)anchor.after(el);else root.append(el);
     el.addEventListener('focus',()=>{if(active!==el)selectionRange=null;activate(el);});
     el.addEventListener('input',changed);
     el.addEventListener('keydown',e=>{
       if((e.ctrlKey||e.metaKey)&&['z','y'].includes(e.key.toLowerCase())){e.preventDefault();restore(e.key.toLowerCase()==='y'||e.shiftKey?1:-1);return;}
       if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();const sel=window.getSelection();if(!sel.rangeCount)return;const range=sel.getRangeAt(0);if(!el.contains(range.endContainer))return;const rest=range.cloneRange();rest.setStart(range.endContainer,range.endOffset);rest.setEnd(el,el.childNodes.length);const frag=rest.cloneContents();const next=add({text:'',align:el.dataset.align,style:el.dataset.style,size:Number(el.dataset.size),font:el.dataset.font||'Arial',spacing:el.dataset.spacing||'1.15',indent:Number(el.dataset.indent||0),after:Number(el.dataset.after||2)},el);if(next){next.replaceChildren(frag);if(el.dataset.rich==='1')next.dataset.rich='1';rest.deleteContents();range.deleteContents();next.focus();changed();}}
     });
     el.addEventListener('paste',e=>{e.preventDefault();document.execCommand('insertText',false,e.clipboardData.getData('text/plain'));changed();});
     el.addEventListener('drop',e=>e.preventDefault());
     appearance(el);return el;
   }
   function restore(dir){const n=cursor+dir;if(n<0||n>=history.length)return;cursor=n;const data=JSON.parse(history[n]);root.replaceChildren();initials.value=data.initials;<?php if($prestaciones):?>document.getElementById('editor-patronal-value').dataset.value=data.patronal??'{{patronal}}';<?php endif;?>data.paragraphs.forEach(r=>add(r));if(!root.children.length)add();activate(root.firstElementChild);selectionRange=null;collectManual();input.dispatchEvent(new Event('input'));}
   document.addEventListener('selectionchange',()=>{const sel=window.getSelection();if(sel.rangeCount&&active&&active.contains(sel.anchorNode)&&active.contains(sel.focusNode))selectionRange=sel.getRangeAt(0).cloneRange();});
   function update(k,v){if(!active)return;active.dataset[k]=String(v);appearance(active);changed();}
   align.onchange=()=>update('align',align.value);size.onchange=()=>update('size',size.value);font.onchange=()=>update('font',font.value);spacing.onchange=()=>update('spacing',spacing.value);after.onchange=()=>update('after',after.value);
   toggles.forEach(b=>{b.onmousedown=e=>e.preventDefault();b.onclick=()=>{
     if(!active)return;const k=b.dataset.editorStyle;
     if(selectionRange&&!selectionRange.collapsed&&active.contains(selectionRange.commonAncestorContainer)){
       const r=selectionRange;const before=document.createRange();before.selectNodeContents(active);before.setEnd(r.startContainer,r.startOffset);
       const start=before.toString().length,end=start+r.toString().length;
       const all=normalizeRuns(active);const full=all.map(t=>t.text).join('');
       // Trimmed serialized text may differ from the DOM at its outer edges.
       const shift=active.textContent.length-active.textContent.trimStart().length;
       const lo=Math.max(0,start-shift),hi=Math.min(full.length,end-shift);
       let pos=0;const parts=[];let selected=[];
       for(const run of all){const a=pos,b=pos+run.text.length;pos=b;const l=Math.max(a,lo),h=Math.min(b,hi);if(h<=l){parts.push({...run,selected:false});continue;}if(l>a)parts.push({text:run.text.slice(0,l-a),style:run.style,selected:false});const mid={text:run.text.slice(l-a,h-a),style:run.style,selected:true};parts.push(mid);selected.push(mid);if(h<b)parts.push({text:run.text.slice(h-a),style:run.style,selected:false});}
       if(selected.length){const remove=selected.every(t=>t.style.includes(k));for(const t of selected){const set=new Set(t.style);if(remove)set.delete(k);else set.add(k);t.style=['B','I','U'].filter(c=>set.has(c)).join('');}setRuns(active,parts);selectionRange=null;appearance(active);changed();return;}
     }
     const styles=new Set(active.dataset.style);if(styles.has(k))styles.delete(k);else styles.add(k);active.dataset.style=['B','I','U'].filter(v=>styles.has(v)).join('');for(const span of active.querySelectorAll('[data-run-style]')){const set=new Set(span.dataset.runStyle);if(styles.has(k))set.add(k);else set.delete(k);span.dataset.runStyle=['B','I','U'].filter(v=>set.has(v)).join('');}appearance(active);activate(active);changed();
   };});
   const initial=<?=json_encode($manualData['paragraphs'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?>;
   if(initial.length)initial.forEach(r=>add(r));else add();activate(root.firstElementChild);
   initials.addEventListener('input',changed);form.elements.referencia.addEventListener('input',collectManual);
   document.getElementById('editor-add').onclick=()=>{const next=add(undefined,active);if(next){next.focus();changed();}};
   document.getElementById('editor-remove').onclick=()=>{if(!active)return;if(active.innerText.trim()&&!confirm('¿Quitar este párrafo?'))return;const next=active.previousElementSibling||active.nextElementSibling;active.remove();active=next||add();active.focus();changed();};
   document.getElementById('editor-indent-less').onclick=()=>update('indent',Math.max(0,Number(active.dataset.indent||0)-5));
   document.getElementById('editor-indent-more').onclick=()=>update('indent',Math.min(20,Number(active.dataset.indent||0)+5));
   function prefix(t){if(!active)return;active.prepend(document.createTextNode(t));update('indent',Math.max(5,Number(active.dataset.indent||0)));} 
   document.getElementById('editor-bullet').onclick=()=>prefix('• ');
   document.getElementById('editor-number').onclick=()=>{let n=1;for(let p=active.previousElementSibling;p&&/^\d+\.\s/.test(p.innerText);p=p.previousElementSibling)n++;prefix(n+'. ');};
   document.getElementById('editor-page').onclick=()=>{if(active)update('page',active.dataset.page!=='true');};
   document.getElementById('editor-undo').onclick=()=>restore(-1);document.getElementById('editor-redo').onclick=()=>restore(1);
   <?php if($drp&&$persona):?>
   document.getElementById('drp-aplicar').onclick=()=>{
     const get=id=>document.getElementById('drp-'+id);
     const msg=get('aviso');
     if(!get('confirmar').checked){msg.textContent='Confirme la verificación del respaldo.';return;}
     const oldId=<?=json_encode((string)$persona['cedula'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
     const newId=get('cedula').value.trim();
     if(!newId||/[{}\[\]\x00-\x1f]/.test(newId)){msg.textContent='Revise la cédula.';return;}
     const replacements=[[oldId,newId]];
     const fields=[['motivo','{{motivo_baja}}'],['ogd','{{numero_ogd}}'],['anio','{{anio_ogd_verificado}}']];
     for(const [id,marker] of fields){const el=get(id);if(!el||!el.value.trim())continue;if(!el.checkValidity()||/[{}\[\]\x00-\x1f]/.test(el.value)){msg.textContent='Revise los datos de baja y OGD.';return;}replacements.push([marker,el.value.trim()]);}
     const date=get('fecha');if(date&&date.value){if(!date.checkValidity()){msg.textContent='Revise la fecha de baja.';return;}const [y,m,d]=date.value.split('-').map(Number);const months=['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];replacements.push(['{{fecha_efectiva_baja}}',d+' de '+months[m-1]+' de '+y]);}
     let count=0;
     for(const el of root.children){
       // Conservar estilos; reemplazar únicamente cuando el marcador está completo en un nodo de texto.
       const walker=document.createTreeWalker(el,NodeFilter.SHOW_TEXT);let n;
       while(n=walker.nextNode()){let t=n.nodeValue;for(const [a,b] of replacements)if(a&&a!==b&&t.includes(a)){t=t.split(a).join(b);count++;}n.nodeValue=t;}
     }
     changed();msg.textContent=count?'Datos aplicados. Revise el documento y guarde el borrador.':'No hay marcadores coincidentes. Edite directamente la hoja si necesita corregir datos ya escritos.';
     checked.checked=false;sync();
   };
   <?php endif;?>
   <?php if($ficha&&$persona):?>
   document.getElementById('ficha-aplicar').onclick=()=>{
     const get=k=>document.getElementById('ficha-'+k),msg=get('aviso');
     if(!get('confirmar').checked){msg.textContent='Confirme la revisión del respaldo.';return;}
     const replacements=[];
     for(const k of ['licencias','causa','planilla','referencia_verificada','quincena','mes_retorno','anio_retorno']){
       const el=get(k),v=el.value.trim();
       if(!v)continue;
       if(!el.checkValidity()||/[{}\[\]\x00-\x1f]/.test(v)){msg.textContent='Revise '+k;return;}
       replacements.push(['{{'+k+'}}',v]);
     }
     const months=['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
     const y=get('anio_retorno').value,m=months.indexOf(get('mes_retorno').value)+1;
     if(y&&m&&y+'-'+String(m).padStart(2,'0')><?=json_encode(substr($today,0,7))?>){msg.textContent='El retorno no puede corresponder a un mes futuro.';return;}
     let count=0;
     for(const el of root.children){const walker=document.createTreeWalker(el,NodeFilter.SHOW_TEXT);let n;while(n=walker.nextNode()){let t=n.nodeValue;for(const [a,b] of replacements)if(t.includes(a)){t=t.split(a).join(b);count++;}n.nodeValue=t;}}
     changed();checked.checked=false;sync();msg.textContent=count?'Datos aplicados. Revise la hoja y guarde.':'No quedan marcadores coincidentes; puede editar directamente la hoja.';
   };
   <?php endif;?>
   <?php if($prestaciones&&$persona):?>
   const pre=k=>document.getElementById('pre-'+k);
   pre('descuento').onchange=()=>{pre('periodo').hidden=pre('descuento').value!=='si';};
   pre('aplicar').onclick=()=>{
     const msg=pre('aviso'),ultimo=pre('ultimo').value,mode=pre('descuento').value,desde=pre('desde').value,hasta=pre('hasta').value,patronal=pre('patronal').value.trim();
     if(!pre('confirmar').checked){msg.textContent='Confirme el respaldo de Planillas.';return;}
     if(!ultimo||!pre('ultimo').checkValidity()){msg.textContent='Seleccione un último día pagado válido.';pre('ultimo').focus();return;}
     if(!mode){msg.textContent='Indique Sí o No en días pagados de más.';pre('descuento').focus();return;}
     if(!patronal||/[{}\[\]\x00-\x1f]/.test(patronal)){msg.textContent='Ingrese el número patronal verificado.';pre('patronal').focus();return;}
     if(mode==='si'&&(!desde||!hasta||!pre('desde').checkValidity()||!pre('hasta').checkValidity()||desde>hasta)){msg.textContent='Revise el intervalo de días pagados de más.';return;}
     const fmt=v=>{const [y,m,d]=v.split('-').map(Number);return d+' de '+['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'][m-1]+' de '+y;};
     const observation=mode==='si'?'Los días pagados de más del '+fmt(desde)+' al '+fmt(hasta)+' serán descontados a su reintegro.':'Según el respaldo verificado de Planillas, no se registran días pagados de más para descuento al reintegro.';
     const blocks=[...root.children];
     const payments=blocks.filter(el=>/último día pagado/iu.test(el.textContent));
     const observations=blocks.filter(el=>/^\s*Observación\s*:/iu.test(el.textContent));
     if(payments.length!==1||observations.length>1){msg.textContent='No se pudo identificar de forma única el párrafo de pago u observación. Conserve la redacción base o edite la hoja.';return;}
     const payment=payments[0],old=normalizeRuns(payment).map(r=>r.text).join('');
     const datePattern=/(\bfue el\s+)(?:\{\{fecha_pago_final\}\}|[^.\n]+)(?=\.|$)/iu;
     if(!datePattern.test(old)){msg.textContent='No se encontró la frase «fue el» en el párrafo de pago. Revise la redacción.';return;}
     const next=old.replace(datePattern,(_,prefix)=>prefix+fmt(ultimo)).replace(/\bpagado a el señor\b/iu,'pagado al señor');
     const obs=observations[0];
     if((old!==next||!obs||obs.textContent.trim()!=='Observación: '+observation)&&!confirm('Se actualizarán la fecha de pago y la observación de descuentos con los datos del panel. ¿Continuar?'))return;
     // Keep paragraph attributes; replace only the two identified paragraphs, not the rest of the sheet.
     if(old!==next){payment.textContent=next;delete payment.dataset.rich;appearance(payment);}
     if(obs){obs.textContent='Observación: '+observation;delete obs.dataset.rich;appearance(obs);}
     else add({text:'Observación: '+observation,align:'J',style:'',size:11},payment);
     document.getElementById('editor-patronal-value').dataset.value=patronal;
     changed();checked.checked=false;sync();msg.textContent='Datos aplicados. Verifique la hoja, marque la validación general y guarde el borrador.';

   };
   <?php endif;?>
   collectManual();record();
 }
 if(evaluation){
   const tbody=document.getElementById('eval-rows'),fields=[...form.querySelectorAll('[data-eval-field]')];
   const sheet=document.getElementById('eval-text-sheet'),editButton=document.getElementById('eval-edit-text'),texts=[...sheet.querySelectorAll('[data-eval-text]')];
   const defaults={introduccion:'Me dirijo a usted con la finalidad de saludarle y comunicarle que',cierre:'Agradeciendo de antemano su gentil atención, se suscribe de usted.',fundamento:'Según el artículo 30 del Decreto Ejecutivo N.º 16 de 31 de julio de 2025, la Dirección de Recursos Humanos gestiona y digitaliza anualmente las calificaciones de los aspirantes a ascenso, quienes deben verificar su registro en el sistema.',observacion:'Observación: La evaluación de conducta permanece sujeta a revisión en el sistema desde el 1 de enero hasta el 31 de diciembre de cada año.'};
   defaults.destinatario=<?=json_encode(trim(($persona['rango']??'').' '.($persona['nombre']??'')),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;defaults.saludo=<?=json_encode(trim(($persona['rango']??'').' '.($persona['apellido']??$persona['nombre']??'')).':',JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;defaults.parrafo_completo='';
   const savedTexts=<?=json_encode($evalData,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?>;
   for(const el of texts){const k=el.dataset.evalText;el.textContent=savedTexts[k]||defaults[k];el.setAttribute('aria-label',k);el.addEventListener('input',changed);el.addEventListener('keydown',e=>{if(e.key==='Enter')e.preventDefault();});el.addEventListener('paste',e=>{e.preventDefault();document.execCommand('insertText',false,e.clipboardData.getData('text/plain').replace(/\\s+/g,' '));});}
   editButton.onclick=()=>{sheet.hidden=!sheet.hidden;frame.style.display=sheet.hidden?'block':'none';editButton.textContent=sheet.hidden?'Editar texto':'Ver PDF';if(sheet.hidden)render();else texts[0].focus();};
   const unresolved=new Set(<?=json_encode($persona['evaluacion_fuente']['unresolved']??[],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>.map(String));
   const known=new Map(<?=json_encode($persona['evaluacion_fuente']['rows']??[],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>.map(r=>[r[0],r]));
   function collect(){
      const o={};for(const k of ['destino','respaldo','iniciales'])o[k]=fields.find(f=>f.dataset.evalField===k).value.trim();
      o.rows=[...tbody.rows].map(tr=>[...tr.querySelectorAll('input,select')].map((el,i)=>{const v=el.value.trim();return i&&/^(?:0|[1-9]\d{0,2})(?:\.\d{1,4})?$/.test(v)?String(Number(v)):v;}));
      const auto=sheet.querySelector('[data-eval-text=parrafo_completo]');const manualRows=o.rows.some(r=>JSON.stringify(known.get(r[0]))!==JSON.stringify(r));const source=manualRows?'los registros y respaldos oficiales verificados por el área de Evaluación':'los registros obtenidos de la base de datos del Sistema de Recursos Humanos';const nextDefault=(savedTexts.introduccion||defaults.introduccion)+', de acuerdo con '+source+', las evaluaciones anuales de desempeño, servicio y conducta de los años '+(o.rows.map(r=>r[0]).filter(Boolean).join(', ')||'{{años}}')+' solicitados son las siguientes:';if(!auto.textContent.trim()||auto.textContent===defaults.parrafo_completo)auto.textContent=nextDefault;defaults.parrafo_completo=nextDefault;for(const el of texts){const k=el.dataset.evalText,v=el.textContent.trim();o[k]=v===defaults[k]?'':v;}if(!o.parrafo_completo&&savedTexts.introduccion)o.introduccion=savedTexts.introduccion;
      const body=document.getElementById('eval-sheet-rows');body.replaceChildren();for(const row of o.rows){const tr=body.insertRow();for(const v of row)tr.insertCell().textContent=v;}
      document.getElementById('eval-sheet-destino').textContent=o.destino;
      input.value=JSON.stringify(o);
   }
   function changed(){collect();checked.checked=false;input.dispatchEvent(new Event('input'));}
   function add(row=[]){
      if(tbody.rows.length>=5)return;
      const tr=tbody.insertRow(),els=[];
      for(let i=0;i<4;i++){const el=document.createElement(i?'input':'select');el.className='form-control form-control-sm';el.style.minWidth=i?'65px':'105px';if(i){el.inputMode='decimal';el.maxLength=8;el.placeholder='Sin dato';}else{el.add(new Option('Año',''));for(let y=<?= (int)substr($today,0,4) ?>;y>=1900;y--){const k=String(y);el.add(new Option(k+(known.has(k)?'':unresolved.has(k)?' · incompleto':' · sin registro'),k));}}el.value=row[i]??'';el.setAttribute('aria-label',['Año','Desempeño','Servicio','Conducta'][i]);tr.insertCell().append(el);els.push(el);el.addEventListener('input',changed);}
      els[0].addEventListener('change',()=>{const found=known.get(els[0].value.trim());if(found){for(let i=1;i<4;i++)els[i].value=found[i];}else{for(let i=1;i<4;i++)els[i].value='';}changed();});
      const del=document.createElement('button');del.type='button';del.className='btn btn-sm btn-outline-danger';del.textContent='×';del.onclick=()=>{tr.remove();changed();};tr.insertCell().append(del);
   }
   const initial=<?=json_encode($evalData['rows']??[],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?>;if(initial.length)initial.forEach(add);else add();
   fields.forEach(f=>f.addEventListener('input',changed));document.getElementById('eval-add').onclick=()=>{add();changed();};document.getElementById('eval-latest').onclick=()=>{if(!known.size)return;if(!confirm('¿Reemplazar los años seleccionados por los últimos cinco completos?'))return;tbody.replaceChildren();[...known.values()].sort((a,b)=>Number(a[0])-Number(b[0])).slice(-5).forEach(add);changed();};collect();
 }
 if(payroll){
   const tbody=document.getElementById('payroll-rows');
   const fields=[...form.querySelectorAll('[data-payroll-field]')];
   function collect(){
     const o={};
     for(const k of ['planilla','salario_texto','respaldo','observaciones','iniciales'])o[k]=fields.find(f=>f.dataset.payrollField===k).value.trim();
     o.rows=[...tbody.rows].map(tr=>[...tr.querySelectorAll('input,select')].map((el,i)=>{const v=el.value.trim();if(i===0&&/^\d{1,2}$/.test(v))return v.padStart(2,'0');if(i>=2&&/^-?(?:0|[1-9][0-9]{0,8})(?:\.\d{1,2})?$/.test(v))return Number(v).toFixed(2);return v;}));
     input.value=JSON.stringify(o);
   }
   function changed(){collect();input.dispatchEvent(new Event('input'));}
   function add(row=[]){
     if(tbody.rows.length>=12)return;
     const tr=tbody.insertRow();
     for(let i=0;i<12;i++){
       const td=tr.insertCell(),el=document.createElement(i<2?'select':'input');el.className='form-control form-control-sm';el.style.minWidth=i<2?'90px':'95px';
       if(i<2){
         el.add(new Option(i===0?'Mes':'Año',''));
         if(i===0){for(let m=1;m<=12;m++)el.add(new Option(String(m).padStart(2,'0'),String(m).padStart(2,'0')));}
         else{for(let y=<?= (int)substr($today,0,4) ?>;y>=1900;y--)el.add(new Option(String(y),String(y)));}
         el.value=i===0&&row[i]?String(row[i]).padStart(2,'0'):(row[i]??'');
       }else{el.inputMode='decimal';el.value=row[i]??'';el.placeholder='0.00';}
       el.addEventListener('input',changed);td.append(el);
     }
     const td=tr.insertCell(),btn=document.createElement('button');btn.type='button';btn.className='btn btn-sm btn-outline-danger';btn.textContent='Quitar';btn.onclick=()=>{tr.remove();changed();};td.append(btn);
   }
   const initial=<?=json_encode($payrollData['rows']??[],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?>;
   if(initial.length)initial.forEach(add);else add();
   fields.forEach(f=>f.addEventListener('input',changed));
   document.getElementById('payroll-add').onclick=()=>{add();changed();};
   const from=document.getElementById('payroll-from'),to=document.getElementById('payroll-to');
   if(initial.length){const a=initial[0],b=initial[initial.length-1];from.value=a[1]+'-'+a[0];to.value=b[1]+'-'+b[0];}
   document.getElementById('payroll-generate').onclick=()=>{
     if(!from.value||!to.value||from.value>to.value||to.value>to.max){alert('Seleccione un período válido.');return;}
     const [y,m]=from.value.split('-').map(Number),[ey,em]=to.value.split('-').map(Number);
     const n=(ey-y)*12+em-m+1;if(n<1||n>12){alert('Seleccione hasta 12 meses.');return;}
     collect();const old=JSON.parse(input.value).rows;
     const map=new Map(old.map(r=>[r[1]+'-'+r[0],r]));
     const next=Array.from({length:n},(_,i)=>{const d=new Date(Date.UTC(y,m-1+i,1));const mm=String(d.getUTCMonth()+1).padStart(2,'0'),yy=String(d.getUTCFullYear());return map.get(yy+'-'+mm)||[mm,yy,...Array(10).fill('')];});
     const keys=new Set(next.map(r=>r[1]+'-'+r[0]));
     if(old.some(r=>r.slice(2).some(v=>v!=='')&&!keys.has(r[1]+'-'+r[0]))&&!confirm('El nuevo período quitará filas con montos. ¿Continuar?'))return;
     tbody.replaceChildren();next.forEach(add);changed();
   };
   const wrap=document.getElementById('payroll-table-wrap'),expand=document.getElementById('payroll-expand');
   expand.onclick=()=>{const active=wrap.dataset.expanded==='1';wrap.dataset.expanded=active?'0':'1';Object.assign(wrap.style,active?{position:'',inset:'',zIndex:'',padding:'',boxShadow:''}:{position:'fixed',inset:'12% 3% 12%',zIndex:'1050',padding:'12px',boxShadow:'0 0 0 100vmax #0007'});if(!active){const close=document.createElement('button');close.type='button';close.className='btn btn-sm btn-outline-secondary mb-2';close.textContent='Cerrar tabla ampliada';close.onclick=()=>{expand.click();close.remove();};wrap.prepend(close);}};

   document.getElementById('payroll-import').onclick=()=>{
     const rows=document.getElementById('payroll-paste').value.trim().split(/\r?\n/).map(line=>line.split('\t').map(v=>v.trim()));
     if(rows.length>12||rows.some(r=>r.length!==12)){alert('Pegue de 1 a 12 filas con 12 columnas cada una.');return;}
     tbody.replaceChildren();rows.forEach(add);changed();
   };
   collect();
 }
 sync();render();
})();
</script>
<?php endif;?>
<?php include __DIR__.'/../../../footer.php';?>
