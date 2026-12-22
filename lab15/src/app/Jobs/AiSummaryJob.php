<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Models\AiJobRepository;
use App\Core\Database;
use App\Ai\{AiService,AiFeatures,AiException};
final class AiSummaryJob {
    public static function handle(array $p,string $jobId,int $attempts):void{
        $id=(int)$p['ai_job_id'];$repo=new AiJobRepository();
        if(!$repo->processing($id))return;
        $row=$repo->find($id);if(!$row)return;
        try{
            // Перепроверяем роль в БД, не доверяем данным очереди.
            $q=Database::getConnection()->prepare('SELECT role FROM users WHERE id=:id');$q->execute(['id'=>$row['user_id']]);$role=$q->fetchColumn();
            if(!$role)throw new AiException('Пользователь не найден',403);
            [$system,$user]=AiFeatures::roomPrompt((int)$row['room_id'],(int)$row['user_id'],$role==='admin');
            $r=(new AiService())->ask('room_summary',(int)$row['user_id'],$system,$user);
            $repo->finish($id,$r['text'],null);
        }catch(AiException $e){
            // AI-сервис уже сам повторил временные ошибки. В очереди повторов AI не делаем.
            $repo->finish($id,null,'Не удалось составить резюме расписания (AI HTTP '.$e->getCode().')');
        }catch(\Throwable){$repo->finish($id,null,'Не удалось составить резюме расписания');}
    }
}
