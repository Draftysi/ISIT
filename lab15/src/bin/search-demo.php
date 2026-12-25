<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
try { $q=trim($argv[1]??'встреча');$result=\App\Core\Search::search($q);echo json_encode(['query'=>$q]+$result,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL; }
catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
