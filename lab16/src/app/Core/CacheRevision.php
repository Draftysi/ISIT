<?php
declare(strict_types=1);
namespace App\Core;

final class CacheRevision
{
    // Версия хранится в PostgreSQL, чтобы изменения при отключённом Redis не потерялись.
    public static function get(string $name): string
    {
        $stmt = Database::getConnection()->prepare('SELECT epoch, revision FROM cache_revisions WHERE name = :name');
        $stmt->execute(['name' => $name]);
        $row = $stmt->fetch();
        if (!$row) throw new \RuntimeException('Cache revision missing: ' . $name);
        return $row['epoch'] . ':' . $row['revision'];
    }
    public static function bookingItem(int $id): string
    {
        return 'bookings:item:' . $id . ':v' . self::get('bookings');
    }

    public static function roomList(): string { return 'rooms:all:v' . self::get('rooms'); }

    public static function report(): string
    {
        return 'report:summary:v' . self::get('bookings') . ':' . self::get('rooms');
    }
}
