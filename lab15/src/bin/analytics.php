<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\Database;
$db=Database::getConnection();$sql=file_get_contents(BASE_PATH.'/sql/analytics.sql');
$parts=preg_split('/^-- @query (\d+) (.+)$/m',$sql,-1,PREG_SPLIT_DELIM_CAPTURE);$data=[];$md="# Результаты аналитики журнала\n\nДата UTC: ".gmdate(DATE_ATOM)."\n";
$total=(int)$db->query('SELECT count(*) FROM events')->fetchColumn();$synthetic=(int)$db->query("SELECT count(*) FROM events WHERE details @> '{\"synthetic\":true}'::jsonb")->fetchColumn();
$md.="\nВсего событий: $total. Учебных синтетических: $synthetic. Остальные: ".($total-$synthetic).". Периоды и часы в UTC.\n";
function table(array $rows): string {if(!$rows)return "Нет строк.\n";$keys=array_keys($rows[0]);$f=fn($v)=>str_replace(["|","\r","\n"],['\\|','',' '],(string)($v??'NULL'));$s='| '.implode(' | ',$keys)." |\n| ".implode(' | ',array_fill(0,count($keys),'---'))." |\n";foreach($rows as $row)$s.='| '.implode(' | ',array_map($f,$row))." |\n";return $s;}
for($i=1;$i<count($parts);$i+=3){$n=(int)$parts[$i];$title=trim($parts[$i+1]);$query=trim($parts[$i+2]);$data[$n]=$db->query($query)->fetchAll();$md.="\n## $n. $title\n\n```sql\n$query\n```\n\n".table($data[$n]);}
$sum=fn($rows,$col)=>array_sum(array_column($rows,$col));$checks=[];
$checks['Сумма по типам равна числу событий']=[$total,$sum($data[1],'total')];
$checks['Сумма по категориям равна числу событий']=[$total,$sum($data[4],'total')];
$checks['Сумма по часам равна числу событий']=[$total,$sum($data[5],'total')];
$checks['Сумма по дням равна числу событий']=[$total,$sum($data[0],'total')];
$checks['14 календарных дней']=[14,count($data[3])];
$checks['Число учебных событий']=[20000,$synthetic];
$checks['Синтетический всплеск 198.51.100.42 (>=5)']=[1,(int)(count(array_filter($data[6],fn($v)=>$v['ip']==='198.51.100.42'&&(int)$v['max_attempts']>=5))===1)];
$md.="\n## Контроль расчётов\n\n| Проверка | Ожидалось | Получено | Итог |\n|---|---:|---:|---|\n";$ok=true;
foreach($checks as $name=>[$expected,$actual]){$pass=$expected==$actual;$ok=$ok&&$pass;$md.="| $name | $expected | $actual | ".($pass?'PASS':'FAIL')." |\n";}
$top=$data[1][0]??null;$actor=$data[2][0]??null;$hour=$data[5][0]??null;$days=$data[0];usort($days,fn($a,$b)=>(float)$b['percent']<=>(float)$a['percent']);$anomaly=$days[0]??null;$fail=$data[8][0]??null;
$period=array_column($data[7],'mean_events','period');$errors=$sum($data[0],'errors');$percent=$total?round(100*$errors/$total,2):0;
$md.="\n## Анализ и выводы\n\n";
if($top)$md.="Наиболее частый тип: **{$top['type']}**, {$top['total']} событий. Для системы бронирования характерно редактирование встреч; частоты в этом эксперименте определяются учебной моделью, а не наблюдением за настоящими пользователями.\n\n";
if($actor)$md.="Среди существующих пользователей наиболее активен {$actor['name']} (роль {$actor['role']}, {$actor['actions']} действий). Генератор намеренно повышает частоту действий второго пользователя; роль сама по себе не доказывает причинность. События без участника не включены в этот рейтинг, но входят в общие суммы.\n\n";
if(isset($period['weekday'],$period['weekend']))$md.="Средняя активность в будни: {$period['weekday']}, в выходные: {$period['weekend']} событий в день. Последний день может быть неполным. ";
if($hour)$md.="Пиковый час: {$hour['hour']}:00 UTC, {$hour['total']} событий за весь период.\n\n";
if($anomaly)$md.="Ошибок сервера всего $errors ($percent%). Максимальная дневная доля: {$anomaly['day']}, {$anomaly['errors']} из {$anomaly['total']} ({$anomaly['percent']}%). Генератор отдельно заложил всплеск ошибок пять дней назад; по запросу 0 можно сопоставить эту дату и максимум.\n\n";
if($fail)$md.="Максимум неудачных входов за день: {$fail['day']} ({$fail['failed']}). Запрос 6 выявил ".count($data[6])." IP-адресов с не менее чем пятью неудачными входами в течение скользящего часа. Это индикатор для проверки, а не доказательство атаки.\n\n";
$md.="Для мониторинга предлагаются учебные пороги: доля ошибок >5% за 15 минут при >=20 запросах/событиях соответствующего типа (в рабочей системе нужен отдельный счётчик всех HTTP-запросов), >=5 неудачных входов с IP за час, рост событий выше двукратного типичного значения для этого часа. Пороги нужно калибровать на реальной нагрузке. Не хватает длительности HTTP-запросов, исхода каждого запроса, версии клиента, нормализованного маршрута, признаков устройства и связи с трассировкой; добавлять только разрешённые поля без секретов.\n\nДля ClickHouse: id, occurred_at UTC, type, category, user_id, entity_type, entity_id, request_id, безопасные details, IP при наличии правовой основы. На миллионах событий интересны динамика доли ошибок, p95 задержки при наличии длительности, активность по часам, корреляция всплесков и цепочки по request_id.\n";
file_put_contents('/work/docs/analytics.md',$md);file_put_contents('/work/docs/analytics.json',json_encode(['total'=>$total,'synthetic'=>$synthetic,'queries'=>$data],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n");
// SVG built only from real query output.
$rows=$data[1];$max=max(1,...array_map(fn($x)=>(int)$x['total'],$rows));$height=70+30*count($rows);$svg='<svg xmlns="http://www.w3.org/2000/svg" width="850" height="'.$height.'" viewBox="0 0 850 '.$height.'"><rect width="850" height="'.$height.'" fill="white"/><g font-family="Arial,sans-serif" fill="#24354b" font-size="14"><text x="20" y="28" font-size="19">Количество событий по типам</text>';
foreach($rows as $i=>$row){$y=50+$i*30;$w=480*(int)$row['total']/$max;$svg.='<text x="20" y="'.($y+16).'">'.htmlspecialchars($row['type'],ENT_XML1).'</text><rect x="210" y="'.$y.'" width="'.$w.'" height="20" rx="2" fill="#2878ad"/><text x="'.(220+$w).'" y="'.($y+16).'">'.$row['total'].'</text>';}$svg.='</g></svg>';file_put_contents('/work/images/events-types.svg',$svg."\n");
echo $md;echo "Analytics checks: ".($ok?'PASS':'FAIL').PHP_EOL;exit($ok?0:1);
