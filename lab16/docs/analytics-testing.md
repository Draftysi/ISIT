# Проверки ClickHouse и выгрузки

| Проверка | Ожидаемый результат | Фактический результат | Итог |
|---|---|---|---|
| ClickHouse version | 25.8.x | "25.8.33.6" | PASS |
| HTTP parameters | id 5 and literal string | {"id":5,"q":"x' OR 1=1"} | PASS |
| SQL error | non-200 with error text | true | PASS |
| MergeTree key | monthly partition; date/type/id | "CREATE TABLE analytics.events\n(\n    `id` UInt64,\n    `occurred_at` DateTime64(3, 'UTC'),\n    `type` LowCardinality(String),\n    `category` LowCardinality(String),\n    `user_id` UInt32,\n    `user_name` String,\n    `user_role` LowCardinality(String),\n    `entity_type` LowCardinality(String),\n    `entity_id` UInt64,\n    `description` String,\n    `details` String,\n    `ip` String,\n    `request_id` String\n)\nENGINE = MergeTree\nPARTITION BY toYYYYMM(occurred_at)\nORDER BY (toDate(occurred_at), type, id)\nSETTINGS index_granularity = 8192" | PASS |
| Coalescing | one queued task | {"queued":1,"processing":0,"delayed":0,"dead":0,"oldest_queued_age_seconds":1} | PASS |
| Worker stopped | PG >= 3, CH = 0 | [3,0,0] | PASS |
| Worker export | PG = CH = unique | [3,3,3] | PASS |
| Repeat export | 0 new; counts unchanged | [0,[3,3,3]] | PASS |
| Redis lock | concurrent export rejected | true | PASS |
| Watermark limitation | late smaller ID missed | [4,5,0,0] | PASS |
| Transactional outbox | late ID recovered once; counts equal | [1,1,[5,5,5]] | PASS |
| Outbox retry | already inserted ID not duplicated | [1,[5,5,5]] | PASS |
| Materialized view | same day/type counts | [[{"day":"2026-12-25","type":"login","total":4},{"day":"2026-12-25","type":"logout","total":1}],[{"day":"2026-12-25","type":"login","total":4},{"day":"2026-12-25","type":"logout","total":1}]] | PASS |
| TTL schema | 90-day expiry configured | "CREATE TABLE analytics.events_probe\n(\n    `id` UInt64,\n    `occurred_at` DateTime64(3, 'UTC')\n)\nENGINE = MergeTree\nORDER BY id\nTTL toDateTime(occurred_at) + toIntervalDay(90)\nSETTINGS index_granularity = 8192" | PASS |

Total: 14; Passed: 14
