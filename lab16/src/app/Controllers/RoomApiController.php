<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Cache;
use App\Core\CacheRevision;
use App\Models\RoomRepository;
use App\Models\CachedRoomRepository;
use App\Models\BookingRepository;

final class RoomApiController
{
    private RoomRepository $rooms;
    private BookingRepository $bookings;

    public function __construct()
    {
        $this->rooms = new RoomRepository();
        $this->bookings = new BookingRepository();
    }

    // GET /api/rooms
    public function index(): void
    {
        json_response([
            'data' => (new CachedRoomRepository())->all()
        ]);
    }

    // GET /api/rooms/{id}
    public function show(string $id): void
    {
        $roomId = $this->checkId($id);
        $room = $this->rooms->find($roomId);

        if ($room === null) {
            json_error('Переговорная комната не найдена', 404);
        }

        json_response(['data' => $room]);
    }

    // GET /api/rooms/{id}/bookings?limit=50&offset=0
    public function bookings(string $id):void {
        $roomId=$this->checkId($id);
        if(!$this->rooms->find($roomId))json_error('Переговорная не найдена',404);
        $limit=$_GET['limit']??'50';$offset=$_GET['offset']??'0';
        if(!is_string($limit)||!ctype_digit($limit)||(int)$limit<1||(int)$limit>500||!is_string($offset)||!ctype_digit($offset)||(int)$offset>2147483647)json_error('Некорректная пагинация',422);
        $r=$this->bookings->byRoom($roomId,(int)$limit,(int)$offset);
        header('X-Total-Count: '.$r['total']);
        json_response(['data'=>$r['rows']]);
    }

    // POST /api/rooms
    public function store(): void
    {
        $input = json_input();
        $errors = $this->validate($input);

        if ($errors !== []) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $oldKeys = [CacheRevision::roomList(), CacheRevision::report()];
        $room = $this->rooms->add(
            $this->normalize($input)
        );

        Cache::forget(...$oldKeys);
        \App\Core\Events::log('room_created','Создана переговорная №'.$room['id'],['room_number'=>$room['room_number']],'room',(int)$room['id']);
        header('Location: /api/rooms/' . $room['id']);

        json_response(['data' => $room], 201);
    }

    // PUT /api/rooms/{id}
    // PATCH /api/rooms/{id}
    public function update(string $id): void
    {
        $roomId = $this->checkId($id);
        $existing = $this->rooms->find($roomId);

        if ($existing === null) {
            json_error('Переговорная комната не найдена', 404);
        }

        $input = json_input();

        $fields = ['room_number', 'capacity', 'location', 'equipment'];

        $data = array_intersect_key(
            $existing,
            array_flip($fields)
        );

        foreach ($fields as $field) {
            if (array_key_exists($field, $input)) {
                $data[$field] = $input[$field];
            }
        }

        $errors = $this->validate($data);

        if ($errors !== []) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $oldKeys = [CacheRevision::roomList(), CacheRevision::report()];
        $room = $this->rooms->update(
            $roomId,
            $this->normalize($data)
        );

        Cache::forget(...$oldKeys);
        if ($room===null) json_error('Переговорная не найдена',404);
        \App\Jobs\SearchIndexJob::enqueue(['room_id'=>$roomId]);
        \App\Core\Events::log('room_updated','Изменена переговорная №'.$roomId,['room_number'=>$room['room_number'],'changed'=>\App\Core\Events::changed($existing,$room,$fields)],'room',$roomId);
        json_response(['data' => $room]);
    }

    // DELETE /api/rooms/{id}
    public function destroy(string $id): void
    {
        $roomId = $this->checkId($id);

        if (($existing=$this->rooms->find($roomId)) === null) {
            json_error('Переговорная комната не найдена', 404);
        }

        // Нельзя удалить комнату, на которую
        // ссылаются существующие бронирования.
        if ($this->bookings->hasBookings($roomId)) {
            json_error(
                'Нельзя удалить комнату, связанную с бронированиями',
                409
            );
        }

        $oldKeys = [CacheRevision::roomList(), CacheRevision::report()];
        if (!$this->rooms->delete($roomId)) json_error('Переговорная не найдена',404);
        \App\Core\Events::log('room_deleted','Удалена переговорная №'.$roomId,['room_number'=>$existing['room_number']],'room',$roomId);
        Cache::forget(...$oldKeys);

        no_content();
    }

    // Проверка идентификатора.
    private function checkId(string $id): int
    {
        if (!ctype_digit($id) || (int) $id < 1) {
            json_error('Некорректный ID комнаты', 400);
        }

        return (int) $id;
    }

        // Проверка данных переговорной комнаты.
    private function validate(array $data): array
    {
        $errors = [];

        $number = $data['room_number'] ?? null;

        if (
            !is_string($number) ||
            !preg_match('/^.{1,10}$/us', trim($number))
        ) {
            $errors['room_number'] =
                'Укажите номер комнаты длиной до 10 символов';
        }

        $capacity = $data['capacity'] ?? null;

        if (!is_int($capacity) || $capacity < 1) {
            $errors['capacity'] =
                'Вместимость должна быть положительным целым числом';
        }

        $location = $data['location'] ?? null;

        if (
            !is_string($location) ||
            !preg_match('/^.{1,100}$/us', trim($location))
        ) {
            $errors['location'] =
                'Укажите расположение комнаты';
        }

        $equipment = $data['equipment'] ?? null;

        if (
            !is_string($equipment) ||
            trim($equipment) === ''
        ) {
            $errors['equipment'] =
                'Укажите оборудование переговорной комнаты';
        } else {
            foreach (explode(',', $equipment) as $item) {
                if (!preg_match('/^.{1,100}$/us', trim($item))) {
                    $errors['equipment'] =
                        'Некорректное название оборудования';
                    break;
                }
            }
        }

        return $errors;
    }

    // Подготовка данных для сохранения.
    private function normalize(array $data): array
    {
        return [
            'room_number' => trim($data['room_number']),
            'capacity' => $data['capacity'],
            'location' => trim($data['location']),
            'equipment' => trim($data['equipment']),
        ];
    }
}
