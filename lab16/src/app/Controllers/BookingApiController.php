<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Cache;
use App\Core\CacheRevision;
use App\Jobs\Jobs;
use App\Models\BookingRepository;
use App\Models\CachedBookingRepository;
use App\Models\RoomRepository;

final class BookingApiController
{
    private BookingRepository $bookings;
    private RoomRepository $rooms;

    public function __construct()
    {
        $this->bookings = new BookingRepository();
        $this->rooms = new RoomRepository();
    }

    // GET /api/bookings
    public function index(): void
    {
        $q = $_GET['q'] ?? '';
        $status = $_GET['status'] ?? '';
        $room = $_GET['room_id'] ?? null;
        $limit = $_GET['limit'] ?? '50';
        $offset = $_GET['offset'] ?? '0';
        $sort = $_GET['sort'] ?? 'id';
        if (!is_string($q) || !is_string($status) || !in_array($status, ['', 'active', 'done', 'cancelled'], true)) json_error('Некорректный поиск или статус', 422);
        if ($room !== null && (!is_string($room) || !ctype_digit($room) || (int)$room < 1 || (int)$room > 2147483647)) json_error('Некорректный ID комнаты', 422);
        if ($limit !== null && (!is_string($limit) || !ctype_digit($limit) || (int)$limit < 1 || (int)$limit > 500)) json_error('Некорректный limit', 422);
        if (!is_string($offset) || !ctype_digit($offset) || (int)$offset > 2147483647 || !is_string($sort) || !in_array($sort, ['id', '-id','date','-date'], true)) json_error('Некорректный offset или sort', 422);
        $result = (new CachedBookingRepository())->listing(trim($q), $status, $room === null ? null : (int)$room, $limit === null ? null : (int)$limit, (int)$offset, $sort);
        header('X-Total-Count: ' . $result['total']);
        json_response(['data' => $result['rows']]);
    }

    // GET /api/bookings/{id}
    public function show(string $id): void
    {
        $bookingId = $this->checkId($id);
        $booking = (new CachedBookingRepository())->find($bookingId);

        if ($booking === null) {
            json_error('Бронирование не найдено', 404);
        }

        json_response(['data' => $booking]);
    }

    // POST /api/bookings
    public function store(): void
    {
        $input = json_input();
        $data = $this->prepare($input);

        $errors = $this->validate($data);

        if ($errors !== []) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $data['subject'] = trim($data['subject']);

        $data['user_id'] = (int) AUTH_USER['id'];
        $oldReport = CacheRevision::report();
        $booking = $this->bookings->add($data);
        Cache::forget($oldReport);

        \App\Core\Events::log('booking_created','Создано бронирование №'.$booking['id'],['subject'=>$booking['subject'],'room_id'=>$booking['room_id']],'booking',(int)$booking['id']);
        \App\Jobs\SearchIndexJob::enqueue(['booking_id'=>(int)$booking['id']]);
        header('Location: /api/bookings/' . $booking['id']);

        json_response(['data' => $booking], 201);
    }

    // PUT/PATCH /api/bookings/{id}
    public function update(string $id): void
    {
        $bookingId = $this->checkId($id);
        $existing = $this->bookings->find($bookingId);

        if ($existing === null) {
            json_error('Бронирование не найдено', 404);
        }

        if (
            AUTH_USER['role'] !== 'admin' &&
            (int) $existing['user_id'] !== (int) AUTH_USER['id']
        ) {
            json_error('Нельзя изменять чужое бронирование', 403);
        }
        $input = json_input();
        $data = $this->prepare($input, $existing);

        $errors = $this->validate($data, $bookingId);

        if ($errors !== []) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $data['subject'] = trim($data['subject']);

        $oldKeys = [CacheRevision::bookingItem($bookingId), CacheRevision::report()];
        $booking = $this->bookings->update($bookingId, $data);
        Cache::forget(...$oldKeys);
        if ($booking === null) json_error('Бронирование не найдено',404);
        $changed=\App\Core\Events::changed($existing,$booking,['room_id','subject','date','start_time','end_time','participants','status']);
        $details=['subject'=>$booking['subject'],'room_id'=>$booking['room_id'],'changed'=>$changed];
        if (in_array('status',$changed,true)) $details['status']=[$existing['status'],$booking['status']];
        \App\Core\Events::log('booking_updated','Изменено бронирование №'.$bookingId,$details,'booking',$bookingId);
        \App\Jobs\SearchIndexJob::enqueue(['booking_id'=>$bookingId]);
        if ($booking !== null && $existing['status'] !== $booking['status']) {
            $jobId = Jobs::dispatch('notification', [
                'booking_id' => $bookingId, 'subject' => $booking['subject'],
                'new_status' => $booking['status'], 'actor_id' => (int) AUTH_USER['id'],
            ]);
            if ($jobId !== null) header('X-Job-Id: ' . $jobId);
            else header('X-Queue-Status: unavailable');
        }

        json_response(['data' => $booking]);
    }

