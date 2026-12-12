<?php
declare(strict_types=1);
require dirname(__DIR__).'/tests/async-support.php';
use App\Core\Database;
use App\Core\Queue;
$dir='/work/docs';$n=5;$worker=null;
foreach($argv as $arg) if(str_starts_with($arg,'--n='))$n=max(1,min(30,(int)substr($arg,4)));
$results=[];
try {
    $token=signIn('ivan@example.com');$worker=startWorker($dir.'/worker-benchmark.txt');
    waitFor(fn()=>str_contains((string)@file_get_contents($dir.'/worker-benchmark.txt'),'Возвращено'),10);
    $status='active';
    foreach(['sync','async'] as $mode) for($i=0;$i<$n;$i++){
        $status=$status==='active'?'done':'active';
        $start=hrtime(true);$r=api('PATCH','/api/bookings/2',['status'=>$status],$token,$mode==='sync');
        if($r['code']!==200||!$r['job'])throw new RuntimeException('Notification request failed');
        $q=Database::getConnection()->prepare('SELECT count(*) FROM notifications WHERE job_id=:id');
        waitFor(function()use($q,$r){$q->execute(['id'=>$r['job']]);return (int)$q->fetchColumn()>0;});
        $results[]=['Уведомление',$mode,$i+1,round($r['ms'],2),round((hrtime(true)-$start)/1e6,2)];
    }
    foreach(['sync','async'] as $mode)for($i=0;$i<$n;$i++){
        $start=hrtime(true);$r=api('POST','/api/reports',[],$token,$mode==='sync');
        if($r['code']!==202||!$r['location'])throw new RuntimeException('Report request failed');
        waitFor(function()use($r,$token){$v=api('GET',$r['location'],null,$token);if(($v['data']['status']??'')==='failed')throw new RuntimeException('Report failed');return ($v['data']['status']??'')==='done';});
        $results[]=['CSV-отчёт',$mode,$i+1,round($r['ms'],2),round((hrtime(true)-$start)/1e6,2)];
    }
    proc_terminate($worker,15);if(finishWorker($worker,15)!==0)throw new RuntimeException('Worker exit');$worker=null;
    $md="# Сравнение синхронной и асинхронной обработки\n\nДата: ".gmdate(DATE_ATOM).". PHP ".PHP_VERSION.". PostgreSQL 16, Redis 7, Docker. По $n запросов на режим; уведомление имитирует задержку внешней доставки 2 с. CSV формируется по пяти исходным бронированиям. Время готовности измеряется от начала HTTP-запроса до обнаружения результата (опрос каждые 100 мс). Запросы последовательные, воркер один.\n\n| Операция | Режим | № | Ответ, мс | Готовность, мс |\n|---|---|---:|---:|---:|\n";
    foreach($results as $r)$md.='| '.implode(' | ',$r)." |\n";
    $md.="\n## Средние значения\n\n| Операция | Режим | Ответ, мс | Готовность, мс |\n|---|---|---:|---:|\n";
    $summary=[];
    foreach(['Уведомление','CSV-отчёт'] as $op)foreach(['sync','async']as $mode){$set=array_values(array_filter($results,fn($r)=>$r[0]===$op&&$r[1]===$mode));$a=array_sum(array_column($set,3))/count($set);$b=array_sum(array_column($set,4))/count($set);$summary[]=[$op,$mode,$a,$b];$md.=sprintf("| %s | %s | %.2f | %.2f |\n",$op,$mode,$a,$b);}
    $md.="\n![Время ответа и готовности](../images/benchmark.svg)\n\n## Анализ\n\n";
    foreach([0,2]as $i){$s=$summary[$i];$a=$summary[$i+1];$md.=sprintf("%s: средний HTTP-ответ sync %.2f мс, async %.2f мс; отношение %.2f×. Время готовности %.2f и %.2f мс соответственно.\n\n",$s[0],$s[2],$a[2],$s[2]/max($a[2],0.001),$s[3],$a[3]);}
    $md.="Очередь отделяет ожидание результата от HTTP-ответа, но не ускоряет сам обработчик. Для небольшого CSV выигрыш может быть малым или отрицательным. Асинхронность требует воркера, опроса статуса, обработки ошибок, повторов и мониторинга.\n";
    file_put_contents($dir.'/benchmark.md',$md);file_put_contents($dir.'/benchmark.json',json_encode($results,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    $max=max(array_column($summary,3));$max=max($max,max(array_column($summary,2)),1);
    $svg='<svg xmlns="http://www.w3.org/2000/svg" width="900" height="350" viewBox="0 0 900 350"><rect width="900" height="350" fill="white"/><g font-family="Arial,sans-serif" fill="#243447" font-size="15"><text x="24" y="28" font-size="20">Среднее время, мс</text><text x="24" y="53">Синий — HTTP-ответ; серый — готовность результата</text>';
    foreach($summary as $i=>$s){$y=78+$i*65;$svg.='<text x="24" y="'.($y+18).'">'.$s[0].' / '.$s[1].'</text>';foreach([2,3]as $j){$h=$y+($j-2)*22;$w=round(520*$s[$j]/$max,2);$svg.='<rect x="240" y="'.$h.'" width="'.$w.'" height="16" fill="'.($j===2?'#287eb5':'#8291a2').'"/><text x="'.(247+$w).'" y="'.($h+13).'">'.number_format($s[$j],2,'.','').'</text>';}}
    file_put_contents('/work/images/benchmark.svg',$svg.'</g></svg>');echo $md;
}finally{if(is_resource($worker)){proc_terminate($worker,9);proc_close($worker);}}
