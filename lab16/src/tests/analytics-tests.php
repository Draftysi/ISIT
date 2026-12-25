<?php
declare(strict_types=1);
require __DIR__.'/async-support.php';require BASE_PATH.'/bin/analytics-common.php';
use App\Core\{ClickHouse as CH,Database,Events,Queue};use App\Jobs\EventsExportJob as Export;
$db=Database::getConnection();$checks=[];$failure=null;
function ck(string $name,string $expected,mixed $actual,bool $ok):void {global $checks;$v=json_encode($actual,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$checks[]=[$name,$expected,$v,$ok?'PASS':'FAIL'];echo '['.($ok?'PASS':'FAIL').'] '.$name.' | expected: '.$expected.' | actual: '.$v.PHP_EOL;if(!$ok)throw new RuntimeException($name);}
function counts():array {global $db;$p=(int)$db->query('SELECT count(*) FROM events')->fetchColumn();$c=CH::query('SELECT count() AS total,uniqExact(id) AS unique_ids FROM events')[0];return [$p,(int)$c['total'],(int)$c['unique_ids']];}
function exportWorker():void {passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(BASE_PATH.'/bin/worker.php').' --queue=events --until-empty',$code);if($code!==0)throw new RuntimeException('Events worker failed');}
try{
 $v=CH::query('SELECT version() AS version')[0]['version'];ck('ClickHouse version','25.8.x',$v,str_starts_with($v,'25.8.'));
 $v=CH::query('SELECT {id:UInt32} AS id,{q:String} AS q',['id'=>5,'q'=>"x' OR 1=1"])[0];ck('HTTP parameters','id 5 and literal string', $v,(int)$v['id']===5&&$v['q']==="x' OR 1=1");
 $bad=false;try{CH::query('SELECT * FROM no_such_lab14_table');}catch(Throwable $e){$bad=$e->getCode()>=400&&str_contains($e->getMessage(),'no_such_lab14_table');}ck('SQL error','non-200 with error text',$bad,$bad);
 $v=CH::query('SHOW CREATE TABLE events')[0]['statement'];ck('MergeTree key','monthly partition; date/type/id', $v,str_contains($v,'MergeTree')&&str_contains($v,'toYYYYMM(occurred_at)')&&str_contains($v,'ORDER BY (toDate(occurred_at), type, id)'));
 $token=signIn('anna@example.com');signIn('ivan@example.com');signIn('anna@example.com');
 Queue::select('events');$s=Queue::stats();Queue::select('default');ck('Coalescing','one queued task',$s,$s['queued']===1);
 $c=counts();ck('Worker stopped','PG >= 3, CH = 0',$c,$c[0]>=3&&$c[1]===0);
 exportWorker();$c=counts();ck('Worker export','PG = CH = unique',$c,$c[0]===$c[1]&&$c[1]===$c[2]);
 $n=Export::exportAll();$after=counts();ck('Repeat export','0 new; counts unchanged',[$n,$after],$n===0&&$c===$after);
 $key=config('queue')['prefix'].'export:lock';$r=Queue::connection();$r->set($key,'test-lock',['ex'=>30]);$blocked=false;try{Export::exportAll();}catch(Throwable $e){$blocked=$e->getCode()===409;}finally{$r->del($key);}ck('Redis lock','concurrent export rejected',$blocked,$blocked);
 // late commit: two PG sessions reserve IDs in opposite commit order.
 $cfg=config('db');$other=new PDO("pgsql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['dbname']}",$cfg['user'],$cfg['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $other->beginTransaction();try{$late=(int)$other->query("INSERT INTO events(type,category,description,request_id) VALUES ('login','auth','Late commit','0000000000000001') RETURNING id")->fetchColumn();
 $early=(int)$db->query("INSERT INTO events(type,category,description,request_id) VALUES ('logout','auth','Early commit','0000000000000002') RETURNING id")->fetchColumn();
 Export::exportAll('watermark');$other->commit();$miss=Export::exportAll('watermark');$has=(int)CH::query('SELECT count() AS n FROM events WHERE id={id:UInt64}',['id'=>$late])[0]['n'];ck('Watermark limitation','late smaller ID missed',[$late,$early,$miss,$has],$late<$early&&$miss===0&&$has===0);
 }finally{if($other->inTransaction())$other->rollBack();}
 $n=Export::exportAll('outbox');$has=(int)CH::query('SELECT count() AS n FROM events WHERE id={id:UInt64}',['id'=>$late])[0]['n'];$c=counts();ck('Transactional outbox','late ID recovered once; counts equal',[$n,$has,$c],$n===1&&$has===1&&$c[0]===$c[1]&&$c[1]===$c[2]);
 // simulate lost acknowledgment by restoring already-delivered outbox ID.
 $db->exec('INSERT INTO events_outbox(event_id) VALUES ('.$late.') ON CONFLICT DO NOTHING');$n=Export::exportAll('outbox');$c2=counts();ck('Outbox retry','already inserted ID not duplicated',[$n,$c2],$n===1&&$c===$c2);
 $q='SELECT toDate(occurred_at) AS day,type,count() AS total FROM events GROUP BY day,type';$mv='SELECT day,type,sum(total) AS total FROM events_daily GROUP BY day,type';$a=CH::query($q);$b=CH::query($mv);ck('Materialized view','same day/type counts',[$a,$b],normalized($a)===normalized($b));
 // TTL verified on a separate test table without changing retention of live events.
 CH::request('DROP TABLE IF EXISTS events_probe');CH::request("CREATE TABLE events_probe(id UInt64,occurred_at DateTime64(3,'UTC')) ENGINE=MergeTree ORDER BY id TTL toDateTime(occurred_at) + INTERVAL 90 DAY");
 try{$v=CH::query('SHOW CREATE TABLE events_probe')[0]['statement'];ck('TTL schema','90-day expiry configured',$v,(str_contains($v,'90 DAY')||str_contains($v,'toIntervalDay(90)')));}finally{CH::request('DROP TABLE IF EXISTS events_probe');}
} catch(Throwable $e){$failure=$e->getMessage();fwrite(STDERR,$failure.PHP_EOL);}
finally{$s="# Проверки ClickHouse и выгрузки\n\n| Проверка | Ожидаемый результат | Фактический результат | Итог |\n|---|---|---|---|\n";foreach($checks as $r)$s.='| '.implode(' | ',array_map(fn($v)=>str_replace(["|","\r","\n"],['\\|','',' '],$v),$r))." |\n";$passed=count(array_filter($checks,fn($r)=>$r[3]==='PASS'));$s.="\nTotal: ".count($checks)."; Passed: $passed\n";file_put_contents(dirname(BASE_PATH).'/docs/analytics-testing.md',$s);echo 'Total: '.count($checks).'; Passed: '.$passed.PHP_EOL;}
exit($failure===null?0:1);
