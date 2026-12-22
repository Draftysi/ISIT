<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\{Database,Queue};
try {
    $cfg=config('db');if($cfg['dbname']!=='room_booking_lab13'||!in_array($cfg['host'],['db','127.0.0.1'],true))throw new RuntimeException('Only LAB13 database');
    $count=(int)($argv[1]??100000);if($count!==100000)throw new RuntimeException('Use 100000 for this experiment');
    $db=Database::getConnection();$before=(int)$db->query('SELECT count(*) FROM bookings')->fetchColumn();if($before>1000)throw new RuntimeException('Reset DB before repeating the bulk load');
    $db->exec(file_get_contents(BASE_PATH.'/sql/searchdata.sql'));$db->exec('ANALYZE bookings');$after=(int)$db->query('SELECT count(*) FROM bookings')->fetchColumn();
    if($after-$before!==100000)throw new RuntimeException('Wrong fixture count');echo "Before: $before; added: 100000; after: $after\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
