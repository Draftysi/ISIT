<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\Events;use App\Core\Database;
$id=bin2hex(random_bytes(8));
Events::log('login','Проверка записи',['email'=>'check@example.com','PASSWORD'=>'test-secret','nested'=>['access_token'=>'test-token','ok'=>true]],requestId:$id);
$q=Database::getConnection()->prepare('SELECT type,category,details,request_id FROM events WHERE request_id=:id');$q->execute(['id'=>$id]);$row=$q->fetch();
if(!$row||json_decode($row['details'],true)!==['email'=>'check@example.com','nested'=>['ok'=>true]]) {
    // JSONB does not preserve key order; compare individual fields.
    $d=$row?json_decode($row['details'],true):[];
    if(count($d)!==2||($d['email']??null)!=='check@example.com'||($d['nested']??null)!==['ok'=>true])throw new RuntimeException('Events check failed');
}
echo json_encode($row,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL.'Журнал работает'.PHP_EOL;
