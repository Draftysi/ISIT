<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';require __DIR__.'/analytics-common.php';
use App\Core\ClickHouse as CH;
$opts=getopt('',['only:']);$names=['Всего событий','События по типам','Динамика за 14 дней','Пять активных участников','Категории за 7 дней','Часы пик UTC','Поиск без результата'];
$s="# Аналитические запросы ClickHouse\n\nUTC: ".gmdate(DATE_ATOM)."\n\n";
foreach(sqlList('clickhouse-analytics.sql') as $i=>$sql){if(isset($opts['only'])&&(int)$opts['only']!==$i)continue;$s.="## $i. {$names[$i]}\n\n```sql\n$sql\n```\n\n".mdTable(CH::query($sql))."\n";}
echo $s;if(!isset($opts['only']))file_put_contents('/work/docs/analytics-results.md',$s);
