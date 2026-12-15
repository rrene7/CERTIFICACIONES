<?php
declare(strict_types=1);

/** Redacción libre: solo texto y atributos tipográficos de una lista cerrada. */
function cert_editor_extract(?string $body): ?array {
    if(!$body)return null;
    if(!preg_match('~^(?:\[\[REF:[A-Z0-9]{1,20}/[A-Z0-9]{1,20}-[0-9]{1,10}/[0-9]{4}\]\]\n\n)?\[\[EDITOR:(.+)\]\]\n\n~D',$body,$m))return null;
    $data=json_decode($m[1],true);
    return is_array($data)?$data:null;
}
function cert_editor_clean(string $raw,bool $preview=false): array {
    if(strlen($raw)>40000)throw new DomainException('El contenido narrativo es demasiado extenso.');
    $data=json_decode($raw,true);
    if(!is_array($data)||!is_array($data['paragraphs']??null)||count($data['paragraphs'])>60)throw new DomainException('Contenido narrativo inválido.');
    $initials=$data['initials']??'';
    if(!is_string($initials)||mb_strlen($initials)>40||!preg_match('~^[\p{L}/ .-]*$~u',$initials))throw new DomainException('Revise las iniciales de control.');
    $initials=trim($initials);
    if(!$preview&&$initials==='')throw new DomainException('Ingrese las iniciales de control.');
    $out=[];$total=0;
    foreach($data['paragraphs'] as $row){
        if(!is_array($row)||!is_string($row['text']??null))throw new DomainException('Párrafo inválido.');
        $text=trim(str_replace(["\r\n","\r"],"\n",$row['text']));
        if(preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]|\[\[|\]\]|\{\{|\}\}/u',$text)||str_contains($text,'Firmante institucional pendiente de asignación.')||str_contains($text,'Iniciales de control:'))throw new DomainException('El texto contiene marcadores reservados o caracteres no admitidos.');
        $total+=mb_strlen($text);
        if($total>12000)throw new DomainException('El contenido excede 12.000 caracteres.');
        $align=$row['align']??'J';$style=$row['style']??'';$size=$row['size']??11;
        if(!in_array($align,['L','C','R','J'],true)||!in_array($style,['','B','I','U','BI','BU','IU','BIU'],true)||!in_array($size,[10,11,12,14,16],true))throw new DomainException('Formato de párrafo inválido.');
        $out[]=['text'=>$text,'align'=>$align,'style'=>$style,'size'=>$size];
    }
    if(!$preview&&$total<20)throw new DomainException('Redacte el contenido de la certificación (mínimo 20 caracteres).');
    return ['initials'=>$initials,'paragraphs'=>$out];
}
function cert_editor_body(string $raw,bool $preview=false): string {
    $data=cert_editor_clean($raw,$preview);
    $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    return '[[EDITOR:'.$json."]]\n\nAtentamente,\n\nFirmante institucional pendiente de asignación.\n\nIniciales de control: ".($data['initials']!==''?$data['initials']:'Pendiente');
}
function cert_editor_pdf_content($p,array $data): void {
    foreach($data['paragraphs'] as $row){
        $p->SetFont('Arial',$row['style'],$row['size']);
        $p->MultiCell(0,max(4.8,$row['size']*.49),cert_master_text($row['text']===''?' ':$row['text']),0,$row['align']);
        $p->Ln(2);
    }
    $p->SetFont('Arial','',11);
}
