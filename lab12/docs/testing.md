# Проверка журнала событий

Дата UTC: 2026-12-12T22:57:41+00:00

| Проверка | Ожидаемый результат | Фактический результат | Итог |
|---|---|---|---|
| Вход администратора | HTTP 200, login, user=1, request ID matches | [200,"7968b991a7c26484",[{"id":2,"type":"login","category":"auth","user_id":1,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"admin","email":"anna@example.com"},"request_id":"7968b991a7c26484"}]] | PASS |
| Вход пользователя | HTTP 200, login, user=2, request ID matches | [200,"9de1d7490f60acb1",[{"id":3,"type":"login","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"ivan@example.com"},"request_id":"9de1d7490f60acb1"}]] | PASS |
| Неверный пароль | HTTP 401, login_failed, user=2, request ID matches | [401,"306364f6b8ae2399",[{"id":4,"type":"login_failed","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Неудачный вход","details":{"email":"ivan@example.com","reason":"wrong_password"},"request_id":"306364f6b8ae2399"}]] | PASS |
| Причина ошибки | wrong_password | wrong_password | PASS |
| Неизвестный адрес | HTTP 401, login_failed, user=null, request ID matches | [401,"7a960f155120b700",[{"id":5,"type":"login_failed","category":"auth","user_id":null,"entity_type":null,"entity_id":null,"description":"Неудачный вход","details":{"email":"unknown@example.com","reason":"unknown_email"},"request_id":"7a960f155120b700"}]] | PASS |
| Причина неизвестного входа | unknown_email | unknown_email | PASS |
| Некорректный ввод | HTTP 422, login_failed, user=null, request ID matches | [422,"57511cfae259f0f0",[{"id":6,"type":"login_failed","category":"auth","user_id":null,"entity_type":null,"entity_id":null,"description":"Некорректные данные входа","details":{"email":"ivan@example.com","reason":"invalid_input"},"request_id":"57511cfae259f0f0"}]] | PASS |
| Создание бронирования | HTTP 201, booking_created, user=2, request ID matches | [201,"a9a130dd0f4f76da",[{"id":7,"type":"booking_created","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Создано бронирование №6","details":{"room_id":1,"subject":"Тест журнала"},"request_id":"a9a130dd0f4f76da"}]] | PASS |
| Изменение бронирования | HTTP 200, booking_updated, user=2, request ID matches | [200,"9fdf058559d08091",[{"id":8,"type":"booking_updated","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Изменено бронирование №6","details":{"status":["active","done"],"changed":["status"],"room_id":1,"subject":"Тест журнала"},"request_id":"9fdf058559d08091"}]] | PASS |
| Изменённые поля | status; active -> done | {"status":["active","done"],"changed":["status"],"room_id":1,"subject":"Тест журнала"} | PASS |
| Событие воркера и связь с запросом | job_completed, user=2, same request_id | [{"id":9,"type":"job_completed","category":"system","user_id":2,"entity_type":null,"entity_id":null,"description":"Обработчик задачи завершён","details":{"job_id":"49b392063c8c4741","attempt":1,"job_type":"notification"},"request_id":"9fdf058559d08091"}] | PASS |
| Удаление бронирования | HTTP 204, booking_deleted, user=2, request ID matches | [204,"9a213f2239e79c47",[{"id":10,"type":"booking_deleted","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Удалено бронирование №6","details":{"room_id":1,"subject":"Тест журнала"},"request_id":"9a213f2239e79c47"}]] | PASS |
| Нет события после 404 | 404, 0 events | [404,0] | PASS |
| Нет события после 422 | 422, 0 events | [422,0] | PASS |
| Нет события после 403 | 403, 0 events | [403,0] | PASS |
| Создание комнаты | HTTP 201, room_created, user=1, request ID matches | [201,"79659836801dfb4a",[{"id":11,"type":"room_created","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Создана переговорная №6","details":{"room_number":"EV120"},"request_id":"79659836801dfb4a"}]] | PASS |
| Изменение комнаты | HTTP 200, room_updated, user=1, request ID matches | [200,"4a9c7b4c2386d8ad",[{"id":12,"type":"room_updated","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Изменена переговорная №6","details":{"changed":["capacity"],"room_number":"EV120"},"request_id":"4a9c7b4c2386d8ad"}]] | PASS |
| Изменение вместимости | changed contains capacity | {"changed":["capacity"],"room_number":"EV120"} | PASS |
| Удаление комнаты | HTTP 204, room_deleted, user=1, request ID matches | [204,"5cb95fce0e4b2a1a",[{"id":13,"type":"room_deleted","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Удалена переговорная №6","details":{"room_number":"EV120"},"request_id":"5cb95fce0e4b2a1a"}]] | PASS |
| Создание пользователя | HTTP 201, user_created, user=1, request ID matches | [201,"b1ef4f77e741ea6d",[{"id":14,"type":"user_created","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Создан пользователь №6","details":{"role":"user"},"request_id":"b1ef4f77e741ea6d"}]] | PASS |
| Изменение пользователя | HTTP 200, user_updated, user=1, request ID matches | [200,"99515538637e3c20",[{"id":16,"type":"user_updated","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Изменён пользователь №6","details":{"changed":["name"]},"request_id":"99515538637e3c20"}]] | PASS |
| Удаление пользователя | HTTP 204, user_deleted, user=1, request ID matches | [204,"e3cbbcf469de25d0",[{"id":17,"type":"user_deleted","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Удалён пользователь №6","details":[],"request_id":"e3cbbcf469de25d0"}]] | PASS |
| История удалённого участника | 1 login, original user_id, user_name=null | [{"id":15,"occurred_at":"2026-12-12 22:57:27.674546+00","type":"login","category":"auth","user_id":6,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"events-user@example.com"},"ip":"127.0.0.1","request_id":"6e31cb9cb53602c7","user_name":null}] | PASS |
| Ошибка сервера | HTTP 500, server_error, user=1, request ID matches | [500,"c4a557975ab871aa",[{"id":18,"type":"server_error","category":"system","user_id":1,"entity_type":null,"entity_id":null,"description":"Ошибка сервера HTTP 500","details":{"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500},"request_id":"c4a557975ab871aa"}]] | PASS |
| Контекст исключения | class, file, line, method, path, status | {"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500} | PASS |
| Заказ CSV | HTTP 202, report_requested, user=2, request ID matches | [202,"7601f721aa154290",[{"id":19,"type":"report_requested","category":"data","user_id":2,"entity_type":"report","entity_id":1,"description":"Заказан CSV-отчёт","details":{"job_id":"789dd35f50b7265a"},"request_id":"7601f721aa154290"}]] | PASS |
| Отчёт ещё не готов | 409, 0 events | [409,0] | PASS |
| Событие построения CSV | report_requested and job_completed | ["report_requested","job_completed"] | PASS |
| Скачивание CSV | HTTP 200, report_downloaded, user=2, request ID matches | [200,"8db6384c8d5b9f70",[{"id":21,"type":"report_downloaded","category":"data","user_id":2,"entity_type":"report","entity_id":1,"description":"Скачан CSV-отчёт","details":{"rows_count":5},"request_id":"8db6384c8d5b9f70"}]] | PASS |
| Событие dead letter | job_dead, attempts=3, user_id=null | [{"id":22,"type":"job_dead","category":"system","user_id":null,"entity_type":null,"entity_id":null,"description":"Задача перемещена в dead","details":{"job_id":"1a4aa718bc58fdf3","attempts":3,"job_type":"demo"},"request_id":"1a4aa718bc58fdf3"}] | PASS |
| Доступ обычного пользователя | 403 | 403 | PASS |
| Доступ без токена | 401 | 401 | PASS |
| Поиск по X-Request-Id | 200, 1 row, server_error | [200,1,[{"id":18,"occurred_at":"2026-12-12 22:57:27.780326+00","type":"server_error","category":"system","user_id":1,"entity_type":null,"entity_id":null,"description":"Ошибка сервера HTTP 500","details":{"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500},"ip":"127.0.0.1","request_id":"c4a557975ab871aa","user_name":"Анна Иванова"}]] | PASS |
| Комбинация фильтров и имя | 200, 1 login user=2, total=1 | [200,1,[{"id":3,"occurred_at":"2026-12-12 22:57:22.762832+00","type":"login","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"ivan@example.com"},"ip":"127.0.0.1","request_id":"9de1d7490f60acb1","user_name":"Иван Петров"}]] | PASS |
| Пагинация | total stable, 4 distinct IDs | [11,11,[7,8,10,11]] | PASS |
| Сортировка | first ID < last ID | [1,22] | PASS |
| Валидация type=login%27%20OR%201%3D1%20-- | 422 | 422 | PASS |
| Валидация user_id=abc | 422 | 422 | PASS |
| Валидация from=2026-02-30 | 422 | 422 | PASS |
| Валидация from=2026-12-02&to=2026-12-01 | 422 | 422 | PASS |
| Валидация sort=id | 422 | 422 | PASS |
| Валидация limit=0 | 422 | 422 | PASS |
| Валидация offset=-1 | 422 | 422 | PASS |
| Валидация type[]=login | 422 | 422 | PASS |
| Валидация category=other | 422 | 422 | PASS |
| Валидация request_id=x | 422 | 422 | PASS |
| Пустой период | 200, total=0, [] | [200,0,{"data":[]}] | PASS |
| Рекурсивное удаление секретов | nested.ok=1, more.safe=2; only safe keys | {"nested":{"ok":1,"more":[{"safe":2}]}} | PASS |
| Пароль не записан | 0 | 0 | PASS |
| Выход пользователя | HTTP 204, logout, user=2, request ID matches | [204,"1570d33e867947e8",[{"id":24,"type":"logout","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Выход из системы","details":[],"request_id":"1570d33e867947e8"}]] | PASS |
| Токен после выхода | 401 | 401 | PASS |
| Проверка типа события | count unchanged | [24,24] | PASS |
| Append-only UPDATE | operation rejected | true | PASS |
| Append-only DELETE | operation rejected | true | PASS |
| Отказ журнала не ломает вход | 200 | 200 | PASS |

Total: 55; Passed: 55
