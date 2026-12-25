<?php
declare(strict_types=1);
// Shared HTTP helper for diagnostics and profiling. Never logs auth tokens.
function labHttp(string $method,string $path,?array $body=null,?string $token=null,array $extra=[],string $base='http://127.0.0.1:8000'):array {
    $headers=array_merge(['Accept: application/json'],$extra);if($token!==null)$headers[]='Authorization: Bearer '.$token;if($body!==null)$headers[]='Content-Type: application/json';
    $ch=curl_init(rtrim($base,'/').$path);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_HEADER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>90]);
    if($body!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    $start=hrtime(true);$raw=curl_exec($ch);$ms=(hrtime(true)-$start)/1e6;
    if($raw===false){$err=curl_error($ch);curl_close($ch);throw new RuntimeException('HTTP connection failed: '.$err);}
    $size=curl_getinfo($ch,CURLINFO_HEADER_SIZE);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    $h=[];foreach(explode("\n",substr($raw,0,$size)) as $line)if(str_contains($line,':')){[$k,$v]=explode(':',$line,2);$h[strtolower(trim($k))]=trim($v);}
    $content=substr($raw,$size);
    return ['status'=>$status,'headers'=>$h,'json'=>json_decode($content,true),'body'=>$content,'bytes'=>strlen($content),'ms'=>$ms];
}
function labLogin(string $email='anna@example.com',string $base='http://127.0.0.1:8000'):string {
    $r=labHttp('POST','/api/login',['email'=>$email,'password'=>'123456'],base:$base);
    if($r['status']!==200||!is_string($r['json']['token']??null))throw new RuntimeException('Login failed: HTTP '.$r['status']);
    return $r['json']['token'];
}
function labProcess(array $args,array $env=[],?string $log=null){
    $log??=sys_get_temp_dir().'/lab16-process-'.bin2hex(random_bytes(5)).'.log';
    $p=proc_open($args,[0=>['file','/dev/null','r'],1=>['file',$log,'w'],2=>['file',$log,'a']],$pipes,BASE_PATH, array_replace(getenv(),$env));
    if(!is_resource($p))throw new RuntimeException('Cannot start process');
    return $p;
}
function labRun(array $args,array $env=[],int $timeout=120):string{
    $log=sys_get_temp_dir().'/lab16-run-'.bin2hex(random_bytes(5)).'.log';
    $p=labProcess($args,$env,$log);$until=microtime(true)+$timeout;$status=null;
    do{$status=proc_get_status($p);if(!$status['running'])break;usleep(100000);}while(microtime(true)<$until);
    if($status['running']){proc_terminate($p,9);proc_close($p);throw new RuntimeException('Process timeout: '.implode(' ',array_slice($args,0,3)));}
    $code=$status['exitcode'];$end=proc_close($p);if($code<0)$code=$end;$out=file_get_contents($log);@unlink($log);
    if($code!==0)throw new RuntimeException('Process failed: '.$out);
    return $out;
}
function labStartServer(int $port,array $env=[],?string $root=null){
    $root??=BASE_PATH;
    $p=labProcess([PHP_BINARY,'-d','memory_limit=512M','-S','127.0.0.1:'.$port,'-t',$root.'/public'],$env+['PHP_CLI_SERVER_WORKERS'=>'1']);
    for($i=0;$i<50;$i++){if($c=@fsockopen('127.0.0.1',$port,$errno,$errstr,.1)){fclose($c);return $p;}usleep(100000);}
    proc_terminate($p);proc_close($p);throw new RuntimeException('Temporary server not ready');
}
