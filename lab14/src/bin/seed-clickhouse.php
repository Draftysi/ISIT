<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';require __DIR__.'/benchmark-data.php';
use App\Core\ClickHouse as CH;
$n=benchCount($argv);$anchor=gmdate('Y-m-d').' 00:00:00';file_put_contents('/work/docs/benchmark-settings.json',json_encode(['count'=>$n,'anchor'=>$anchor],JSON_PRETTY_PRINT)."\n");
foreach(['events_big_daily_mv','events_big_daily','events_big'] as $t)CH::request('DROP TABLE IF EXISTS '.$t);
CH::request('CREATE TABLE events_big (id UInt64,occurred_at DateTime64(3,\'UTC\'),type LowCardinality(String),category LowCardinality(String),user_id UInt32,details String) ENGINE=MergeTree PARTITION BY toYYYYMM(occurred_at) ORDER BY (toDate(occurred_at),type,id)');
CH::request('CREATE TABLE events_big_daily(day Date,type LowCardinality(String),total UInt64) ENGINE=SummingMergeTree PARTITION BY toYYYYMM(day) ORDER BY (day,type)');
CH::request('CREATE MATERIALIZED VIEW events_big_daily_mv TO events_big_daily AS SELECT toDate(occurred_at) AS day,type,count() AS total FROM events_big GROUP BY day,type');
$start=hrtime(true);
CH::request(<<<'SQL'
INSERT INTO events_big SELECT number+1,toDateTime64({anchor:String},3,'UTC')-toIntervalSecond(1+((number*37)%2592000)),
 arrayElement(['login','booking_created','booking_updated','search','server_error'],1+number%5),
 arrayElement(['auth','data','data','search','system'],1+number%5),toUInt32(1+number%101),concat('{"took_ms":',toString(5+number%200),'}')
FROM numbers({n:UInt64}) SETTINGS max_threads=2,max_insert_threads=1,max_insert_block_size=100000,min_insert_block_size_rows=100000,min_insert_block_size_bytes=10000000
SQL,['anchor'=>$anchor,'n'=>$n],null,300);
printf("ClickHouse inserted: %d; time: %.3f s; anchor UTC: %s\n",(int)CH::query('SELECT count() AS n FROM events_big')[0]['n'],(hrtime(true)-$start)/1e9,$anchor);
