<?php
declare(strict_types=1);
// Запускается трижды внешним сценарием: warm, offline, recovered.
$phase=$argv[1]??'';
$base=rtrim($argv[2]??'http://127.0.0.1:8000','/');
function req(string $method,string $path,?array $data=null,?string $token=null): array {
    global $base;
    $h=['Content-Type: application/json'];if($token)$h[]='Authorization: Bearer '.$token;
    $c=curl_init($base.$path);$o=[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$h,CURLOPT_HEADER=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15];if($data!==null)$o[CURLOPT_POSTFIELDS]=json_encode($data,JSON_UNESCAPED_UNICODE);
    curl_setopt_array($c,$o);$raw=curl_exec($c);if($raw===false)throw new RuntimeException(curl_error($c));$code=curl_getinfo($c,CURLINFO_HTTP_CODE);$head=substr($raw,0,curl_getinfo($c,CURLINFO_HEADER_SIZE));$body=substr($raw,strlen($head));curl_close($c);preg_match('/^X-Cache:\s*(\S+)/mi',$head,$m);return ['code'=>$code,'cache'=>$m[1]??'-','json'=>json_decode($body,true)];
}
try{
    $login=req('POST','/api/login',['email'=>'ivan@example.com','password'=>'123456']);$token=$login['json']['token']??null;if(!$token)throw new RuntimeException('Login failed');
    if($phase==='offline'){
        $patch=req('PATCH','/api/bookings/2',['subject'=>'Изменено при отключенном Redis'],$token);
        if($patch['code']!==200)throw new RuntimeException('Offline update failed');
    }
    $a=req('GET','/api/bookings/2',null,$token);$b=req('GET','/api/bookings/2',null,$token);
    $subject=$b['json']['data']['subject']??'';
    $ok=match($phase){'warm'=>$b['cache']==='HIT','offline'=>$a['cache']==='BYPASS'&&$b['cache']==='BYPASS'&&$subject==='Изменено при отключенном Redis','recovered'=>$a['cache']==='MISS'&&$b['cache']==='HIT'&&$subject==='Изменено при отключенном Redis',default=>false};
    $ok=$ok&&$a['code']===200&&$b['code']===200;
    echo ($ok?'[PASS]':'[FAIL]')." $phase | HTTP {$a['code']}/{$b['code']} | X-Cache {$a['cache']}/{$b['cache']} | subject: $subject\n";
    req('POST','/api/logout',null,$token);exit($ok?0:1);
}catch(Throwable $e){echo '[ERROR] '.$e->getMessage().PHP_EOL;exit(1);}
