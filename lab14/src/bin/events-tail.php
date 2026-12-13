<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\Events;use App\Models\EventRepository;
$opts=getopt('',['type:','category:','user:','limit:','request-id:']);$filters=[];
foreach(['type','category','user','request-id'] as $k) if(isset($opts[$k])) {
    $v=$opts[$k];if(!is_string($v))throw new RuntimeException('Invalid filter');
    if($k==='type'&&!isset(Events::TYPES[$v]))throw new RuntimeException('Unknown type');
    if($k==='category'&&!in_array($v,['auth','data','system'],true))throw new RuntimeException('Unknown category');
    if($k==='user'&&(!ctype_digit($v)||(int)$v<1||(int)$v>2147483647))throw new RuntimeException('Invalid user');
    if($k==='request-id'&&!preg_match('/^[a-f0-9]{16,32}$/D',$v))throw new RuntimeException('Invalid request ID');
    $filters[match($k){'user'=>'user_id','request-id'=>'request_id',default=>$k}]=$k==='user'?(int)$v:$v;
}
$limit=(int)($opts['limit']??20);if($limit<1||$limit>500)throw new RuntimeException('Invalid limit');
$r=(new EventRepository())->search($filters,$limit,0,'-time');
echo 'Total: '.$r['total'].PHP_EOL;
foreach($r['rows'] as $row) echo json_encode($row,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