       // DELETE /api/bookings/{id}
    public function destroy(string $id): void
    {
        $bookingId = $this->checkId($id);
        $existing = $this->bookings->find($bookingId);

        if ($existing === null) {
            json_error('Бронирование не найдено', 404);
        }

        if (
            AUTH_USER['role'] !== 'admin' &&
            (int) $existing['user_id'] !== (int) AUTH_USER['id']
        ) {
            json_error('Нельзя удалять чужое бронирование', 403);
        }

        $oldKeys = [CacheRevision::bookingItem($bookingId), CacheRevision::report()];
        if (!$this->bookings->delete($bookingId)) {
            json_error('Бронирование не найдено', 404);
        }

        Cache::forget(...$oldKeys);
        \App\Core\Events::log('booking_deleted','Удалено бронирование №'.$bookingId,['subject'=>$existing['subject'],'room_id'=>$existing['room_id']],'booking',$bookingId);
        \App\Jobs\SearchIndexJob::enqueue(['booking_id'=>$bookingId]);
        no_content();
    }

    // Проверка ID из адреса.
    private function checkId(string $id): int
    {
        if (!ctype_digit($id) || (int) $id < 1) {
            json_error('Некорректный ID бронирования', 400);
        }

        return (int) $id;
    }

    // Подготовка разрешённых полей.
    private function prepare(
        array $input,
        ?array $existing = null
    ): array {
        $fields = [
            'room_id',
            'subject',
            'date',
            'start_time',
            'end_time',
            'participants',
            'status'
        ];

        $data = $existing === null
            ? ['status' => 'active']
            : array_intersect_key(
                $existing,
                array_flip($fields)
            );

        foreach ($fields as $field) {
            if (array_key_exists($field, $input)) {
                $data[$field] = $input[$field];
            }
        }

        return $data;
    }

    // Проверка данных перед сохранением.
    private function validate(
        array $data,
        ?int $excludeId = null
    ): array {
        $errors = [];

        // Тема встречи.
        $subject = $data['subject'] ?? null;

        if (
            !is_string($subject) ||
            !preg_match('/^.{3,200}$/us', trim($subject))
        ) {
            $errors['subject'] =
                'Тема встречи должна содержать от 3 до 200 символов';
        }

        // Переговорная комната.
        $roomId = $data['room_id'] ?? null;

        $room = is_int($roomId) && $roomId > 0
            ? $this->rooms->find($roomId)
            : null;

        if ($room === null) {
            $errors['room_id'] =
                'Укажите существующую переговорную комнату';
        }

        // Дата встречи.
        $date = $data['date'] ?? null;

        $parsedDate = is_string($date)
            ? \DateTimeImmutable::createFromFormat('!Y-m-d', $date)
            : false;

        if (
            $parsedDate === false ||
            $parsedDate->format('Y-m-d') !== $date
        ) {
            $errors['date'] = 'Некорректная дата встречи';
        }

        // Время встречи.
        $startTime = $data['start_time'] ?? null;
        $endTime = $data['end_time'] ?? null;

        $timePattern = '/^([01][0-9]|2[0-3]):[0-5][0-9]$/';

        if (
            !is_string($startTime) ||
            !preg_match($timePattern, $startTime)
        ) {
            $errors['start_time'] =
                'Некорректное время начала';
        }

        if (
            !is_string($endTime) ||
            !preg_match($timePattern, $endTime)
        ) {
            $errors['end_time'] =
                'Некорректное время окончания';
        }

        if (
            !isset($errors['start_time']) &&
            !isset($errors['end_time']) &&
            $startTime >= $endTime
        ) {
            $errors['end_time'] =
                'Время окончания должно быть позже начала';
        }

        // Количество участников.
        $participants = $data['participants'] ?? null;

        if (!is_int($participants) || $participants < 1) {
            $errors['participants'] =
                'Количество участников должно быть положительным числом';
        } elseif (
            $room !== null &&
            $participants > (int) $room['capacity']
        ) {
            $errors['participants'] =
                'Количество участников превышает вместимость комнаты';
        }

        // Статус бронирования.
        $status = $data['status'] ?? null;

        if (
            !is_string($status) ||
            !in_array(
                $status,
                ['active', 'done', 'cancelled'],
                true
            )
        ) {
            $errors['status'] =
                'Допустимые статусы: active, done, cancelled';
        }

        // Проверка пересечения бронирований.
        if (
            $status === 'active' &&
            !isset($errors['room_id']) &&
            !isset($errors['date']) &&
            !isset($errors['start_time']) &&
            !isset($errors['end_time'])
        ) {
            if ($this->bookings->overlaps($roomId, $date, $startTime, $endTime, $excludeId)) {
                $errors['start_time'] = 'Переговорная уже занята в выбранное время';
            }
        }

        return $errors;
    }
}
