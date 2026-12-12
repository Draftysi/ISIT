<?php
declare(strict_types=1);
namespace App\Jobs;

use App\Core\Queue;

final class Jobs
{
    public static function dispatch(string $type, array $payload): ?string
    {
        $job = ['id'=>bin2hex(random_bytes(8)), 'type'=>$type, 'payload'=>$payload,
            'attempts'=>0, 'created_at'=>gmdate(DATE_ATOM)];
        try {
            if (config('debug') && ($_SERVER['HTTP_X_QUEUE_MODE'] ?? '') === 'sync') self::run($job);
            else Queue::push($job);
            return $job['id'];
        } catch (\Throwable $e) {
            error_log('Dispatch: ' . $e->getMessage());
            return null;
        }
    }

    public static function pause(int $milliseconds): void
    {
        $until = hrtime(true) + $milliseconds * 1000000;
        while (($left = $until - hrtime(true)) > 0) usleep((int) min(100000, max(1, ceil($left / 1000))));
    }

    public static function run(array $job): void
    {
        $class = match ($job['type']) {
            'notification'=>NotificationJob::class, 'report'=>ReportJob::class, 'demo'=>DemoJob::class,
            default=>throw new \RuntimeException('Unknown job type'),
        };
        $class::handle($job['payload'], $job['id'], $job['attempts']);
    }
}
