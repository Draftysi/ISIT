<?php
declare(strict_types=1);
namespace App\Ai;
use App\Core\{Queue,Events};
final class AiService {
    public function __construct(private ?AiClient $client=null,private $sleep=null) {
        $c=config('ai');
        $this->client??=match($c['mode']){
            'mock'=>new MockClient(),
            'anthropic'=>new AnthropicClient($c['anthropic_url'],$c['anthropic_key'],$c['anthropic_model'],$c['timeout']),
            'openai'=>new OpenAiClient($c['openai_url'],$c['openai_key'],$c['openai_model'],$c['timeout']),
            default=>throw new AiException('Неизвестный AI_MODE',422),
        };
        $this->sleep??=static fn(int $ms)=>usleep($ms*1000);
    }
    public function model():string{return $this->client->model();}
    private function key(int $uid,string $system,string $user,array $options):string {
        return config('cache')['prefix'].'ai:answer:'.$uid.':'.hash('sha256',json_encode([config('ai')['mode'],$this->model(),$system,$user,$options],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    }
    public function cacheGet(string $key):?array {
        if(config('debug')&&($_SERVER['HTTP_X_CACHE_MODE']??'')==='off')return null;
        $raw=Queue::connection()->get($key);
        return is_string($raw)?json_decode($raw,true):null;
    }
    public function cacheSet(string $key,array $value):void {
        if(config('debug')&&($_SERVER['HTTP_X_CACHE_MODE']??'')==='off')return;
        Queue::connection()->setex($key,config('ai')['cache_ttl'],json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    }
    public function checkLimit(int $uid):void {
        $limit=config('ai')['limit'];
        if(config('debug')&&isset($_SERVER['HTTP_X_AI_LIMIT'])&&ctype_digit($_SERVER['HTTP_X_AI_LIMIT']))$limit=max(1,min($limit,(int)$_SERVER['HTTP_X_AI_LIMIT']));
        $key=config('cache')['prefix'].'ai:limit:'.$uid.':'.intdiv(time(),60);
        $ttl=60-time()%60;
        $lua="local n=redis.call('INCR',KEYS[1]); if n==1 then redis.call('EXPIRE',KEYS[1],ARGV[1]) end; return n";
        $count=Queue::connection()->eval($lua,[$key,$ttl],1);
        if(!is_int($count))throw new AiException('Счётчик AI недоступен',503);
        if($count>$limit)throw new AiException('Лимит запросов AI исчерпан',429,false,$ttl);
    }
    // Дополнительная сложность: резерв до запроса, затем фиксация фактических токенов.
    private function reserveBudget(int $uid,int $reserve):string {
        $key=config('cache')['prefix'].'ai:budget:'.$uid.':'.gmdate('Y-m-d');
        $ttl=86400-time()%86400;
        $lua="local n=tonumber(redis.call('GET',KEYS[1]) or '0'); if n+tonumber(ARGV[1])>tonumber(ARGV[2]) then return 0 end; redis.call('INCRBY',KEYS[1],ARGV[1]); redis.call('EXPIRE',KEYS[1],ARGV[3]); return 1";
        if(Queue::connection()->eval($lua,[$key,$reserve,config('ai')['daily_tokens'],$ttl],1)!==1)throw new AiException('Суточный бюджет токенов исчерпан',429,false,$ttl);
        return $key;
    }
    private function settleBudget(string $key,int $reserve,int $actual):void {
        $lua="if redis.call('EXISTS',KEYS[1])==1 then redis.call('INCRBY',KEYS[1],ARGV[1]); return 1 end return 0";
        Queue::connection()->eval($lua,[$key,$actual-$reserve],1);
    }
    public function callWithRetry(string $system,string $user,array $options=[],int &$attempts=0):array {
        for($i=1;$i<=config('ai')['max_attempts'];$i++){
            $attempts=$i;
            try{return $this->client->complete($system,$user,$options);}
            catch(AiException $e){
                if(!$e->retryable||$i>=config('ai')['max_attempts']||$e->retryAfter>20)throw $e;
                ($this->sleep)(max(500*(2**($i-1)),1000*$e->retryAfter));
            }
        }
        throw new AiException('AI-сервис недоступен',502);
    }
    public function ask(string $function,int $uid,string $system,string $user,?callable $validate=null,array $options=[]):array {
        $start=hrtime(true);$r=null;$status='error';$attempts=0;$code=200;$reservation=null;$reserve=0;
        $system=AiGuard::redact($system);$user=AiGuard::redact($user);
        $model=$this->model();$key=$this->key($uid,$system,$user,$options);
        try{
            // Кеш содержит уже проверенный результат; при HIT лимит и бюджет не меняются.
            $cached=$this->cacheGet($key);
            if($cached!==null){
                $r=$cached;$status='cached';$cache='HIT';
            }else{
                $this->checkLimit($uid);
                $reserve=strlen($system)+strlen($user)+($options['max_tokens']??500)+100;
                $reservation=$this->reserveBudget($uid,$reserve);
                $r=$this->callWithRetry($system,$user,$options,$attempts);
                // В случае повторов сохраняем консервативный резерв на неизвестный расход предыдущих попыток.
                $this->settleBudget($reservation,$reserve,$r['input_tokens']+$r['output_tokens']+($attempts-1)*$reserve);
                $reservation=null;
                if($validate)$r['value']=$validate($r['text']);
                $this->cacheSet($key,$r);$status='success';$cache=(config('debug')&&($_SERVER['HTTP_X_CACHE_MODE']??'')==='off')?'BYPASS':'MISS';
            }
            if(PHP_SAPI!=='cli'){header('X-AI-Cache: '.$cache);header('X-AI-Model: '.preg_replace('/[^a-zA-Z0-9._:\/-]/','',$model));}
            return $r+['cache'=>$cache,'cached'=>$cache==='HIT','model'=>$model,'took_ms'=>round((hrtime(true)-$start)/1e6,2)];
        }catch(AiException $e){$code=$e->getCode();$status=$code===429?'rate_limited':'error';throw $e;}
        catch(\Throwable){$code=503;throw new AiException('AI-сервис или Redis недоступен',503);}
        finally{
            // При таймауте расход неизвестен: оставляем резерв до конца суток.
            if($reservation!==null&&$attempts===0)try{$this->settleBudget($reservation,$reserve,0);}catch(\Throwable){}
            Events::log('ai_request','Обращение к AI-сервису',[
                'function'=>$function,'model'=>AiGuard::redact($model),'input_chars'=>mb_strlen($system.$user),'output_chars'=>isset($r['text'])?mb_strlen($r['text']):0,
                'input_tokens'=>$status==='cached'?0:($r['input_tokens']??0),'output_tokens'=>$status==='cached'?0:($r['output_tokens']??0),
                'took_ms'=>round((hrtime(true)-$start)/1e6,2),'status'=>$status,'http_code'=>$code,'attempts'=>$attempts,
            ],userId:$uid);
        }
    }
}
