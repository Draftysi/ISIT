<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Core\Database;

final class NotificationJob
{
    public static function handle(array $p, string $id, int $attempts): void
    {
        // Имитация задержки внешней доставки для учебного измерения.
        Jobs::pause(config('queue')['notification_delay_ms']);
        $q = Database::getConnection()->prepare("INSERT INTO notifications(job_id,user_id,message)
            SELECT :job, id, :message FROM users WHERE role='admin' AND id <> :actor
            ON CONFLICT (job_id,user_id) DO NOTHING");
        $q->execute(['job'=>$id, 'actor'=>$p['actor_id'], 'message'=>sprintf('Бронирование №%d «%s»: статус %s', $p['booking_id'], $p['subject'], $p['new_status'])]);
    }
}
