<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');

require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\Database;
use App\Core\Queue;

$config = require BASE_PATH . '/config/app.php';
$dbConfig = $config['db'];

// Защита от случайного сброса локальной базы.
if (
    !in_array($dbConfig['host'], ['127.0.0.1', 'db'], true) ||
    $dbConfig['dbname'] !== 'room_booking_lab16'
) {
    fwrite(STDERR, "Reset is allowed only for local room_booking_lab16.\n");
    exit(1);
}

try {
    $lock = Queue::lock(); // Не сбрасывать базу при работающем воркере.
    Queue::connection();
    Queue::select('search');
    $searchLock=Queue::lock();
    Queue::select('events'); $eventsLock=Queue::lock();
    Queue::select('default');
    $db = Database::getConnection();
    $db->beginTransaction();

    // Удаление старых таблиц.
    $db->exec('
        DROP TABLE IF EXISTS ai_jobs;
        DROP TABLE IF EXISTS events_outbox;
        DROP TABLE IF EXISTS events_big;
        DROP TABLE IF EXISTS events;
        DROP FUNCTION IF EXISTS enqueue_event_outbox();
        DROP TABLE IF EXISTS events_test_unavailable;
        DROP FUNCTION IF EXISTS forbid_event_update();
        DROP FUNCTION IF EXISTS forbid_event_delete();
        DROP TABLE IF EXISTS notifications;
        DROP TABLE IF EXISTS report_requests;
        DROP TABLE IF EXISTS demo_results;
        DROP TABLE IF EXISTS auth_tokens;
        DROP TABLE IF EXISTS bookings;
        DROP TABLE IF EXISTS room_equipment;
        DROP TABLE IF EXISTS equipment;
        DROP TABLE IF EXISTS rooms;
        DROP TABLE IF EXISTS user_profiles;
        DROP TABLE IF EXISTS users;
        DROP TABLE IF EXISTS cache_revisions;
        DROP FUNCTION IF EXISTS advance_cache_revision();
    ');

    // Создание таблиц и заполнение данными.
    $files = [
        '01_schema.sql',
        '02_seed.sql',
        '07_auth.sql',
        '08_cache.sql',
        '09_queue.sql',
        '10_events.sql',
        '11_search.sql',
        '12_outbox.sql',
        '13_ai.sql',
        '14_indexes.sql',
    ];

    foreach ($files as $file) {
        $sql = file_get_contents(BASE_PATH . '/sql/' . $file);

        if ($sql === false) {
            throw new RuntimeException("Cannot read " . $file);
        }

        $db->exec($sql);
        echo "[OK] " . $file . PHP_EOL;
    }

    $db->commit();
    echo "Cache keys removed: " . \App\Core\Cache::flushApp() . PHP_EOL;

    Queue::clear();
    Queue::select('search'); Queue::clear(); Queue::select('default');
    Queue::select('events'); Queue::clear(); Queue::select('default');
    Queue::connection()->del(config('queue')['prefix'].'export:scheduled',config('queue')['prefix'].'export:lock');
    if (getenv('CLICKHOUSE_ENABLED') !== '0' && !in_array('--skip-analytics',$argv,true)) { \App\Core\ClickHouse::init(true); }
    if (getenv('SEARCH_ENABLED') !== '0' && !in_array('--skip-search',$argv,true) && getenv('LAB16_SKIP_SEARCH') !== '1') try { \App\Core\Search::reindexAll(false); } catch (Throwable $e) { fwrite(STDERR, 'Search index not refreshed: '.$e->getMessage().PHP_EOL); }
    foreach (glob(BASE_PATH . "/storage/reports/report-*.csv*") ?: [] as $file) {
        if (is_file($file) && !unlink($file)) throw new RuntimeException("Cannot remove report");
    }
    echo "Database reset successfully." . PHP_EOL;

} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    echo "Error: " . $error->getMessage() . PHP_EOL;
    exit(1);
}
