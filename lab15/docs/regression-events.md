# Проверка журнала событий

Дата UTC: 2026-12-22T17:43:33+00:00

| Проверка | Ожидаемый результат | Фактический результат | Итог |
|---|---|---|---|
| Вход администратора | HTTP 200, login, user=1, request ID matches | [200,"d35749d7ad0d4e9b",[{"id":1,"type":"login","category":"auth","user_id":1,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"admin","email":"[email]"},"request_id":"d35749d7ad0d4e9b"}]] | PASS |
| Вход пользователя | HTTP 200, login, user=2, request ID matches | [200,"9fdb91aeadfe8436",[{"id":2,"type":"login","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"[email]"},"request_id":"9fdb91aeadfe8436"}]] | PASS |
| Неверный пароль | HTTP 401, login_failed, user=2, request ID matches | [401,"68cdef24e43e9fb1",[{"id":3,"type":"login_failed","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Неудачный вход","details":{"email":"[email]","reason":"wrong_password"},"request_id":"68cdef24e43e9fb1"}]] | PASS |
| Причина ошибки | wrong_password | wrong_password | PASS |
| Неизвестный адрес | HTTP 401, login_failed, user=null, request ID matches | [401,"2b8c6288fe950f2f",[{"id":4,"type":"login_failed","category":"auth","user_id":null,"entity_type":null,"entity_id":null,"description":"Неудачный вход","details":{"email":"[email]","reason":"unknown_email"},"request_id":"2b8c6288fe950f2f"}]] | PASS |
| Причина неизвестного входа | unknown_email | unknown_email | PASS |
| Некорректный ввод | HTTP 422, login_failed, user=null, request ID matches | [422,"205312e1a5568ce5",[{"id":5,"type":"login_failed","category":"auth","user_id":null,"entity_type":null,"entity_id":null,"description":"Некорректные данные входа","details":{"email":"[email]","reason":"invalid_input"},"request_id":"205312e1a5568ce5"}]] | PASS |
| Создание бронирования | HTTP 201, booking_created, user=2, request ID matches | [201,"20fb395a56ae42de",[{"id":6,"type":"booking_created","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Создано бронирование №6","details":{"room_id":1,"subject":"Тест журнала"},"request_id":"20fb395a56ae42de"}]] | PASS |
| Изменение бронирования | HTTP 200, booking_updated, user=2, request ID matches | [200,"be020d5f0f9fec4b",[{"id":7,"type":"booking_updated","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Изменено бронирование №6","details":{"status":["active","done"],"changed":["status"],"room_id":1,"subject":"Тест журнала"},"request_id":"be020d5f0f9fec4b"}]] | PASS |
| Изменённые поля | status; active -> done | {"status":["active","done"],"changed":["status"],"room_id":1,"subject":"Тест журнала"} | PASS |
| Событие воркера и связь с запросом | job_completed, user=2, same request_id | [{"id":8,"type":"job_completed","category":"system","user_id":2,"entity_type":null,"entity_id":null,"description":"Обработчик задачи завершён","details":{"job_id":"d3da38a66f0f0778","attempt":1,"job_type":"notification"},"request_id":"be020d5f0f9fec4b"}] | PASS |
| Удаление бронирования | HTTP 204, booking_deleted, user=2, request ID matches | [204,"ca60da6823d3825a",[{"id":9,"type":"booking_deleted","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Удалено бронирование №6","details":{"room_id":1,"subject":"Тест журнала"},"request_id":"ca60da6823d3825a"}]] | PASS |
| Нет события после 404 | 404, 0 events | [404,0] | PASS |
| Нет события после 422 | 422, 0 events | [422,0] | PASS |
| Нет события после 403 | 403, 0 events | [403,0] | PASS |
| Создание комнаты | HTTP 201, room_created, user=1, request ID matches | [201,"996f3e1e7a14f069",[{"id":10,"type":"room_created","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Создана переговорная №6","details":{"room_number":"EV120"},"request_id":"996f3e1e7a14f069"}]] | PASS |
| Изменение комнаты | HTTP 200, room_updated, user=1, request ID matches | [200,"b6fabd94ca775b42",[{"id":11,"type":"room_updated","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Изменена переговорная №6","details":{"changed":["capacity"],"room_number":"EV120"},"request_id":"b6fabd94ca775b42"}]] | PASS |
| Изменение вместимости | changed contains capacity | {"changed":["capacity"],"room_number":"EV120"} | PASS |
| Удаление комнаты | HTTP 204, room_deleted, user=1, request ID matches | [204,"64762b9add912b63",[{"id":12,"type":"room_deleted","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Удалена переговорная №6","details":{"room_number":"EV120"},"request_id":"64762b9add912b63"}]] | PASS |
| Создание пользователя | HTTP 201, user_created, user=1, request ID matches | [201,"692e9f7872580675",[{"id":13,"type":"user_created","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Создан пользователь №6","details":{"role":"user"},"request_id":"692e9f7872580675"}]] | PASS |
| Изменение пользователя | HTTP 200, user_updated, user=1, request ID matches | [200,"63d156e2076a1388",[{"id":15,"type":"user_updated","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Изменён пользователь №6","details":{"changed":["name"]},"request_id":"63d156e2076a1388"}]] | PASS |
| Удаление пользователя | HTTP 204, user_deleted, user=1, request ID matches | [204,"ffe744fb9525411b",[{"id":16,"type":"user_deleted","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Удалён пользователь №6","details":[],"request_id":"ffe744fb9525411b"}]] | PASS |
| История удалённого участника | 1 login, original user_id, user_name=null | [{"id":14,"occurred_at":"2026-12-22 17:43:19.195542+00","type":"login","category":"auth","user_id":6,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"[email]"},"ip":"127.0.0.1","request_id":"93800fff92c38b5c","user_name":null}] | PASS |
| Ошибка сервера | HTTP 500, server_error, user=1, request ID matches | [500,"e8408d1282ec4e73",[{"id":17,"type":"server_error","category":"system","user_id":1,"entity_type":null,"entity_id":null,"description":"Ошибка сервера HTTP 500","details":{"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500},"request_id":"e8408d1282ec4e73"}]] | PASS |
| Контекст исключения | class, file, line, method, path, status | {"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500} | PASS |
| Заказ CSV | HTTP 202, report_requested, user=2, request ID matches | [202,"e02975c64693d45b",[{"id":18,"type":"report_requested","category":"data","user_id":2,"entity_type":"report","entity_id":1,"description":"Заказан CSV-отчёт","details":{"job_id":"9e82071bc4fd49ae"},"request_id":"e02975c64693d45b"}]] | PASS |
| Отчёт ещё не готов | 409, 0 events | [409,0] | PASS |
| Событие построения CSV | report_requested and job_completed | ["report_requested","job_completed"] | PASS |
| Скачивание CSV | HTTP 200, report_downloaded, user=2, request ID matches | [200,"abaedea2dd733871",[{"id":20,"type":"report_downloaded","category":"data","user_id":2,"entity_type":"report","entity_id":1,"description":"Скачан CSV-отчёт","details":{"rows_count":5},"request_id":"abaedea2dd733871"}]] | PASS |
| Событие dead letter | job_dead, attempts=3, user_id=null | [{"id":21,"type":"job_dead","category":"system","user_id":null,"entity_type":null,"entity_id":null,"description":"Задача перемещена в dead","details":{"job_id":"a60d967c8575b9a3","attempts":3,"job_type":"demo"},"request_id":"a60d967c8575b9a3"}] | PASS |
| Доступ обычного пользователя | 403 | 403 | PASS |
| Доступ без токена | 401 | 401 | PASS |
| Поиск по X-Request-Id | 200, 1 row, server_error | [200,1,[{"id":17,"occurred_at":"2026-12-22 17:43:19.276261+00","type":"server_error","category":"system","user_id":1,"entity_type":null,"entity_id":null,"description":"Ошибка сервера HTTP 500","details":{"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500},"ip":"127.0.0.1","request_id":"e8408d1282ec4e73","user_name":"Анна Иванова"}]] | PASS |
| Комбинация фильтров и имя | 200, 1 login user=2, total=1 | [200,1,[{"id":2,"occurred_at":"2026-12-22 17:43:14.278744+00","type":"login","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"[email]"},"ip":"127.0.0.1","request_id":"9fdb91aeadfe8436","user_name":"Иван Петров"}]] | PASS |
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
| Выход пользователя | HTTP 204, logout, user=2, request ID matches | [204,"a176370fbefa421a",[{"id":23,"type":"logout","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Выход из системы","details":[],"request_id":"a176370fbefa421a"}]] | PASS |
| Токен после выхода | 401 | 401 | PASS |
| Проверка типа события | count unchanged | [23,23] | PASS |
| Append-only UPDATE | operation rejected | true | PASS |
| Append-only DELETE | operation rejected | true | PASS |
| Отказ журнала не ломает вход | 200 | 200 | PASS |

Total: 55; Passed: 55
