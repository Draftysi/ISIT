<?php
declare(strict_types=1);
require __DIR__.'/async-support.php';
use App\Core\Queue;
use App\Core\Database;
use App\Jobs\Jobs;
use App\Jobs\ReportJob;

$dir=dirname(BASE_PATH).'/docs';$rows=[];$worker=null;
function test(string $name,string $expected,mixed $actual,bool $ok): void {
    global $rows;
    $value=is_string($actual)?$actual:json_encode($actual,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    $rows[]=[$name,$expected,$value,$ok?'PASS':'FAIL'];
    echo '['.($ok?'PASS':'FAIL').'] '.$name.' | expected: '.$expected.' | actual: '.$value.PHP_EOL;
    if (!$ok) throw new RuntimeException('Test failed: '.$name);
}
function notificationCount(string $id): int {
    $q=Database::getConnection()->prepare('SELECT count(*) FROM notifications WHERE job_id=:id');$q->execute(['id'=>$id]);return (int)$q->fetchColumn();
}
function demoCount(string $id): int {
    $q=Database::getConnection()->prepare('SELECT count(*) FROM demo_results WHERE job_id=:id');$q->execute(['id'=>$id]);return (int)$q->fetchColumn();
}
$failure=null;
try {
    $admin=signIn('anna@example.com');$user=signIn('ivan@example.com');$other=signIn('maria@example.com');
    $a=Jobs::dispatch('demo',['mode'=>'normal']);$b=Jobs::dispatch('demo',['mode'=>'normal']);
    $s=Queue::stats();test('Постановка в очередь','2 задачи',$s,$s['queued']===2);
    $one=Queue::reserve();$s=Queue::stats();test('FIFO и BLMOVE','первая задача, queued=1 processing=1',[$one[0]['id'],$s],$one[0]['id']===$a&&$s['queued']===1&&$s['processing']===1);
    Queue::ack($one[1]);$two=Queue::reserve();test('ACK и FIFO','вторая задача',$two[0]['id'],$two[0]['id']===$b);Queue::ack($two[1]);
    $s=Queue::stats();test('Очередь после ACK','queued=0 processing=0',$s,$s['queued']===0&&$s['processing']===0);
    $r=api('PATCH','/api/bookings/2',['status'=>'done'],$user);$id=$r['job'];
    test('Смена статуса','HTTP 200, X-Job-Id',[$r['code'],$id],$r['code']===200&&is_string($id)&&preg_match('/^[a-f0-9]{16}$/',$id)===1);
    $s=Queue::stats();test('Остановленный воркер','queued=1, уведомлений=0',[$s,notificationCount($id)],$s['queued']===1&&notificationCount($id)===0);
    $r=api('PATCH','/api/bookings/2',['status'=>'done'],$user);test('Повтор того же статуса','без X-Job-Id, очередь не растёт',[$r['code'],$r['job'],Queue::stats()['queued']],$r['code']===200&&$r['job']===null&&Queue::stats()['queued']===1);
    $r=api('PATCH','/api/bookings/2',['subject'=>'Встреча отдела продаж уточнена'],$user);test('Правка без смены статуса','без новой задачи',[$r['code'],$r['job']],$r['code']===200&&$r['job']===null&&Queue::stats()['queued']===1);
    $job=Queue::reserve();Queue::recover();runWorker($dir.'/worker-notification.txt');
    $r=api('GET','/api/notifications',null,$admin);$messages=$r['data']['data']??[];
    test('Уведомление руководителю','HTTP 200, одно уведомление с темой',[$r['code'],$messages],$r['code']===200&&count($messages)===1&&str_contains($messages[0]['message'],'Встреча отдела продаж'));
    $r=api('GET','/api/notifications',null,$user);test('Автор не получает уведомление','пустой список',$r['data'],$r['code']===200&&$r['data']['data']===[]);
    Queue::push($job[0]);runWorker($dir.'/worker-idempotency.txt');test('Повтор задачи уведомления','одна запись',notificationCount($id),notificationCount($id)===1);
    $r=api('PATCH','/api/bookings/2',['status'=>'active'],$user,true);test('Синхронный режим','HTTP 200, уведомление готово',[$r['code'],$r['job'],notificationCount((string)$r['job']),round($r['ms'],2)],$r['code']===200&&$r['job']!==null&&notificationCount($r['job'])===1&&$r['ms']>=1900);
    $r=api('POST','/api/reports',[],$user);$rid=$r['data']['id']??0;$loc='/api/reports/'.$rid;
    test('Заказ CSV','202, queued, Location',[$r['code'],$r['data'],$r['location']],$r['code']===202&&$r['data']['status']==='queued'&&$r['location']===$loc);
    $r=api('GET',$loc,null,$user);test('Статус до воркера','queued',$r['data'],$r['code']===200&&$r['data']['status']==='queued');
    $r=api('GET',$loc.'/download',null,$user);test('Скачивание до готовности','409',$r['code'],$r['code']===409);
    $r=api('GET',$loc,null,$other);test('Чужой отчёт','403',$r['code'],$r['code']===403);
    $r=api('GET',$loc,null,$admin);test('Доступ руководителя','200',$r['code'],$r['code']===200);
    $r=api('GET','/api/reports/999999',null,$admin);test('Несуществующий отчёт','404',$r['code'],$r['code']===404);
    $reportJob=Queue::reserve();Queue::recover();runWorker($dir.'/worker-report.txt');
    $r=api('GET',$loc,null,$user);test('Готовность отчёта','done, 5 строк',$r['data'],$r['code']===200&&$r['data']['status']==='done'&&(int)$r['data']['rows_count']===5);
    $r=api('GET',$loc.'/download',null,$user);$hash=hash('sha256',$r['raw']);test('CSV UTF-8 BOM','200, BOM, кириллица',[$r['code'],bin2hex(substr($r['raw'],0,3)),str_contains($r['raw'],'Встреча')],$r['code']===200&&str_starts_with($r['raw'],"\xEF\xBB\xBF")&&str_contains($r['raw'],'Встреча'));
    Queue::push($reportJob[0]);runWorker($dir.'/worker-report-repeat.txt');test('Идемпотентность отчёта','тот же SHA-256',hash_file('sha256',ReportJob::path((int)$rid)),hash_file('sha256',ReportJob::path((int)$rid))===$hash);
    $fail=Jobs::dispatch('demo',['mode'=>'fail']);$flaky=Jobs::dispatch('demo',['mode'=>'flaky']);runWorker($dir.'/worker-retries.txt');
    $dead=array_map(fn($x)=>json_decode($x,true),Queue::dead());$last=$dead[0]??[];
    test('Три неудачные попытки','dead=1, attempts=3',[$last,Queue::stats()],count($dead)===1&&$last['id']===$fail&&$last['attempts']===3&&isset($last['error']));
    test('Временная ошибка','flaky выполнена, 1 запись',demoCount($flaky),demoCount($flaky)===1&&Queue::stats()['delayed']===0);
    $slow=Jobs::dispatch('demo',['mode'=>'slow']);$worker=startWorker($dir.'/worker-killed.txt');
    waitFor(fn()=>Queue::stats()['processing']===1,10);proc_terminate($worker,9);finishWorker($worker,10);$worker=null;
    $s=Queue::stats();test('Аварийная остановка kill -9','processing=1, результат отсутствует',[$s,demoCount($slow)],$s['processing']===1&&demoCount($slow)===0);
    runWorker($dir.'/worker-recovered.txt');test('Восстановление после сбоя','processing=0, одна запись',[$s=Queue::stats(),demoCount($slow)],$s['processing']===0&&demoCount($slow)===1);
    $slow=Jobs::dispatch('demo',['mode'=>'slow']);$worker=startWorker($dir.'/worker-graceful.txt');waitFor(fn()=>Queue::stats()['processing']===1,10);proc_terminate($worker,15);
    $code=finishWorker($worker,40);$worker=null;$s=Queue::stats();test('Корректная остановка SIGTERM','exit=0, задача завершена, processing=0',[$code,demoCount($slow),$s],$code===0&&demoCount($slow)===1&&$s['processing']===0);
    $r=api('GET','/api/queue/stats',null,$admin);test('Метрики очереди','200, dead=1, processing=0',[$r['code'],$r['data']],$r['code']===200&&$r['data']['dead']===1&&$r['data']['processing']===0);
    $r=api('GET','/api/queue/stats',null,$user);test('Метрики только руководителю','403',$r['code'],$r['code']===403);
    $r=api('GET','/api/notifications');test('Авторизация','401',$r['code'],$r['code']===401);
} catch(Throwable $e) { $failure=$e->getMessage(); fwrite(STDERR,$failure.PHP_EOL); }
finally {
    if (is_resource($worker)) {proc_terminate($worker,9);proc_close($worker);}
    $md="# Проверка очереди и фоновых операций\n\nДата: ".gmdate(DATE_ATOM)."\n\n| Проверка | Ожидаемый результат | Фактический результат | Итог |\n|---|---|---|---|\n";
    foreach($rows as $row) $md.='| '.implode(' | ',array_map(fn($v)=>str_replace(["|","\r","\n"],['\\|','',' '],$v),$row))." |\n";
    $md.="\nВыполнено проверок: ".count($rows).". ".($failure===null?'Все пройдены.':'Проверка остановлена: '.$failure)."\n";
    file_put_contents($dir.'/regression-queue.md',$md); echo 'Total: '.count($rows).'; Passed: '.count(array_filter($rows,fn($r)=>$r[3]==='PASS')).PHP_EOL;
}
exit($failure===null?0:1);
