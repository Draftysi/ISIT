<?php
declare(strict_types=1);
ini_set('memory_limit','512M');
require __DIR__.'/bootstrap.php';require __DIR__.'/http-support.php';require __DIR__.'/profile-lib.php';
$opts=getopt('',['url:','n:','explain','output:']);$n=max(1,min(30,(int)($opts['n']??10)));$base=$opts['url']??'http://127.0.0.1:8000';
$before=['n'=>$n,'bookings'=>(int)\App\Core\Database::getConnection()->query('SELECT count(*) FROM bookings')->fetchColumn()];
echo "Bookings: ".$before['bookings']."; samples per endpoint: $n\n";
if(isset($opts['explain']))$before['explain']=explainQueries();
$before['http']=measureApi($base,$n);printApi($before['http']);
if(isset($opts['output']))file_put_contents($opts['output'],json_encode($before,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
