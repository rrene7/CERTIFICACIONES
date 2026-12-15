<?php
declare(strict_types=1);
require_once __DIR__.'/atencion_presencial.php';

function cert_drp_install(mysqli $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS cert_drp_institucional (
      solicitud_id BIGINT UNSIGNED PRIMARY KEY,
      nota_recibida VARCHAR(80) NOT NULL,
      numero_control VARCHAR(80) NOT NULL,
      destinatario VARCHAR(150) NOT NULL,
      tratamiento VARCHAR(60) NOT NULL,
      registrado_por BIGINT UNSIGNED NOT NULL,
      fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function cert_drp_get(mysqli $db,int $id): ?array {
    $s=$db->prepare('SELECT * FROM cert_drp_institucional WHERE solicitud_id=?');
    $s->bind_param('i',$id);$s->execute();$r=$s->get_result()->fetch_assoc();$s->close();return $r?:null;
}
function cert_drp_metadata(array $post): array {
    $out=[];
    foreach(['nota_recibida'=>80,'numero_control'=>80,'destinatario'=>150,'tratamiento'=>60] as $k=>$max){
        $v=trim((string)($post[$k]??''));
        if($v===''||mb_strlen($v)>$max||preg_match('/[\x00-\x1F{}\[\]]/u',$v))throw new DomainException('Complete los datos de la nota institucional.');
        $out[$k]=$v;
    }
    return $out;
}
function cert_drp_search(PDO $pdo,string $term): array {
    $term=trim($term);if(mb_strlen($term)<3||mb_strlen($term)>100)return [];
    $where="e.document_number=? OR CONCAT_WS(' ',e.first_name,e.last_name) LIKE ?";
    $params=[$term,'%'.str_replace(['%','_'],['\\%','\\_'],$term).'%'];
    if(ctype_digit($term)&&strlen($term)<=9){$where.=' OR e.legacy_position=? OR e.last_position_number=?';$params[]=(int)$term;$params[]=(int)$term;}
    if(preg_match('/^(\d{1,2})-(\d{1,4})-(\d{1,5})$/D',$term,$m)){
        // Variante legacy observada: provincia de dos dígitos y folio de cinco; selección explícita.
        $legacy=str_pad($m[1],2,'0',STR_PAD_LEFT).(string)(int)$m[2].str_pad($m[3],5,'0',STR_PAD_LEFT);
        $where.=" OR REPLACE(TRIM(e.document_number),' ','')=?";
        $params[]=$legacy;
    }
    return cert_presencial_select($pdo,$where,$params);
}
function cert_drp_person(PDO $pdo,int $id): ?array {
    $rows=cert_presencial_select($pdo,'e.id=?',[$id]);$r=$rows[0]??null;
    if(!$r||trim((string)$r['cedula'])===''||trim((string)$r['nombre'])==='')return null;
    $r['estado']=preg_match('/fallecid|difunt|q\.?e\.?p\.?d/iu',(string)$r['estado_rrhh'])?'Q.E.P.D.':((int)$r['is_active']===1?'Activo':((int)$r['is_inactive']===1?'Inactivo':''));
    if($r['estado']==='')return null;
    $r['lugar_trabajo']=cert_rrhh_dependencia($pdo,(int)$r['current_moi_unit_id'])?:'No registrada';
    return $r;
}
function cert_drp_action(PDO $pdo,int $id,string $today): array {
    try {
        $s=$pdo->prepare("SELECT a.id,a.action_date,a.ogd_number,a.resolution_number,a.resolution_date,a.migration_review_status,t.name AS accion,t.legacy_code AS codigo,t.is_deactivation,t.is_reactivation FROM employee_actions a JOIN action_types t ON t.id=a.action_type_id WHERE a.employee_id=? AND a.deleted_at IS NULL AND a.action_date<=? AND (t.is_deactivation=1 OR t.is_reactivation=1 OR t.legacy_code IN ('01','11','65')) ORDER BY a.action_date DESC,a.id DESC LIMIT 2");
        $s->execute([$id,$today]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);$a=$rows[0]??null;
        if(!$a||(int)$a['is_deactivation']!==1||(int)$a['is_reactivation']!==0||($rows[1]['action_date']??null)===$a['action_date']||$a['migration_review_status']!=='auto'||!cert_labor_date($a['action_date']))return [];
        return $a;
    }catch(PDOException $e){error_log('DRP: consulta de acciones no disponible; verificar permisos SELECT');return [];}
}
function cert_drp_cedula_candidate(string $raw): string {
    if(preg_match('/^\s*(\d{2})\s+(\d{1,4})(\d{5})\s*$/D',$raw,$m))
        return (int)$m[1].'-'.(int)$m[2].'-'.(int)$m[3];
    return $raw;
}
function cert_drp_date_text(string $date): string {
    if(!cert_labor_date($date))return $date;
    $m=['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
    return (int)substr($date,8,2).' de '.$m[(int)substr($date,5,2)-1].' de '.substr($date,0,4);
}
function cert_drp_seed(array $p,array $meta): array {
    $name=(string)($p['nombre']??'{{nombre}}');$cedula=(string)($p['cedula']??'{{cedula}}');
    // Mostrar identidad exactamente como RRHH hasta corroborar la representación de la cédula.
    $a=$p['drp_accion']??[];
    if((int)($p['is_active']??0)===1&&(int)($p['is_inactive']??0)===0){
        $statement="$name, con cédula de identidad personal No. $cedula, registra estatus activo en nuestra institución, con el rango o cargo de ".($p['rango']?:'{{rango}}').'.';
    }elseif((int)($p['is_inactive']??0)===1){
        $date=isset($a['action_date'])?cert_drp_date_text($a['action_date']):'{{fecha_efectiva_baja}}';
        $reason=$a['accion']??'{{motivo_baja}}';
        $ogd=trim((string)($a['ogd_number']??''))?:'{{numero_ogd}}';
        $statement="$name, con cédula de identidad personal No. $cedula, registra estatus inactivo en nuestra institución a partir del $date, por $reason, según Orden General del Día No. $ogd, del {{anio_ogd_verificado}}.";
    }else{
        $statement="$name, con cédula de identidad personal No. $cedula, registra estatus ".($p['estado_rrhh']??'{{estatus}}').'. {{detalle_verificado}}';
    }
    $rows=[
      ['text'=>$meta['tratamiento']."\n".$meta['destinatario']."\nDirector Nacional de Responsabilidad Profesional\nEn su despacho.",'align'=>'L','style'=>'','size'=>11],
      ['text'=>'Respetado(a) '.$meta['tratamiento'].' '.(preg_split('/\s+/u',trim($meta['destinatario']))[count(preg_split('/\s+/u',trim($meta['destinatario'])))-1]).':','align'=>'L','style'=>'','size'=>11],
      ['text'=>'Me dirijo a usted con la finalidad de saludarlo, a la vez desearle éxito en tan delicadas funciones que desempeña; ocasión que aprovecho para dar respuesta a la Nota '.$meta['nota_recibida'].', donde solicitó el estatus laboral de un (1) miembro de la institución, con las siguientes generales que detallo a continuación:','align'=>'J','style'=>'','size'=>11],
      ['text'=>'En ese sentido, según los registros del Sistema de Recursos Humanos, le podemos CERTIFICAR que:','align'=>'J','style'=>'','size'=>11],
      ['text'=>$statement,'align'=>'J','style'=>'','size'=>11],
      ['text'=>'Agradeciendo de antemano su gentil atención, se suscribe de usted,','align'=>'J','style'=>'','size'=>11],
    ];
    return ['initials'=>'','paragraphs'=>$rows,'control'=>$meta['numero_control']];
}
