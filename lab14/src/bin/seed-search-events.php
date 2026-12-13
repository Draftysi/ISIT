<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\Database;
$db=Database::getConnection();
// 2000 учебных запросов; фиксированный состав, даты относительно запуска.
$n=$db->exec(<<<'SQL'
INSERT INTO events(occurred_at,type,category,user_id,description,details,request_id)
SELECT date_trunc('day',now() AT TIME ZONE 'UTC') AT TIME ZONE 'UTC' - ((i%29)+1)*interval '1 day' + (8+i%11)*interval '1 hour' + (i%60)*interval '1 minute',
 'search','search',1+i%3,'Учебный поисковый запрос',jsonb_build_object('synthetic',true,'query',(ARRAY['встреча','переговорная','совещание','проектор','кварц','абракадабра'])[1+i%6],'found',CASE WHEN i%6>=4 THEN 0 ELSE 1+i%5 END,'took_ms',5+i%50,'engine','opensearch'),substr(md5('lab14-search-'||i),1,16)
FROM generate_series(0,1999) AS g(i)
SQL);
echo "Seed search events: $n\n";
