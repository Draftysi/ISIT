<?php
declare(strict_types=1);
require __DIR__.'/async-support.php';
try {
    $token=signIn('anna@example.com');$r=api('GET','/api/search?q='.rawurlencode('уточнена'),null,$token);
    if($r['code']!==200||$r['engine']!=='opensearch'||!in_array(2,array_column($r['data']['results']??[],'id'),true))throw new RuntimeException('Search recovery failed');
    \App\Core\Queue::select('search');$s=\App\Core\Queue::stats();if($s['queued']||$s['processing']||$s['dead']||$s['delayed'])throw new RuntimeException('Search queue not empty');
    echo '[PASS] Recovery: HTTP 200, X-Search-Engine: opensearch; updated booking 2 found; queue empty'.PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
