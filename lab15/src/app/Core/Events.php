<?php
declare(strict_types=1);
namespace App\Core;

final class Events
{
    public const TYPES = [
        'login'=>'auth','login_failed'=>'auth','logout'=>'auth',
        'booking_created'=>'data','booking_updated'=>'data','booking_deleted'=>'data',
        'room_created'=>'data','room_updated'=>'data','room_deleted'=>'data',
        'user_created'=>'data','user_updated'=>'data','user_deleted'=>'data',
        'server_error'=>'system','report_requested'=>'data','report_downloaded'=>'data',
        'job_completed'=>'system','job_dead'=>'system','search'=>'search','ai_request'=>'ai',
    ];
    private static ?string $requestId = null;
    public static function requestId(): string
    {
        return self::$requestId ??= bin2hex(random_bytes(8));
    }
    public static function clean(array $data): array
    {
        $out=[];
        foreach ($data as $key=>$value) {
            if (in_array($key,['input_tokens','output_tokens'],true) && is_int($value) && $value>=0) { $out[$key]=$value; continue; }
            $normalized = strtolower(preg_replace('/[^a-z0-9]/i','',(string)$key));
            if (in_array($normalized,['pass','auth','session','accesskey','key','pin'],true)||preg_match('/password|passwd|passphrase|pwd|token|secret|authorization|cookie|apikey|privatekey|credential|sessionid|csrf|bearer/', $normalized)) continue;
            $out[$key] = is_array($value) ? self::clean($value) : (is_string($value) ? \App\Ai\AiGuard::redact($value) : (is_scalar($value)||$value===null ? $value : null));
        }
        return $out;
    }
    public static function changed(array $before,array $after,array $fields): array
    {
        return array_values(array_filter($fields,fn($f)=>($before[$f]??null)!==($after[$f]??null)));
    }
    public static function log(string $type,string $description,array $details=[],?string $entityType=null,?int $entityId=null,?int $userId=null,?string $requestId=null): void
    {
        try {
            if (!isset(self::TYPES[$type])) throw new \InvalidArgumentException('Unknown event type');
            $userId ??= defined('AUTH_USER') ? (int)AUTH_USER['id'] : null;
            $ip=$_SERVER['REMOTE_ADDR']??null;
            if (!is_string($ip)||!filter_var($ip,FILTER_VALIDATE_IP)) $ip=null;
            $id=$requestId??self::requestId();
            if (!preg_match('/^[a-f0-9]{16,32}$/D',$id)) $id=self::requestId();
            $db=Database::getConnection();
            $q=$db->prepare('INSERT INTO events(type,category,user_id,entity_type,entity_id,description,details,ip,request_id) VALUES (:type,:category,:uid,:entity,:eid,:description,CAST(:details AS jsonb),CAST(:ip AS inet),:rid)');
            $q->execute(['type'=>$type,'category'=>self::TYPES[$type],'uid'=>$userId,'entity'=>$entityType,'eid'=>$entityId,'description'=>\App\Ai\AiGuard::redact($description),'details'=>json_encode((object)self::clean($details),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),'ip'=>$ip,'rid'=>$id]);
            self::scheduleExport();
        } catch (\Throwable $e) {
            // Не включаем сообщение исключения: в нём могут оказаться данные запроса.
            error_log('Журнал событий: не удалось записать событие ('.get_class($e).')');
        }
    }
    // SET NX EX и LPUSH в одной операции Redis. Отдельная очередь не мешает ЛР11 и ЛР13.
    public static function scheduleExport(): bool
    {
        if (getenv('CLICKHOUSE_ENABLED') === '0') return false;
        try {
            $prefix=config('queue')['prefix'];
            $job=json_encode(['id'=>bin2hex(random_bytes(8)),'type'=>'events_export','payload'=>[],
                'attempts'=>0,'created_at'=>gmdate(DATE_ATOM)],JSON_THROW_ON_ERROR);
            $lua="if redis.call('SET',KEYS[1],ARGV[1],'NX','EX',60) then if redis.call('LLEN',KEYS[2])==0 then redis.call('LPUSH',KEYS[2],ARGV[1]); return 1 end end return 0";
            return Queue::connection()->eval($lua,[$prefix.'export:scheduled',$prefix.'queue:events',$job],2)===1;
        } catch (\Throwable $e) { error_log('Выгрузка отложена: Redis'); return false; }
    }
    public static function serverError(int $status,?\Throwable $error=null): void
    {
        // Путь берём из URI без query string; неизвестные сегменты не сохраняем.
        $path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)?:'';
        $path=preg_match('#^/api/(login|logout|me|bookings|rooms|users|reports|notifications|queue|events|search|debug)(?:/(?:[0-9]+|summary|download|stats|error))*$#D',$path)?$path:'/api/(other)';
        $details=['status'=>$status,'method'=>$_SERVER['REQUEST_METHOD']??null,'path'=>$path];
        if ($error) $details+=['class'=>get_class($error),'file'=>basename($error->getFile()),'line'=>$error->getLine()];
        self::log('server_error','Ошибка сервера HTTP '.$status,$details);
    }
}
