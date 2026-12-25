<?php
declare(strict_types=1);
putenv('OPENSEARCH_URL=http://127.0.0.1:1');
require __DIR__.'/../bin/bootstrap.php';
try {
    \App\Core\Search::ping();
    fwrite(STDERR,"Unexpected response on invalid port\n");exit(1);
} catch (RuntimeException $e) {
    if($e->getCode()!==503){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
    echo '[PASS] Invalid OpenSearch port: controlled exception 503'.PHP_EOL;
}
