# Проверка журнала событий

Дата UTC: 2026-12-25T12:42:22+00:00

| Проверка | Ожидаемый результат | Фактический результат | Итог |
|---|---|---|---|
| Вход администратора | HTTP 200, login, user=1, request ID matches | [200,"7f2b9a5263130fb7",[{"id":1,"type":"login","category":"auth","user_id":1,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"admin","email":"[email]"},"request_id":"7f2b9a5263130fb7"}]] | PASS |
| Вход пользователя | HTTP 200, login, user=2, request ID matches | [200,"94fe944804178879",[{"id":2,"type":"login","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"[email]"},"request_id":"94fe944804178879"}]] | PASS |
| Неверный пароль | HTTP 401, login_failed, user=2, request ID matches | [401,"ac262e9bd886df2c",[{"id":3,"type":"login_failed","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Неудачный вход","details":{"email":"[email]","reason":"wrong_password"},"request_id":"ac262e9bd886df2c"}]] | PASS |
| Причина ошибки | wrong_password | wrong_password | PASS |
| Неизвестный адрес | HTTP 401, login_failed, user=null, request ID matches | [401,"8896db948e89791d",[{"id":4,"type":"login_failed","category":"auth","user_id":null,"entity_type":null,"entity_id":null,"description":"Неудачный вход","details":{"email":"[email]","reason":"unknown_email"},"request_id":"8896db948e89791d"}]] | PASS |
| Причина неизвестного входа | unknown_email | unknown_email | PASS |
| Некорректный ввод | HTTP 422, login_failed, user=null, request ID matches | [422,"183c49b7ec1022b0",[{"id":5,"type":"login_failed","category":"auth","user_id":null,"entity_type":null,"entity_id":null,"description":"Некорректные данные входа","details":{"email":"[email]","reason":"invalid_input"},"request_id":"183c49b7ec1022b0"}]] | PASS |
| Создание бронирования | HTTP 201, booking_created, user=2, request ID matches | [201,"2494c2a517b4c505",[{"id":6,"type":"booking_created","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Создано бронирование №6","details":{"room_id":1,"subject":"Тест журнала"},"request_id":"2494c2a517b4c505"}]] | PASS |
| Изменение бронирования | HTTP 200, booking_updated, user=2, request ID matches | [200,"401280f7702b5ef0",[{"id":7,"type":"booking_updated","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Изменено бронирование №6","details":{"status":["active","done"],"changed":["status"],"room_id":1,"subject":"Тест журнала"},"request_id":"401280f7702b5ef0"}]] | PASS |
| Изменённые поля | status; active -> done | {"status":["active","done"],"changed":["status"],"room_id":1,"subject":"Тест журнала"} | PASS |
| Событие воркера и связь с запросом | job_completed, user=2, same request_id | [{"id":8,"type":"job_completed","category":"system","user_id":2,"entity_type":null,"entity_id":null,"description":"Обработчик задачи завершён","details":{"job_id":"5a223d5fea1ac7b6","attempt":1,"job_type":"notification"},"request_id":"401280f7702b5ef0"}] | PASS |
| Удаление бронирования | HTTP 204, booking_deleted, user=2, request ID matches | [204,"adc0262e933af45c",[{"id":9,"type":"booking_deleted","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Удалено бронирование №6","details":{"room_id":1,"subject":"Тест журнала"},"request_id":"adc0262e933af45c"}]] | PASS |
| Нет события после 404 | 404, 0 events | [404,0] | PASS |
| Нет события после 422 | 422, 0 events | [422,0] | PASS |
| Нет события после 403 | 403, 0 events | [403,0] | PASS |
| Создание комнаты | HTTP 201, room_created, user=1, request ID matches | [201,"8e502935d89c96cd",[{"id":10,"type":"room_created","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Создана переговорная №6","details":{"room_number":"EV120"},"request_id":"8e502935d89c96cd"}]] | PASS |
| Изменение комнаты | HTTP 200, room_updated, user=1, request ID matches | [200,"1034b2567dcd113d",[{"id":11,"type":"room_updated","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Изменена переговорная №6","details":{"changed":["capacity"],"room_number":"EV120"},"request_id":"1034b2567dcd113d"}]] | PASS |
| Изменение вместимости | changed contains capacity | {"changed":["capacity"],"room_number":"EV120"} | PASS |
| Удаление комнаты | HTTP 204, room_deleted, user=1, request ID matches | [204,"b339d29815e5e7e0",[{"id":12,"type":"room_deleted","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Удалена переговорная №6","details":{"room_number":"EV120"},"request_id":"b339d29815e5e7e0"}]] | PASS |
| Создание пользователя | HTTP 201, user_created, user=1, request ID matches | [201,"b5273a3554deccad",[{"id":13,"type":"user_created","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Создан пользователь №6","details":{"role":"user"},"request_id":"b5273a3554deccad"}]] | PASS |
| Изменение пользователя | HTTP 200, user_updated, user=1, request ID matches | [200,"fa328fe8806ac48b",[{"id":15,"type":"user_updated","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Изменён пользователь №6","details":{"changed":["name"]},"request_id":"fa328fe8806ac48b"}]] | PASS |
| Удаление пользователя | HTTP 204, user_deleted, user=1, request ID matches | [204,"caaf6cb537032c61",[{"id":16,"type":"user_deleted","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Удалён пользователь №6","details":[],"request_id":"caaf6cb537032c61"}]] | PASS |
| История удалённого участника | 1 login, original user_id, user_name=null | [{"id":14,"occurred_at":"2026-12-25 12:42:07.96841+00","type":"login","category":"auth","user_id":6,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"[email]"},"ip":"127.0.0.1","request_id":"5957db84fd15d144","user_name":null}] | PASS |
| Ошибка сервера | HTTP 500, server_error, user=1, request ID matches | [500,"3c37a4493d8bf83f",[{"id":17,"type":"server_error","category":"system","user_id":1,"entity_type":null,"entity_id":null,"description":"Ошибка сервера HTTP 500","details":{"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500},"request_id":"3c37a4493d8bf83f"}]] | PASS |
| Контекст исключения | class, file, line, method, path, status | {"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500} | PASS |
| Заказ CSV | HTTP 202, report_requested, user=2, request ID matches | [202,"a9e8abeb6db122d8",[{"id":18,"type":"report_requested","category":"data","user_id":2,"entity_type":"report","entity_id":1,"description":"Заказан CSV-отчёт","details":{"job_id":"f82964ad4bdffd66"},"request_id":"a9e8abeb6db122d8"}]] | PASS |
| Отчёт ещё не готов | 409, 0 events | [409,0] | PASS |
| Событие построения CSV | report_requested and job_completed | ["report_requested","job_completed"] | PASS |
| Скачивание CSV | HTTP 200, report_downloaded, user=2, request ID matches | [200,"f3d1500e861a60a0",[{"id":20,"type":"report_downloaded","category":"data","user_id":2,"entity_type":"report","entity_id":1,"description":"Скачан CSV-отчёт","details":{"rows_count":5},"request_id":"f3d1500e861a60a0"}]] | PASS |
| Событие dead letter | job_dead, attempts=3, user_id=null | [{"id":21,"type":"job_dead","category":"system","user_id":null,"entity_type":null,"entity_id":null,"description":"Задача перемещена в dead","details":{"job_id":"3f486448f52e39e6","attempts":3,"job_type":"demo"},"request_id":"3f486448f52e39e6"}] | PASS |
| Доступ обычного пользователя | 403 | 403 | PASS |
| Доступ без токена | 401 | 401 | PASS |
| Поиск по X-Request-Id | 200, 1 row, server_error | [200,1,[{"id":17,"occurred_at":"2026-12-25 12:42:08.043949+00","type":"server_error","category":"system","user_id":1,"entity_type":null,"entity_id":null,"description":"Ошибка сервера HTTP 500","details":{"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500},"ip":"127.0.0.1","request_id":"3c37a4493d8bf83f","user_name":"Анна Иванова"}]] | PASS |
| Комбинация фильтров и имя | 200, 1 login user=2, total=1 | [200,1,[{"id":2,"occurred_at":"2026-12-25 12:42:02.833212+00","type":"login","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"[email]"},"ip":"127.0.0.1","request_id":"94fe944804178879","user_name":"Иван Петров"}]] | PASS |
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
| Выход пользователя | HTTP 204, logout, user=2, request ID matches | [204,"04dbf8220ed4c1be",[{"id":23,"type":"logout","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Выход из системы","details":[],"request_id":"04dbf8220ed4c1be"}]] | PASS |
| Токен после выхода | 401 | 401 | PASS |
| Проверка типа события | count unchanged | [23,23] | PASS |
| Append-only UPDATE | operation rejected | true | PASS |
| Append-only DELETE | operation rejected | true | PASS |
| Отказ журнала не ломает вход | 200 | 200 | PASS |

Total: 55; Passed: 55
