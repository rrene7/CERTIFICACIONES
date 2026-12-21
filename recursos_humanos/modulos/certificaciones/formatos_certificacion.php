<?php
declare(strict_types=1);
// Adaptaciones preliminares de los 13 formatos recibidos. No contienen firmas ni QR.
function cert_formatos(): array {
    return [
        'Policía activo' => 'A QUIEN CONCIERNE:

El Director Nacional de Recursos Humanos de la Policía Nacional, a solicitud de parte interesada,

CERTIFICA:

Que {{nombre}}, con cédula de identidad personal No. {{cedula}}, funcionario(a) activo(a), con el cargo de {{rango}}, posición No. {{posicion}}, labora en esta institución desde el {{fecha_inicio}}.

Cuenta con {{tiempo_laborado}} de servicios {{tipo_servicios}} en la institución.

Para uso exclusivo: {{tipo_tramite}}.',
        'Policía inactivo' => 'A QUIEN CONCIERNE:

El Director Nacional de Recursos Humanos de la Policía Nacional, a solicitud de parte interesada,

CERTIFICA:

Que {{nombre}}, con cédula No. {{cedula}}, seguro social No. {{seguro_soc}}, exfuncionario(a), con el rango de {{rango}}, posición No. {{posicion}}, laboró en esta institución desde {{desde}} hasta {{hasta}}.

Laboró {{tiempo_laborado}} de servicios {{tipo_servicios}} en la institución.

Para uso exclusivo: {{tipo_tramite}}.',
        'MNJ activo' => 'A QUIEN CONCIERNE:

El Director Nacional de Recursos Humanos de la Policía Nacional, a solicitud de parte interesada,

CERTIFICA:

Que {{nombre}}, con cédula No. {{cedula}}, funcionario(a) activo(a), posición No. {{posicion}}, labora como Miembro No Juramentado en esta institución desde {{fecha_inicio}}.

Cuenta con {{tiempo_laborado}} de servicios {{tipo_servicios}} en la institución.

Para uso exclusivo: {{tipo_tramite}}.',
        'MNJ inactivo' => 'A QUIEN CONCIERNE:

El Director Nacional de Recursos Humanos de la Policía Nacional, a solicitud de parte interesada,

CERTIFICA:

Que {{nombre}}, con cédula No. {{cedula}}, exfuncionario(a), posición No. {{posicion}}, laboró como Miembro No Juramentado desde {{desde}} hasta {{hasta}}.

Laboró {{tiempo_laborado}} de servicios {{tipo_servicios}} en la institución.

Para uso exclusivo: {{tipo_tramite}}.',
        'SIACAP' => 'El Director Nacional de Recursos Humanos de la Policía Nacional, a solicitud de parte interesada,

CERTIFICA:

Que {{nombre}}, con cédula de identidad personal No. {{cedula}}, seguro social No. {{seguro_soc}}, {{jubilado}}, con el rango de {{rango}}, posición No. {{posicion}}, laboró en esta institución desde {{desde}} hasta {{hasta}}.

Laboró {{tiempo_laborado}} de servicios {{tipo_servicios}} en la institución.

Para uso exclusivo: SIACAP.',
        'DRP' => 'A QUIEN CONCIERNE:

El suscrito Director Nacional de Recursos Humanos de la Policía Nacional, a solicitud de la Dirección de Responsabilidad Profesional,

CERTIFICA:

Que al {{rango}} {{posicion}} {{nombre}}, con cédula No. {{cedula}}, de servicio en {{dependencia}}, {{accion}} a partir de {{a_partir_de}}, mediante Nota {{nota}}, calendada {{fecha_calendada}}, en la que se informó que el prenombrado mantiene un trámite de {{tramite}}.',
        'Ficha CSS' => 'Señores
CAJA DE SEGURO SOCIAL
En su despacho.

Estimados señores:

Por este medio hacemos constar que {{nombre}}, con cédula No. {{cedula}}, Seguro Social No. {{seguro_soc}}, {{rango}}, posición No. {{posicion}}, planilla No. {{planilla}}, inició labores el {{fecha_inicio}} y actualmente devenga un salario mensual de B/. {{salario}} ({{salario_texto}}).

Se mantuvo de {{licencias}} por {{causa}}, retornando a planilla en la primera quincena de {{mes_retorno}} de {{anio_retorno}}. Según respaldo verificado: {{situacion_ficha}}.

Solicitamos certificación de derecho a recibir prestaciones en salud por riesgo de enfermedad. Referencia normativa: {{referencia_verificada}}.',
        'Prestaciones CSS' => 'Señores
Departamento de Pensiones y Subsidios
Sección de Prestaciones a Corto Plazo
Caja de Seguro Social
En su despacho.

Estimados señores:

Mediante la presente certificamos que el último día pagado a {{nombre}}, con cédula No. {{cedula}} y Seguro Social No. {{seguro_soc}}, fue el {{fecha_pago_final}}.

Observación: Los días pagados de más del {{desde_el_dia}} al {{fecha_hasta}} serán descontados a su reintegro.',
        'Desglose salarial' => 'A QUIEN CONCIERNE:

El suscrito Director Nacional de Recursos Humanos de la Policía Nacional, a solicitud de la Caja de Seguro Social,

CERTIFICA:

Que {{nombre}}, con cédula No. {{cedula}}, Seguro Social No. {{seguro_soc}}, {{rango}}, posición No. {{posicion}}, planilla No. {{planilla}}, actualmente devenga un salario mensual de B/. {{salario}} ({{salario_texto}}).

Período certificado: {{periodo}}.

Detalle mensual (mes, año, salario, sobresueldo, retroactivos, ascensos, título, total, representación y planilla adicional):
{{detalle_mensual_verificado}}

Observaciones: {{observaciones}}.',
        'Certificación de puntajes — Activos' => '{{rango}} {{nombre}}
{{dependencia}}
E. S. M.

Me dirijo a usted con la finalidad de saludarlo y comunicarle que, de acuerdo con los registros del Sistema de Recursos Humanos, las evaluaciones anuales de desempeño, servicio y conducta de los años solicitados son las siguientes:

{{puntajes_verificados}}

Observación: La evaluación de conducta permanecerá sujeta a revisión desde el 1 de enero hasta el 31 de diciembre de cada año.

Referencia normativa: {{referencia_verificada}}.

Agradeciendo de antemano su gentil atención, se suscribe de usted.',
        'Certificación de puntajes — Inactivos' => '{{rango}} {{nombre}}
{{dependencia}}
E. S. M.

Me dirijo a usted con la finalidad de saludarlo y comunicarle que, de acuerdo con los registros del Sistema de Recursos Humanos, las evaluaciones anuales de desempeño, servicio y conducta de los años solicitados son las siguientes:

{{puntajes_verificados}}

Observación: {{referencia_verificada}}.

Agradeciendo de antemano su gentil atención, se suscribe de usted.',
        'Vacaciones por jubilación enviadas' => 'A QUIEN CONCIERNE:

El Director Nacional de Recursos Humanos de la Policía Nacional, a solicitud de parte interesada,

CERTIFICA:

Que {{nombre}}, con cédula No. {{cedula}}, funcionario(a) activo(a), con el cargo de {{rango}}, posición No. {{posicion}}, labora desde {{fecha_inicio}}. Cuenta con {{tiempo_laborado}} de servicio.

Durante su servicio tomó {{meses_tomados}} meses y {{dias_tomados}} días de vacaciones normales.

Se manda de vacaciones por jubilación el {{fecha_enviado}}, por {{meses_enviado}} meses y {{dias_enviados}} días, equivalente a {{dias_total}} días, publicados mediante Orden General del Día No. {{ogd}}.

Cumple treinta años de servicio el {{fecha_treinta}}.

Observación: Cálculo basado en los datos de Recursos Humanos y vacaciones tomadas hasta la emisión de esta certificación.',
        'Vacaciones pendientes por jubilación' => 'A QUIEN CONCIERNE:

El Director Nacional de Recursos Humanos de la Policía Nacional, a solicitud de parte interesada,

CERTIFICA:

Que {{nombre}}, con cédula No. {{cedula}}, funcionario(a) activo(a), cargo {{rango}}, posición No. {{posicion}}, labora desde {{fecha_inicio}}. Cuenta con {{tiempo_laborado}} de servicio.

Tomó {{meses_tomados}} meses y {{dias_tomados}} días de vacaciones normales. Mantiene {{meses_pendientes}} meses y {{dias_pendientes}} días pendientes. Le queda por generar {{meses_generar}} meses y {{dias_generar}} días.

Total pendiente: {{meses_total}} meses y {{dias_total_pendientes}} días, equivalente a {{dias_total}} días.

Se proyecta iniciar vacaciones pendientes por jubilación el {{fecha_inicia_pend_jubi}}. Cumple treinta años de servicio el {{fecha_treinta}}.

Observación: Cálculo basado en registros de Recursos Humanos a la fecha de emisión.',
    ];
}
function cert_formato_pendiente(string $body): bool {
    return preg_match('/\{\{[^{}]+\}\}/u',$body)===1;
}
function cert_formato_inicial(string $tipo,?array $persona): ?string {
    $t=cert_formatos()[$tipo]??null;
    if($t===null)return null;
    $p=$persona??[];
    $data=['nombre'=>$p['nombre']??null,'cedula'=>$p['cedula']??null,'seguro_soc'=>$p['seguro_soc']??null,'rango'=>$p['rango']??null,'posicion'=>$p['posicion']??null,'dependencia'=>$p['dependencia']??null];
    foreach(['fecha_inicio','tiempo_laborado','tipo_servicios'] as $key)$data[$key]=$p[$key]??null;
    if(in_array($tipo,['Policía inactivo','MNJ inactivo','SIACAP'],true)){$data['desde']=$p['fechas_baja']['desde']??$p['fecha_inicio']??null;$data['hasta']=$p['fechas_baja']['hasta']??null;}
    if($tipo==='SIACAP'){$data['jubilado']=$p['siacap_jubilado']??null;}
    if(in_array($tipo,['Vacaciones por jubilación enviadas','Vacaciones pendientes por jubilación'],true)){
        foreach(['meses_tomados','dias_tomados','fecha_enviado','meses_enviado','dias_enviados','dias_total','ogd','fecha_treinta','meses_pendientes','dias_pendientes','meses_generar','dias_generar','meses_total','dias_total_pendientes','fecha_inicia_pend_jubi'] as $key)$data[$key]=$p['vacaciones_campos'][$key]??null;
    }
    // No completar hasta con la fecha de jubilación sin verificar la baja efectiva.
    foreach($data as $key=>$value)if(is_scalar($value)&&trim((string)$value)!=='')$t=str_replace('{{'.$key.'}}',(string)$value,$t);
    return $t;
}
