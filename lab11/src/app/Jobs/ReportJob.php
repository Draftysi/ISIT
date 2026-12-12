<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Core\Database;
use RuntimeException;

final class ReportJob
{
    public static function path(int $id): string { return BASE_PATH . '/storage/reports/report-' . $id . '.csv'; }

    public static function handle(array $p, string $jobId, int $attempts): void
    {
        $id = (int)$p['report_id'];
        $db = Database::getConnection();
        $q = $db->prepare("UPDATE report_requests SET status='processing',error=NULL WHERE id=:id AND status IN ('queued','processing') RETURNING id");
        $q->execute(['id'=>$id]);
        if (!$q->fetchColumn()) return; // Уже завершён или удалён.
        $path = self::path($id);
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Cannot create report directory');
        $temp = $path . '.tmp';
        $f = fopen($temp,'wb');
        if (!$f) throw new RuntimeException('Cannot open CSV');
        try {
            if (fwrite($f, "\xEF\xBB\xBF") !== 3 || fputcsv($f, ['ID','Комната','Тема','Начало','Окончание','Участники','Статус'], ';','"','') === false) throw new RuntimeException('CSV header');
            $rows = $db->query('SELECT b.id,r.room_number,b.subject,b.starts_at,b.ends_at,b.participants,b.status FROM bookings b JOIN rooms r ON r.id=b.room_id ORDER BY b.id');
            $n = 0;
            while ($row = $rows->fetch(\PDO::FETCH_NUM)) {
                // Защита от выполнения формул в Excel для пользовательских строк.
                foreach ($row as &$v) if (is_string($v) && preg_match('/^[\s]*[=+@-]/u',$v)) $v = "'" . $v;
                unset($v);
                if (fputcsv($f,$row,';','"','') === false) throw new RuntimeException('CSV row');
                $n++;
            }
            if (!fflush($f)) throw new RuntimeException('CSV flush');
        } finally { fclose($f); }
        if (!rename($temp,$path)) throw new RuntimeException('CSV rename');
        $q = $db->prepare("UPDATE report_requests SET status='done',rows_count=:n,finished_at=now(),error=NULL WHERE id=:id");
        $q->execute(['n'=>$n,'id'=>$id]);
    }

    public static function failed(int $id, string $error): void
    {
        $q = Database::getConnection()->prepare("UPDATE report_requests SET status='failed',error=:error,finished_at=now() WHERE id=:id AND status<>'done'");
        $q->execute(['error'=>$error,'id'=>$id]);
    }
}
