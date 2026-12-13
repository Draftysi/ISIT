<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\ClickHouse as CH;
try {
    echo 'Version: '.CH::query('SELECT version() AS version')[0]['version'].PHP_EOL;
    echo 'SELECT 1+1: '.CH::query('SELECT 1+1 AS n')[0]['n'].PHP_EOL;
    echo 'Parameterized query: '.json_encode(CH::query('SELECT {id:UInt32} AS id',['id'=>5])).PHP_EOL;
    echo CH::query('SHOW CREATE TABLE events')[0]['statement'].PHP_EOL;
    CH::request('DROP TABLE IF EXISTS events_probe');
    CH::request('CREATE TABLE events_probe (id UInt32, label String) ENGINE=MergeTree ORDER BY id');
    try {CH::insert([['id'=>1,'label'=>'one'],['id'=>2,'label'=>'two']],'events_probe');$n=(int)CH::query('SELECT count() AS n FROM events_probe')[0]['n'];echo "Test insert: 2; read: $n\n";if($n!==2)throw new RuntimeException('Insert count mismatch');}
    finally {CH::request('DROP TABLE IF EXISTS events_probe');}
} catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
