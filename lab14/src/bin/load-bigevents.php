<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';require __DIR__.'/benchmark-data.php';use App\Core\Database;
$cfg=config('db');if($cfg['dbname']!=='room_booking_lab14'||!in_array($cfg['host'],['db','127.0.0.1'],true))throw new RuntimeException('Only LAB14');
$s=benchSettings();$db=Database::getConnection();$db->exec('DROP TABLE IF EXISTS events_big');$start=hrtime(true);
$q=$db->prepare(<<<'SQL'
CREATE TABLE events_big AS SELECT (i+1)::bigint AS id,CAST(:anchor AS timestamp) AT TIME ZONE 'UTC' - (1+((i*37)%2592000))*interval '1 second' AS occurred_at,
 (ARRAY['login','booking_created','booking_updated','search','server_error'])[1+(i%5)::int] AS type,
 (ARRAY['auth','data','data','search','system'])[1+(i%5)::int] AS category,(1+i%101)::int AS user_id,jsonb_build_object('took_ms',5+i%200) AS details
FROM generate_series(0::bigint,CAST(:n AS bigint)-1) AS g(i)
SQL);$q->execute(['anchor'=>$s['anchor'],'n'=>$s['count']]);$db->exec('CREATE INDEX events_big_time_idx ON events_big(occurred_at)');$db->exec('CREATE INDEX events_big_type_time_idx ON events_big(type,occurred_at)');$db->exec('ANALYZE events_big');
printf("PostgreSQL inserted: %d; time incl. indexes: %.3f s; anchor UTC: %s\n",(int)$db->query('SELECT count(*) FROM events_big')->fetchColumn(),(hrtime(true)-$start)/1e9,$s['anchor']);
