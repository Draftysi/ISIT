<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\Search;
try {
    $v=Search::ping();$h=Search::request('GET','/_cluster/health');$a=Search::request('GET','/_alias/'.Search::alias());$c=Search::request('GET','/'.Search::alias().'/_count');
    if($h['status']!==200||!in_array($h['body']['status']??'',['green','yellow'],true))throw new RuntimeException('Cluster not ready');
    echo 'OpenSearch version: '.$v['version']['number'].'; cluster: '.$h['body']['status'].PHP_EOL;
    if($a['status']!==200||$c['status']!==200)throw new RuntimeException('Index missing; run bin/reindex.php');
    echo 'Alias: '.Search::alias().' -> '.implode(', ',array_keys($a['body'])).'; documents: '.$c['body']['count'].PHP_EOL;
    $m=Search::request('GET','/'.Search::alias().'/_mapping'); echo 'Mapping: '.json_encode($m['body'],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
    $r=Search::request('POST','/'.Search::alias().'/_analyze',['analyzer'=>'russian','text'=>['договор','договоры','договором']]);
    if($r['status']!==200)throw new RuntimeException('Analyzer failed');echo 'Analyzer: '.json_encode(array_column($r['body']['tokens'],'token'),JSON_UNESCAPED_UNICODE).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
