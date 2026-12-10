<?php
declare(strict_types=1);

/** Reutiliza exclusivamente la vista previa del motor instalado de RRHH2029. */
function cert_rrhh_calculo_vigente(PDO $pdo,int $employeeId): array {
    if($employeeId<1)throw new InvalidArgumentException('Identidad inválida.');
    $root=getenv('CERT_RRHH_ROOT') ?: dirname(__DIR__,4).'/rrhh2029';
    $root=realpath($root);
    if(!$root)throw new RuntimeException('Instalación de RRHH2029 no disponible.');
    $file=$root.'/app/Services/ServiceTimeService.php';
    if(!is_file($file))throw new RuntimeException('Motor laboral no disponible.');
    $loader=static function(string $class)use($root):void{
        if(!str_starts_with($class,'App\\'))return;
        $relative=substr($class,4);
        if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D',$relative))return;
        $path=$root.'/app/'.str_replace('\\','/',$relative).'.php';
        if(is_file($path))require_once $path;
    };
    $zone=date_default_timezone_get();
    spl_autoload_register($loader);
    try{
        date_default_timezone_set('America/Panama');
        require_once $file;
        $service=new \App\Services\ServiceTimeService($pdo);
        if(!is_callable([$service,'previewForEmployee']))throw new RuntimeException('RRHH2029 no dispone del cálculo de solo lectura.');
        if($pdo->inTransaction())throw new RuntimeException('Conexión laboral ocupada.');
        // MariaDB impide escrituras incluso si el código externo cambia.
        $pdo->exec('START TRANSACTION READ ONLY');
        try{
            $result=$service->previewForEmployee($employeeId);
        }finally{
            if($pdo->inTransaction())$pdo->rollBack();
        }
        foreach(['total_days','continuous_days','discontinuous_days','discontinuity_count'] as $key){
            if(!isset($result[$key])||!is_int($result[$key])||$result[$key]<0)throw new RuntimeException('Medición laboral incompleta.');
        }
        if($result['continuous_days']+$result['discontinuous_days']!==$result['total_days']||!isset($result['periods'])||!is_array($result['periods']))throw new RuntimeException('Medición laboral inconsistente.');
        // Fecha estable durante el día: no invalidar cada POST por segundos distintos.
        return [
            'total_days'=>$result['total_days'],
            'continuous_days'=>$result['continuous_days'],
            'discontinuous_days'=>$result['discontinuous_days'],
            'discontinuity_count'=>$result['discontinuity_count'],
            'current_period_start_date'=>$result['current_period_start_date']??null,
            'periods'=>$result['periods'],
            'calculated_at'=>date('Y-m-d'),
            'source'=>'rrhh2029.previewForEmployee'
        ];
    }finally{
        date_default_timezone_set($zone);
        spl_autoload_unregister($loader);
    }
}
