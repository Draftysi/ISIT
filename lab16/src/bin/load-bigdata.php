<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
use App\Core\Database;
$cfg=config('db');if($cfg['dbname']!=='room_booking_lab16'||!in_array($cfg['host'],['db','127.0.0.1'],true))throw new RuntimeException('Only isolated LAB16 database');
$db=Database::getConnection();$before=(int)$db->query('SELECT count(*) FROM bookings')->fetchColumn();
if($before>1000)throw new RuntimeException('Fixture already loaded. Reset isolated database before repeat.');
$n=500000;$start=hrtime(true);
$db->beginTransaction();
try{
    $db->exec(<<<'SQL'
INSERT INTO bookings(room_id,user_id,subject,starts_at,ends_at,participants,status)
SELECT 1+(g%5),1+(g%5),
 (ARRAY['Совещание по бюджету','Обсуждение договоров','Презентация продукта','Подготовка отчёта','Встреча отдела продаж','Собеседование кандидата','Планирование рекламы','Обзор проекта','Разбор ошибок','Согласование макета'])[1+(g%10)]
 || ' / ' || (ARRAY['клиентов','команды','поставщиков','дизайнеров','аналитиков','руководителей','партнёров'])[1+((g/10)%7)] || ' №' || g || CASE WHEN g%1000=0 THEN ' кварц' ELSE '' END,
 timestamp '2028-01-01 08:00' + g * interval '1 hour', timestamp '2028-01-01 08:30' + g * interval '1 hour', 2,
 (ARRAY['active','done','cancelled'])[1+(g%3)] FROM generate_series(1,500000) g;
INSERT INTO users(full_name,email,password_hash,role)
SELECT 'Учебный участник '||g,'bench'||g||'@example.invalid',(SELECT password_hash FROM users WHERE id=1),'user' FROM generate_series(1,1000) g;
INSERT INTO auth_tokens(token_hash,user_id,expires_at)
SELECT md5('bench-a-'||g)||md5('bench-b-'||g),6+(g%1000),now()+CASE WHEN g%1000=0 THEN interval '-1 day' ELSE interval '1 day' END FROM generate_series(1,50000) g;
INSERT INTO report_requests(user_id,status) SELECT 6+(g%1000),'done' FROM generate_series(1,50000) g;
INSERT INTO ai_jobs(user_id,room_id,status,result) SELECT 6+(g%1000),1,'done','Учебный результат' FROM generate_series(1,50000) g;
SQL);
    $db->commit();
}catch(Throwable $e){$db->rollBack();throw $e;}
$db->exec('ANALYZE bookings; ANALYZE auth_tokens; ANALYZE report_requests; ANALYZE ai_jobs; ANALYZE users');
$after=(int)$db->query('SELECT count(*) FROM bookings')->fetchColumn();
if($after-$before!==$n)throw new RuntimeException('Incorrect fixture count');
printf("PostgreSQL: %d bookings before; added %d; total %d; %.3f s\n",$before,$n,$after,(hrtime(true)-$start)/1e9);
printf("Additional fixture: %d auth tokens, %d report_requests, %d ai_jobs.\n",(int)$db->query('SELECT count(*) FROM auth_tokens')->fetchColumn(),(int)$db->query('SELECT count(*) FROM report_requests')->fetchColumn(),(int)$db->query('SELECT count(*) FROM ai_jobs')->fetchColumn());
