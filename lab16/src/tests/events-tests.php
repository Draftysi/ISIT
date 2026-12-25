<?php
declare(strict_types=1);
require __DIR__.'/async-support.php';
use App\Core\Database;use App\Core\Events;
$db=Database::getConnection();$checks=[];$demo=[];
function check(string $name,string $expected,mixed $actual,bool $ok): void {
    global $checks;$text=is_string($actual)?$actual:json_encode($actual,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $checks[]=[$name,$expected,$text,$ok?'PASS':'FAIL'];echo '['.($ok?'PASS':'FAIL').'] '.$name.' | expected: '.$expected.' | actual: '.$text.PHP_EOL;
    if(!$ok)throw new RuntimeException('Failed: '.$name);
}
function eventRows(?string $rid): array {
    $q=Database::getConnection()->prepare('SELECT id,type,category,user_id,entity_type,entity_id,description,details,request_id FROM events WHERE request_id=:rid ORDER BY id');$q->execute(['rid'=>$rid]);$rows=$q->fetchAll();foreach($rows as &$row)$row['details']=json_decode($row['details'],true);unset($row);return $rows;
}
function assertEvent(string $name,array $r,int $code,string $type,?int $uid,?int $eid=null): array {
    global $demo;$rows=eventRows($r['request_id']);$matching=array_values(array_filter($rows,fn($e)=>$e['type']===$type));$e=$matching[0]??[];
    check($name,"HTTP $code, $type, user=".($uid??'null').', request ID matches',[$r['code'],$r['request_id'],$matching],$r['code']===$code&&is_string($r['request_id'])&&preg_match('/^[a-f0-9]{16}$/D',$r['request_id'])===1&&count($matching)===1&&array_key_exists('user_id',$e)&&($e['user_id']===null?null:(int)$e['user_id'])===$uid&&($eid===null||(int)$e['entity_id']===$eid)&&$e['category']===Events::TYPES[$type]);
    $demo[]=$name.' HTTP '.$r['code'].' X-Request-Id '.$r['request_id'].PHP_EOL.json_encode($e,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    return $e;
}
$failure=null;
try {
    $r=api('POST','/api/login',['email'=>'anna@example.com','password'=>'123456']);assertEvent('Вход администратора',$r,200,'login',1);$admin=$r['data']['token'];
    $r=api('POST','/api/login',['email'=>'ivan@example.com','password'=>'123456']);assertEvent('Вход пользователя',$r,200,'login',2);$user=$r['data']['token'];
    $r=api('POST','/api/login',['email'=>'ivan@example.com','password'=>'wrong-test-password']);$e=assertEvent('Неверный пароль',$r,401,'login_failed',2);check('Причина ошибки','wrong_password',$e['details']['reason']??null,($e['details']['reason']??null)==='wrong_password');
    $r=api('POST','/api/login',['email'=>'unknown@example.com','password'=>'wrong-test-password']);$e=assertEvent('Неизвестный адрес',$r,401,'login_failed',null);check('Причина неизвестного входа','unknown_email',$e['details']['reason']??null,($e['details']['reason']??null)==='unknown_email');
    $r=api('POST','/api/login',['email'=>'ivan@example.com','password'=>'']);assertEvent('Некорректный ввод',$r,422,'login_failed',null);
    $r=api('POST','/api/bookings',['room_id'=>1,'subject'=>'Тест журнала','date'=>'2099-12-01','start_time'=>'08:00','end_time'=>'09:00','participants'=>2],$user);$bid=(int)($r['data']['data']['id']??0);assertEvent('Создание бронирования',$r,201,'booking_created',2,$bid);
    $r=api('PATCH',"/api/bookings/$bid",['status'=>'done'],$user);$e=assertEvent('Изменение бронирования',$r,200,'booking_updated',2,$bid);check('Изменённые поля','status; active -> done',$e['details'],in_array('status',$e['details']['changed'],true)&&$e['details']['status']===['active','done']);$job=$r['job'];
    runWorker(dirname(BASE_PATH).'/docs/events-worker.txt');$rows=eventRows($r['request_id']);$matching=array_values(array_filter($rows,fn($x)=>$x['type']==='job_completed'&&($x['details']['job_id']??null)===$job));check('Событие воркера и связь с запросом','job_completed, user=2, same request_id',$matching,count($matching)===1&&(int)$matching[0]['user_id']===2);
    $r=api('DELETE',"/api/bookings/$bid",null,$user);assertEvent('Удаление бронирования',$r,204,'booking_deleted',2,$bid);
    $r=api('DELETE',"/api/bookings/$bid",null,$user);check('Нет события после 404','404, 0 events',[$r['code'],count(eventRows($r['request_id']))],$r['code']===404&&eventRows($r['request_id'])===[]);
    $r=api('POST','/api/bookings',['room_id'=>1],$user);check('Нет события после 422','422, 0 events',[$r['code'],count(eventRows($r['request_id']))],$r['code']===422&&eventRows($r['request_id'])===[]);
    $r=api('PATCH','/api/bookings/1',['subject'=>'Чужая запись'],$user);check('Нет события после 403','403, 0 events',[$r['code'],count(eventRows($r['request_id']))],$r['code']===403&&eventRows($r['request_id'])===[]);
    $r=api('POST','/api/rooms',['room_number'=>'EV120','capacity'=>6,'location'=>'Тест','equipment'=>'Проектор'],$admin);$room=(int)($r['data']['data']['id']??0);assertEvent('Создание комнаты',$r,201,'room_created',1,$room);
    $r=api('PATCH',"/api/rooms/$room",['capacity'=>7],$admin);$e=assertEvent('Изменение комнаты',$r,200,'room_updated',1,$room);check('Изменение вместимости','changed contains capacity',$e['details'],in_array('capacity',$e['details']['changed'],true));
    $r=api('DELETE',"/api/rooms/$room",null,$admin);assertEvent('Удаление комнаты',$r,204,'room_deleted',1,$room);
    $r=api('POST','/api/users',['name'=>'Учебный пользователь','email'=>'events-user@example.com','password'=>'123456'],$admin);$uid=(int)($r['data']['data']['id']??0);assertEvent('Создание пользователя',$r,201,'user_created',1,$uid);
    $temp=signIn('events-user@example.com');
    $r=api('PATCH',"/api/users/$uid",['name'=>'Изменённый пользователь'],$admin);assertEvent('Изменение пользователя',$r,200,'user_updated',1,$uid);
    $r=api('DELETE',"/api/users/$uid",null,$admin);assertEvent('Удаление пользователя',$r,204,'user_deleted',1,$uid);
    $r=api('GET',"/api/events?type=login&user_id=$uid",null,$admin);$history=$r['data']['data']??[];check('История удалённого участника','1 login, original user_id, user_name=null',$history,$r['code']===200&&$r['total']===1&&count($history)===1&&(int)$history[0]['user_id']===$uid&&$history[0]['user_name']===null);
    $r=api('GET','/api/debug/error',null,$admin);$err=assertEvent('Ошибка сервера',$r,500,'server_error',1);check('Контекст исключения','class, file, line, method, path, status',$err['details'],isset($err['details']['class'],$err['details']['file'],$err['details']['line'])&&$err['details']['status']===500&&$err['details']['path']==='/api/debug/error');$errId=$r['request_id'];
    $r=api('POST','/api/reports',null,$user);$rid=(int)($r['data']['id']??0);assertEvent('Заказ CSV',$r,202,'report_requested',2,$rid);$reportRequest=$r['request_id'];
    $r=api('GET',"/api/reports/$rid/download",null,$user);check('Отчёт ещё не готов','409, 0 events',[$r['code'],count(eventRows($r['request_id']))],$r['code']===409&&eventRows($r['request_id'])===[]);
    runWorker(dirname(BASE_PATH).'/docs/events-report-worker.txt');$rows=eventRows($reportRequest);check('Событие построения CSV','report_requested and job_completed',array_column($rows,'type'),in_array('job_completed',array_column($rows,'type'),true));
    $r=api('GET',"/api/reports/$rid/download",null,$user);assertEvent('Скачивание CSV',$r,200,'report_downloaded',2,$rid);
    $deadJob=\App\Jobs\Jobs::dispatch('demo',['mode'=>'fail']);if(!$deadJob)throw new RuntimeException('Cannot enqueue demo');
    runWorker(dirname(BASE_PATH).'/docs/events-dead-worker.txt');$deadRows=eventRows($deadJob);$matches=array_values(array_filter($deadRows,fn($x)=>$x['type']==='job_dead'));
    check('Событие dead letter','job_dead, attempts=3, user_id=null',$matches,count($matches)===1&&$matches[0]['user_id']===null&&(int)$matches[0]['details']['attempts']===3);
    $r=api('GET','/api/events',null,$user);check('Доступ обычного пользователя','403',$r['code'],$r['code']===403);
    $r=api('GET','/api/events');check('Доступ без токена','401',$r['code'],$r['code']===401);
    $r=api('GET','/api/events?request_id='.$errId,null,$admin);$data=$r['data']['data']??[];check('Поиск по X-Request-Id','200, 1 row, server_error',[$r['code'],$r['total'],$data],$r['code']===200&&$r['total']===1&&count($data)===1&&$data[0]['type']==='server_error');
    $today=gmdate('Y-m-d');$r=api('GET',"/api/events?type=login&user_id=2&from=$today&to=$today&sort=time&limit=1",null,$admin);$data=$r['data']['data']??[];check('Комбинация фильтров и имя','200, 1 login user=2, total=1',[$r['code'],$r['total'],$data],$r['code']===200&&$r['total']===1&&count($data)===1&&$data[0]['type']==='login'&&(int)$data[0]['user_id']===2&&$data[0]['user_name']==='Иван Петров');$demo[]='GET /api/events?type=login&user_id=2&from='.$today.'&to='.$today.'&sort=time&limit=1 HTTP '.$r['code'].' X-Total-Count '.$r['total'].PHP_EOL.json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $a=api('GET','/api/events?category=data&sort=time&limit=2',null,$admin);$b=api('GET','/api/events?category=data&sort=time&limit=2&offset=2',null,$admin);$ids=array_merge(array_column($a['data']['data'],'id'),array_column($b['data']['data'],'id'));check('Пагинация','total stable, 4 distinct IDs',[$a['total'],$b['total'],$ids],$a['code']===200&&$b['code']===200&&$a['total']===$b['total']&&count(array_unique($ids))===4&&$a['total']>=4);
    $a=api('GET','/api/events?sort=time&limit=1',null,$admin);$b=api('GET','/api/events?sort=-time&limit=1',null,$admin);$first=$a['data']['data'][0]['id'];$last=$b['data']['data'][0]['id'];check('Сортировка','first ID < last ID',[$first,$last],$a['code']===200&&$b['code']===200&&(int)$first<(int)$last);
    foreach(['type='.rawurlencode("login' OR 1=1 --"),'user_id=abc','from=2026-02-30','from=2026-12-02&to=2026-12-01','sort=id','limit=0','offset=-1','type[]=login','category=other','request_id=x'] as $query){$r=api('GET','/api/events?'.$query,null,$admin);check('Валидация '.$query,'422',$r['code'],$r['code']===422);}
    $r=api('GET','/api/events?from=1900-01-01&to=1900-01-01',null,$admin);check('Пустой период','200, total=0, []',[$r['code'],$r['total'],$r['data']],$r['code']===200&&$r['total']===0&&$r['data']['data']===[]);
    $secretRid=bin2hex(random_bytes(8));Events::log('login','Тест очистки',['PASSWORD'=>'x','nested'=>['Access_Token'=>'y','ok'=>1,'more'=>[['api-key'=>'z','safe'=>2]]],'Authorization'=>'a','secret'=>'b'],requestId:$secretRid);$data=eventRows($secretRid);$actual=$data[0]['details']??null;check('Рекурсивное удаление секретов','nested.ok=1, more.safe=2; only safe keys',$actual,count($data)===1&&count($actual)===1&&$actual['nested']['ok']===1&&$actual['nested']['more'][0]===['safe'=>2]&&count($actual['nested'])===2);
    $q=$db->query("SELECT count(*) FROM events WHERE details::text LIKE '%wrong-test-password%' OR details::text LIKE '%123456%' AND type IN ('login','login_failed')");check('Пароль не записан','0',(int)($n=$q->fetchColumn()),(int)$n===0);
    $r=api('POST','/api/logout',null,$user);assertEvent('Выход пользователя',$r,204,'logout',2);$r=api('GET','/api/me',null,$user);check('Токен после выхода','401',$r['code'],$r['code']===401);
    $before=(int)$db->query('SELECT count(*) FROM events')->fetchColumn();Events::log('unknown_type','Недопустимый тип');$after=(int)$db->query('SELECT count(*) FROM events')->fetchColumn();check('Проверка типа события','count unchanged',[$before,$after],$before===$after);
    foreach(['UPDATE events SET description=\'changed\' WHERE id=(SELECT min(id) FROM events)','DELETE FROM events WHERE id=(SELECT min(id) FROM events)'] as $sql){$blocked=false;$db->beginTransaction();try{$db->exec($sql);}catch(PDOException $e){$blocked=true;}finally{$db->rollBack();}check('Append-only '.strtok($sql,' '),'operation rejected',$blocked,$blocked);}
    // Изолированный тест: временное переименование таблицы, обязательно возвращаем её.
    $db->exec('ALTER TABLE events RENAME TO events_test_unavailable');
    try{$r=api('POST','/api/login',['email'=>'ivan@example.com','password'=>'123456']);check('Отказ журнала не ломает вход','200',$r['code'],$r['code']===200);}finally{$db->exec('ALTER TABLE events_test_unavailable RENAME TO events');}
} catch(Throwable $e){$failure=$e->getMessage();fwrite(STDERR,$failure.PHP_EOL);}
finally {
    $md="# Проверка журнала событий\n\nДата UTC: ".gmdate(DATE_ATOM)."\n\n| Проверка | Ожидаемый результат | Фактический результат | Итог |\n|---|---|---|---|\n";
    foreach($checks as $row)$md.='| '.implode(' | ',array_map(fn($v)=>str_replace(["|","\r","\n"],['\\|','',' '],$v),$row))." |\n";
    $passed=count(array_filter($checks,fn($x)=>$x[3]==='PASS'));$md.="\nTotal: ".count($checks)."; Passed: $passed\n";if($failure)$md.="Ошибка: $failure\n";
    file_put_contents(dirname(BASE_PATH).'/docs/regression-events.md',$md);file_put_contents(dirname(BASE_PATH).'/docs/events-demo.txt',implode("\n\n",$demo)."\n");echo 'Total: '.count($checks).'; Passed: '.$passed.PHP_EOL;
}
exit($failure===null?0:1);
