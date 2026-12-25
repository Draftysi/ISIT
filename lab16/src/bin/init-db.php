<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\{Database,Search,ClickHouse};
$db=null;
try{
    $db=Database::getConnection();
    $db->query('SELECT pg_advisory_lock(160016)');
    $expected=['users','user_profiles','rooms','equipment','room_equipment','bookings','auth_tokens','cache_revisions','notifications','report_requests','demo_results','events','events_outbox','ai_jobs'];
    $present=array_column($db->query("SELECT tablename FROM pg_tables WHERE schemaname='public'")->fetchAll(),'tablename');
    $matched=array_intersect($expected,$present);
    if(count($matched)===count($expected)){echo "Database already initialized; data untouched.\n";}
    elseif($matched!==[]){throw new RuntimeException('Partial schema detected: refusing destructive initialization. Restore/migrate explicitly.');}
    else{
        $db->beginTransaction();
        foreach(['01_schema.sql','02_seed.sql','07_auth.sql','08_cache.sql','09_queue.sql','10_events.sql','11_search.sql','12_outbox.sql','13_ai.sql','14_indexes.sql'] as $file){
            $db->exec(file_get_contents(BASE_PATH.'/sql/'.$file));echo "[OK] $file\n";
        }
        $db->commit();echo "Database initialized.\n";
    }
    // Full-profile services are initialized idempotently; analytical history is not deleted.
    if(getenv('CLICKHOUSE_ENABLED')==='1')ClickHouse::init(false);
    if(getenv('SEARCH_ENABLED')==='1'){
        $alias=Search::request('GET','/_alias/'.Search::alias());
        if($alias['status']===404)Search::reindexAll();
        elseif($alias['status']!==200)throw new RuntimeException('Search initialization failed');
    }
}catch(Throwable $e){if($db&&$db->inTransaction())$db->rollBack();fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
finally{if($db)try{$db->query('SELECT pg_advisory_unlock(160016)');}catch(Throwable){}}
