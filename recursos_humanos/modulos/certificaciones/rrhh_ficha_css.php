<?php
declare(strict_types=1);
require_once __DIR__.'/rrhh_desglose_salarial.php';
/** Modelo Ficha CSS: las licencias y el retorno no prueban por sí solos cotizaciones pagadas. */
function cert_ficha_seed(array $p): array {
    $value=static fn($k)=>isset($p[$k])&&trim((string)$p[$k])!==''?(string)$p[$k]:'{{'.$k.'}}';
    $sex=mb_strtolower(trim((string)($p['sex']??'')),'UTF-8');
    $subject=in_array($sex,['m','masculino','hombre'],true)?'el señor':(in_array($sex,['f','femenino','mujer'],true)?'la señora':'{{tratamiento}}');
    $salary=$p['salario_actual']??null;
    $words=cert_payroll_salary_words($salary);
    $money=$words!==''?number_format((float)$salary,2,'.',','):'{{salario}}';
    $plan=$p['planilla_sugerida']['numero']??'{{planilla}}';
    $name=$value('nombre');$hire=$value('fecha_inicio');
    $texts=[
      ["Señores\nCAJA DE SEGURO SOCIAL\nEn Su Despacho.",'L'],
      ['Estimados Señores:','L'],
      ["Por este medio hacemos constar que $subject $name, con cédula de identidad personal No. ".$value('cedula').", Seguro Social No. ".$value('seguro_soc').", ".$value('rango').", posición No. ".$value('posicion').", planilla No. $plan, inició labores en nuestra institución el día $hire, y actualmente registra un salario mensual de B/. $money (".($words?:'{{salario_texto}}').").",'J'],
      ["Que $subject $name, se mantuvo de {{licencias}} por {{causa}} en diversos períodos, retornando a planilla en la {{quincena}} quincena del mes de {{mes_retorno}} de {{anio_retorno}}; sin embargo, manifiesta que en el sistema de la Caja de Seguro Social no se le refleja la ficha digital vigente.",'J'],
      ['Que, según la solicitud y el respaldo verificado, requiere asistencia médica y no cuenta con la ficha vigente, por lo que solicitamos Certificación de Derecho a recibir las Prestaciones en Salud para el Riesgo de Enfermedad. Referencia normativa: {{referencia_verificada}}.','J'],
      ['Agradeciendo su gestión.','L']
    ];
    return ['initials'=>'','paragraphs'=>array_map(static fn($r)=>['text'=>$r[0],'align'=>$r[1],'style'=>'','size'=>11],$texts)];
}
