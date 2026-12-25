<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

class BookingRepository
{
    private PDO $db;

    private const FIELDS = "
        id,
        room_id,
        user_id,
        subject,
        to_char(starts_at, 'YYYY-MM-DD') AS date,
        to_char(starts_at, 'HH24:MI') AS start_time,
        to_char(ends_at, 'HH24:MI') AS end_time,
        participants,
        status
    ";

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    // Все параметры нормализованы контроллером. Пустой limit сохраняет контракт ЛР9.
    public function listing(string $q = '', string $status = '', ?int $roomId = null, ?int $limit = null, int $offset = 0, string $sort = 'id'): array
    {
        $where = []; $params = [];
        if ($q !== '') {
            $where[] = "subject ILIKE :q ESCAPE '!'";
            $params['q'] = '%' . strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }
        if ($status !== '') { $where[] = 'status = :status'; $params['status'] = $status; }
        if ($roomId !== null) { $where[] = 'room_id = :room'; $params['room'] = $roomId; }
        $filter = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $order = match($sort){'-id'=>'id DESC','date'=>'starts_at ASC,id ASC','-date'=>'starts_at DESC,id DESC',default=>'id ASC'};
        $sql = 'SELECT ' . self::FIELDS . ' FROM bookings' . $filter . ' ORDER BY ' . $order;
        if ($limit !== null) $sql .= ' LIMIT ' . $limit;
        if ($offset > 0) $sql .= ' OFFSET ' . $offset;
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM bookings' . $filter);
        $stmt->execute($params);
        return ['rows' => $rows, 'total' => (int) $stmt->fetchColumn()];
    }

    // Проверка пересечений всегда в PostgreSQL, а не в кеше.
    public function overlaps(int $roomId, string $date, string $start, string $end, ?int $exclude): bool
    {
        $sql = "SELECT EXISTS (SELECT 1 FROM bookings WHERE room_id = :room AND status = 'active'
            AND starts_at < CAST(:ends AS timestamp) AND ends_at > CAST(:starts AS timestamp)";
        $params = ['room' => $roomId, 'ends' => "$date $end", 'starts' => "$date $start"];
        if ($exclude !== null) { $sql .= ' AND id <> :excluded'; $params['excluded'] = $exclude; }
        $stmt = $this->db->prepare($sql . ')');
        $stmt->execute($params);
        return in_array($stmt->fetchColumn(), [true, 1, '1', 't', 'true'], true);
    }

    // Найти бронирование по ID.
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT ' . self::FIELDS .
            ' FROM bookings WHERE id = :id'
        );

        $stmt->execute(['id' => $id]);

        return $stmt->fetch() ?: null;
    }

    // Постраничный список выбранной комнаты.
    public function byRoom(int $roomId,int $limit=50,int $offset=0):array {
        return $this->listing('','',$roomId,$limit,$offset,'date');
    }
    // Для удаления не загружаем все записи.
    public function hasBookings(int $roomId):bool {
        $q=$this->db->prepare('SELECT EXISTS(SELECT 1 FROM bookings WHERE room_id=:room)');
        $q->execute(['room'=>$roomId]);
        return in_array($q->fetchColumn(),[true,1,'1','t','true'],true);
    }

    // Создать бронирование.
    public function add(array $data): array
    {
        $stmt = $this->db->prepare(
            'INSERT INTO bookings (
                room_id, user_id, subject,
                starts_at, ends_at, participants, status
            ) VALUES (
                :room_id, :user_id, :subject,
                :starts_at, :ends_at, :participants, :status
            ) RETURNING ' . self::FIELDS
        );

        $stmt->execute($this->parameters($data));

        return $stmt->fetch();
    }

    // Изменить бронирование.
    public function update(int $id, array $data): ?array
    {
        $existing = $this->find($id);

        if ($existing === null) {
            return null;
        }

        $data = array_replace($existing, $data);

        $stmt = $this->db->prepare(
            'UPDATE bookings SET
                room_id = :room_id,
                user_id = :user_id,
                subject = :subject,
                starts_at = :starts_at,
                ends_at = :ends_at,
                participants = :participants,
                status = :status
            WHERE id = :id
            RETURNING ' . self::FIELDS
        );

        $params = $this->parameters($data);
        $params['id'] = $id;

        $stmt->execute($params);

        return $stmt->fetch() ?: null;
    }

    // Удалить бронирование.
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare(
            'DELETE FROM bookings WHERE id = :id'
        );

        $stmt->execute(['id' => $id]);

        return $stmt->rowCount() > 0;
    }

    // Преобразовать данные API в параметры SQL.
    private function parameters(array $data): array
    {
        return [
            'room_id' => $data['room_id'],
            'user_id' => $data['user_id'] ?? null,
            'subject' => $data['subject'],
            'starts_at' => $data['date'] . ' ' . $data['start_time'],
            'ends_at' => $data['date'] . ' ' . $data['end_time'],
            'participants' => $data['participants'],
            'status' => $data['status'] ?? 'active',
        ];
    }
}
