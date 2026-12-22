CREATE TABLE IF NOT EXISTS events (
    id UInt64,
    occurred_at DateTime64(3, 'UTC'),
    type LowCardinality(String),
    category LowCardinality(String),
    user_id UInt32,
    user_name String,
    user_role LowCardinality(String),
    entity_type LowCardinality(String),
    entity_id UInt64,
    description String,
    details String,
    ip String,
    request_id String
) ENGINE = MergeTree
PARTITION BY toYYYYMM(occurred_at)
ORDER BY (toDate(occurred_at), type, id);
CREATE TABLE IF NOT EXISTS events_daily (
    day Date,
    type LowCardinality(String),
    total UInt64
) ENGINE = SummingMergeTree
PARTITION BY toYYYYMM(day)
ORDER BY (day,type);
CREATE MATERIALIZED VIEW IF NOT EXISTS events_daily_mv TO events_daily AS
SELECT toDate(occurred_at) AS day, type, count() AS total FROM events GROUP BY day,type;
