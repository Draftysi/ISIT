<?php
declare(strict_types=1);
namespace App\Models;
use App\Core\Cache;
use App\Core\CacheRevision;

final class CachedRoomRepository extends RoomRepository
{
    public function all(): array
    {
        return Cache::remember(CacheRevision::roomList(), 300, fn(): array => parent::all());
    }
}
