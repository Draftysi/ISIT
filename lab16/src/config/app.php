<?php
// Настройки приложения.

return [
    'name' => 'Бронирование переговорных комнат',
    'debug' => true,
    'slow_ms' => max(1,(int)(getenv('SLOW_MS') ?: 150)),

    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: 5445,
        'dbname' => getenv('DB_NAME') ?: 'room_booking_lab16',
        'user' => getenv('DB_USER') ?: 'postgres',
        'password' => getenv('DB_PASSWORD') ?: 'secret',
    ],

    'clickhouse' => [
        'url' => getenv('CLICKHOUSE_URL') ?: 'http://127.0.0.1:'.(getenv('CLICKHOUSE_PORT') ?: '8127'),
        'database' => 'analytics',
        'user' => getenv('CLICKHOUSE_USER') ?: 'app',
        'password' => getenv('CLICKHOUSE_PASSWORD') ?: 'secret',
        'export_mode' => getenv('EVENT_EXPORT_MODE') ?: 'outbox',
    ],
    'search' => [
        'url' => getenv('OPENSEARCH_URL') ?: 'http://127.0.0.1:9207',
        'alias' => 'bookings16',
    ],
    'ai' => [
        'mode' => getenv('AI_MODE') ?: 'mock',
        'anthropic_key' => getenv('ANTHROPIC_API_KEY') ?: '',
        'anthropic_url' => getenv('ANTHROPIC_BASE_URL') ?: 'https://api.anthropic.com/v1',
        'anthropic_model' => getenv('ANTHROPIC_MODEL') ?: '',
        'openai_key' => getenv('OPENAI_API_KEY') ?: '',
        'openai_url' => getenv('OPENAI_BASE_URL') ?: 'https://api.openai.com/v1',
        'openai_model' => getenv('OPENAI_MODEL') ?: '',
        'timeout' => 20, 'max_attempts' => 3, 'cache_ttl' => 600,
        'limit' => max(1, (int)(getenv('AI_LIMIT') ?: 20)),
        'daily_tokens' => max(1, (int)(getenv('AI_DAILY_TOKENS') ?: 20000)),
    ],
    'token_ttl' => 7200,
    'queue' => [
        'prefix' => 'roomqueue16:',
        'max_attempts' => 3,
        'base_delay' => 2,
        'notification_delay_ms' => 2000,
    ],
    'cache' => [
        'enabled' => getenv('CACHE_ENABLED') !== '0',
        'host' => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('REDIS_PORT') ?: 6391),
        'prefix' => 'roomapp16:',
        'timeout' => 0.5,
    ],
];
