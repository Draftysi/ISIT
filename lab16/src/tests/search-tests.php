<?php
declare(strict_types=1);
require __DIR__.'/async-support.php';
use App\Core\{Search,Database,Queue};
use App\Jobs\SearchIndexJob;
$rows=[];$failure=null;
function test(string $n,string $expected,mixed $actual,bool $ok):void {
    global $rows;$a=is_string($actual)?$actual:json_encode($actual,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);$rows[]=[$n,$expected,$a,$ok?'PASS':'FAIL'];echo '['.($ok?'PASS':'FAIL').'] '.$n.' | expected: '.$expected.' | actual: '.$a.PHP_EOL;if(!$ok)throw new RuntimeException('Test failed: '.$n);
}
function findSearch(string $q,string $token,string $extra='',array $headers=[]):array {return api('GET','/api/search?q='.rawurlencode($q).$extra,null,$token,false,$headers);}
function ids(array $r):array{return array_map('intval',array_column($r['data']['results']??[],'id'));}
function drainSearch():void {
    $p=proc_open([PHP_BINARY,BASE_PATH.'/bin/worker.php','--queue=search','--until-empty'],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,BASE_PATH);
    if(!is_resource($p))throw new RuntimeException('Cannot start search worker');$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);echo $out.$err;file_put_contents(dirname(BASE_PATH).'/docs/search-worker.txt',$out.$err,FILE_APPEND);if($code!==0)throw new RuntimeException('Search worker failed');
}
function countIndex():int{$r=Search::request('GET','/'.Search::alias().'/_count');return (int)($r['body']['count']??-1);}
function queuedSearch():array{Queue::select('search');try{return Queue::stats();}finally{Queue::select('default');}}
function createBooking(string $title,int $room,int $slot,string $token):int {
    $r=api('POST','/api/bookings',['room_id'=>$room,'subject'=>$title,'date'=>'2027-01-20','start_time'=>sprintf('%02d:00',$slot),'end_time'=>sprintf('%02d:30',$slot),'participants'=>2,'status'=>'active'], $token);
    test('Создание '.$title,'201, queued',[$r['code'],$r['index_status']],$r['code']===201&&$r['index_status']==='queued');return (int)$r['data']['data']['id'];
}
try {
    file_put_contents(dirname(BASE_PATH).'/docs/search-worker.txt','');
    $v=Search::ping();test('Соединение с OpenSearch','версия 2.x',$v['version']['number']??null,str_starts_with($v['version']['number']??'','2.'));
    $a=Search::request('GET','/_alias/'.Search::alias());test('Псевдоним и исходные данные','один индекс, 5 документов',[array_keys($a['body']),countIndex()],$a['status']===200&&count($a['body'])===1&&countIndex()===5);
    $r=Search::request('POST','/'.Search::alias().'/_analyze',['analyzer'=>'russian','text'=>['договор','договоры','договором']]);$t=array_column($r['body']['tokens']??[],'token');test('Русский анализатор','3 одинаковые основы',$t,count($t)===3&&count(array_unique($t))===1);
    // Проверяем ошибки отдельных элементов bulk без изменения рабочих документов.
    $bad=Search::document(1);$bad['id']=999999;$bad['starts_at']='not-a-date';$failed=false;try{Search::bulk(Search::alias(),[$bad],true);}catch(RuntimeException $e){$failed=str_contains($e->getMessage(),'Bulk');}test('Некорректный bulk','ошибка элемента, число документов неизменно',[$failed,countIndex()],$failed&&countIndex()===5);
    $admin=signIn('anna@example.com');$user=signIn('ivan@example.com');
    $r=api('GET','/api/search?q=test');test('Без авторизации','401',$r['code'],$r['code']===401);
    $id=createBooking('Обсуждение договоров',1,10,$user);$x=createBooking('<script>alert(1)</script> Кристалл',2,11,$user);$syn=createBooking('Собрание команды',3,12,$user);
    $r=findSearch('договоры',$user);test('Воркер остановлен','новая запись ещё не найдена, queued=3',[ids($r),queuedSearch()],$r['code']===200&&!in_array($id,ids($r),true)&&queuedSearch()['queued']===3);
    drainSearch();test('Синхронизация после запуска','8 документов, очередь пуста',[countIndex(),queuedSearch()],countIndex()===8&&queuedSearch()['queued']===0&&queuedSearch()['dead']===0);
    foreach(['договор','договры','договоров обсуждение'] as $query){$r=findSearch($query,$user);test('Поиск: '.$query,'HTTP 200, opensearch, нужный ID',[$r['code'],$r['engine'],ids($r)],$r['code']===200&&$r['engine']==='opensearch'&&in_array($id,ids($r),true));}
    $r=findSearch('договоров обсуждение',$user);test('Релевантность','целевое бронирование первое',ids($r),(ids($r)[0]??0)===$id);
    $r=findSearch('101',$user);test('Поиск по номеру комнаты','бронирование комнаты 101',ids($r),in_array($id,ids($r),true));
    $r=findSearch('договор',$user,'&status=active&room_id=1');test('Комбинированные фильтры','только active / room 1',$r['data'],$r['code']===200&&in_array($id,ids($r),true)&&count(array_filter($r['data']['results'],fn($v)=>$v['status']!=='active'||(int)$v['room_id']!==1))===0);
    $r=findSearch('договор',$user,'&room_id=5');test('Пустой результат фильтра','200, 0, message',[$r['code'],$r['data']],$r['code']===200&&$r['data']['total']===0&&!empty($r['data']['message']));
    $r=findSearch('переговорная',$user,'&limit=2');$s=findSearch('переговорная',$user,'&limit=2&offset=2');test('Пагинация','total 8, 4 разных ID',[$r['data']['total'],$s['data']['total'],ids($r),ids($s)],$r['data']['total']===8&&$s['data']['total']===8&&count(array_unique(array_merge(ids($r),ids($s))))===4);
    $b=$r['data']['aggregations'];test('Группировка','сумма по статусам и комнатам = 8',$b,array_sum(array_column($b['statuses'],'doc_count'))===8&&array_sum(array_column($b['rooms'],'doc_count'))===8);
    $r=findSearch('кристалл',$user);$hit=array_values(array_filter($r['data']['results']??[],fn($v)=>(int)$v['id']===$x))[0]??[];$h=implode(' ', $hit['highlight']['title']??[]);test('Подсветка и XSS','mark, нет сырого script, есть &lt;script',$h,str_contains($h,'<mark>')&&!str_contains($h,'<script>')&&str_contains($h,'&lt;script'));
    $r=findSearch('совещание',$user);test('Синонимы','найдено собрание',ids($r),in_array($syn,ids($r),true));
    $r=api('GET','/api/search/suggest?q='.rawurlencode('крист'),null,$user);test('Подсказки','целевой ID, максимум 5',ids($r),$r['code']===200&&in_array($x,ids($r),true)&&count(ids($r))<=5);
    $r=findSearch('абракадабра',$user);test('Нет совпадений','200, 0, message',$r['data'],$r['code']===200&&$r['data']['total']===0&&!empty($r['data']['message']));
    foreach(['','q[]=a','q=a&limit=0','q=a&offset=10000','q=a&status=x','q=a&room_id=x','q=a&limit=100&offset=9999'] as $q){$r=api('GET','/api/search?'.$q,null,$user);test('Валидация '.$q,'422',$r['code'],$r['code']===422);}
    $r=findSearch('договор',$user,'',['X-Search-Mode: postgres']);test('Принудительный fallback','200, postgres, score null',[$r['code'],$r['engine'],$r['data']],$r['code']===200&&$r['engine']==='postgres'&&in_array($id,ids($r),true)&&$r['data']['results'][0]['score']===null);
    $r=findSearch('договоры',$user);$events=api('GET','/api/events?request_id='.$r['request_id'],null,$admin);$ev=$events['data']['data'][0]??[];test('Журнал поиска','type search, query, found, took_ms, request_id',$ev,($ev['type']??'')==='search'&&($ev['details']['query']??'')==='договоры'&&(int)$ev['details']['found']===$r['data']['total']&&isset($ev['details']['took_ms'])&&$ev['request_id']===$r['request_id']);
    $r=findSearch('token abc123',$user);$e=api('GET','/api/events?request_id='.$r['request_id'],null,$admin);test('Защита журнала поисковых запросов','[redacted]',$e['data']['data'][0]['details']??[],($e['data']['data'][0]['details']['query']??'')==='[redacted]');
    $r=api('PATCH','/api/bookings/'.$id,['subject'=>'Экспедиция алмазов'],$user);test('Изменение в PostgreSQL','200, queued',[$r['code'],$r['index_status']],$r['code']===200&&$r['index_status']==='queued');$r=findSearch('договоры',$user);test('Отставание копии','старое название ещё доступно',ids($r),in_array($id,ids($r),true));drainSearch();$r=findSearch('экспедиция',$user);$s=findSearch('договоры',$user);test('Обновление индекса','новое есть, старого нет',[ids($r),ids($s)],in_array($id,ids($r),true)&&!in_array($id,ids($s),true));
    $r=api('PATCH','/api/rooms/1',['location'=>'Панорамный зал','room_number'=>'А101'],$admin);test('Изменение комнаты','200, queued',[$r['code'],$r['index_status']],$r['code']===200&&$r['index_status']==='queued');drainSearch();$r=findSearch('панорамный',$user);test('Синхронизация связанного поля','описание комнаты найдено',ids($r),in_array($id,ids($r),true)&&in_array(1,ids($r),true));
    $r=api('PATCH','/api/bookings/'.$syn,['subject'=>'Собрание команды Панорамный'],$user);test('Подготовка сравнения весов','200, queued',[$r['code'],$r['index_status']],$r['code']===200&&$r['index_status']==='queued');drainSearch();$r=findSearch('панорамный',$user);test('Вес поля title^3','тема выше расположения комнаты',ids($r),(ids($r)[0]??0)===$syn);
    $r=api('DELETE','/api/bookings/'.$id,null,$user);test('Удаление из БД','204, queued',[$r['code'],$r['index_status']],$r['code']===204&&$r['index_status']==='queued');drainSearch();$r=findSearch('экспедиция',$user);test('Удаление из индекса','целевого ID нет',ids($r),!in_array($id,ids($r),true)&&countIndex()===7);
    SearchIndexJob::handle(['booking_id'=>$id],'repeat',0);SearchIndexJob::handle(['booking_id'=>$x],'repeat',0);SearchIndexJob::handle(['booking_id'=>$x],'repeat',0);test('Идемпотентность','7 документов, повторное удаление не ошибка',countIndex(),countIndex()===7);
    $before=Search::request('GET','/_alias/'.Search::alias());$new=Search::reindexAll();$after=Search::request('GET','/_alias/'.Search::alias());test('Перестроение и атомарное переключение','новый индекс, 7 документов, старый удалён',[$before['body'],$new,array_keys($after['body'])],$new['count']===7&&count($after['body'])===1&&array_keys($before['body'])!==array_keys($after['body'])&&Search::request('GET','/'.array_key_first($before['body']))['status']===404);
    $p=Search::postgres('кристалл',fts:true);test('PostgreSQL FTS','нужный ID',array_column($p['results'],'id'),in_array($x,array_column($p['results'],'id'),true));
}catch(Throwable $e){$failure=$e->getMessage();fwrite(STDERR,$failure.PHP_EOL);}
$md="# Проверки полнотекстового поиска\n\n| Проверка | Ожидаемый результат | Фактический результат | Итог |\n|---|---|---|---|\n";
foreach($rows as $row)$md.='| '.implode(' | ',array_map(fn($v)=>str_replace(['|',"\r","\n",'<','>'],['\\|',' ',' ','&lt;','&gt;'],$v),$row))." |\n";
$passed=count(array_filter($rows,fn($r)=>$r[3]==='PASS'));$md.="\nTotal: ".count($rows)."; Passed: $passed\n";if($failure)$md.="\nОшибка: $failure\n";file_put_contents(dirname(BASE_PATH).'/docs/search-testing.md',$md);echo 'Total: '.count($rows).'; Passed: '.$passed.PHP_EOL;exit($failure===null?0:1);
