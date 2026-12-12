<?php
declare(strict_types=1);
namespace App\Models;
use App\Core\Cache;
use App\Core\CacheRevision;

final class CachedBookingRepository extends BookingRepository
{
    public function find(int $id): ?array
    {
        $key = CacheRevision::bookingItem($id);
        return Cache::remember($key, 60, fn(): ?array => parent::find($id));
    }

    public function listing(string $q = '', string $status = '', ?int $roomId = null, ?int $limit = null, int $offset = 0, string $sort = 'id'): array
    {
        $key = 'bookings:list:v' . CacheRevision::get('bookings') . ':' . md5(json_encode([$q, $status, $roomId, $limit, $offset, $sort], JSON_THROW_ON_ERROR));
        return Cache::remember($key, 60, fn(): array => parent::listing($q, $status, $roomId, $limit, $offset, $sort));
    }
}
