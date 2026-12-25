<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';require __DIR__.'/http-support.php';require __DIR__.'/profile-lib.php';
$base='http://127.0.0.1:8000';$token=labLogin(base:$base);
$url=$base.'/api/bookings?limit=25';$warm=labHttp('GET','/api/bookings?limit=25',token:$token);
$report=[];
foreach([1,10,50,100] as $c){
    $total=100;$pending=0;$completed=0;$ok=0;$times=[];$h=curl_multi_init();$active=[];
    $add=function()use(&$pending,$total,$h,&$active,$url,$token){if($pending>=$total)return;$pending++;$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: application/json'],CURLOPT_TIMEOUT=>30]);curl_multi_add_handle($h,$ch);$active[spl_object_id($ch)]=[$ch,hrtime(true)];};
    $start=hrtime(true);for($i=0;$i<$c;$i++)$add();
    do{curl_multi_exec($h,$running);while($info=curl_multi_info_read($h)){
        $ch=$info['handle'];$id=spl_object_id($ch);$elapsed=(hrtime(true)-$active[$id][1])/1e6;$times[]=$elapsed;
        if($info['result']===CURLE_OK&&curl_getinfo($ch,CURLINFO_HTTP_CODE)===200)$ok++;
        curl_multi_remove_handle($h,$ch);curl_close($ch);unset($active[$id]);$completed++;$add();
    }if($completed<$total&&$running)curl_multi_select($h,0.2);}while($completed<$total);
    curl_multi_close($h);$seconds=(hrtime(true)-$start)/1e9;
    $row=['concurrency'=>$c,'requests'=>$total,'ok'=>$ok,'errors'=>$total-$ok,'rps'=>round($total/max($seconds,.001),2)]+stats($times);
    $report[]=$row;echo json_encode($row,JSON_UNESCAPED_UNICODE).PHP_EOL;
}
file_put_contents(dirname(BASE_PATH).'/docs/load-test.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
