<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\Database;
$db=Database::getConnection();$query="SELECT id,occurred_at,type FROM events WHERE type='server_error' AND occurred_at >= (now() AT TIME ZONE 'UTC')::date - interval '5 days' AND occurred_at < (now() AT TIME ZONE 'UTC')::date - interval '4 days' ORDER BY occurred_at DESC,id DESC";
$md="# Сравнение индекса idx_events_type_time\n\nДата UTC: ".gmdate(DATE_ATOM).". Одинаковый запрос, 5 измерений после прогрева каждого режима. Остальные индексы сохраняются; план выбирает PostgreSQL. Удаление индекса только внутри транзакции с ROLLBACK.\n\n```sql\n$query;\n```\n";
function measure(PDO $db,string $sql): array {$times=[];$plan=[];for($i=0;$i<=5;$i++){$raw=$db->query('EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.$sql)->fetchColumn();$p=json_decode($raw,true,512,JSON_THROW_ON_ERROR)[0];if($i>0)$times[]=$p['Execution Time'];$plan=$p;}return [$times,$plan];}
$db->beginTransaction();try {
    $db->exec("SET LOCAL TIME ZONE 'UTC'");$db->exec('SET LOCAL lock_timeout=\'5s\'');$a=$db->query($query)->fetchAll();[$t1,$p1]=measure($db,$query);
    $db->exec('DROP INDEX idx_events_type_time');$b=$db->query($query)->fetchAll();[$t2,$p2]=measure($db,$query);
}finally{$db->rollBack();}
$restored=$db->query("SELECT to_regclass('idx_events_type_time') IS NOT NULL")->fetchColumn();$same=$a===$b;$restoredOk=in_array($restored,[true,'t',1,'1'],true);$ok=$same&&$restoredOk;$mean=fn($t)=>array_sum($t)/count($t);$m1=$mean($t1);$m2=$mean($t2);
$md.="\n| Режим | Измерения, мс | Среднее, мс | Строк |\n|---|---|---:|---:|\n| С индексом | ".implode(', ',$t1)." | $m1 | ".count($a)." |\n| Без индекса | ".implode(', ',$t2)." | $m2 | ".count($b)." |\n\n";
foreach(['С индексом'=>$p1,'Без индекса'=>$p2] as $label=>$p)$md.="## $label\n\n```json\n".json_encode($p,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n```\n\n";
$md.='Результаты запроса совпадают: '.($same?'да':'нет').'. Индекс восстановлен: '.($restoredOk?'да':'нет').'. Отношение среднего времени без индекса к времени с индексом: '.($m1>0?round($m2/$m1,2):'не определено').". Время зависит от селективности, кэша страниц и выбора плана; на малом наборе индекс может не дать выигрыша.\n";
file_put_contents('/work/docs/index-benchmark.md',$md);echo $md;echo 'Index check: '.($ok?'PASS':'FAIL').PHP_EOL;exit($ok?0:1);
