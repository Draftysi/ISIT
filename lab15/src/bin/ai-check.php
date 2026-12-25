<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Ai\{AiService,AiException,AnthropicClient,OpenAiClient};
if(!in_array('--stub',$argv,true)){
    $s=new AiService();$cfg=config('ai');echo 'Режим: '.$cfg['mode'].'; модель: '.$s->model().PHP_EOL;
    $result=$s->ask('check',1,'Ответь коротко.','Проверочный запрос без персональных данных.');
    echo 'AI-сервис отвечает: '.$result['text'].PHP_EOL;exit;
}
$port=18915;$log=sys_get_temp_dir().'/lab15-stub-server.log';
$p=proc_open([PHP_BINARY,'-S','127.0.0.1:'.$port,__DIR__.'/ai-stub.php'],[0=>['file','/dev/null','r'],1=>['file',$log,'w'],2=>['file',$log,'a']],$pipes,BASE_PATH);
if(!is_resource($p))throw new RuntimeException('Cannot start stub');
$pass=0;$fail=0;
function ck(string $name,bool $ok,string $actual=''):void{global $pass,$fail;echo ($ok?'[PASS] ':'[FAIL] ').$name.($actual!==''?' | '.$actual:'').PHP_EOL;$ok?$pass++:$fail++;}
try{
    $ready=false;for($i=0;$i<30;$i++){if($c=@fsockopen('127.0.0.1',$port,$errno,$errstr,.1)){fclose($c);$ready=true;break;}usleep(100000);}if(!$ready)throw new RuntimeException('Stub not ready');
    foreach(['Claude'=>AnthropicClient::class,'OpenAI'=>OpenAiClient::class] as $name=>$class){
        $client=new $class('http://127.0.0.1:'.$port.'/v1','stub-only','test-model',1);
        $r=$client->complete('instruction','normal');ck($name.' success: text + tokens',($r['input_tokens']>0&&$r['output_tokens']>0&&$r['text']!==''),json_encode($r,JSON_UNESCAPED_UNICODE));
        foreach([['401',401,false],['400',400,false],['500',500,true],['429',429,true],['badjson',502,false],['missing',502,false],['timeout',502,true]] as [$input,$code,$retry]){
            $ok=false;try{$client->complete('instruction',$input);}catch(AiException $e){$ok=$e->getCode()===$code&&$e->retryable===$retry&&($input!=='429'||$e->retryAfter===1)&&!str_contains($e->getMessage(),'SYNTHETIC');}
            ck($name.' '.$input,$ok,'expected '.$code.'; retry='.($retry?'yes':'no'));
            if($input==='timeout')sleep(3);
        }
        $bad=new $class('http://127.0.0.1:'.$port.'/v1','wrong-key','test-model',1);$ok=false;try{$bad->complete('instruction','normal');}catch(AiException $e){$ok=$e->getCode()===401&&!$e->retryable&&!str_contains($e->getMessage(),'SYNTHETIC');}ck($name.' неверный ключ',$ok);
        $attempt=0;$wait=[];$service=new AiService($client,function(int $ms)use(&$wait){$wait[]=$ms;});
        $r=$service->callWithRetry('instruction','unstable-'.bin2hex(random_bytes(6)),[],$attempt);ck($name.' нестабильный: 3 попытки',$attempt===3&&$wait===[500,1000],json_encode($wait));
        $attempt=0;$ok=false;try{$service->callWithRetry('instruction','401',[],$attempt);}catch(AiException $e){$ok=$attempt===1;}ck($name.' неверный ключ: без повторов',$ok);
        $attempt=0;$wait=[];$ok=false;try{$service->callWithRetry('instruction','429',[],$attempt);}catch(AiException $e){$ok=$e->getCode()===429&&$attempt===3&&$wait===[1000,1000];}ck($name.' Retry-After соблюдён, максимум 3 попытки',$ok,json_encode($wait));
    }
}finally{proc_terminate($p);proc_close($p);}
echo "Total: ".($pass+$fail)."; Passed: $pass; Failed: $fail\n";exit($fail?1:0);
