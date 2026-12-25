<?php
declare(strict_types=1);
require dirname(__DIR__).'/bin/bootstrap.php';require BASE_PATH.'/bin/http-support.php';
$skipSearch=in_array('--skip-search',$argv,true);
$skipAnalytics=in_array('--skip-analytics',$argv,true);
if(!$skipSearch&&getenv('SEARCH_ENABLED')!=='1')throw new RuntimeException('Full search requires SEARCH_ENABLED=1; otherwise use --skip-search');
if(!$skipAnalytics&&getenv('CLICKHOUSE_ENABLED')!=='1')throw new RuntimeException('Full analytics requires CLICKHOUSE_ENABLED=1; otherwise use --skip-analytics');
$dir=dirname(BASE_PATH).'/docs';$results=[];$failed=0;
function runSuite(string $name,string $file,array $args=[],bool $reset=true,int $timeout=300):void{
 global $results,$failed,$dir,$skipSearch,$skipAnalytics;
 $env=[];
 try{
    if($reset){
      $flags=[];if($skipSearch)$flags[]='--skip-search';if($skipAnalytics)$flags[]='--skip-analytics';
      labRun([PHP_BINARY,BASE_PATH.'/bin/reset-db.php',...$flags],timeout:180);
    }
    $out=labRun([PHP_BINARY,BASE_PATH.'/'.$file,...$args],$env,$timeout);
    file_put_contents($dir.'/'.$name.'.txt',$out);
    preg_match_all('/(?:Total:\s*\d+[;\s]+)?Passed:\s*(\d+)/i',$out,$m);
    $p=$m[1]?(int)end($m[1]):substr_count($out,'[PASS]');
    if(preg_match('/\[FAIL\]|Failed:\s*[1-9]/',$out))throw new RuntimeException('Test failure markers');
    preg_match('/Skipped:\s*(\d+)/',$out,$skip);
    $results[]=['suite'=>$name,'passed'=>$p,'failed'=>0,'skipped'=>(int)($skip[1]??0)];
    echo "[PASS] $name: $p".(isset($skip[1])?"; skipped ".$skip[1]:'').PHP_EOL;
 }catch(Throwable $e){$failed++;$results[]=['suite'=>$name,'passed'=>0,'failed'=>1,'skipped'=>0];file_put_contents($dir.'/'.$name.'-failure.txt',$e->getMessage().PHP_EOL);echo "[FAIL] $name: ".$e->getMessage().PHP_EOL;}
}
runSuite('ai-check-stub','bin/ai-check.php',['--stub']);
foreach(['api-tests','cache-tests','queue-tests','events-unit','events-tests','ai-tests'] as $name)runSuite($name,"tests/$name.php");
if(!$skipSearch){runSuite('search-unit','tests/search-unit.php');runSuite('search-tests','tests/search-tests.php');}
else echo "[SKIP] search-unit/search-tests: light profile\n";
if(!$skipAnalytics){
    runSuite('analytics-tests','tests/analytics-tests.php');
    try{
       $flags=$skipSearch?['--skip-search']:[];
       labRun([PHP_BINARY,BASE_PATH.'/bin/reset-db.php',...$flags],timeout:180);
       labRun([PHP_BINARY,BASE_PATH.'/bin/seed-events.php','--count=3000'],timeout:180);
       labRun([PHP_BINARY,BASE_PATH.'/bin/seed-search-events.php'],timeout:180);
       labRun([PHP_BINARY,BASE_PATH.'/bin/export-events.php','--all','--outbox'],timeout:180);
       runSuite('analytics-compare','tests/analytics-compare.php',[],false);
       runSuite('grafana-tests','tests/grafana-tests.php',[],false,360);
    }catch(Throwable $e){$failed++;echo '[FAIL] analytics fixture: '.$e->getMessage().PHP_EOL;}
}else echo "[SKIP] analytics-tests/analytics-compare/grafana-tests: light profile\n";
runSuite('e2e-tests','tests/e2e-tests.php',[],true,300);
runSuite('docs-check','tests/docs-check.php',[],false);
file_put_contents($dir.'/run-all.json',json_encode(['profile'=>$skipSearch||$skipAnalytics?'light/partial':'full','results'=>$results,'passed'=>array_sum(array_column($results,'passed')),'failed_suites'=>$failed],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
echo 'Total: '.(array_sum(array_column($results,'passed'))+$failed).'; Passed: '.array_sum(array_column($results,'passed')).'; Failed: '.$failed.'; Skipped scenarios: '.array_sum(array_column($results,'skipped')).PHP_EOL;
exit($failed?1:0);
