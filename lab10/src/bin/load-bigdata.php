<?php
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__)); define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php'; require APP_PATH . '/helpers.php';
if (config('db')['dbname'] !== 'room_booking_lab10' || !in_array(config('db')['host'], ['127.0.0.1', 'db'], true)) { fwrite(STDERR, "Only local lab10 database\n"); exit(1); }
$db = App\Core\Database::getConnection();
$start = microtime(true);
$db->beginTransaction();
try { $db->exec(file_get_contents(BASE_PATH . '/sql/bigdata.sql')); $db->commit(); }
catch (Throwable $e) { $db->rollBack(); throw $e; }
printf("Bookings: %d; load: %.3f s\n", $db->query('SELECT COUNT(*) FROM bookings')->fetchColumn(), microtime(true)-$start);
echo 'Cache keys removed: ' . App\Core\Cache::flushApp() . PHP_EOL;
