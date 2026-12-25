<?php
declare(strict_types=1);
require dirname(__DIR__).'/bin/bootstrap.php';require BASE_PATH.'/bin/analytics-common.php';
use App\Core\{ClickHouse as CH,Database};
$p=sqlList('postgres-analytics.sql');$c=sqlList('clickhouse-analytics.sql');$db=Database::getConnection();$ok=0;$rows=[];
foreach($p as $i=>$sql){$a=$db->query($sql)->fetchAll();$b=CH::query($c[$i]);$pass=normalized($a)===normalized($b);$ok+=(int)$pass;$rows[]=['query'=>$i,'expected PG rows'=>count($a),'actual CH rows'=>count($b),'PG data'=>json_encode($a,JSON_UNESCAPED_UNICODE),'CH data'=>json_encode($b,JSON_UNESCAPED_UNICODE),'result'=>$pass?'PASS':'FAIL'];echo '['.($pass?'PASS':'FAIL')."] query $i; PG rows=".count($a).'; CH rows='.count($b).PHP_EOL;}
file_put_contents(dirname(BASE_PATH).'/docs/analytics-comparison.md',"# Сверка запросов с PostgreSQL\n\n".mdTable($rows));echo 'Total: '.count($p).'; Passed: '.$ok.PHP_EOL;exit($ok===count($p)?0:1);
