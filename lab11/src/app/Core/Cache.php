<?php
declare(strict_types=1);
namespace App\Core;

use Redis;
use RedisException;

final class Cache
{
    private static ?Redis $redis = null;
    private static bool $failed = false;
    private static string $status = 'BYPASS';

    public static function enabled(): bool
    {
        return config('cache')['enabled'] &&
            !(config('debug') && ($_SERVER['HTTP_X_CACHE_MODE'] ?? '') === 'off');
    }

    // Для инвалидации режим обхода чтения не отключает соединение.
    public static function redis(bool $maintenance = false): ?Redis
    {
        if ((!$maintenance && !self::enabled()) || self::$failed) return null;
        if (self::$redis !== null) return self::$redis;
        if (!extension_loaded('redis')) return null;
        try {
            $c = config('cache');
            $redis = new Redis();
            if (!@$redis->connect($c['host'], $c['port'], $c['timeout'])) {
                throw new RedisException('Не удалось подключиться');
            }
            $redis->setOption(Redis::OPT_READ_TIMEOUT, $c['timeout']);
            $redis->setOption(Redis::OPT_PREFIX, $c['prefix']);
            if (!$redis->ping()) throw new RedisException('Нет ответа PING');
            return self::$redis = $redis;
        } catch (RedisException $e) {
            self::fail($e);
            return null;
        }
    }

    private static function fail(RedisException $e): void
    {
        self::$failed = true;
        self::$redis = null;
        error_log('Redis недоступен: ' . $e->getMessage());
    }

    public static function get(string $key): mixed
    {
        $redis = self::redis();
        if ($redis === null) return null;
        try {
            $raw = $redis->get($key);
            return $raw === false ? null : json_decode($raw, true);
        } catch (RedisException $e) {
            self::fail($e);
            return null;
        }
    }

    public static function set(string $key, mixed $value, int $ttl): void
    {
        $redis = self::redis();
        if ($redis === null) return;
        try {
            if (!$redis->setex($key, $ttl, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))) {
                throw new RedisException('SETEX не выполнен');
            }
        } catch (RedisException $e) {
            self::fail($e);
        }
    }

    // Cache-aside: пустой массив — попадание, null не кешируется.
    public static function remember(string $key, int $ttl, callable $load): mixed
    {
        if (self::redis() === null) {
            self::mark('BYPASS');
            return $load();
        }
        $cached = self::get($key);
        if ($cached !== null) {
            self::mark('HIT');
            return $cached;
        }
        $value = $load();
        if ($value !== null && !self::$failed) self::set($key, $value, $ttl);
        self::mark(self::$failed ? 'BYPASS' : 'MISS');
        return $value;
    }

    public static function forget(string ...$keys): void
    {
        $redis = self::redis(true);
        if ($redis === null || !$keys) return;
        try { $redis->del(...$keys); }
        catch (RedisException $e) { self::fail($e); }
    }

    public static function version(string $name): int
    {
        return (int) (self::get($name) ?? 0);
    }

    public static function bump(string $name): void
    {
        $redis = self::redis(true);
        if ($redis === null) return;
        try { $redis->incr($name); }
        catch (RedisException $e) { self::fail($e); }
    }

    public static function status(): string { return self::$status; }

    private static function mark(string $status): void
    {
        self::$status = $status;
        if (PHP_SAPI !== 'cli' && !headers_sent()) header('X-Cache: ' . $status);
    }

    // SCAN ограничен префиксом приложения; FLUSHALL и KEYS не используются.
    public static function flushApp(): int
    {
        $redis = self::redis(true);
        if ($redis === null) return 0;
        $prefix = config('cache')['prefix'];
        $removed = 0;
        try {
            $cursor = '0';
            do {
                // rawCommand не добавляет префикс автоматически.
                $page = $redis->rawCommand('SCAN', $cursor, 'MATCH', $prefix . '*', 'COUNT', '200');
                if (!is_array($page) || count($page) !== 2) throw new RedisException('SCAN не выполнен');
                [$cursor, $keys] = $page;
                foreach ($keys as $key) $removed += (int) $redis->del(substr($key, strlen($prefix)));
            } while ((string) $cursor !== '0');
        } catch (RedisException $e) { self::fail($e); }
        return $removed;
    }
}
