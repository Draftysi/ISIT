<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\Queue;
use App\Jobs\Jobs;
use App\Jobs\ReportJob;

$running = true;
$untilEmpty = in_array('--until-empty',$argv,true);
try {
    foreach ($argv as $arg) if (str_starts_with($arg,'--queue=')) Queue::select(substr($arg,8));
    $lock = Queue::lock();
    if (!extension_loaded('pcntl')) throw new RuntimeException('pcntl required');
    pcntl_async_signals(true);
    foreach ([SIGTERM,SIGINT] as $signal) pcntl_signal($signal, function() use (&$running) { $running=false; });
    echo 'Возвращено в очередь: '.Queue::recover().PHP_EOL;
    $nextExport=0;
    while ($running) {
        if (!$untilEmpty && Queue::selected()==='events' && time()>=$nextExport) { \App\Core\Events::scheduleExport(); $nextExport=time()+60; }
        Queue::promote();
        try { $reserved = Queue::reserve(2); }
        catch (Throwable $e) { if (!$running) break; throw $e; }
        if ($reserved === null) {
            if ($untilEmpty) {
                $s=Queue::stats();
                if ($s['queued']===0 && $s['delayed']===0) break;
            }
            continue;
        }
        [$job,$raw]=$reserved;
        $start=microtime(true);
        echo 'START '.$job['id'].' '.$job['type'].' attempt='.($job['attempts']+1).PHP_EOL;
        try {
            Jobs::run($job);
        } catch (Throwable $e) {
            // Сначала фиксируем терминальный статус отчёта, затем переводим в dead.
            if ($job['type']==='report' && $job['attempts']+1 >= config('queue')['max_attempts']) ReportJob::failed((int)$job['payload']['report_id'],$e->getMessage());
            $dead=Queue::fail($job,$raw,$e->getMessage());
            if ($dead && $job['type']!=='events_export') \App\Core\Events::log('job_dead','Задача перемещена в dead',['job_id'=>$job['id'],'job_type'=>$job['type'],'attempts'=>$job['attempts']+1],userId:isset($job['payload']['actor_id'])?(int)$job['payload']['actor_id']:null,requestId:$job['request_id']??$job['id']);
            echo ($dead?'DEAD ':'RETRY ').$job['id'].' '.$e->getMessage().PHP_EOL;
            continue;
        }
        if ($job['type']!=='events_export') \App\Core\Events::log('job_completed','Обработчик задачи завершён',['job_id'=>$job['id'],'job_type'=>$job['type'],'attempt'=>$job['attempts']+1],userId:isset($job['payload']['actor_id'])?(int)$job['payload']['actor_id']:null,requestId:$job['request_id']??$job['id']);
        Queue::ack($raw); // Ошибка ACK не считается ошибкой обработчика; задача останется для recovery.
        printf("DONE %s %.2f s\n",$job['id'],microtime(true)-$start);
    }
    echo "Worker stopped\n";
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL); exit(1); }
