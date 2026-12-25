<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';use App\Core\ClickHouse as CH;
if(in_array('--enable',$argv,true)){
 CH::request('ALTER TABLE events MODIFY TTL toDateTime(occurred_at) + INTERVAL 90 DAY');
 CH::request('ALTER TABLE events_daily MODIFY TTL toDateTime(day) + INTERVAL 90 DAY');
 echo "90-day retention enabled (asynchronous merges). Use on a separate demonstration after reconciliation.\n";
} elseif(in_array('--disable',$argv,true)) {
 CH::request('ALTER TABLE events REMOVE TTL');CH::request('ALTER TABLE events_daily REMOVE TTL');echo "Retention disabled; deleted rows are not restored automatically.\n";
}
echo CH::query('SHOW CREATE TABLE events')[0]['statement'].PHP_EOL;
