<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\Database;
$opts=getopt('',['clear','count:']);$count=(int)($opts['count']??(isset($opts['clear'])?0:20000));
if($count<0||$count>1000000)throw new RuntimeException('Invalid count');
$db=Database::getConnection();$cfg=config('db');if($cfg['dbname']!=='room_booking_lab12'||!in_array($cfg['host'],['db','127.0.0.1'],true))throw new RuntimeException('Only LAB12 database');
$users=$db->query('SELECT id,email,role FROM users ORDER BY id')->fetchAll();if(!$users)throw new RuntimeException('No users');
$db->beginTransaction();
try {
    $db->exec("SET LOCAL app.seed_cleanup='on'");
    $removed=$db->exec("DELETE FROM events WHERE details @> '{\"synthetic\":true}'::jsonb");
    $q=$db->prepare('INSERT INTO events(occurred_at,type,category,user_id,entity_type,entity_id,description,details,ip,request_id) VALUES (:ts,:type,:category,:uid,:entity,:eid,:description,CAST(:details AS jsonb),CAST(:ip AS inet),:rid)');
    mt_srand(120412);$today=new DateTimeImmutable('today',new DateTimeZone('UTC'));
    $dates=[];for($i=0;$i<30;$i++){ $d=$today->modify("-$i days");$weight=(int)$d->format('N')<=5?5:1;for($j=0;$j<$weight;$j++)$dates[]=$d; }
    $pool=['login','login','logout','login_failed','booking_created','booking_updated','booking_updated','booking_updated','booking_updated','booking_deleted','room_created','room_updated','room_deleted','report_requested','report_downloaded','job_completed','job_completed','server_error'];
    $cats=\App\Core\Events::TYPES;
    for($i=0;$i<$count;$i++){
        $day=$dates[mt_rand(0,count($dates)-1)];$hour=mt_rand(0,99)<85?mt_rand(8,18):mt_rand(0,23);$minute=mt_rand(0,59);$second=mt_rand(0,59);
        $type=$pool[mt_rand(0,count($pool)-1)];$u=$users[mt_rand(0,99)<40?min(1,count($users)-1):mt_rand(0,count($users)-1)];$ip='192.0.2.'.mt_rand(1,100);
        if($i<min(350,$count)){ $day=$today->modify('-5 days');$type='server_error';$hour=14; }
        elseif($i<min(365,$count)){ $day=$today->modify('-3 days');$type='login_failed';$hour=10;$ip='198.51.100.42'; }
        $ts=$day->setTime($hour,$minute,$second);if($ts>new DateTimeImmutable('now',new DateTimeZone('UTC')))$ts=$ts->modify('-1 day');
        $details=['synthetic'=>true];$entity=null;$eid=null;$uid=(int)$u['id'];
        if(str_starts_with($type,'booking_')){$entity='booking';$eid=mt_rand(1,100);$details+=['subject'=>'Учебная встреча '.$eid,'room_id'=>mt_rand(1,5)];if($type==='booking_updated')$details['changed']=['status'];}
        elseif(str_starts_with($type,'room_')){$entity='room';$eid=mt_rand(1,5);$details['room_number']=(string)(100+$eid);}
        elseif(str_starts_with($type,'report_')){$entity='report';$eid=mt_rand(1,100);}
        elseif($type==='login')$details+=['email'=>$u['email'],'role'=>$u['role']];
        elseif($type==='login_failed'){$uid=null;$details+=['email'=>'unknown@example.com','reason'=>'unknown_email'];}
        elseif($type==='server_error'){$details+=['status'=>500,'method'=>'GET','path'=>'/api/bookings'];}
        elseif($type==='job_completed')$details+=['job_id'=>substr(hash('sha256','seed-job'.$i),0,16),'job_type'=>'notification'];
        $q->execute(['ts'=>$ts->format(DATE_ATOM),'type'=>$type,'category'=>$cats[$type],'uid'=>$uid,'entity'=>$entity,'eid'=>$eid,'description'=>'Учебное событие '.$type,'details'=>json_encode($details,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'ip'=>$ip,'rid'=>substr(hash('sha256','lab12-synthetic-'.$i),0,16)]);
    }
    $db->commit();$db->exec('ANALYZE events');echo "Removed synthetic: $removed\nCreated synthetic: $count\n";
} catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
