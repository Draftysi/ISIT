<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Core\Database;

final class DemoJob
{
    public static function handle(array $p, string $id, int $attempts): void
    {
        $mode = $p['mode'] ?? 'normal';
        Jobs::pause($mode === 'slow' ? 20000 : 1000);
        if ($mode === 'fail' || ($mode === 'flaky' && $attempts < 2)) throw new \RuntimeException('Учебная ошибка: ' . $mode);
        $q = Database::getConnection()->prepare('INSERT INTO demo_results(job_id) VALUES (:id) ON CONFLICT DO NOTHING');
        $q->execute(['id'=>$id]);
    }
}
