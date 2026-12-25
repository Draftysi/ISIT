<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
App\Core\ClickHouse::init(in_array('--recreate',$argv,true));
echo "ClickHouse schema initialized\n";
