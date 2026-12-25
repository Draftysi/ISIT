<?php
declare(strict_types=1);
namespace App\Models;
use App\Core\Database;
final class AiJobRepository {
    public function create(int $uid,int $room):int{
        $q=Database::getConnection()->prepare('INSERT INTO ai_jobs(user_id,room_id) VALUES (:uid,:room) RETURNING id');$q->execute(['uid'=>$uid,'room'=>$room]);return (int)$q->fetchColumn();
    }
    public function find(int $id):?array{
        $q=Database::getConnection()->prepare('SELECT id,user_id,room_id,status,result,error,created_at,finished_at FROM ai_jobs WHERE id=:id');$q->execute(['id'=>$id]);return $q->fetch()?:null;
    }
    public function processing(int $id):bool{
        $q=Database::getConnection()->prepare("UPDATE ai_jobs SET status='processing',error=NULL WHERE id=:id AND status IN ('queued','processing')");$q->execute(['id'=>$id]);return $q->rowCount()>0;
    }
    public function finish(int $id,?string $text,?string $error):void{
        $q=Database::getConnection()->prepare("UPDATE ai_jobs SET status=:status,result=:result,error=:error,finished_at=now() WHERE id=:id AND status <> 'done'");$q->execute(['id'=>$id,'status'=>$error===null?'done':'failed','result'=>$text,'error'=>$error]);
    }
}
