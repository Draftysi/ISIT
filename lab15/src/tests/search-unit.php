<?php
declare(strict_types=1);
require __DIR__.'/../bin/bootstrap.php';
use App\Core\Search;
$m=Search::mapping();$q=Search::query('договоры','active',2,3,4);$s=Search::query('дог',suggest:true);
$checks=[
 'single shard, zero replicas'=>$m['settings']['number_of_shards']===1&&$m['settings']['number_of_replicas']===0,
 'text versus keyword and integer'=>$m['mappings']['properties']['title']['analyzer']==='russian'&&$m['mappings']['properties']['status']['type']==='keyword'&&$m['mappings']['properties']['room_id']['type']==='integer',
 'multi_match weighted fields and fuzziness'=>$q['query']['bool']['must'][0]['multi_match']['fields'][0]==='title^3'&&$q['query']['bool']['must'][0]['multi_match']['fuzziness']==='AUTO',
 'term filters and paging'=>$q['query']['bool']['filter']===[['term'=>['status'=>'active']],['term'=>['room_id'=>2]]]&&$q['from']===4&&$q['size']===3,
 'safe highlighting'=>$q['highlight']['encoder']==='html'&&$q['highlight']['pre_tags']===['<mark>'],
 'prefix suggestion and facets'=>isset($s['query']['bool']['must'][0]['match_phrase_prefix'],$q['aggs']['statuses'],$q['aggs']['rooms']),
 'custom synonym filter'=>in_array('совещание, собрание',$m['settings']['analysis']['filter']['room_synonyms']['synonyms'],true),
];$passed=0;foreach($checks as $name=>$ok){echo '['.($ok?'PASS':'FAIL').'] '.$name.PHP_EOL;$passed+=(int)$ok;}echo 'Total: '.count($checks).'; Passed: '.$passed.PHP_EOL;exit($passed===count($checks)?0:1);
