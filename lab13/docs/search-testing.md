# Проверки полнотекстового поиска

| Проверка | Ожидаемый результат | Фактический результат | Итог |
|---|---|---|---|
| Соединение с OpenSearch | версия 2.x | 2.17.1 | PASS |
| Псевдоним и исходные данные | один индекс, 5 документов | [["bookings13_v20261212235410_5c68ad"],5] | PASS |
| Русский анализатор | 3 одинаковые основы | ["договор","договор","договор"] | PASS |
| Некорректный bulk | ошибка элемента, число документов неизменно | [true,5] | PASS |
| Без авторизации | 401 | 401 | PASS |
| Создание Обсуждение договоров | 201, queued | [201,"queued"] | PASS |
| Создание &lt;script&gt;alert(1)&lt;/script&gt; Кристалл | 201, queued | [201,"queued"] | PASS |
| Создание Собрание команды | 201, queued | [201,"queued"] | PASS |
| Воркер остановлен | новая запись ещё не найдена, queued=3 | [[],{"queued":3,"processing":0,"delayed":0,"dead":0,"oldest_queued_age_seconds":0}] | PASS |
| Синхронизация после запуска | 8 документов, очередь пуста | [8,{"queued":0,"processing":0,"delayed":0,"dead":0,"oldest_queued_age_seconds":null}] | PASS |
| Поиск: договор | HTTP 200, opensearch, нужный ID | [200,"opensearch",[6]] | PASS |
| Поиск: договры | HTTP 200, opensearch, нужный ID | [200,"opensearch",[6]] | PASS |
| Поиск: договоров обсуждение | HTTP 200, opensearch, нужный ID | [200,"opensearch",[6,3]] | PASS |
| Релевантность | целевое бронирование первое | [6,3] | PASS |
| Поиск по номеру комнаты | бронирование комнаты 101 | [1,6] | PASS |
| Комбинированные фильтры | только active / room 1 | {"total":1,"results":[{"id":6,"title":"Обсуждение договоров","room_id":1,"room_title":"Переговорная 101","description":"1 этаж","status":"active","starts_at":"2027-01-20T10:00:00","ends_at":"2027-01-20T10:30:00","participants":2,"score":5.8542633,"highlight":{"title":["Обсуждение &lt;mark&gt;договоров&lt;\/mark&gt;"]}}],"aggregations":{"statuses":[{"key":"active","doc_count":1}],"rooms":[{"key":1,"doc_count":1}]},"engine":"opensearch","took_ms":24.54,"message":""} | PASS |
| Пустой результат фильтра | 200, 0, message | [200,{"total":0,"results":[],"aggregations":{"statuses":[],"rooms":[]},"engine":"opensearch","took_ms":14.134,"message":"Ничего не найдено"}] | PASS |
| Пагинация | total 8, 4 разных ID | [8,8,[1,2],[3,4]] | PASS |
| Группировка | сумма по статусам и комнатам = 8 | {"statuses":[{"key":"active","doc_count":7},{"key":"done","doc_count":1}],"rooms":[{"key":1,"doc_count":2},{"key":2,"doc_count":2},{"key":3,"doc_count":2},{"key":4,"doc_count":1},{"key":5,"doc_count":1}]} | PASS |
| Подсветка и XSS | mark, нет сырого script, есть &lt;script | &lt;script&gt;alert(1)&lt;&#x2F;script&gt; &lt;mark&gt;Кристалл&lt;/mark&gt; | PASS |
| Синонимы | найдено собрание | [1,8,4] | PASS |
| Подсказки | целевой ID, максимум 5 | [7] | PASS |
| Нет совпадений | 200, 0, message | {"total":0,"results":[],"aggregations":{"statuses":[],"rooms":[]},"engine":"opensearch","took_ms":12.451,"message":"Ничего не найдено"} | PASS |
| Валидация  | 422 | 422 | PASS |
| Валидация q[]=a | 422 | 422 | PASS |
| Валидация q=a&limit=0 | 422 | 422 | PASS |
| Валидация q=a&offset=10000 | 422 | 422 | PASS |
| Валидация q=a&status=x | 422 | 422 | PASS |
| Валидация q=a&room_id=x | 422 | 422 | PASS |
| Валидация q=a&limit=100&offset=9999 | 422 | 422 | PASS |
| Принудительный fallback | 200, postgres, score null | [200,"postgres",{"total":1,"results":[{"id":6,"title":"Обсуждение договоров","room_id":1,"room_title":"Переговорная 101","description":"1 этаж","status":"active","starts_at":"2027-01-20T10:00:00","ends_at":"2027-01-20T10:30:00","participants":2,"score":null,"highlight":[]}],"aggregations":{"statuses":[{"key":"active","doc_count":1}],"rooms":[{"key":1,"doc_count":1}]},"engine":"postgres","took_ms":2.566,"message":"Упрощённый поиск PostgreSQL"}] | PASS |
| Журнал поиска | type search, query, found, took_ms, request_id | {"id":23,"occurred_at":"2026-12-12 23:54:17.084965+00","type":"search","category":"search","user_id":2,"entity_type":null,"entity_id":null,"description":"Полнотекстовый поиск","details":{"found":1,"query":"договоры","engine":"opensearch","status":"","room_id":null,"took_ms":16.249},"ip":"127.0.0.1","request_id":"6a090b87e018b1b7","user_name":"Иван Петров"} | PASS |
| Защита журнала поисковых запросов | [redacted] | {"found":0,"query":"[redacted]","engine":"opensearch","status":"","room_id":null,"took_ms":9.205} | PASS |
| Изменение в PostgreSQL | 200, queued | [200,"queued"] | PASS |
| Отставание копии | старое название ещё доступно | [6] | PASS |
| Обновление индекса | новое есть, старого нет | [[6],[]] | PASS |
| Изменение комнаты | 200, queued | [200,"queued"] | PASS |
| Синхронизация связанного поля | описание комнаты найдено | [1,6] | PASS |
| Подготовка сравнения весов | 200, queued | [200,"queued"] | PASS |
| Вес поля title^3 | тема выше расположения комнаты | [8,1,6] | PASS |
| Удаление из БД | 204, queued | [204,"queued"] | PASS |
| Удаление из индекса | целевого ID нет | [] | PASS |
| Идемпотентность | 7 документов, повторное удаление не ошибка | 7 | PASS |
| Перестроение и атомарное переключение | новый индекс, 7 документов, старый удалён | [{"bookings13_v20261212235410_5c68ad":{"aliases":{"bookings13":[]}}},{"index":"bookings13_v20261212235431_783807","count":7,"seconds":0.146,"documents_per_second":48.07},["bookings13_v20261212235431_783807"]] | PASS |
| PostgreSQL FTS | нужный ID | [7] | PASS |

Total: 45; Passed: 45
