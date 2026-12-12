<?php
// Настройки приложения.

return [
    'name' => 'Бронирование переговорных комнат',
    'debug' => true,

    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: 5437,
        'dbname' => getenv('DB_NAME') ?: 'room_booking_lab11',
        'user' => getenv('DB_USER') ?: 'postgres',
        'password' => getenv('DB_PASSWORD') ?: 'secret',
    ],

    'token_ttl' => 7200,
    'queue' => [
        'prefix' => 'roomqueue11:',
        'max_attempts' => 3,
        'base_delay' => 2,
        'notification_delay_ms' => 2000,
    ],
    'cache' => [
        'enabled' => getenv('CACHE_ENABLED') !== '0',
        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('REDIS_PORT') ?: 6383),
        'prefix' => 'roomapp11:',
        'timeout' => 0.5,
    ],
];
