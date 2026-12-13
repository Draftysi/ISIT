<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Core\{ClickHouse,Database,Queue};
final class EventsExportJob
{
    public static function exportBatch(string $mode='watermark'): int
    {
        if(!in_array($mode,['watermark','outbox'],true))throw new \InvalidArgumentException('Invalid export mode');
        $db=Database::getConnection();
        $last=(int)ClickHouse::query('SELECT max(id) AS last FROM events')[0]['last'];
        $from=$mode==='outbox'?'events_outbox o JOIN events e ON e.id=o.event_id':'events e';
        $where=$mode==='outbox'?'':' WHERE e.id > :last';
        $sql="SELECT e.id, to_char(e.occurred_at AT TIME ZONE 'UTC','YYYY-MM-DD HH24:MI:SS.MS') AS occurred_at,
          e.type,e.category,coalesce(e.user_id,0) AS user_id,coalesce(u.full_name,'') AS user_name,coalesce(u.role,'') AS user_role,
          coalesce(e.entity_type,'') AS entity_type,coalesce(e.entity_id,0) AS entity_id,e.description,e.details::text AS details,
          coalesce(host(e.ip),'') AS ip,e.request_id FROM $from LEFT JOIN users u ON u.id=e.user_id $where ORDER BY e.id LIMIT 5000";
        $q=$db->prepare($sql);$q->execute($mode==='watermark'?['last'=>$last]:[]);$rows=$q->fetchAll();
        if(!$rows)return 0;
        $ids=array_map(fn($r)=>(int)$r['id'],$rows);$idList=implode(',',$ids);
        // В outbox повтор после неопределённого HTTP-ответа сверяет именно ID, не max(id).
        if($mode==='outbox'){
            $existing=array_column(ClickHouse::query("SELECT id FROM events WHERE id IN ($idList)"),'id');
            $known=array_fill_keys($existing,true);$rows=array_values(array_filter($rows,fn($r)=>!isset($known[$r['id']])));
        }
        foreach($rows as &$row)foreach(['id','user_id','entity_id'] as $k)$row[$k]=(int)$row[$k];unset($row);
        ClickHouse::insert($rows);
        $db->exec("DELETE FROM events_outbox WHERE event_id IN ($idList)");
        return count($ids);
    }
    public static function exportAll(?string $mode=null): int
    {
        $mode??=config('clickhouse')['export_mode'];$r=Queue::connection();$key=config('queue')['prefix'].'export:lock';$token=bin2hex(random_bytes(16));
        if(!$r->set($key,$token,['nx','ex'=>300]))throw new \RuntimeException('Export locked',409);
        $db=Database::getConnection();$locked=false;
        try{
            $locked=in_array($db->query('SELECT pg_try_advisory_lock(140014)')->fetchColumn(),[true,1,'1','t'],true);
            if(!$locked)throw new \RuntimeException('Export locked in PostgreSQL',409);
            $total=0;
            while(true){
                if($r->eval("if redis.call('GET',KEYS[1])==ARGV[1] then return redis.call('EXPIRE',KEYS[1],300) end return 0",[$key,$token],1)!==1)throw new \RuntimeException('Export lease lost');
                $n=self::exportBatch($mode);$total+=$n;if(!$n)break;
            }
            return $total;
        }finally{
            if($locked)$db->query('SELECT pg_advisory_unlock(140014)');
            $r->eval("if redis.call('GET',KEYS[1])==ARGV[1] then return redis.call('DEL',KEYS[1]) end return 0",[$key,$token],1);
        }
    }
    public static function handle(array $payload,string $jobId,int $attempts): void
    {
        Queue::connection()->del(config('queue')['prefix'].'export:scheduled');
        try { echo 'Exported: '.self::exportAll().PHP_EOL; }
        catch(\Throwable $e){if($e->getCode()===503){error_log('Выгрузка отложена: ClickHouse недоступен');return;}throw $e;}
    }
}
