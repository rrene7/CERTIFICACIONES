<?php
declare(strict_types=1);

/** Las fechas de pago se transcriben del respaldo de Planillas, no se infieren de incapacidades. */
function cert_prestaciones_seed(array $p): array {
    $value=static fn($k)=>isset($p[$k])&&trim((string)$p[$k])!==''?(string)$p[$k]:'{{'.$k.'}}';
    $sex=mb_strtolower(trim((string)($p['sex']??'')),'UTF-8');
    $subject=in_array($sex,['m','masculino','hombre'],true)?'el señor':(in_array($sex,['f','femenino','mujer'],true)?'la señora':'{{tratamiento}}');
    $texts=[
        ["Señores\nDepartamento de Pensiones y Subsidios\nSección de Prestaciones a Corto Plazo\nCaja de Seguro Social\nEn su Despacho.-",'L'],
        ['Estimados señores:','L'],
        ['Mediante la presente, certificamos que el último día pagado a '.$subject.' '.$value('nombre').', con cédula de identidad personal No. '.$value('cedula').' y Seguro Social No. '.$value('seguro_soc').', fue el {{fecha_pago_final}}.','J'],
        ['Observación: {{observacion_descuento}}','J']
    ];
    return ['initials'=>'','paragraphs'=>array_map(static fn($r)=>['text'=>$r[0],'align'=>$r[1],'style'=>'','size'=>11],$texts),'patronal'=>'{{patronal}}'];
}
