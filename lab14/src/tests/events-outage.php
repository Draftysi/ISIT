<?php
declare(strict_types=1);
require __DIR__.'/async-support.php';
use App\Core\Database;
$token=signIn('anna@example.com');$r=api('GET','/api/queue/stats',null,$token);
$q=Database::getConnection()->prepare('SELECT type,details,request_id FROM events WHERE request_id=:rid');$q->execute(['rid'=>$r['request_id']]);$rows=$q->fetchAll();
$details=json_decode($rows[0]['details']??'{}',true);$ok=$r['code']===503&&count($rows)===1&&$rows[0]['type']==='server_error'&&($details['status']??null)===503;
echo ($ok?'[PASS]':'[FAIL]').' Redis stopped | expected: 503, one server_error | actual: '.json_encode([$r['code'],$rows],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;exit($ok?0:1);
