<?php
declare(strict_types=1);
ini_set('memory_limit','512M');
require __DIR__.'/bootstrap.php';require __DIR__.'/http-support.php';require __DIR__.'/profile-lib.php';
use App\Core\Database;
$cfg=config('db');if($cfg['dbname']!=='room_booking_lab16'||!in_array($cfg['host'],['db','127.0.0.1'],true))throw new RuntimeException('Only isolated LAB16 database');
if((int)Database::getConnection()->query('SELECT count(*) FROM bookings')->fetchColumn()<500000)throw new RuntimeException('Run load-bigdata.php first');
$base=isset($argv[1])?$argv[1]:'http://127.0.0.1:8000';$n=5;
$source=is_dir('/baseline/app')?'/baseline':dirname(BASE_PATH,2).'/lab15/src';
if(!is_file($source.'/public/index.php'))throw new RuntimeException('Original lab15 source not found; compare requires lab15');
$target=sys_get_temp_dir().'/lab16-baseline-'.bin2hex(random_bytes(6));mkdir($target);
function copyTree(string $from,string $to):void{
 foreach(scandir($from) as $name){if(in_array($name,['.','..','.git','storage','.env'],true))continue;$src="$from/$name";$dst="$to/$name";
 if(is_dir($src)){mkdir($dst);copyTree($src,$dst);}elseif(is_file($src))copy($src,$dst);}
}
function removeTree(string $dir):void{foreach(scandir($dir)?:[] as $name){if($name==='.'||$name==='..')continue;$p="$dir/$name";if(is_dir($p))removeTree($p);else unlink($p);}rmdir($dir);}
$indexes=['idx_bookings_subject_trgm','idx_bookings_starts_id','idx_bookings_room_id','idx_auth_tokens_expires','idx_auth_tokens_user','idx_report_requests_user'];
$db=Database::getConnection();$sql=file_get_contents(BASE_PATH.'/sql/14_indexes.sql');$p=null;
try{
 copyTree($source,$target); // No modifications to submitted lab15.
 foreach(['Database.php','MeteredPDO.php','MeteredStatement.php','RequestMetrics.php'] as $f)copy(BASE_PATH.'/app/Core/'.$f,$target.'/app/Core/'.$f);
 $f=$target.'/public/index.php';$s=file_get_contents($f);$s=str_replace("header('Cache-Control: no-store');","\\App\\Core\\RequestMetrics::start(\$method,\$path);\nheader('Cache-Control: no-store');",$s);file_put_contents($f,$s);
 $f=$target.'/config/app.php';$s=file_get_contents($f);$s=str_replace("'debug' => true,","'debug' => true,\n    'slow_ms' => 150,",$s);file_put_contents($f,$s);
 // Baseline uses original business code and same DB, with only metrics inserted.
 foreach($indexes as $index)$db->exec('DROP INDEX IF EXISTS '.$index);
 $db->exec('ANALYZE bookings; ANALYZE auth_tokens; ANALYZE report_requests');
 $p=labStartServer(18065,['SEARCH_ENABLED'=>'0','CLICKHOUSE_ENABLED'=>'0','DB_NAME'=>'room_booking_lab16'],$target);
 echo "===== BEFORE: lab15 business implementation, no new indexes =====\n";
 $before=['explain'=>explainQueries(),'http'=>measureApi('http://127.0.0.1:18065',$n)];printApi($before['http']);
 proc_terminate($p,15);proc_close($p);$p=null;
 $db->exec($sql);$db->exec('ANALYZE bookings; ANALYZE auth_tokens; ANALYZE report_requests');
 echo "\n===== AFTER: lab16, identical booking fixture, new indexes =====\n";
 $after=['explain'=>explainQueries(),'http'=>measureApi($base,$n)];printApi($after['http']);
 $data=['bookings'=>(int)$db->query('SELECT count(*) FROM bookings')->fetchColumn(),'samples'=>$n,'before'=>$before,'after'=>$after];
 file_put_contents(dirname(BASE_PATH).'/docs/profile-comparison.json',json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
 $md="# Замеры на одинаковой выборке\n\nБронирований: ".$data['bookings'].". Серии GET: $n измерений, p95 — ближайший ранг. Кеш обходился заголовком X-Cache-Mode: off.\n\n| Сценарий | Среднее до, мс | p95 до | Макс. до | Среднее после, мс | p95 после | Макс. после | SQL до → после | Байт до → после |\n|---|---:|---:|---:|---:|---:|---:|---:|---:|\n";
 foreach($before['http'] as $name=>$v){$a=$after['http'][$name];$md.="| $name | ".$v['avg'].' | '.$v['p95'].' | '.$v['max'].' | '.$a['avg'].' | '.$a['p95'].' | '.$a['max'].' | '.$v['sql_avg'].' → '.$a['sql_avg'].' | '.$v['bytes_avg'].' → '.$a['bytes_avg']." |\n";}
 $md.="\n| SQL | Execution time до (мс) | после (мс) |\n|---|---:|---:|\n";
 foreach($before['explain'] as $name=>$v)$md.="| $name | ".$v['ms'].' | '.$after['explain'][$name]['ms']." |\n";
 file_put_contents(dirname(BASE_PATH).'/docs/profile-results.md',$md);echo "\n".$md;
}finally{if(is_resource($p)){proc_terminate($p);proc_close($p);} $db->exec($sql);if(is_dir($target))removeTree($target);}
