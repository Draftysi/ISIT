<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\Queue;
use App\Jobs\Jobs;
$lock=Queue::lock();
$s=Queue::stats();
if ($s['queued'] || $s['processing'] || $s['delayed']) throw new RuntimeException('Сначала очистите учебную очередь');
$id=Jobs::dispatch('demo',['mode'=>'normal']);
$s=Queue::stats();echo 'push: '.json_encode($s).PHP_EOL;
if (!$id || $s['queued']!==1) exit(1);
$r=Queue::reserve();$s=Queue::stats();echo 'reserve: '.json_encode($s).PHP_EOL;
if (!$r || $r[0]['id']!==$id || $s['queued']!==0 || $s['processing']!==1) exit(1);
Queue::ack($r[1]);$s=Queue::stats();echo 'ack: '.json_encode($s).PHP_EOL;
if ($s['processing']!==0) exit(1);
echo "Очередь работает\n";
