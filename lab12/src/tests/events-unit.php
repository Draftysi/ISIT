<?php
declare(strict_types=1);
require __DIR__.'/../bin/bootstrap.php';
use App\Core\Events;use App\Models\EventRepository;
function expect(bool $ok,string $name): void { echo ($ok?'[PASS]':'[FAIL]').' '.$name.PHP_EOL;if(!$ok)exit(1); }
$clean=Events::clean(['PASSWORD'=>'s','password_hash'=>'x','pass'=>'y','nested'=>['Access_Token'=>'z','cookie'=>'k','items'=>[['API-Key'=>'a','safe'=>2]],'ok'=>true],'subject'=>'test']);
expect($clean===['nested'=>['items'=>[['safe'=>2]],'ok'=>true],'subject'=>'test'],'recursive secret filtering and preservation of safe values');
expect(Events::changed(['status'=>'active','subject'=>'a'],['status'=>'done','subject'=>'a'],['status','subject'])===['status'],'changed fields');
$id=Events::requestId();expect(preg_match('/^[a-f0-9]{16}$/D',$id)===1&&Events::requestId()===$id,'stable request id');
[$sql,$params]=(new EventRepository())->buildWhere(['type'=>'login','user_id'=>2,'from'=>'2026-12-01','to'=>'2026-12-12']);
expect(str_contains($sql,'e.type=:type')&&str_contains($sql,'e.user_id=:user_id')&&str_contains($sql,'CAST(:to_date AS date)+1')&&$params===['type'=>'login','user_id'=>2,'from_date'=>'2026-12-01','to_date'=>'2026-12-12'],'parameterized combined filters and inclusive end date');
expect((new EventRepository())->buildWhere([])===['',[]],'empty filters');
echo 'Total: 5; Passed: 5'.PHP_EOL;
