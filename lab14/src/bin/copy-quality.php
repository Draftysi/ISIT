<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';require __DIR__.'/analytics-common.php';
use App\Core\{ClickHouse as CH,Database};
$p=Database::getConnection()->query("SELECT (occurred_at AT TIME ZONE 'UTC')::date AS day,count(*) AS total FROM events GROUP BY day ORDER BY day")->fetchAll();
$c=CH::query('SELECT toDate(occurred_at) AS day,count() AS total FROM events GROUP BY day ORDER BY day');
$p=array_column($p,'total','day');$c=array_column($c,'total','day');$days=array_unique(array_merge(array_keys($p),array_keys($c)));sort($days);$rows=[];$diff=0;
foreach($days as $d){$a=(int)($p[$d]??0);$b=(int)($c[$d]??0);$diff+=abs($a-$b);$rows[]=['day'=>$d,'postgres'=>$a,'clickhouse'=>$b,'difference'=>$b-$a];}
$dups=(int)CH::query('SELECT count()-uniqExact(id) AS n FROM events')[0]['n'];
$s="# Качество аналитической копии\n\n".mdTable($rows)."\nСумма абсолютных расхождений: $diff. Дубли ID: $dups.\n";echo $s;file_put_contents('/work/docs/copy-quality.md',$s);exit($diff===0&&$dups===0?0:1);
