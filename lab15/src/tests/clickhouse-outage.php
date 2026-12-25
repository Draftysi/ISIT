<?php
declare(strict_types=1);
require __DIR__.'/async-support.php';
use App\Core\{ClickHouse as CH,Database,Queue};
use App\Jobs\EventsExportJob as Export;
if(in_array('--recover',$argv,true)){
 $n=Export::exportAll();$p=(int)Database::getConnection()->query('SELECT count(*) FROM events')->fetchColumn();$c=CH::query('SELECT count() AS n,uniqExact(id) AS u FROM events')[0];
 Queue::select('events');$s=Queue::stats();if($p!==(int)$c['n']||(int)$c['n']!==(int)$c['u']||$s['dead']!==0)throw new RuntimeException('Recovery mismatch');echo "[PASS] Recovery: exported $n; PG=$p CH={$c['n']} unique={$c['u']}; dead=0\n";exit;
}
$begin=hrtime(true);$code=0;try{CH::query('SELECT 1');}catch(Throwable $e){$code=$e->getCode();}if($code!==503)throw new RuntimeException('Expected 503');printf("[PASS] ClickHouse unavailable: 503, %.3f ms\n",(hrtime(true)-$begin)/1e6);
$db=Database::getConnection();$before=(int)$db->query('SELECT count(*) FROM events')->fetchColumn();$r=api('POST','/api/login',['email'=>'anna@example.com','password'=>'123456']);$after=(int)$db->query('SELECT count(*) FROM events')->fetchColumn();if($r['code']!==200||$after!==$before+1)throw new RuntimeException('Login or PG journal failed');echo "[PASS] Application works: HTTP 200; PG events $before -> $after\n";
passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(BASE_PATH.'/bin/worker.php').' --queue=events --until-empty',$exit);Queue::select('events');$s=Queue::stats();if($exit!==0||$s['dead']!==0||$s['queued']!==0)throw new RuntimeException('Outage went to dead');echo '[PASS] Export deferred; queue empty, dead=0; PG kept the event'.PHP_EOL;
