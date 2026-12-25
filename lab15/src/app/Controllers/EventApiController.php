<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\Events;
use App\Models\EventRepository;
final class EventApiController
{
    private function integer(string $key,int $default,int $min,int $max): int
    {
        $v=$_GET[$key]??(string)$default;
        if(!is_string($v)||!ctype_digit($v)||(int)$v<$min||(int)$v>$max) json_error('Некорректный '.$key,422);
        return (int)$v;
    }
    public function index(): void
    {
        if(AUTH_USER['role']!=='admin') json_error('Недостаточно прав',403);
        $f=[];
        foreach(['type','category','request_id','from','to'] as $key) {
            if(!isset($_GET[$key]))continue;
            $v=$_GET[$key];if(!is_string($v))json_error('Некорректный '.$key,422);
            $ok=match($key) {
                'type'=>isset(Events::TYPES[$v]),'category'=>in_array($v,['auth','data','system','search','ai'],true),
                'request_id'=>preg_match('/^[a-f0-9]{16,32}$/D',$v)===1,
                default=>preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)===1 && checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4)),
            };
            if(!$ok)json_error('Некорректный '.$key,422);$f[$key]=$v;
        }
        if(isset($_GET['user_id']))$f['user_id']=$this->integer('user_id',1,1,2147483647);
        if(isset($f['from'],$f['to'])&&$f['from']>$f['to'])json_error('Некорректный период',422);
        $sort=$_GET['sort']??'-time';if(!is_string($sort)||!in_array($sort,['time','-time'],true))json_error('Некорректный sort',422);
        $result=(new EventRepository())->search($f,$this->integer('limit',50,1,500),$this->integer('offset',0,0,2147483647),$sort);
        header('X-Total-Count: '.$result['total']);json_response(['data'=>$result['rows']]);
    }
    public function debugError(): void
    {
        if(!config('debug')||AUTH_USER['role']!=='admin')json_error('Ресурс не найден',404);
        throw new \RuntimeException('Учебная ошибка');
    }
}
