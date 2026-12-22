<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\Queue;
foreach ($argv as $arg) if (str_starts_with($arg,'--queue=')) Queue::select(substr($arg,8));
echo json_encode(Queue::stats(),JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
if (in_array('--dead',$argv,true)) foreach (Queue::dead() as $raw) echo $raw.PHP_EOL;
