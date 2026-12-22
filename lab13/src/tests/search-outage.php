<?php
declare(strict_types=1);
require __DIR__.'/async-support.php';
try {
    $token=signIn('anna@example.com');$r=api('GET','/api/search?q='.rawurlencode('Встреча'),null,$token);$a=$r['data'];
    if($r['code']!==200||$r['engine']!=='postgres'||($a['engine']??'')!=='postgres'||!in_array(2,array_column($a['results']??[],'id'),true))throw new RuntimeException('Fallback failed');
    $elapsed=(float)$r['ms']; $serverMs=(float)($a['took_ms']??INF);
    if(!is_finite($elapsed)||!is_finite($serverMs)||$elapsed>2500||$serverMs>2500)throw new RuntimeException('Fallback too slow: HTTP '.round($elapsed,3).' ms; server '.$serverMs.' ms (limit 2500 ms)');
    echo '[PASS] Real OpenSearch outage: HTTP '.$r['code'].', X-Search-Engine: '.$r['engine'].', total='.$a['total'].', took_ms='.$a['took_ms'].', HTTP wall time_ms='.round($elapsed,3).', limit_ms=2500'.PHP_EOL;
    $r=api('PATCH','/api/bookings/2',['subject'=>'Встреча отдела продаж уточнена'],$token);if($r['code']!==200||$r['index_status']!=='queued')throw new RuntimeException('CRUD while OpenSearch offline failed');
    echo '[PASS] PostgreSQL write while OpenSearch offline: HTTP 200, search job queued'.PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
