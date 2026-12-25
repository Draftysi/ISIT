<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
$opts=getopt('',['docs:']);$dir=$opts['docs']??$root.'/docs';
$files=['architecture.md','testing.md','changes.md','demo.md'];
$pass=0;$fail=0;
function ck(string $name,bool $ok,mixed $actual=''):void{global $pass,$fail;echo ($ok?'[PASS] ':'[FAIL] ').$name.($actual!==''?' | '.$actual:'').PHP_EOL;$ok?$pass++:$fail++;}
foreach($files as $file){
 $s=is_file($dir.'/'.$file)?file_get_contents($dir.'/'.$file):'';
 ck($file.' exists and substantial',mb_strlen($s)>300,mb_strlen($s));
 ck($file.' no template placeholders',!preg_match('/\bTODO\b|ЗАПОЛНИТЕ|\[вставьте\]/iu',$s));
}
$a=file_get_contents($dir.'/architecture.md');ck('Architecture: component table and request path',substr_count($a,'|')>=40&&str_contains($a,'PostgreSQL')&&str_contains($a,'Redis')&&str_contains($a,'OpenSearch')&&str_contains($a,'ClickHouse')&&str_contains($a,'Grafana')&&str_contains($a,'AI'));
ck('Architecture diagram exists',is_file($root.'/images/architecture.svg'));
$t=file_get_contents($dir.'/testing.md');ck('Testing: >=12 table rows and expected/actual',preg_match_all('/^\|.*\|$/m',$t)>=14&&str_contains($t,'Ожидаемый')&&str_contains($t,'Фактический'));
$c=file_get_contents($dir.'/changes.md');ck('Changes: baseline and measured results',str_contains($c,'до')&&str_contains($c,'после')&&str_contains($c,'profile-results.md')&&is_file($dir.'/profile-comparison.json'));
$d=file_get_contents($dir.'/demo.md');ck('Demo: timings and backup plan',preg_match('/[89](?::00| мин)/u',$d)&&str_contains($d,'Запасной план'));
$r=is_file($root.'/README.md')?file_get_contents($root.'/README.md'):'';
ck('README title, goal, functions, testing, conclusion',str_contains($r,'Лабораторная работа №16')&&str_contains($r,'Цель')&&str_contains($r,'Функции')&&str_contains($r,'Тестирование')&&str_contains($r,'Вывод'));
ck('README launch, optimization, demo, checklist',str_contains($r,'чистого клона')&&str_contains($r,'Оптимизация')&&str_contains($r,'Демонстрация')&&str_contains($r,'Чек-лист'));
ck('README no placeholders',!preg_match('/\bTODO\b|ЗАПОЛНИТЕ/iu',$r));
preg_match_all('/!\[[^\]]*\]\(([^)]+)\)/u',$r,$m);$missing=array_filter($m[1],fn($p)=>!is_file($root.'/'.$p));
ck('README image links',count($m[1])>=1&&$missing===[],implode(',',$missing));
echo "Total: ".($pass+$fail)."; Passed: $pass; Failed: $fail\n";exit($fail?1:0);
