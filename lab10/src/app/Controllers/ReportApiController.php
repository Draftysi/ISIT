<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\Cache;
use App\Core\CacheRevision;
use App\Models\ReportRepository;

final class ReportApiController
{
    public function summary(): void
    {
        $key = CacheRevision::report();
        $data = Cache::remember($key, 120, fn(): array => (new ReportRepository())->summary());
        json_response(['data' => $data]);
    }
}
