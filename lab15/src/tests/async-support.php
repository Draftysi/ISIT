<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/bin/bootstrap.php';

function api(string $method,string $path,?array $body=null,?string $token=null,bool $sync=false,array $extraHeaders=[]): array {
    $headers=array_merge(['Accept: application/json'],$extraHeaders);
    if ($token) $headers[]='Authorization: Bearer '.$token;
    if ($body!==null) $headers[]='Content-Type: application/json';
    if ($sync) $headers[]='X-Queue-Mode: sync';
    $ch=curl_init('http://127.0.0.1:8000'.$path);
    curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>30]);
    if ($body!==null) curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($body,JSON_THROW_ON_ERROR));
    $start=hrtime(true); $raw=curl_exec($ch); $ms=(hrtime(true)-$start)/1e6;
    if ($raw===false) throw new RuntimeException(curl_error($ch));
    $head=substr($raw,0,curl_getinfo($ch,CURLINFO_HEADER_SIZE));
    $data=substr($raw,strlen($head)); $code=curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    preg_match('/^X-Job-Id:\s*(\S+)/mi',$head,$job); preg_match('/^Location:\s*(\S+)/mi',$head,$loc);
    preg_match('/^X-Request-Id:\s*(\S+)/mi',$head,$rid); preg_match('/^X-Total-Count:\s*(\d+)/mi',$head,$total);
    preg_match('/^X-Search-Engine:\s*(\S+)/mi',$head,$engine); preg_match('/^X-Search-Index-Status:\s*(\S+)/mi',$head,$index);
    return ['engine'=>$engine[1]??null,'index_status'=>$index[1]??null,'request_id'=>$rid[1]??null,'total'=>isset($total[1])?(int)$total[1]:null,'code'=>$code,'job'=>$job[1]??null,'location'=>$loc[1]??null,'data'=>json_decode($data,true),'raw'=>$data,'ms'=>$ms];
}
function signIn(string $email): string {
    $r=api('POST','/api/login',['email'=>$email,'password'=>'123456']);
    if ($r['code']!==200 || !isset($r['data']['token'])) throw new RuntimeException('Login failed: '.$email);
    return $r['data']['token'];
}
function waitFor(callable $condition,float $seconds=30): mixed {
    $end=microtime(true)+$seconds;
    do { $value=$condition(); if ($value) return $value; usleep(100000); } while(microtime(true)<$end);
    throw new RuntimeException('Timeout waiting for condition');
}
function startWorker(string $log,bool $untilEmpty=false) {
    $args=[PHP_BINARY,BASE_PATH.'/bin/worker.php']; if ($untilEmpty) $args[]='--until-empty';
    $p=proc_open($args,[0=>['file','/dev/null','r'],1=>['file',$log,'w'],2=>['file',$log.'.err','w']],$pipes,BASE_PATH);
    if (!is_resource($p)) throw new RuntimeException('Cannot start worker');
    return $p;
}
function finishWorker($p,float $seconds=70): int {
    $status=waitFor(function()use($p){$s=proc_get_status($p);return $s['running']?false:$s;},$seconds);
    $code=$status['exitcode']; $close=proc_close($p);
    return $code>=0?$code:$close;
}
function runWorker(string $log): void {
    $p=startWorker($log,true);
    try { if (finishWorker($p)!==0) throw new RuntimeException('Worker failed: '.$log); }
    finally { if (is_resource($p)) {proc_terminate($p,9);proc_close($p);} }
}
