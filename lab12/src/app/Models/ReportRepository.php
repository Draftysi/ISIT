<?php
declare(strict_types=1);
namespace App\Models;
use App\Core\Database;

final class ReportRepository
{
    public function summary(): array
    {
        return Database::getConnection()->query("SELECT r.id AS room_id, r.room_number,
            COUNT(b.id) AS total,
            COUNT(b.id) FILTER (WHERE b.status = 'active') AS active,
            COUNT(b.id) FILTER (WHERE b.status = 'done') AS done,
            COUNT(b.id) FILTER (WHERE b.status = 'cancelled') AS cancelled
            FROM rooms r LEFT JOIN bookings b ON r.id = b.room_id
            GROUP BY r.id, r.room_number ORDER BY r.id")->fetchAll();
    }
}
