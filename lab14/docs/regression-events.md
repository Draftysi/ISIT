# Проверка журнала событий

Дата UTC: 2026-12-13T08:21:19+00:00

| Проверка | Ожидаемый результат | Фактический результат | Итог |
|---|---|---|---|
| Вход администратора | HTTP 200, login, user=1, request ID matches | [200,"251819819cadc5fc",[{"id":1,"type":"login","category":"auth","user_id":1,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"admin","email":"anna@example.com"},"request_id":"251819819cadc5fc"}]] | PASS |
| Вход пользователя | HTTP 200, login, user=2, request ID matches | [200,"9de1f8a12dd127ff",[{"id":2,"type":"login","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"ivan@example.com"},"request_id":"9de1f8a12dd127ff"}]] | PASS |
| Неверный пароль | HTTP 401, login_failed, user=2, request ID matches | [401,"e73cdbad78395aba",[{"id":3,"type":"login_failed","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Неудачный вход","details":{"email":"ivan@example.com","reason":"wrong_password"},"request_id":"e73cdbad78395aba"}]] | PASS |
| Причина ошибки | wrong_password | wrong_password | PASS |
| Неизвестный адрес | HTTP 401, login_failed, user=null, request ID matches | [401,"e94c0d1845e8460b",[{"id":4,"type":"login_failed","category":"auth","user_id":null,"entity_type":null,"entity_id":null,"description":"Неудачный вход","details":{"email":"unknown@example.com","reason":"unknown_email"},"request_id":"e94c0d1845e8460b"}]] | PASS |
| Причина неизвестного входа | unknown_email | unknown_email | PASS |
| Некорректный ввод | HTTP 422, login_failed, user=null, request ID matches | [422,"33f9e0e7993bd01f",[{"id":5,"type":"login_failed","category":"auth","user_id":null,"entity_type":null,"entity_id":null,"description":"Некорректные данные входа","details":{"email":"ivan@example.com","reason":"invalid_input"},"request_id":"33f9e0e7993bd01f"}]] | PASS |
| Создание бронирования | HTTP 201, booking_created, user=2, request ID matches | [201,"d034786cf8e1a8cb",[{"id":6,"type":"booking_created","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Создано бронирование №6","details":{"room_id":1,"subject":"Тест журнала"},"request_id":"d034786cf8e1a8cb"}]] | PASS |
| Изменение бронирования | HTTP 200, booking_updated, user=2, request ID matches | [200,"6c2c92b4a0e84c84",[{"id":7,"type":"booking_updated","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Изменено бронирование №6","details":{"status":["active","done"],"changed":["status"],"room_id":1,"subject":"Тест журнала"},"request_id":"6c2c92b4a0e84c84"}]] | PASS |
| Изменённые поля | status; active -> done | {"status":["active","done"],"changed":["status"],"room_id":1,"subject":"Тест журнала"} | PASS |
| Событие воркера и связь с запросом | job_completed, user=2, same request_id | [{"id":8,"type":"job_completed","category":"system","user_id":2,"entity_type":null,"entity_id":null,"description":"Обработчик задачи завершён","details":{"job_id":"ac6196b249c3e01e","attempt":1,"job_type":"notification"},"request_id":"6c2c92b4a0e84c84"}] | PASS |
| Удаление бронирования | HTTP 204, booking_deleted, user=2, request ID matches | [204,"104054d952fee20f",[{"id":9,"type":"booking_deleted","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Удалено бронирование №6","details":{"room_id":1,"subject":"Тест журнала"},"request_id":"104054d952fee20f"}]] | PASS |
| Нет события после 404 | 404, 0 events | [404,0] | PASS |
| Нет события после 422 | 422, 0 events | [422,0] | PASS |
| Нет события после 403 | 403, 0 events | [403,0] | PASS |
| Создание комнаты | HTTP 201, room_created, user=1, request ID matches | [201,"38b739b12b85a553",[{"id":10,"type":"room_created","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Создана переговорная №6","details":{"room_number":"EV120"},"request_id":"38b739b12b85a553"}]] | PASS |
| Изменение комнаты | HTTP 200, room_updated, user=1, request ID matches | [200,"1cd89502feb66d85",[{"id":11,"type":"room_updated","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Изменена переговорная №6","details":{"changed":["capacity"],"room_number":"EV120"},"request_id":"1cd89502feb66d85"}]] | PASS |
| Изменение вместимости | changed contains capacity | {"changed":["capacity"],"room_number":"EV120"} | PASS |
| Удаление комнаты | HTTP 204, room_deleted, user=1, request ID matches | [204,"2876f9a2ce7ed172",[{"id":12,"type":"room_deleted","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Удалена переговорная №6","details":{"room_number":"EV120"},"request_id":"2876f9a2ce7ed172"}]] | PASS |
| Создание пользователя | HTTP 201, user_created, user=1, request ID matches | [201,"def9ba130dd16a9c",[{"id":13,"type":"user_created","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Создан пользователь №6","details":{"role":"user"},"request_id":"def9ba130dd16a9c"}]] | PASS |
| Изменение пользователя | HTTP 200, user_updated, user=1, request ID matches | [200,"3fab4f4266e962f3",[{"id":15,"type":"user_updated","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Изменён пользователь №6","details":{"changed":["name"]},"request_id":"3fab4f4266e962f3"}]] | PASS |
| Удаление пользователя | HTTP 204, user_deleted, user=1, request ID matches | [204,"1ea7fdd6144cbd94",[{"id":16,"type":"user_deleted","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Удалён пользователь №6","details":[],"request_id":"1ea7fdd6144cbd94"}]] | PASS |
| История удалённого участника | 1 login, original user_id, user_name=null | [{"id":14,"occurred_at":"2026-12-13 08:21:05.614234+00","type":"login","category":"auth","user_id":6,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"events-user@example.com"},"ip":"127.0.0.1","request_id":"f45fdbc004e4efa5","user_name":null}] | PASS |
| Ошибка сервера | HTTP 500, server_error, user=1, request ID matches | [500,"fdc6f5ab817ecc00",[{"id":17,"type":"server_error","category":"system","user_id":1,"entity_type":null,"entity_id":null,"description":"Ошибка сервера HTTP 500","details":{"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500},"request_id":"fdc6f5ab817ecc00"}]] | PASS |
| Контекст исключения | class, file, line, method, path, status | {"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500} | PASS |
| Заказ CSV | HTTP 202, report_requested, user=2, request ID matches | [202,"7261d8886eea9b82",[{"id":18,"type":"report_requested","category":"data","user_id":2,"entity_type":"report","entity_id":1,"description":"Заказан CSV-отчёт","details":{"job_id":"eee835b7e513e59d"},"request_id":"7261d8886eea9b82"}]] | PASS |
| Отчёт ещё не готов | 409, 0 events | [409,0] | PASS |
| Событие построения CSV | report_requested and job_completed | ["report_requested","job_completed"] | PASS |
| Скачивание CSV | HTTP 200, report_downloaded, user=2, request ID matches | [200,"189df60b223af8e6",[{"id":20,"type":"report_downloaded","category":"data","user_id":2,"entity_type":"report","entity_id":1,"description":"Скачан CSV-отчёт","details":{"rows_count":5},"request_id":"189df60b223af8e6"}]] | PASS |
| Событие dead letter | job_dead, attempts=3, user_id=null | [{"id":21,"type":"job_dead","category":"system","user_id":null,"entity_type":null,"entity_id":null,"description":"Задача перемещена в dead","details":{"job_id":"ede2765a17894a00","attempts":3,"job_type":"demo"},"request_id":"ede2765a17894a00"}] | PASS |
| Доступ обычного пользователя | 403 | 403 | PASS |
| Доступ без токена | 401 | 401 | PASS |
| Поиск по X-Request-Id | 200, 1 row, server_error | [200,1,[{"id":17,"occurred_at":"2026-12-13 08:21:05.686887+00","type":"server_error","category":"system","user_id":1,"entity_type":null,"entity_id":null,"description":"Ошибка сервера HTTP 500","details":{"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500},"ip":"127.0.0.1","request_id":"fdc6f5ab817ecc00","user_name":"Анна Иванова"}]] | PASS |
| Комбинация фильтров и имя | 200, 1 login user=2, total=1 | [200,1,[{"id":2,"occurred_at":"2026-12-13 08:21:00.552208+00","type":"login","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"ivan@example.com"},"ip":"127.0.0.1","request_id":"9de1f8a12dd127ff","user_name":"Иван Петров"}]] | PASS |
| Пагинация | total stable, 4 distinct IDs | [11,11,[6,7,9,10]] | PASS |
| Сортировка | first ID < last ID | [1,21] | PASS |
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
| Выход пользователя | HTTP 204, logout, user=2, request ID matches | [204,"9195bf4c5c56c2e1",[{"id":23,"type":"logout","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Выход из системы","details":[],"request_id":"9195bf4c5c56c2e1"}]] | PASS |
| Токен после выхода | 401 | 401 | PASS |
| Проверка типа события | count unchanged | [23,23] | PASS |
| Append-only UPDATE | operation rejected | true | PASS |
| Append-only DELETE | operation rejected | true | PASS |
| Отказ журнала не ломает вход | 200 | 200 | PASS |

Total: 55; Passed: 55
