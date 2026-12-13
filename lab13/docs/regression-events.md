# Проверка журнала событий

Дата UTC: 2026-12-12T23:53:57+00:00

| Проверка | Ожидаемый результат | Фактический результат | Итог |
|---|---|---|---|
| Вход администратора | HTTP 200, login, user=1, request ID matches | [200,"3ed7801fe628fe45",[{"id":2,"type":"login","category":"auth","user_id":1,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"admin","email":"anna@example.com"},"request_id":"3ed7801fe628fe45"}]] | PASS |
| Вход пользователя | HTTP 200, login, user=2, request ID matches | [200,"89d6017916918605",[{"id":3,"type":"login","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"ivan@example.com"},"request_id":"89d6017916918605"}]] | PASS |
| Неверный пароль | HTTP 401, login_failed, user=2, request ID matches | [401,"419a052a460fc2f7",[{"id":4,"type":"login_failed","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Неудачный вход","details":{"email":"ivan@example.com","reason":"wrong_password"},"request_id":"419a052a460fc2f7"}]] | PASS |
| Причина ошибки | wrong_password | wrong_password | PASS |
| Неизвестный адрес | HTTP 401, login_failed, user=null, request ID matches | [401,"15947ad71f22bcc9",[{"id":5,"type":"login_failed","category":"auth","user_id":null,"entity_type":null,"entity_id":null,"description":"Неудачный вход","details":{"email":"unknown@example.com","reason":"unknown_email"},"request_id":"15947ad71f22bcc9"}]] | PASS |
| Причина неизвестного входа | unknown_email | unknown_email | PASS |
| Некорректный ввод | HTTP 422, login_failed, user=null, request ID matches | [422,"030f0a76efbdd32d",[{"id":6,"type":"login_failed","category":"auth","user_id":null,"entity_type":null,"entity_id":null,"description":"Некорректные данные входа","details":{"email":"ivan@example.com","reason":"invalid_input"},"request_id":"030f0a76efbdd32d"}]] | PASS |
| Создание бронирования | HTTP 201, booking_created, user=2, request ID matches | [201,"9d9f6b5870089751",[{"id":7,"type":"booking_created","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Создано бронирование №6","details":{"room_id":1,"subject":"Тест журнала"},"request_id":"9d9f6b5870089751"}]] | PASS |
| Изменение бронирования | HTTP 200, booking_updated, user=2, request ID matches | [200,"d70850fe72a18b18",[{"id":8,"type":"booking_updated","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Изменено бронирование №6","details":{"status":["active","done"],"changed":["status"],"room_id":1,"subject":"Тест журнала"},"request_id":"d70850fe72a18b18"}]] | PASS |
| Изменённые поля | status; active -> done | {"status":["active","done"],"changed":["status"],"room_id":1,"subject":"Тест журнала"} | PASS |
| Событие воркера и связь с запросом | job_completed, user=2, same request_id | [{"id":9,"type":"job_completed","category":"system","user_id":2,"entity_type":null,"entity_id":null,"description":"Обработчик задачи завершён","details":{"job_id":"cb9d65b060f7d922","attempt":1,"job_type":"notification"},"request_id":"d70850fe72a18b18"}] | PASS |
| Удаление бронирования | HTTP 204, booking_deleted, user=2, request ID matches | [204,"25638cfbfe182782",[{"id":10,"type":"booking_deleted","category":"data","user_id":2,"entity_type":"booking","entity_id":6,"description":"Удалено бронирование №6","details":{"room_id":1,"subject":"Тест журнала"},"request_id":"25638cfbfe182782"}]] | PASS |
| Нет события после 404 | 404, 0 events | [404,0] | PASS |
| Нет события после 422 | 422, 0 events | [422,0] | PASS |
| Нет события после 403 | 403, 0 events | [403,0] | PASS |
| Создание комнаты | HTTP 201, room_created, user=1, request ID matches | [201,"893c18f487ec5ac9",[{"id":11,"type":"room_created","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Создана переговорная №6","details":{"room_number":"EV120"},"request_id":"893c18f487ec5ac9"}]] | PASS |
| Изменение комнаты | HTTP 200, room_updated, user=1, request ID matches | [200,"abbd695432fdef5e",[{"id":12,"type":"room_updated","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Изменена переговорная №6","details":{"changed":["capacity"],"room_number":"EV120"},"request_id":"abbd695432fdef5e"}]] | PASS |
| Изменение вместимости | changed contains capacity | {"changed":["capacity"],"room_number":"EV120"} | PASS |
| Удаление комнаты | HTTP 204, room_deleted, user=1, request ID matches | [204,"228920b0c373a042",[{"id":13,"type":"room_deleted","category":"data","user_id":1,"entity_type":"room","entity_id":6,"description":"Удалена переговорная №6","details":{"room_number":"EV120"},"request_id":"228920b0c373a042"}]] | PASS |
| Создание пользователя | HTTP 201, user_created, user=1, request ID matches | [201,"0e09efd04a0a9764",[{"id":14,"type":"user_created","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Создан пользователь №6","details":{"role":"user"},"request_id":"0e09efd04a0a9764"}]] | PASS |
| Изменение пользователя | HTTP 200, user_updated, user=1, request ID matches | [200,"1e19ab79d97102bf",[{"id":16,"type":"user_updated","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Изменён пользователь №6","details":{"changed":["name"]},"request_id":"1e19ab79d97102bf"}]] | PASS |
| Удаление пользователя | HTTP 204, user_deleted, user=1, request ID matches | [204,"56b38b887f6f8d02",[{"id":17,"type":"user_deleted","category":"data","user_id":1,"entity_type":"user","entity_id":6,"description":"Удалён пользователь №6","details":[],"request_id":"56b38b887f6f8d02"}]] | PASS |
| История удалённого участника | 1 login, original user_id, user_name=null | [{"id":15,"occurred_at":"2026-12-12 23:53:43.341811+00","type":"login","category":"auth","user_id":6,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"events-user@example.com"},"ip":"127.0.0.1","request_id":"ac077dcb82477215","user_name":null}] | PASS |
| Ошибка сервера | HTTP 500, server_error, user=1, request ID matches | [500,"cf112828baacb5cc",[{"id":18,"type":"server_error","category":"system","user_id":1,"entity_type":null,"entity_id":null,"description":"Ошибка сервера HTTP 500","details":{"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500},"request_id":"cf112828baacb5cc"}]] | PASS |
| Контекст исключения | class, file, line, method, path, status | {"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500} | PASS |
| Заказ CSV | HTTP 202, report_requested, user=2, request ID matches | [202,"119b05645f824bfa",[{"id":19,"type":"report_requested","category":"data","user_id":2,"entity_type":"report","entity_id":1,"description":"Заказан CSV-отчёт","details":{"job_id":"28497e1e335b3501"},"request_id":"119b05645f824bfa"}]] | PASS |
| Отчёт ещё не готов | 409, 0 events | [409,0] | PASS |
| Событие построения CSV | report_requested and job_completed | ["report_requested","job_completed"] | PASS |
| Скачивание CSV | HTTP 200, report_downloaded, user=2, request ID matches | [200,"867a9f143d800076",[{"id":21,"type":"report_downloaded","category":"data","user_id":2,"entity_type":"report","entity_id":1,"description":"Скачан CSV-отчёт","details":{"rows_count":5},"request_id":"867a9f143d800076"}]] | PASS |
| Событие dead letter | job_dead, attempts=3, user_id=null | [{"id":22,"type":"job_dead","category":"system","user_id":null,"entity_type":null,"entity_id":null,"description":"Задача перемещена в dead","details":{"job_id":"31fe38a1dd3d9278","attempts":3,"job_type":"demo"},"request_id":"31fe38a1dd3d9278"}] | PASS |
| Доступ обычного пользователя | 403 | 403 | PASS |
| Доступ без токена | 401 | 401 | PASS |
| Поиск по X-Request-Id | 200, 1 row, server_error | [200,1,[{"id":18,"occurred_at":"2026-12-12 23:53:43.409443+00","type":"server_error","category":"system","user_id":1,"entity_type":null,"entity_id":null,"description":"Ошибка сервера HTTP 500","details":{"file":"EventApiController.php","line":37,"path":"\/api\/debug\/error","class":"RuntimeException","method":"GET","status":500},"ip":"127.0.0.1","request_id":"cf112828baacb5cc","user_name":"Анна Иванова"}]] | PASS |
| Комбинация фильтров и имя | 200, 1 login user=2, total=1 | [200,1,[{"id":3,"occurred_at":"2026-12-12 23:53:38.376927+00","type":"login","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Успешный вход","details":{"role":"user","email":"ivan@example.com"},"ip":"127.0.0.1","request_id":"89d6017916918605","user_name":"Иван Петров"}]] | PASS |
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
| Выход пользователя | HTTP 204, logout, user=2, request ID matches | [204,"1f8366c651e6c3b2",[{"id":24,"type":"logout","category":"auth","user_id":2,"entity_type":null,"entity_id":null,"description":"Выход из системы","details":[],"request_id":"1f8366c651e6c3b2"}]] | PASS |
| Токен после выхода | 401 | 401 | PASS |
| Проверка типа события | count unchanged | [24,24] | PASS |
| Append-only UPDATE | operation rejected | true | PASS |
| Append-only DELETE | operation rejected | true | PASS |
| Отказ журнала не ломает вход | 200 | 200 | PASS |

Total: 55; Passed: 55
