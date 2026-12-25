<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\Database;
try {
    $sql=file_get_contents(BASE_PATH.'/sql/search-analytics.sql');$queries=array_values(array_filter(array_map('trim',explode(';',$sql))));$md="# Аналитика запросов\n\nТолько реальные запросы учебного прогона API, не продукционная статистика.\n";
    foreach($queries as $i=>$q){$rows=Database::getConnection()->query($q)->fetchAll();$md.="\n## ".($i===0?'Популярные запросы':'Запросы без результата')."\n\n```sql\n$q;\n```\n\n";if(!$rows){$md.="Нет записей.\n";continue;}$keys=array_keys($rows[0]);$md.='| '.implode(' | ',$keys)." |\n| ".implode(' | ',array_fill(0,count($keys),'---'))." |\n";foreach($rows as $row)$md.='| '.implode(' | ',array_map(fn($v)=>str_replace(['|',"\n","\r"],['\\|',' ',' '],(string)$v),$row))." |\n";}
    file_put_contents('/work/docs/search-analytics.md',$md);echo $md;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
