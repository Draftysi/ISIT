<?php
declare(strict_types=1);
function sqlList(string $file):array { $text=file_get_contents(BASE_PATH.'/sql/'.$file);$text=preg_replace('/^--[^\r\n]*$/m','',$text);return array_values(array_filter(array_map('trim',explode(';',$text)),fn($s)=>$s!=='')); }
function mdTable(array $rows):string { if(!$rows)return "Нет строк.\n";$keys=array_keys($rows[0]);$escape=fn($v)=>str_replace(["|","\r","\n"],['\\|','',' '],(string)$v);$s='| '.implode(' | ',$keys)." |\n| ".implode(' | ',array_fill(0,count($keys),'---'))." |\n";foreach($rows as $r)$s.='| '.implode(' | ',array_map($escape,$r))." |\n";return $s; }
function normalized(array $rows):array { $out=[];foreach($rows as $r){$a=[];foreach($r as $k=>$v)$a[$k]=is_numeric($v)?(string)(0+$v):(string)$v;ksort($a);$out[]=json_encode($a,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);}sort($out,SORT_STRING);return $out; }
