<?php
declare(strict_types=1);
require dirname(__DIR__).'/bin/bootstrap.php';require BASE_PATH.'/bin/http-support.php';
use App\Core\{Database,Queue,ClickHouse,Search};
use App\Jobs\{Jobs,EventsExportJob};
$checks=[];$fail=0;$skips=0;$db=Database::getConnection();
function ck(string $name,string $expected,mixed $actual,bool $ok):void{
 global $checks,$fail;$a=is_string($actual)?$actual:json_encode($actual,JSON_UNESCAPED_UNICODE);
 $checks[]=[$name,$expected,$a,$ok?'PASS':'FAIL'];echo '['.($ok?'PASS':'FAIL')."] $name | expected: $expected | actual: $a\n";if(!$ok)$fail++;
}
function code(string $name,array $r,int $expected):void{ck($name,(string)$expected,$r['status'],$r['status']===$expected);}
function skip(string $name,string $why):void{global $checks,$skips;$skips++;$checks[]=[$name,'optional',$why,'SKIP'];echo "[SKIP] $name: $why\n";}
function req(string $m,string $p,?array $data=null,?string $t=null,array $h=[],string $base='http://127.0.0.1:8000'):array{return labHttp($m,$p,$data,$t,$h,$base);}
function worker(string $queue='default'):void{labRun([PHP_BINARY,BASE_PATH.'/bin/worker.php','--queue='.$queue,'--until-empty'],timeout:90);}
function event(string $request,string $type):?array{global $db;$q=$db->prepare('SELECT id,user_id,type,request_id,details FROM events WHERE request_id=:rid AND type=:type ORDER BY id LIMIT 1');$q->execute(['rid'=>$request,'type'=>$type]);return $q->fetch()?:null;}
function stop($p):void{if(is_resource($p)){proc_terminate($p,15);proc_close($p);}}
try{
 $admin=labLogin();$ivan=labLogin('ivan@example.com');$maria=labLogin('maria@example.com');
 code('Без токена',req('GET','/api/bookings'),401);
 $me=req('GET','/api/me',null,$ivan);code('Пользователь авторизован',$me,200);
 ck('Оптимизация: проверка токена один SQL','X-DB-Queries=1',$me['headers']['x-db-queries']??null,($me['headers']['x-db-queries']??null)==='1');
 ck('Метрика времени ответа','>=0 ms',$me['headers']['x-response-time']??null,preg_match('/^[0-9.]+ ms$/',$me['headers']['x-response-time']??'')===1);
 $tag='Сквозноесовещание '.bin2hex(random_bytes(3));
 $r=req('POST','/api/bookings',['room_id'=>2,'subject'=>$tag,'date'=>'2030-01-15','start_time'=>'10:00','end_time'=>'11:00','participants'=>4],$ivan);code('Создание бронирования',$r,201);$id=(int)$r['json']['data']['id'];$rid=$r['headers']['x-request-id'];$created=event($rid,'booking_created');
 ck('Журнал создания: автор и request_id','user=2, matching request_id',$created,$created&&(int)$created['user_id']===2&&$created['request_id']===$rid);
 $r=req('GET','/api/bookings/'.$id,null,$ivan);$r2=req('GET','/api/bookings/'.$id,null,$ivan);ck('Кеш записи','MISS → HIT',[$r['headers']['x-cache']??null,$r2['headers']['x-cache']??null],($r['headers']['x-cache']??null)==='MISS'&&($r2['headers']['x-cache']??null)==='HIT');
 code('Чужая запись не изменяется',req('PATCH','/api/bookings/'.$id,['status'=>'cancelled'],$maria),403);
 $r=req('PATCH','/api/bookings/'.$id,['status'=>'done'],$ivan);code('Смена статуса',$r,200);$job=$r['headers']['x-job-id']??'';$updateRid=$r['headers']['x-request-id'];$updated=event($updateRid,'booking_updated');
 ck('Смена состояния создаёт фоновую задачу','X-Job-Id, очередь не пуста',[$job,Queue::stats()],$job!==''&&Queue::stats()['queued']>=1);
 ck('Журнал изменения: автор и номер запроса','user=2',$updated,$updated&&(int)$updated['user_id']===2&&$updated['request_id']===$updateRid);
 $before=req('GET','/api/notifications',null,$admin);ck('До воркера уведомления ещё нет','нет job_id',$job,!in_array($job,array_column($before['json']['data'],'job_id'),true));
 worker();$notes=req('GET','/api/notifications',null,$admin);ck('После воркера уведомление получено','одна запись job_id',count(array_filter($notes['json']['data'],fn($n)=>$n['job_id']===$job)),count(array_filter($notes['json']['data'],fn($n)=>$n['job_id']===$job))===1);
 $event=event($updateRid,'job_completed');ck('Событие воркера связано с запросом','same request_id',$event,$event&&(int)$event['user_id']===2);
 $own=req('GET','/api/notifications',null,$ivan);ck('Автор не получает уведомление вместо админа','нет job_id',count($own['json']['data']),!in_array($job,array_column($own['json']['data'],'job_id'),true));
 $card=req('GET','/api/bookings/'.$id,null,$ivan);ck('Кеш инвалидирован после изменения','MISS + done',[$card['headers']['x-cache'],$card['json']['data']['status']],$card['headers']['x-cache']==='MISS'&&$card['json']['data']['status']==='done');
 if(getenv('SEARCH_ENABLED')==='1'){worker('search');$searchEngine='opensearch';}else $searchEngine='postgres';
 $search=req('GET','/api/search?q='.rawurlencode('Сквозноесовещание'),null,$ivan);ck('Поиск новой записи','200 + new ID + '.$searchEngine,[$search['status'],$search['headers']['x-search-engine']??null,array_column($search['json']['results']??[],'id')],$search['status']===200&&($search['headers']['x-search-engine']??null)===$searchEngine&&in_array($id,array_map('intval',array_column($search['json']['results']??[],'id')),true));
 $searchEvent=event($search['headers']['x-request-id'],'search');ck('Поисковый запрос записан в журнал','search event',$searchEvent,$searchEvent!==null);
 if(getenv('CLICKHOUSE_ENABLED')==='1'){
   worker('events');$x=ClickHouse::query('SELECT count() AS n FROM events WHERE id={id:UInt64}',['id'=>(int)$created['id']])[0];
   ck('Событие выгружено в ClickHouse','1',(int)$x['n'],(int)$x['n']===1);
   $q=ClickHouse::query("SELECT type,count() AS n FROM events WHERE type='booking_created' GROUP BY type");
   ck('Аналитический запрос видит событие','n>=1',$q,(int)($q[0]['n']??0)>=1);
 }else{skip('Выгрузка ClickHouse','лёгкий профиль, проверяется в --full');skip('Аналитика ClickHouse','лёгкий профиль');}
 $r=req('POST','/api/bookings/'.$id.'/ai/summary',[],$ivan);code('AI резюме существующей записи',$r,200);ck('Ответ привязан к теме','contains title',$r['json']['text']??'',str_contains($r['json']['text']??'',$tag));
 $r2=req('POST','/api/bookings/'.$id.'/ai/summary',[],$ivan);ck('AI-кеш','HIT',$r2['headers']['x-ai-cache']??null,($r2['headers']['x-ai-cache']??null)==='HIT');
 $r=req('POST','/api/ai/ask',['question'=>'Что со сквозноесовещание?'],$ivan);ck('RAG найдёт собственную запись','source id '.$id,array_column($r['json']['sources']??[],'id'),$r['status']===200&&in_array($id,array_column($r['json']['sources']??[],'id'),true));
 $r=req('POST','/api/rooms/2/ai/summary',[],$ivan);code('Резюме комнаты обычным участником',$r,202);$aiid=(int)$r['json']['id'];code('Защита чужой AI-заявки',req('GET','/api/ai/jobs/'.$aiid,null,$maria),403);worker();$r=req('GET','/api/ai/jobs/'.$aiid,null,$ivan);ck('Воркер AI завершает задачу','done',$r['json']['status']??null,($r['json']['status']??null)==='done'&&is_string($r['json']['result']??null));
 $r=req('POST','/api/reports',[],$ivan);code('CSV-отчёт заказан',$r,202);$report=(int)$r['json']['id'];worker();$r=req('GET','/api/reports/'.$report.'/download',null,$ivan);ck('CSV-отчёт готов','200 + тема в CSV',[$r['status'],str_contains($r['body'],$tag)],$r['status']===200&&str_contains($r['body'],$tag));
 $r=req('GET','/api/rooms/2/bookings?limit=1&offset=0',null,$admin);ck('Постраничный список переговорной','1 запись, total>=2',[$r['headers']['x-total-count']??null,count($r['json']['data']??[])],$r['status']===200&&(int)($r['headers']['x-total-count']??0)>=2&&count($r['json']['data'])===1);
 code('Защита комнаты с бронированиями',req('DELETE','/api/rooms/2',null,$admin),409);
 $before=(int)$db->query('SELECT count(*) FROM bookings')->fetchColumn();$out=labRun([PHP_BINARY,BASE_PATH.'/bin/init-db.php']);$after=(int)$db->query('SELECT count(*) FROM bookings')->fetchColumn();ck('Безопасный повторный init-db','unchanged data',[$before,$after,trim($out)],$before===$after&&str_contains($out,'data untouched'));
 // Отказы отдельных компонентов: отдельные экземпляры сервера; основные контейнеры не останавливаем.
 $p=labStartServer(18061,['REDIS_PORT'=>'1']);
 try{$b='http://127.0.0.1:18061';$t=labLogin('ivan@example.com',$b);$r=req('GET','/api/bookings?limit=5',null,$t,base:$b);ck('Без Redis вход и чтение','200 BYPASS',[$r['status'],$r['headers']['x-cache']??null],$r['status']===200&&($r['headers']['x-cache']??null)==='BYPASS');
 $r=req('PATCH','/api/bookings/'.$id,['status'=>'active'],$t,base:$b);ck('Без Redis изменение не лжёт об очереди','200, no X-Job-Id, unavailable',[$r['status'],$r['headers']['x-job-id']??null,$r['headers']['x-queue-status']??null],$r['status']===200&&!isset($r['headers']['x-job-id'])&&($r['headers']['x-queue-status']??null)==='unavailable');
 code('Без Redis отчёт возвращает 503',req('POST','/api/reports',[],$t,base:$b),503);code('Без Redis AI не расходует бюджет',req('POST','/api/ai/describe',['title'=>'Проверка'], $t,base:$b),502);
 }finally{stop($p);}
 $p=labStartServer(18062,['SEARCH_ENABLED'=>'1','OPENSEARCH_URL'=>'http://127.0.0.1:1']);
 try{$b='http://127.0.0.1:18062';$t=labLogin('ivan@example.com',$b);$r=req('GET','/api/search?q='.rawurlencode('Сквозноесовещание'),null,$t,base:$b);
 ck('При отказе OpenSearch поиск PostgreSQL','200 postgres',[ $r['status'],$r['headers']['x-search-engine']??null ],$r['status']===200&&($r['headers']['x-search-engine']??null)==='postgres'&&in_array($id,array_map('intval',array_column($r['json']['results']??[],'id')),true));}finally{stop($p);}
 $p=labStartServer(18063,['DB_PORT'=>'1']);
 try{$r=req('POST','/api/login',['email'=>'anna@example.com','password'=>'123456'],base:'http://127.0.0.1:18063');ck('При отказе PostgreSQL честный 503','503 safe message',[$r['status'],$r['json']['error']??null],$r['status']===503&&str_contains($r['json']['error']??'','недоступны'));}finally{stop($p);}
 $p=labStartServer(18064,['CLICKHOUSE_ENABLED'=>'1','CLICKHOUSE_URL'=>'http://127.0.0.1:1']);
 try{$b='http://127.0.0.1:18064';$t=labLogin('ivan@example.com',$b);$r=req('PATCH','/api/bookings/'.$id,['subject'=>$tag.' уточнено'],$t,base:$b);$ev=event($r['headers']['x-request-id'],'booking_updated');$q=$db->prepare('SELECT count(*) FROM events_outbox WHERE event_id=:event');$q->execute(['event'=>$ev['id']]);$pending=(int)$q->fetchColumn();ck('Отказ ClickHouse сохраняет событие в PG/outbox','200 + pending',[$r['status'],$ev['id'],$pending],$r['status']===200&&$ev!==null&&$pending===1);$out=labRun([PHP_BINARY,BASE_PATH.'/bin/worker.php','--queue=events','--until-empty'],['CLICKHOUSE_ENABLED'=>'1','CLICKHOUSE_URL'=>'http://127.0.0.1:1'],30);ck('Воркер при отказе ClickHouse не падает','exit 0; delayed export',trim($out),str_contains($out,'DONE')||str_contains($out,'Worker stopped'));
 }finally{stop($p);}
 // Собственные сценарии: пагинация и запрет удаления уже выше; ещё три проверки.
 $r=req('POST','/api/bookings/'.$id.'/ai/classify',[],$ivan);$old=$r['json']['priority']??null;$after=req('GET','/api/bookings/'.$id,null,$ivan);ck('Классификация остаётся советом','priority + исходный статус',[$old,$after['json']['data']['status']??null],in_array($old,['low','medium','high'],true)&&($after['json']['data']['status']??null)==='active');
 $r=req('GET','/api/search?q='.rawurlencode('небывалыйуникальныйтермин987654'),null,$ivan);ck('Нет совпадений','200 empty results',[$r['status'],$r['json']['total']??null],$r['status']===200&&(int)($r['json']['total']??-1)===0);
 $r=req('POST','/api/rooms',['room_number'=>'N161','capacity'=>6,'location'=>'Тест N+1','equipment'=>'Проектор,Экран,Микрофон,Камера,Доска,Динамик,Монитор,Стойка,Колонки,Пульт'],$admin);
 ck('Пакетное оборудование N+1','201, <=12 SQL',[$r['status'],$r['headers']['x-db-queries']??null],$r['status']===201&&(int)($r['headers']['x-db-queries']??999)<=12);
 $indexes=array_column($db->query("SELECT indexname FROM pg_indexes WHERE schemaname='public'")->fetchAll(),'indexname');
 $needed=['idx_bookings_subject_trgm','idx_bookings_starts_id','idx_bookings_room_id','idx_auth_tokens_expires','idx_report_requests_user','idx_auth_tokens_user','idx_ai_jobs_user'];
 ck('Индексы в действительной схеме','all 7 present',array_intersect($needed,$indexes),count(array_diff($needed,$indexes))===0);
}catch(Throwable $e){ck('Выполнение сценария','без исключений',get_class($e).': '.$e->getMessage(),false);}
$pass=count($checks)-$fail-$skips;
$md="# Сквозные проверки\n\n| Проверка | Ожидается | Фактически | Итог |\n|---|---|---|---|\n";
foreach($checks as $row)$md.='| '.implode(' | ',array_map(fn($v)=>str_replace(["|","\n","\r"],['\\|',' ',''],$v),$row))." |\n";
file_put_contents(dirname(BASE_PATH).'/docs/e2e-results.md',$md);
echo 'Total: '.($pass+$fail)."; Passed: $pass; Failed: $fail; Skipped: $skips\n";exit($fail?1:0);
