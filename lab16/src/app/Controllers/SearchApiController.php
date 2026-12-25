<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\{Search,Events};
final class SearchApiController
{
    private function integer(string $key,int $default,int $min,int $max): int {
        $v=$_GET[$key]??(string)$default;
        if(!is_string($v)||!ctype_digit($v)||(int)$v<$min||(int)$v>$max)json_error('Некорректный '.$key,422);
        return (int)$v;
    }
    public function index(): void { $this->find(false); }
    public function suggest(): void { $this->find(true); }
    private function find(bool $suggest): void {
        $q=$_GET['q']??''; $status=$_GET['status']??'';
        if(!is_string($q)||!mb_check_encoding($q,'UTF-8')||($q=trim($q))===''||mb_strlen($q)>200||preg_match('/[\x00-\x1f]/',$q))json_error('Введите поисковый запрос (1–200 символов)',422);
        if(!is_string($status)||!in_array($status,['','active','done','cancelled'],true))json_error('Некорректный статус',422);
        $room=isset($_GET['room_id'])?$this->integer('room_id',1,1,2147483647):null;
        $limit=$suggest?5:$this->integer('limit',10,1,100);$offset=$suggest?0:$this->integer('offset',0,0,9999);
        if($offset+$limit>10000)json_error('Глубина поиска не более 10000',422);
        $start=hrtime(true);$engine='opensearch';
        try {
            if(getenv('SEARCH_ENABLED')==='0')throw new \RuntimeException('Search disabled',503);
            if(config('debug')&&($_SERVER['HTTP_X_SEARCH_MODE']??'')==='postgres')throw new \RuntimeException('Forced fallback',503);
            $result=Search::search($q,$status,$room,$limit,$offset,$suggest);
        }catch(\RuntimeException $e){if($e->getCode()!==503)throw $e;$engine='postgres';$result=Search::postgres($q,$status,$room,$limit,$offset,false,$suggest);}
        $ms=round((hrtime(true)-$start)/1e6,3);
        if(!$suggest){
            $logged=mb_substr($q,0,120);
            // Не сохранять очевидные email, длинные токены или запросы, явно содержащие секреты.
            if(preg_match('/@|password|passwd|token|secret|bearer|парол|токен|[a-z0-9_-]{32,}/iu',$logged))$logged='[redacted]';
            Events::log('search','Полнотекстовый поиск',['query'=>$logged,'found'=>$result['total'],'took_ms'=>$ms,'engine'=>$engine,'status'=>$status,'room_id'=>$room]);
        }
        header('X-Search-Engine: '.$engine);
        json_response($result+['engine'=>$engine,'took_ms'=>$ms,'message'=>$result['total']===0?'Ничего не найдено':($engine==='postgres'?'Упрощённый поиск PostgreSQL':'')]);
    }
}
