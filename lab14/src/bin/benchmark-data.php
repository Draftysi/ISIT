<?php
declare(strict_types=1);
// Одинаковая формула для обеих баз; anchor фиксируется общим файлом до загрузки.
function benchSettings():array { $p='/work/docs/benchmark-settings.json';if(!is_file($p))throw new RuntimeException('Run seed-clickhouse first');return json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR); }
function benchCount(array $argv):int { $n=(int)($argv[1]??5000000);if($n<1||$n>5000000)throw new RuntimeException('Count 1..5000000');return $n; }
