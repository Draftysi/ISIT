<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Jobs\Jobs;
$mode='normal';$n=3;
foreach (array_slice($argv,1) as $arg) {
    if (in_array($arg,['--fail','--flaky','--slow'],true)) {$mode=substr($arg,2);$n=1;}
    elseif (ctype_digit($arg)) $n=max(1,min(100,(int)$arg));
}
for ($i=0;$i<$n;$i++) { $id=Jobs::dispatch('demo',['mode'=>$mode]); if (!$id) exit(1); echo $id.PHP_EOL; }
