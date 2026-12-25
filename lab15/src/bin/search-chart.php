<?php
declare(strict_types=1);
try {
    $data=json_decode(file_get_contents('/work/docs/benchmark-large.json'),true,512,JSON_THROW_ON_ERROR);$rows=$data['measurements'];$groups=[];foreach($rows as $r)$groups[$r['query']][$r['engine']]=$r['mean_ms'];
    $max=max(0.001,max(array_column($rows,'mean_ms')));$height=105+count($groups)*82;$colors=['ILIKE'=>'#64748b','PG FTS'=>'#16816c','OpenSearch'=>'#2866b1'];$esc=fn($s)=>htmlspecialchars((string)$s,ENT_XML1|ENT_QUOTES,'UTF-8');
    $svg='<svg xmlns="http://www.w3.org/2000/svg" width="900" height="'.$height.'" viewBox="0 0 900 '.$height.'"><rect width="900" height="'.$height.'" fill="#fff"/><g font-family="Arial,sans-serif" fill="#263547"><text x="24" y="30" font-size="20" font-weight="bold">Среднее время поиска, мс</text><text x="24" y="50" font-size="13">'.$data['rows'].' записей; пять измерений после прогрева каждого запроса</text>';
    $x=24;foreach($colors as $name=>$color){$svg.='<rect x="'.$x.'" y="65" width="13" height="13" fill="'.$color.'"/><text x="'.($x+19).'" y="76" font-size="12">'.$esc($name).'</text>';$x+=150;}
    $y=100;foreach($groups as $q=>$g){$svg.='<text x="24" y="'.($y+13).'" font-size="13">'.$esc($q).'</text>';foreach($colors as $name=>$color){$v=$g[$name];$width=max(1,$v/$max*510);$svg.='<rect x="230" y="'.$y.'" width="'.$width.'" height="16" fill="'.$color.'"/><text x="'.(236+$width).'" y="'.($y+12).'" font-size="12">'.$esc($v).'</text>';$y+=21;}$y+=19;}
    $svg.='</g></svg>';file_put_contents('/work/images/search-benchmark.svg',$svg);echo 'Chart generated from benchmark-large.json'.PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
