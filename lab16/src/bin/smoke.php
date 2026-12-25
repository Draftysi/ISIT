<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';require __DIR__.'/http-support.php';
use App\Core\{Database,Queue,Search,ClickHouse};
use App\Jobs\Jobs;
$strict=in_array('--strict',$argv,true);
$run=in_array('--run-worker',$argv,true);
$opts=getopt('',['url:','strict','run-worker']);$base=$opts['url']??'http://127.0.0.1:8000';
$checks=0;$fail=0;$skip=0;
function check(string $label,callable $fn):void{
 global $checks,$fail;$checks++;
 try{$message=$fn();if($message===false)throw new RuntimeException('unexpected result');echo "[OK] $label: $message\n";}
 catch(Throwable $e){$fail++;echo "[FAIL] $label: ".$e->getMessage()."\n";}
}
function skipped(string $label,string $why):void{global $skip;$skip++;echo "[SKIP] $label: $why\n";}
function checkDatabase():string{
 $db=Database::getConnection();if((int)$db->query('SELECT 1')->fetchColumn()!==1)throw new RuntimeException('Проверьте PostgreSQL и DB_HOST/DB_PORT');
 $tables=['users','user_profiles','rooms','equipment','room_equipment','bookings','auth_tokens','cache_revisions','notifications','report_requests','demo_results','events','events_outbox','ai_jobs'];
 $present=array_column($db->query("SELECT tablename FROM pg_tables WHERE schemaname='public'")->fetchAll(),'tablename');
 if(array_diff($tables,$present))throw new RuntimeException('Запустите bin/init-db.php');
 return count($tables).' таблиц; SELECT 1';
}
function checkRedis():string{if(!Queue::connection()->ping())throw new RuntimeException('Проверьте Redis');return 'PING → PONG';}
function checkQueue(bool $run):string{
 $id=Jobs::dispatch('demo',['mode'=>'normal']);if(!$id)throw new RuntimeException('Не удалось поставить задачу');
 if($run)labRun([PHP_BINARY,BASE_PATH.'/bin/worker.php','--until-empty'],timeout:30);
 $until=microtime(true)+10;$q=Database::getConnection()->prepare('SELECT count(*) FROM demo_results WHERE job_id=:id');
 do{$q->execute(['id'=>$id]);if((int)$q->fetchColumn()===1)return 'учебная задача выполнена';usleep(100000);}while(microtime(true)<$until);
 throw new RuntimeException('Задача ожидает; запустите воркер или smoke.php --run-worker');
}
function checkApi(string $base):string{
 $a=labHttp('GET','/api/me',base:$base);$token=labLogin(base:$base);$b=labHttp('GET','/api/me',token:$token,base:$base);
 if($a['status']!==401||$b['status']!==200||($b['json']['data']['role']??'')!=='admin')throw new RuntimeException('REST/API login');
 return 'без токена 401, вход 200, роль admin';
}
function checkCache(string $base):string{
 $t=labLogin(base:$base);$url='/api/bookings?limit=5&q='.rawurlencode('smoke-'.bin2hex(random_bytes(3)));$a=labHttp('GET',$url,token:$t,base:$base);$b=labHttp('GET',$url,token:$t,base:$base);
 if($a['status']!==200||$b['status']!==200||($b['headers']['x-cache']??'')!=='HIT'||$a['body']!==$b['body'])throw new RuntimeException('Кеш Redis не работает');
 return ($a['headers']['x-cache']??'?').' → HIT';
}
check('PostgreSQL','checkDatabase');check('Redis','checkRedis');check('REST API и вход',fn()=>checkApi($base));check('Кеш',fn()=>checkCache($base));check('Очередь/воркер',fn()=>checkQueue($run));
check('Журнал',function()use($base){$t=labLogin(base:$base);$r=labHttp('GET','/api/events?type=login&limit=1',token:$t,base:$base);if($r['status']!==200||count($r['json']['data']??[])!==1)throw new RuntimeException('Журнал недоступен');return 'событие login найдено';});
check('AI',function()use($base){$t=labLogin(base:$base);$r=labHttp('POST','/api/bookings/1/ai/summary',[],$t,base:$base);if($r['status']!==200||!is_string($r['json']['text']??null))throw new RuntimeException('AI не ответил');return 'модель '.$r['json']['model'].'; ответ получен';});
if($strict||getenv('SEARCH_ENABLED')==='1')check('OpenSearch',function()use($base){$v=Search::ping();$t=labLogin(base:$base);$r=labHttp('GET','/api/search?q='.rawurlencode('продаж'),token:$t,base:$base);if(($r['headers']['x-search-engine']??'')!=='opensearch'||!in_array(2,array_map('intval',array_column($r['json']['results']??[],'id')),true))throw new RuntimeException('Индекс или поиск недоступны');return $v['version']['number'].'; найдено бронирование №2';});else skipped('OpenSearch','лёгкий профиль; PostgreSQL fallback');
if($strict||getenv('CLICKHOUSE_ENABLED')==='1'){
 check('ClickHouse',function(){
  // Проверяем конкретное последнее событие входа, а не старые данные.
  // В полном профиле events-worker может уже выполнять экспорт.
  $id=(int)Database::getConnection()->query("SELECT max(id) FROM events WHERE type='login'")->fetchColumn();
  if($id<1)throw new RuntimeException('Нет события входа в PostgreSQL');
  $deadline=microtime(true)+45;
  do {
   try { \App\Jobs\EventsExportJob::exportAll('outbox'); }
   catch(Throwable $e) { if($e->getCode()!==409)throw $e; }
   $r=ClickHouse::query("SELECT count() AS n FROM events WHERE id={id:UInt64} AND type='login'",['id'=>$id])[0];
   if((int)$r['n']>0)return 'событие login №'.$id.' выгружено';
   usleep(300000);
  }while(microtime(true)<$deadline);
  throw new RuntimeException('Событие login №'.$id.' не выгружено за 45 секунд');
 });
 check('Grafana',function(){$u=getenv('GRAFANA_URL')?:'http://grafana:3000';$ch=curl_init($u.'/api/datasources/uid/clickhouse16/health');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_USERPWD=>'admin:'.(getenv('GRAFANA_PASSWORD')?:'admin'),CURLOPT_TIMEOUT=>15]);$raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);$data=json_decode((string)$raw,true);if($status!==200||($data['status']??'')!=='OK')throw new RuntimeException('Источник Grafana не готов');return 'datasource health OK';});
}else{skipped('ClickHouse','лёгкий профиль; события в PostgreSQL');skipped('Grafana','лёгкий профиль');}
echo 'Total: '.$checks.'; Passed: '.($checks-$fail)."; Failed: $fail; Skipped: $skip\n";exit($fail?1:0);
