<?php
declare(strict_types=1);
namespace App\Core;

use Redis;
use RuntimeException;

final class Queue
{
    private static ?Redis $redis = null;
    private static string $queue = 'default';
    public static function select(string $name): void {
        if (!in_array($name,['default','search','events'],true)) throw new RuntimeException('Invalid queue');
        self::$queue=$name;
    }
    public static function selected(): string { return self::$queue; }

    public static function connection(): Redis
    {
        if (self::$redis !== null) return self::$redis;
        $c = config('cache');
        $r = new Redis();
        if (!@$r->connect($c['host'], $c['port'], $c['timeout'])) {
            throw new RuntimeException('Redis недоступен');
        }
        $r->setOption(Redis::OPT_READ_TIMEOUT, 5.0);
        return self::$redis = $r;
    }

    private static function key(string $suffix = ''): string
    {
        return config('queue')['prefix'] . 'queue:' . self::$queue . $suffix;
    }

    // Один воркер на очередь в рамках этого проекта. Блокировка снимается ОС при kill -9.
    public static function lock()
    {
        $dir = BASE_PATH . '/storage';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('storage');
        $f = fopen($dir . '/queue-' . self::$queue . '.lock', 'c');
        if (!$f || !flock($f, LOCK_EX | LOCK_NB)) throw new RuntimeException('Остановите другой воркер перед запуском или сбросом');
        return $f;
    }

    public static function push(array $job): void
    {
        if (self::connection()->lPush(self::key(), self::encode($job)) === false) throw new RuntimeException('LPUSH failed');
    }

    private static function encode(array $job): string
    {
        return json_encode($job, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public static function reserve(int $timeout = 2): ?array
    {
        $raw = self::connection()->blmove(self::key(), self::key(':processing'), 'RIGHT', 'LEFT', $timeout);
        if ($raw === false || $raw === null) return null;
        try {
            $job = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($job) || !isset($job['id'], $job['type'], $job['payload'], $job['attempts'])) throw new RuntimeException('Invalid job');
        } catch (\Throwable $e) {
            self::transition($raw, self::key(':dead'), self::encode(['raw'=>$raw,'error'=>$e->getMessage()]), 0);
            return null;
        }
        return [$job, $raw];
    }

    public static function ack(string $raw): void
    {
        if (self::connection()->lRem(self::key(':processing'), $raw, 1) !== 1) throw new RuntimeException('ACK: job not found');
    }

    // Перенос и удаление исходной записи выполняются атомарно.
    private static function transition(string $raw, string $dest, string $value, int $at): void
    {
        $lua = <<<'LUA'
if not redis.call('LPOS', KEYS[1], ARGV[1]) then return 0 end
if tonumber(ARGV[3]) > 0 then redis.call('ZADD',KEYS[2],ARGV[3],ARGV[2])
else redis.call('LPUSH',KEYS[2],ARGV[2]) end
return redis.call('LREM',KEYS[1],1,ARGV[1])
LUA;
        if (self::connection()->eval($lua, [self::key(':processing'), $dest, $raw, $value, $at], 2) !== 1) throw new RuntimeException('Queue transition failed');
    }

    public static function fail(array $job, string $raw, string $error): bool
    {
        $job['attempts']++;
        $job['error'] = $error;
        $dead = $job['attempts'] >= config('queue')['max_attempts'];
        $at = $dead ? 0 : time() + config('queue')['base_delay'] * (2 ** ($job['attempts'] - 1));
        self::transition($raw, self::key($dead ? ':dead' : ':delayed'), self::encode($job), $at);
        return $dead;
    }

    public static function promote(): int
    {
        $lua = <<<'LUA'
local jobs=redis.call('ZRANGEBYSCORE',KEYS[1],'-inf',ARGV[1],'LIMIT',0,100)
for _,job in ipairs(jobs) do
 redis.call('LPUSH',KEYS[2],job)
 redis.call('ZREM',KEYS[1],job)
end
return #jobs
LUA;
        $n = self::connection()->eval($lua, [self::key(':delayed'), self::key(), time()], 2);
        if (!is_int($n)) throw new RuntimeException('Promote failed');
        return $n;
    }

    public static function recover(): int
    {
        $n = 0;
        while (true) {
            $raw = self::connection()->lMove(self::key(':processing'), self::key(), 'LEFT', 'RIGHT');
            if ($raw === false || $raw === null) return $n;
            $n++;
        }
    }

    public static function stats(): array
    {
        $r = self::connection();
        $pending = $r->lRange(self::key(), 0, -1);
        if (!is_array($pending)) throw new RuntimeException('Queue read failed');
        $oldest = null;
        foreach ($pending as $raw) {
            $created = strtotime((string)(json_decode($raw, true)['created_at'] ?? ''));
            if ($created !== false) $oldest = $oldest === null ? $created : min($oldest, $created);
        }
        return ['queued'=>count($pending), 'processing'=>$r->lLen(self::key(':processing')),
            'delayed'=>$r->zCard(self::key(':delayed')), 'dead'=>$r->lLen(self::key(':dead')),
            'oldest_queued_age_seconds'=>$oldest === null ? null : max(0, time()-$oldest)];
    }

    public static function dead(): array
    {
        return self::connection()->lRange(self::key(':dead'), 0, -1);
    }

    public static function clear(): void
    {
        self::connection()->del(self::key(), self::key(':processing'), self::key(':delayed'), self::key(':dead'));
    }
}
