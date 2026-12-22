<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\Database;
use App\Core\Queue;
use App\Jobs\Jobs;
use App\Jobs\ReportJob;

final class AsyncApiController
{
    public function create(): void
    {
        $db = Database::getConnection();
        $q = $db->prepare('INSERT INTO report_requests(user_id) VALUES (:id) RETURNING id');
        $q->execute(['id'=>AUTH_USER['id']]);
        $id = (int)$q->fetchColumn();
        $job = Jobs::dispatch('report',['report_id'=>$id,'actor_id'=>(int)AUTH_USER['id']]);
        if ($job === null) {
            ReportJob::failed($id,'Не удалось поставить задачу в очередь');
            json_response(['id'=>$id,'status'=>'failed','error'=>'Не удалось поставить задачу в очередь'],503);
        }
        \App\Core\Events::log('report_requested','Заказан CSV-отчёт',['job_id'=>$job],'report',$id);
        header('Location: /api/reports/'.$id);
        header('X-Job-Id: '.$job);
        json_response($this->row((string)$id),202);
    }

    private function row(string $id): array
    {
        if (!ctype_digit($id) || (int)$id < 1 || (int)$id > 2147483647) json_error('Отчёт не найден',404);
        $q = Database::getConnection()->prepare('SELECT id,user_id,status,rows_count,error,created_at,finished_at FROM report_requests WHERE id=:id');
        $q->execute(['id'=>$id]);
        $row = $q->fetch();
        if (!$row) json_error('Отчёт не найден',404);
        if (AUTH_USER['role'] !== 'admin' && (int)$row['user_id'] !== (int)AUTH_USER['id']) json_error('Недостаточно прав',403);
        return $row;
    }

    public function show(string $id): void { json_response($this->row($id)); }

    public function download(string $id): void
    {
        $row = $this->row($id);
        if ($row['status'] !== 'done') json_error('Отчёт не готов',409);
        $path = ReportJob::path((int)$id);
        if (!is_file($path)) json_error('Файл не найден',404);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="report-'.(int)$id.'.csv"');
        if (readfile($path)!==false) \App\Core\Events::log('report_downloaded','Скачан CSV-отчёт',['rows_count'=>$row['rows_count']],'report',(int)$id);
    }

    public function notifications(): void
    {
        $q = Database::getConnection()->prepare('SELECT id,job_id,message,created_at FROM notifications WHERE user_id=:id ORDER BY id');
        $q->execute(['id'=>AUTH_USER['id']]);
        json_response(['data'=>$q->fetchAll()]);
    }

    public function stats(): void
    {
        if (AUTH_USER['role'] !== 'admin') json_error('Недостаточно прав',403);
        try { $stats = Queue::stats(); } catch (\Throwable $e) { $GLOBALS['event_exception']=$e; json_error('Очередь недоступна',503); }
        json_response($stats);
    }
}
