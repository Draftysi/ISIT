<?php
// Настройки приложения.

return [
    'name' => 'Бронирование переговорных комнат',
    'debug' => true,

    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: 5443,
        'dbname' => getenv('DB_NAME') ?: 'room_booking_lab14',
        'user' => getenv('DB_USER') ?: 'postgres',
        'password' => getenv('DB_PASSWORD') ?: 'secret',
    ],

    'clickhouse' => [
        'url' => getenv('CLICKHOUSE_URL') ?: 'http://127.0.0.1:'.(getenv('CLICKHOUSE_PORT') ?: '8125'),
        'database' => 'analytics',
        'user' => getenv('CLICKHOUSE_USER') ?: 'app',
        'password' => getenv('CLICKHOUSE_PASSWORD') ?: 'secret',
        'export_mode' => getenv('EVENT_EXPORT_MODE') ?: 'watermark',
    ],
    'search' => [
        'url' => getenv('OPENSEARCH_URL') ?: 'http://127.0.0.1:9205',
        'alias' => 'bookings14',
    ],
    'token_ttl' => 7200,
    'queue' => [
        'prefix' => 'roomqueue14:',
        'max_attempts' => 3,
        'base_delay' => 2,
        'notification_delay_ms' => 2000,
    ],
    'cache' => [
        'enabled' => getenv('CACHE_ENABLED') !== '0',
        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('REDIS_PORT') ?: 6389),
        'prefix' => 'roomapp14:',
        'timeout' => 0.5,
    ],
];
