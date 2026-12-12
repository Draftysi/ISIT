<?php
declare(strict_types=1);
namespace App\Models;
use App\Core\Database;
final class EventRepository
{
    public function buildWhere(array $filters): array
    {
        $parts=[];$params=[];
        foreach (['type','user_id','category','request_id'] as $field) {
            if (isset($filters[$field])) { $parts[]="e.$field=:$field";$params[$field]=$filters[$field]; }
        }
        if (isset($filters['from'])) { $parts[]="e.occurred_at >= (CAST(:from_date AS date)::timestamp AT TIME ZONE 'UTC')";$params['from_date']=$filters['from']; }
        if (isset($filters['to'])) { $parts[]="e.occurred_at < ((CAST(:to_date AS date)+1)::timestamp AT TIME ZONE 'UTC')";$params['to_date']=$filters['to']; }
        return [$parts?' WHERE '.implode(' AND ',$parts):'', $params];
    }
    public function search(array $filters,int $limit,int $offset,string $sort): array
    {
        [$where,$params]=$this->buildWhere($filters);
        $db=Database::getConnection();
        $direction=$sort==='time'?'ASC':'DESC';
        $db->beginTransaction();
        try {
            $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            $q=$db->prepare('SELECT count(*) FROM events e'.$where);$q->execute($params);$total=(int)$q->fetchColumn();
            $q=$db->prepare('SELECT e.*,u.full_name AS user_name FROM events e LEFT JOIN users u ON u.id=e.user_id'.$where." ORDER BY e.occurred_at $direction,e.id $direction LIMIT :lim OFFSET :off");
            foreach($params as $k=>$v) $q->bindValue(':'.$k,$v,is_int($v)?\PDO::PARAM_INT:\PDO::PARAM_STR);
            $q->bindValue(':lim',$limit,\PDO::PARAM_INT);$q->bindValue(':off',$offset,\PDO::PARAM_INT);$q->execute();
            $rows=$q->fetchAll();foreach($rows as &$row) $row['details']=json_decode($row['details'],false,512,JSON_THROW_ON_ERROR);unset($row);
            $db->commit();return ['total'=>$total,'rows'=>$rows];
        } catch(\Throwable $e) { if($db->inTransaction())$db->rollBack();throw $e; }
    }
}
