<?php
declare(strict_types=1);
// Два JSON-файла измерений -> таблицы, диаграмма SVG, числовой вывод и блок README.
if ($argc!==5) {fwrite(STDERR,"Usage: php bin/render-report.php run1.json run2.json docs/benchmark.md images/benchmark.svg\n");exit(2);}
[$script,$file1,$file2,$doc,$svg]=$argv;
$a=json_decode(file_get_contents($file1),true,512,JSON_THROW_ON_ERROR);
$b=json_decode(file_get_contents($file2),true,512,JSON_THROW_ON_ERROR);
foreach(['records','n','c','d','workers','php','os'] as $k) if($a[$k]!==$b[$k]) throw new RuntimeException("Different conditions: $k");
if(count($a['rows'])<5||count($a['rows'])!==count($b['rows']))throw new RuntimeException('Invalid scenarios');
$fmt=fn($n)=>number_format((float)$n,2,'.','');
$table="| Сценарий | Запуск | Без кеша, среднее, мс | p95, мс | MISS, мс | HIT, среднее, мс | p95 HIT, мс | RPS без | RPS с | Ускорение |\n|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|\n";
$avg=[];
foreach($a['rows'] as $i=>$x){
    $y=$b['rows'][$i];if($x['path']!==$y['path'])throw new RuntimeException('Scenario mismatch');
    foreach([$x,$y] as $j=>$row){
        if($row['first']!=='MISS'||$row['hits']!==$row['warm_count'])throw new RuntimeException('Incomplete cache checks');
        $table.='| '.$row['name'].' | '.($j+1).' | '.implode(' | ',array_map($fmt,[$row['plain_avg'],$row['plain_p95'],$row['cold'],$row['warm_avg'],$row['warm_p95'],$row['rps_plain'],$row['rps_cached'],$row['speedup']]))." |\n";
    }
    $plain=($x['plain_avg']+$y['plain_avg'])/2;$warm=($x['warm_avg']+$y['warm_avg'])/2;
    $avg[]=['name'=>$x['name'],'path'=>$x['path'],'plain'=>$plain,'warm'=>$warm,'speed'=>$plain/max(0.001,$warm), 'rps0'=>($x['rps_plain']+$y['rps_plain'])/2,'rps1'=>($x['rps_cached']+$y['rps_cached'])/2];
}
$summary="| Сценарий | Без кеша, мс | С тёплым кешем, мс | Ускорение |\n|---|---:|---:|---:|\n";
foreach($avg as $v)$summary.='| '.$v['name'].' | '.$fmt($v['plain']).' | '.$fmt($v['warm']).' | '.$fmt($v['speed'])."× |\n";
$sorted=$avg;usort($sorted,fn($x,$y)=>$y['speed']<=>$x['speed']);$best=$sorted[0];$worst=$sorted[count($sorted)-1];
$largest='Наибольшее измеренное отношение времени без кеша к времени с кешем: '.$best['name'].' — '.$fmt($best['speed']).'× ('.$fmt($best['plain']).' → '.$fmt($best['warm']).' мс). Наименьшее: '.$worst['name'].' — '.$fmt($worst['speed']).'× ('.$fmt($worst['plain']).' → '.$fmt($worst['warm']).' мс).';
$predicted=($best['name']==='Поиск по теме'||$best['name']==='Сводный отчёт'||$best['name']==='Поиск по названию'||$best['name']==='Отчёт по проектам')?'Прогноз о выигрыше тяжёлого поиска или отчёта подтвердился по наибольшему ускорению.':'Наибольший выигрыш получен не в ожидавшемся тяжёлом поиске или отчёте; результат зависит от планов запросов, объёма ответа и накладных расходов.';
$slow=array_filter($avg,fn($v)=>$v['speed']<1);$slowText=$slow?'В этих сценариях кеш оказался медленнее: '.implode(', ',array_column($slow,'name')).'.':'Во всех измеренных сценариях среднее тёплое время не превысило среднее время без кеша.';
$conditions="Записей в основной таблице: {$a['records']}; N={$a['n']} последовательных запросов на режим; C={$a['c']} параллельных запросов; D={$a['d']} с при измерении RPS; PHP {$a['php']}; ОС {$a['os']}; PHP_CLI_SERVER_WORKERS={$a['workers']}. Запуски: {$a['time']}, {$b['time']}.";
$hardware=is_file(dirname($doc).'/environment.txt')?trim(file_get_contents(dirname($doc).'/environment.txt')):'Аппаратные параметры не записаны.';
$legend="В каждом сценарии: 3 прогревочных запроса без кеша, N запросов с X-Cache-Mode: off, очистка ключей приложения, первый MISS и N−1 HIT. Среднее и p95 тёплого кеша не включают первый запрос. p95 — элемент с рангом ceil(0,95·N) упорядоченных времён. RPS = число успешно завершённых запросов / фактическое время с завершением последних запросов; HTTP-ошибки прерывают измерение. Два запуска проведены с одинаковыми параметрами. В сводной таблице использовано среднее двух средних, а p95 сохранён отдельно по каждому запуску. SQL-данные неизменны между запусками; кеш очищается перед каждым сценарием.";
$analysis="$largest\n\n$predicted $slowText\n\nПервый запрос MISS дополнительно читает PostgreSQL и записывает Redis, поэтому не равен тёплому HIT. Карточка по первичному ключу и маленький справочник имеют небольшой объём работы в базе; сетевой обмен с Redis, JSON, проверка токена и запуск PHP ограничивают выигрыш. В отчёте и поиске кеш позволяет повторно не выполнять агрегацию или поиск и COUNT. При изменениях каждую секунду доля HIT снижается: частая инвалидация приводит к повторной загрузке. Кеш не нужен для редко читаемых или очень дешёвых запросов и данных, которым нельзя позволить устаревать. RPS зависит от числа рабочих процессов и ресурсов, поэтому измеряется отдельно от времени одного запроса.\n\nКеш эффективен не универсально: вывод делается по наблюдаемым числам, а не по самому наличию Redis.";
$text="# Сравнение производительности\n\n## Условия и методика\n\n$conditions\n\n```text\n$hardware\n```\n\n$legend\n\n## Фактические результаты двух запусков\n\n$table\n## Сводка\n\n$summary\n![Диаграмма сравнения](../images/".basename($svg).")\n\n## Анализ и вывод\n\n$analysis\n";
file_put_contents($doc,$text);
// Столбчатая диаграмма, шкала времени линейная, подписи фактических значений.
$max=max(array_merge(array_column($avg,'plain'),array_column($avg,'warm')));$max=max($max,0.01)*1.12;$W=1120;$H=470;$L=82;$T=55;$bottom=345;$plotW=$W-$L-35;$plotH=$bottom-$T;$step=$plotW/count($avg);
$e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_XML1,'UTF-8');
$s="<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"$W\" height=\"$H\" viewBox=\"0 0 $W $H\"><rect width=\"100%\" height=\"100%\" fill=\"#fff\"/><g font-family=\"Arial,sans-serif\" fill=\"#182536\"><text x=\"24\" y=\"30\" font-size=\"21\" font-weight=\"bold\">Среднее время ответа, мс (два запуска)</text>";
for($i=0;$i<=5;$i++){ $v=$max*$i/5;$y=$bottom-$plotH*$i/5;$s.="<line x1=\"$L\" y1=\"$y\" x2=\"".($W-35)."\" y2=\"$y\" stroke=\"#dce4ec\"/><text x=\"".($L-8)."\" y=\"".($y+4)."\" text-anchor=\"end\" font-size=\"12\">".$fmt($v)."</text>"; }
foreach($avg as $i=>$v){$mid=$L+($i+0.5)*$step;$bw=min(44,$step/3);foreach(['plain'=>'#4877a6','warm'=>'#dc754a'] as $k=>$color){$x=$k==='plain'?$mid-$bw-3:$mid+3;$h=$plotH*$v[$k]/$max;$y=$bottom-$h;$s.="<rect x=\"$x\" y=\"$y\" width=\"$bw\" height=\"$h\" fill=\"$color\"/><text x=\"".($x+$bw/2)."\" y=\"".($y-5)."\" text-anchor=\"middle\" font-size=\"11\">".$fmt($v[$k])."</text>";}$s.="<text x=\"$mid\" y=\"".($bottom+19)."\" font-size=\"13\" text-anchor=\"middle\" font-weight=\"bold\">".($i+1)."</text>";}
$s.='<rect x="82" y="390" width="17" height="12" fill="#4877a6"/><text x="106" y="401" font-size="13">Без кеша</text><rect x="208" y="390" width="17" height="12" fill="#dc754a"/><text x="232" y="401" font-size="13">Тёплый кеш</text>';
foreach($avg as $i=>$v){$col=$i%3;$row=intdiv($i,3);$s.='<text x="'.(82+$col*340).'" y="'.(422+$row*15).'" font-size="12">'.($i+1).'. '.$e($v['name']).'</text>';}$s.='</g></svg>';
file_put_contents($svg,$s);
if(basename($doc)==='benchmark.md'){
 $readme=dirname($doc).'/../README.md';if(is_file($readme)){
  $body=file_get_contents($readme);$block="<!-- BENCHMARK_START -->\n\n$conditions\n\n$summary\n![Сравнение времени ответа](images/benchmark.svg)\n\n$largest\n\n<!-- BENCHMARK_END -->";
  $body=preg_replace('/<!-- BENCHMARK_START -->.*?<!-- BENCHMARK_END -->/s',$block,$body);file_put_contents($readme,$body);
 }
}
echo "Report: $doc; chart: $svg\n";
