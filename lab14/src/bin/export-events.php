<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\{ClickHouse as CH,Database,Queue};use App\Jobs\EventsExportJob as Export;
$db=Database::getConnection();
function status():void { $db=Database::getConnection();$p=$db->query('SELECT count(*) AS total, coalesce(max(id),0) AS last FROM events')->fetch();$c=CH::query('SELECT count() AS total, max(id) AS last, uniqExact(id) AS unique_ids FROM events')[0];$o=$db->query('SELECT count(*) FROM events_outbox')->fetchColumn();echo json_encode(['postgres'=>$p,'clickhouse'=>$c,'outbox_pending'=>(int)$o],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT).PHP_EOL; }
if(in_array('--reset',$argv,true)){
    Queue::select('events');$lock=Queue::lock();
    CH::request('TRUNCATE TABLE events');CH::request('TRUNCATE TABLE events_daily');
    $db->exec('INSERT INTO events_outbox(event_id) SELECT id FROM events ON CONFLICT DO NOTHING');
    Queue::clear();Queue::connection()->del(config('queue')['prefix'].'export:scheduled');
    echo "Analytical copy reset; PostgreSQL journal retained\n";
}
if(in_array('--all',$argv,true)){ $start=hrtime(true);$n=Export::exportAll(in_array('--outbox',$argv,true)?'outbox':null);printf("Exported: %d; time: %.3f s\n",$n,(hrtime(true)-$start)/1e9); }
status();
