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
        if(preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]|\[\[|\]\]/u',$text)||str_contains($text,'Firmante institucional pendiente de asignación.')||str_contains($text,'Iniciales de control:'))throw new DomainException('El texto contiene marcadores reservados o caracteres no admitidos.');
        $total+=mb_strlen($text);
        if($total>12000)throw new DomainException('El contenido excede 12.000 caracteres.');
        $align=$row['align']??'J';$style=$row['style']??'';$size=$row['size']??11;
        if(!in_array($align,['L','C','R','J'],true)||!in_array($style,['','B','I','U','BI','BU','IU','BIU'],true)||!in_array($size,[10,11,12,14,16],true))throw new DomainException('Formato de párrafo inválido.');
        $item=['text'=>$text,'align'=>$align,'style'=>$style,'size'=>$size];
        $font=$row['font']??'Arial';$spacing=$row['spacing']??'1.15';$indent=$row['indent']??0;$after=$row['after']??2;$page=$row['page']??false;
        if(!in_array($font,['Arial','Times','Courier'],true)||!in_array($spacing,['1','1.15','1.5','2'],true)||!in_array($indent,[0,5,10,15,20],true)||!in_array($after,[0,2,4,6],true)||!is_bool($page))throw new DomainException('Formato de párrafo inválido.');
        foreach(['font'=>$font,'spacing'=>$spacing,'indent'=>$indent,'after'=>$after,'page'=>$page] as $k=>$v)if(array_key_exists($k,$row))$item[$k]=$v;
        if(isset($row['runs'])){
            if(!is_array($row['runs'])||count($row['runs'])>500)throw new DomainException('Formato de texto inválido.');
            $runs=[];$joined='';
            foreach($row['runs'] as $run){
                if(!is_array($run)||!is_string($run['text']??null)||!in_array($run['style']??null,['','B','I','U','BI','BU','IU','BIU'],true))throw new DomainException('Formato de texto inválido.');
                $joined.=$run['text'];$runs[]=['text'=>$run['text'],'style'=>$run['style']];
            }
            if($joined!==$text)throw new DomainException('El formato no coincide con el texto.');
            $item['runs']=$runs;
        }
        $out[]=$item;
    }
    if(!$preview&&$total<20)throw new DomainException('Redacte el contenido de la certificación (mínimo 20 caracteres).');
    $result=['initials'=>$initials,'paragraphs'=>$out];
    if(array_key_exists('control',$data)){
        $v=$data['control'];
        if(!is_string($v)||mb_strlen($v)>80||preg_match('/[\x00-\x1F{}\[\]]/u',$v))throw new DomainException('Número de control inválido.');
        $result['control']=trim($v);
    }
    if(array_key_exists('patronal',$data)){
        $v=$data['patronal'];
        if(!is_string($v)||mb_strlen($v)>80||($v!=='{{patronal}}'&&preg_match('/[\x00-\x1F{}\[\]]/u',$v)))throw new DomainException('Número patronal inválido.');
        $result['patronal']=trim($v)?:'{{patronal}}';
    }
    return $result;
}
function cert_editor_body(string $raw,bool $preview=false): string {
    $data=cert_editor_clean($raw,$preview);
    $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    return '[[EDITOR:'.$json."]]\n\nAtentamente,\n\nFirmante institucional pendiente de asignación.\n\nIniciales de control: ".($data['initials']!==''?$data['initials']:'Pendiente');
}
function cert_editor_pdf_content($p,array $data): void {
    foreach($data['paragraphs'] as $row){
        if(!empty($row['page']))$p->AddPage();
        $p->SetFont($row['font']??'Arial',$row['style'],$row['size']);
        $indent=$row['indent']??0;$p->SetLeftMargin(10+$indent);$p->SetX(10+$indent);
        $height=$row['size']*.35278*(float)($row['spacing']??'1.15');
        if(isset($row['runs'])&&$row['runs'])cert_editor_rich_paragraph($p,$row,$height,195.9-$indent);
        else $p->MultiCell(0,$height,cert_master_text($row['text']===''?' ':$row['text']),0,$row['align']);
        $p->SetLeftMargin(10);$p->SetX(10);$p->Ln($row['after']??2);
    }
    $p->SetFont('Arial','',11);
}

/** Wrap styled tokens using actual PDF font metrics; justify only non-final lines. */
function cert_editor_rich_paragraph($p,array $row,float $h,float $width): void {
    $font=$row['font']??'Arial';$size=$row['size'];$available=$width-2;
    $tokens=[];
    foreach($row['runs'] as $run){
        $p->SetFont($font,$run['style'],$size);
        foreach(preg_split('/(\n|[ \t]+)/u',$run['text'],-1,PREG_SPLIT_DELIM_CAPTURE|PREG_SPLIT_NO_EMPTY) as $word){
            if($word==="\n"){$tokens[]=['text'=>"\n",'style'=>$run['style'],'w'=>0];continue;}
            $word=str_replace("\t",' ',$word);$encoded=cert_master_text($word);
            if($p->GetStringWidth($encoded)>$available){
                foreach(preg_split('//u',$word,-1,PREG_SPLIT_NO_EMPTY) as $ch){$t=cert_master_text($ch);$tokens[]=['text'=>$t,'style'=>$run['style'],'w'=>$p->GetStringWidth($t)];}
            }else $tokens[]=['text'=>$encoded,'style'=>$run['style'],'w'=>$p->GetStringWidth($encoded)];
        }
    }
    $line=[];$sum=0;$left=$p->GetX();
    $flush=function(bool $justify)use($p,$row,$font,$size,$h,$available,$left,&$line,&$sum){
        while($line&&trim($line[count($line)-1]['text'])===''){$last=array_pop($line);$sum-=$last['w'];}
        if($p->GetY()+$h>246){$p->AddPage();}
        $spaces=0;foreach($line as $t)if(trim($t['text'])==='')$spaces++;
        $extra=$row['align']==='J'&&$justify&&$spaces?max(0,($available-$sum)/$spaces):0;
        $offset=$row['align']==='C'?max(0,($available-$sum)/2):($row['align']==='R'?max(0,$available-$sum):0);
        $y=$p->GetY();$x=$left+1+$offset;
        foreach($line as $t){
            $p->SetFont($font,$t['style'],$size);
            // Text uses baseline, unlike Cell; no default internal margin between runs.
            $p->Text($x,$y+$h*.5+$size*.35278*.3,$t['text']);
            $x+=$t['w']+(trim($t['text'])===''?$extra:0);
        }
        $p->SetXY($left,$y+$h);$line=[];$sum=0;
    };
    foreach($tokens as $t){
        if($t['text']==="\n"){$flush(false);continue;}
        if(!$line&&trim($t['text'])==='')continue;
        if($line&&$sum+$t['w']>$available){$flush(true);if(trim($t['text'])==='')continue;}
        $line[]=$t;$sum+=$t['w'];
    }
    $flush(false);
}
