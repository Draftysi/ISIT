<?php
declare(strict_types=1);
function stats(array $times):array {
    if(!$times)throw new InvalidArgumentException('No timings');
    sort($times,SORT_NUMERIC);$n=count($times);
    return ['avg'=>round(array_sum($times)/$n,3),'p95'=>round($times[max(0,(int)ceil(.95*$n)-1)],3),'max'=>round($times[$n-1],3)];
}
function measureApi(string $base,int $n):array {
    $t=labLogin(base:$base);
    $scenarios=[
      'me'=> '/api/me',
      'search'=> '/api/bookings?q='.rawurlencode('кварц').'&limit=50',
      'room_list'=> '/api/bookings?room_id=1',
      'report'=> '/api/reports/summary',
    ];
    $result=[];
    foreach($scenarios as $name=>$path){
        $times=[];$server=[];$bytes=[];$queries=[];$rows=[];
        for($i=0;$i<$n;$i++){
            $r=labHttp('GET',$path,token:$t,extra:['X-Cache-Mode: off'],base:$base);
            if($r['status']!==200)throw new RuntimeException("Profile $name HTTP ".$r['status']);
            $times[]=$r['ms'];$server[]=(float)($r['headers']['x-response-time']??0);$bytes[]=$r['bytes'];$queries[]=(int)($r['headers']['x-db-queries']??-1);$rows[]=count($r['json']['data']??[]);
            unset($r);
        }
        $result[$name]=stats($times)+['server_avg_ms'=>round(array_sum($server)/$n,3),'sql_avg'=>array_sum($queries)/$n,'bytes_avg'=>round(array_sum($bytes)/$n,1),'rows'=>$rows[0]];
    }
    // N+1: same 10 equipment entries, unique room name per run; count actual HTTP SQL.
    $name='P'.bin2hex(random_bytes(3));$equip=implode(',',array_map(fn($i)=>'Учебное оборудование '.$i,range(1,10)));
    $r=labHttp('POST','/api/rooms',['room_number'=>$name,'capacity'=>12,'location'=>'Тест профиля','equipment'=>$equip],$t,base:$base);
    if($r['status']!==201)throw new RuntimeException('Profile create room: '.$r['status'].' '.$r['body']);
    $result['equipment_insert']=['sql_avg'=>(int)($r['headers']['x-db-queries']??-1),'avg'=>round($r['ms'],3),'p95'=>round($r['ms'],3),'max'=>round($r['ms'],3),'bytes_avg'=>$r['bytes'],'rows'=>10,'server_avg_ms'=>(float)($r['headers']['x-response-time']??0)];
    labHttp('DELETE','/api/rooms/'.$r['json']['data']['id'],token:$t,base:$base);
    return $result;
}
function printApi(array $result):void{
 printf("%-22s %10s %10s %10s %10s %12s %10s\n","Scenario","avg ms","p95 ms","max ms","SQL","bytes","rows");
 foreach($result as $name=>$r)printf("%-22s %10.3f %10.3f %10.3f %10.1f %12.1f %10d\n",$name,$r['avg'],$r['p95'],$r['max'],$r['sql_avg'],$r['bytes_avg'],$r['rows']);
}
function explainQueries():array{
    $db=\App\Core\Database::getConnection();
    $queries=[
        'subject_contains'=>"SELECT id FROM bookings WHERE subject ILIKE '%кварц%' ORDER BY id LIMIT 50",
        'date_order'=>"SELECT id FROM bookings ORDER BY starts_at,id LIMIT 50",
        'room_order'=>"SELECT id FROM bookings WHERE room_id=1 ORDER BY id LIMIT 50",
        'expired_tokens'=>"SELECT token_hash FROM auth_tokens WHERE expires_at < now()",
        'auth_user_fk'=>"SELECT token_hash FROM auth_tokens WHERE user_id=500",
        'report_user_fk'=>"SELECT id FROM report_requests WHERE user_id=500",
        'ai_user_fk'=>"SELECT id FROM ai_jobs WHERE user_id=500",
        'room_exists'=>"SELECT EXISTS(SELECT 1 FROM bookings WHERE room_id=1)",
        'room_all_old'=>"SELECT id,subject,starts_at,ends_at,participants,status FROM bookings WHERE room_id=1 ORDER BY starts_at",
    ];
    $out=[];
    foreach($queries as $name=>$sql){
        $plan=$db->query('EXPLAIN (ANALYZE, BUFFERS, FORMAT TEXT) '.$sql)->fetchAll(PDO::FETCH_COLUMN);
        $text=implode("\n",$plan);preg_match('/Execution Time: ([0-9.]+) ms/',$text,$m);$out[$name]=['ms'=>(float)($m[1]??0),'plan'=>$text];
        echo "\n--- $name ---\n$text\n";
    }
    return $out;
}
