<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__)); define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php'; require APP_PATH . '/helpers.php';
use App\Core\Cache;
use App\Core\CacheRevision;

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8000', '/');
$passed = $failed = 0;
function callApi(string $method, string $path, ?array $data = null, ?string $token = null, bool $bypass = false): array {
    global $base;
    $headers = ['Accept: application/json'];
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    if ($data !== null) $headers[] = 'Content-Type: application/json';
    if ($bypass) $headers[] = 'X-Cache-Mode: off';
    $ch = curl_init($base . $path);
    $opts = [CURLOPT_CUSTOMREQUEST=>$method, CURLOPT_HTTPHEADER=>$headers, CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>true, CURLOPT_TIMEOUT=>15];
    if ($data !== null) $opts[CURLOPT_POSTFIELDS] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    curl_setopt_array($ch,$opts);
    $raw = curl_exec($ch);
    if ($raw === false) throw new RuntimeException(curl_error($ch));
    $head = substr($raw,0,curl_getinfo($ch,CURLINFO_HEADER_SIZE));
    $body = substr($raw,strlen($head));
    $code = curl_getinfo($ch,CURLINFO_HTTP_CODE);
    curl_close($ch);
    preg_match('/^X-Cache:\s*(\S+)/mi',$head,$m);
    preg_match('/^X-Total-Count:\s*(\d+)/mi',$head,$n);
    return ['code'=>$code,'cache'=>$m[1]??'-','total'=>isset($n[1])?(int)$n[1]:null,'json'=>json_decode($body,true)];
}
function login(string $email): string {
    $r=callApi('POST','/api/login',['email'=>$email,'password'=>'123456']);
    if ($r['code']!==200 || !isset($r['json']['token'])) throw new RuntimeException('Login failed: '.$email);
    return $r['json']['token'];
}
function test(string $name,string $expected,mixed $actual,bool $ok): void {
    global $passed,$failed;
    if ($ok) $passed++; else $failed++;
    $display=is_string($actual)?$actual:json_encode($actual,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    echo ($ok?'[PASS]':'[FAIL]')." $name | expected: $expected | actual: $display\n";
}
function getApi(string $path,string $token,bool $bypass=false): array {return callApi('GET',$path,null,$token,$bypass);}
function rows(array $r): array {return $r['json']['data']??[];}
function statusPair(string $path,string $token,string $name): array {
    $a=getApi($path,$token);$b=getApi($path,$token);
    test($name,'200 MISS -> 200 HIT, identical data',[$a['code'],$a['cache'],$b['code'],$b['cache'],rows($a)===rows($b)],$a['code']===200&&$b['code']===200&&$a['cache']==='MISS'&&$b['cache']==='HIT'&&rows($a)===rows($b));
    return $b;
}
function resetDb(): void {
    passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(BASE_PATH.'/bin/reset-db.php'),$code);
    if ($code!==0) throw new RuntimeException('Reset failed');
}
try {
    resetDb();
    $redis=Cache::redis(); if (!$redis) throw new RuntimeException('Redis unavailable');
    $admin=login('anna@example.com');$user=login('ivan@example.com');
    statusPair('/api/rooms',$user,'Rooms list');
    $roomKey=CacheRevision::roomList();$ttl=$redis->ttl($roomKey);
    test('Rooms TTL','1..300 seconds',$ttl,$ttl>0&&$ttl<=300);
    $r=callApi('GET','/api/rooms');test('Auth before cache','401',$r['code'],$r['code']===401);
    statusPair('/api/bookings/2',$user,'Booking card');
    $itemKey=CacheRevision::bookingItem(2);$ttl=$redis->ttl($itemKey);
    test('Card TTL','1..60 seconds',$ttl,$ttl>0&&$ttl<=60);
    $list=statusPair('/api/bookings?sort=-id&limit=2',$user,'Paginated list');
    test('List count','2 rows, total 5',[count(rows($list)),$list['total']],count(rows($list))===2&&$list['total']===5);
    $f1=getApi('/api/bookings?room_id=1&status=active',$user);$f2=getApi('/api/bookings?room_id=2&status=active',$user);
    test('Filter isolation','two MISS, different room IDs',[$f1['cache'],$f2['cache'],array_column(rows($f1),'room_id'),array_column(rows($f2),'room_id')],$f1['cache']==='MISS'&&$f2['cache']==='MISS'&&array_column(rows($f1),'room_id')===[1]&&array_column(rows($f2),'room_id')===[2]);
    $q1=getApi('/api/bookings?q='.rawurlencode('бухгалтерии'),$user);$q2=getApi('/api/bookings?q='.rawurlencode('продаж'),$user);
    test('Search isolation','two MISS, IDs 1 and 2',[$q1['cache'],$q2['cache'],array_column(rows($q1),'id'),array_column(rows($q2),'id')],$q1['cache']==='MISS'&&$q2['cache']==='MISS'&&array_column(rows($q1),'id')===[1]&&array_column(rows($q2),'id')===[2]);
    $offset=getApi('/api/bookings?sort=-id&limit=2&offset=2',$user);
    test('Offset isolation','MISS, IDs 3 and 2',[$offset['cache'],array_column(rows($offset),'id')],$offset['cache']==='MISS'&&array_column(rows($offset),'id')===[3,2]);
    $bypass=getApi('/api/bookings?sort=-id&limit=2',$user,true);
    test('Debug bypass','200 BYPASS, identical data',[$bypass['code'],$bypass['cache'],rows($list)===rows($bypass)],$bypass['code']===200&&$bypass['cache']==='BYPASS'&&rows($list)===rows($bypass));
    $redis->expire($roomKey,1);sleep(2);$after=getApi('/api/rooms',$user);
    test('TTL expiry','MISS after expiry',$after['cache'],$after['cache']==='MISS');
    $report=statusPair('/api/reports/summary',$user,'Report');
    $count=fn(array $r):int=>array_sum(array_column(rows($r),'total'));
    $before=$count($report);
    $data=['room_id'=>1,'subject'=>'Тест кеша ЛР10','date'=>'2027-01-15','start_time'=>'10:00','end_time'=>'11:00','participants'=>2];
    $new=callApi('POST','/api/bookings',$data,$user);$id=(int)(rows($new)['id']??0);
    $list=getApi('/api/bookings?sort=-id&limit=2',$user);$report=getApi('/api/reports/summary',$user);
    test('POST invalidates list','201, MISS, new ID first',[$new['code'],$list['cache'],rows($list)[0]['id']??null],$new['code']===201&&$id>0&&$list['cache']==='MISS'&&(rows($list)[0]['id']??null)===$id);
    test('POST invalidates report','MISS, total increases by 1',[$report['cache'],$count($report)],$report['cache']==='MISS'&&$count($report)===$before+1);
    $overlap=callApi('POST','/api/bookings',$data,$user);test('Fresh overlap check','422',$overlap['code'],$overlap['code']===422);
    statusPair("/api/bookings/$id",$user,'New booking card');$key=CacheRevision::bookingItem($id);
    $patch=callApi('PATCH',"/api/bookings/$id",['status'=>'cancelled'],$user);$card=getApi("/api/bookings/$id",$user);
    test('PATCH invalidates card','200, old key absent, MISS cancelled',[$patch['code'],$redis->exists($key),$card['cache'],rows($card)['status']??null],$patch['code']===200&&$redis->exists($key)===0&&$card['cache']==='MISS'&&(rows($card)['status']??null)==='cancelled');
    $list=getApi('/api/bookings?sort=-id&limit=2',$user);$report=getApi('/api/reports/summary',$user);
    test('PATCH invalidates list and report','MISS/MISS, new status, cancelled count 1',[$list['cache'],$report['cache'],rows($list)[0]['status']??null,array_sum(array_column(rows($report),'cancelled'))],$list['cache']==='MISS'&&$report['cache']==='MISS'&&(rows($list)[0]['status']??null)==='cancelled'&&array_sum(array_column(rows($report),'cancelled'))===1);
    getApi("/api/bookings/$id",$user);$del=callApi('DELETE',"/api/bookings/$id",null,$user);$gone=getApi("/api/bookings/$id",$user);$report=getApi('/api/reports/summary',$user);$list=getApi('/api/bookings?sort=-id&limit=2',$user);
    test('DELETE invalidates all booking data','204, 404, report/list MISS, total restored',[$del['code'],$gone['code'],$report['cache'],$list['cache'],$count($report)],$del['code']===204&&$gone['code']===404&&$report['cache']==='MISS'&&$list['cache']==='MISS'&&$count($report)===$before&&$list['total']===5);
    $room=getApi('/api/rooms',$admin);$old=CacheRevision::roomList();
    $new=callApi('POST','/api/rooms',['room_number'=>'T601','capacity'=>8,'location'=>'Тест','equipment'=>'Проектор'],$admin);$rid=(int)(rows($new)['id']??0);
    $room=getApi('/api/rooms',$admin);$report=getApi('/api/reports/summary',$admin);
    test('POST room invalidates directory and report','201, MISS/MISS, 6 rooms, old key absent',[$new['code'],$room['cache'],$report['cache'],count(rows($room)),$redis->exists($old)],$new['code']===201&&$room['cache']==='MISS'&&$report['cache']==='MISS'&&count(rows($room))===6&&$redis->exists($old)===0);
    $patch=callApi('PATCH',"/api/rooms/$rid",['room_number'=>'T602'],$admin);$report=getApi('/api/reports/summary',$admin);$room=getApi('/api/rooms',$admin);
    test('PATCH room refreshes report','200, MISS/MISS, T602',[$patch['code'],$report['cache'],$room['cache'],array_column(rows($report),'room_number')],$patch['code']===200&&$report['cache']==='MISS'&&$room['cache']==='MISS'&&in_array('T602',array_column(rows($report),'room_number'),true));
    $del=callApi('DELETE',"/api/rooms/$rid",null,$admin);$room=getApi('/api/rooms',$admin);$report=getApi('/api/reports/summary',$admin);
    test('DELETE room refreshes data','204, MISS/MISS, 5 rooms',[$del['code'],$room['cache'],$report['cache'],count(rows($room))],$del['code']===204&&$room['cache']==='MISS'&&$report['cache']==='MISS'&&count(rows($room))===5);
    // SET NULL on owner deletion also invalidates cached bookings.
    $new=callApi('POST','/api/users',['name'=>'Тестовый пользователь','email'=>'cache-test@example.com','password'=>'123456'],$admin);$uid=(int)(rows($new)['id']??0);
    $temp=login('cache-test@example.com');$new=callApi('POST','/api/bookings',$data,$temp);$id=(int)(rows($new)['id']??0);
    getApi("/api/bookings/$id",$admin);getApi("/api/bookings/$id",$admin);
    $del=callApi('DELETE',"/api/users/$uid",null,$admin);$card=getApi("/api/bookings/$id",$admin);$oldToken=getApi('/api/bookings',$temp);
    test('Owner deletion and token revocation','204, MISS, user_id null, 401',[$del['code'],$card['cache'],rows($card)['user_id']??null,$oldToken['code']],$del['code']===204&&$card['cache']==='MISS'&&array_key_exists('user_id',rows($card))&&rows($card)['user_id']===null&&$oldToken['code']===401);
    // Advanced task: Redis stats delta and app-level response counts.
    Cache::forget(CacheRevision::roomList());
    $stats1=$redis->info('stats');$hit=0;$miss=0;
    for($i=0;$i<12;$i++){ $x=getApi('/api/rooms',$admin);$hit+=(int)($x['cache']==='HIT');$miss+=(int)($x['cache']==='MISS'); }
    $stats2=$redis->info('stats');$h=$stats2['keyspace_hits']-$stats1['keyspace_hits'];$m=$stats2['keyspace_misses']-$stats1['keyspace_misses'];
    $ratio=$h+$m>0?100*$h/($h+$m):0;
    test('Advanced hit ratio','12 HIT/MISS responses; Redis hit delta > 0',sprintf('HTTP HIT=%d MISS=%d; Redis hits=%d misses=%d ratio=%.2f%%',$hit,$miss,$h,$m,$ratio),$hit===11&&$miss===1&&$h>0&&$m>0);
} catch(Throwable $e){$failed++;echo '[ERROR] '.$e->getMessage().PHP_EOL;}
finally {try{resetDb();}catch(Throwable $e){$failed++;echo '[ERROR] '.$e->getMessage().PHP_EOL;}}
echo "Total: ".($passed+$failed)."\nPassed: $passed\nFailed: $failed\n";
exit($failed?1:0);
