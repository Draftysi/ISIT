<?php
declare(strict_types=1);
require dirname(__DIR__).'/bin/bootstrap.php';
try { App\Core\ClickHouse::query('SELECT 1'); }
catch(Throwable $e){if($e->getCode()===503){echo "[PASS] Wrong ClickHouse port: controlled 503\n";exit(0);}throw $e;}
throw new RuntimeException('Wrong port unexpectedly responded');
