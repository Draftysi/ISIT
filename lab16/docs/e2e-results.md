# Сквозные проверки

| Проверка | Ожидается | Фактически | Итог |
|---|---|---|---|
| Без токена | 401 | 401 | PASS |
| Пользователь авторизован | 200 | 200 | PASS |
| Оптимизация: проверка токена один SQL | X-DB-Queries=1 | 1 | PASS |
| Метрика времени ответа | >=0 ms | 9.667 ms | PASS |
| Создание бронирования | 201 | 201 | PASS |
| Журнал создания: автор и request_id | user=2, matching request_id | {"id":4,"user_id":2,"type":"booking_created","request_id":"3c80bf8e6379e6d5","details":"{\"room_id\": 2, \"subject\": \"Сквозноесовещание eeea2d\"}"} | PASS |
| Кеш записи | MISS → HIT | ["MISS","HIT"] | PASS |
| Чужая запись не изменяется | 403 | 403 | PASS |
| Смена статуса | 200 | 200 | PASS |
| Смена состояния создаёт фоновую задачу | X-Job-Id, очередь не пуста | ["8e9ed933a0fbc720",{"queued":1,"processing":0,"delayed":0,"dead":0,"oldest_queued_age_seconds":0}] | PASS |
| Журнал изменения: автор и номер запроса | user=2 | {"id":5,"user_id":2,"type":"booking_updated","request_id":"a9683236b5a4744e","details":"{\"status\": [\"active\", \"done\"], \"changed\": [\"status\"], \"room_id\": 2, \"subject\": \"Сквозноесовещание eeea2d\"}"} | PASS |
| До воркера уведомления ещё нет | нет job_id | 8e9ed933a0fbc720 | PASS |
| После воркера уведомление получено | одна запись job_id | 1 | PASS |
| Событие воркера связано с запросом | same request_id | {"id":6,"user_id":2,"type":"job_completed","request_id":"a9683236b5a4744e","details":"{\"job_id\": \"8e9ed933a0fbc720\", \"attempt\": 1, \"job_type\": \"notification\"}"} | PASS |
| Автор не получает уведомление вместо админа | нет job_id | 0 | PASS |
| Кеш инвалидирован после изменения | MISS + done | ["MISS","done"] | PASS |
| Поиск новой записи | 200 + new ID + opensearch | [200,"opensearch",[6]] | PASS |
| Поисковый запрос записан в журнал | search event | {"id":9,"user_id":2,"type":"search","request_id":"f790d12ebeae0aab","details":"{\"found\": 1, \"query\": \"Сквозноесовещание\", \"engine\": \"opensearch\", \"status\": \"\", \"room_id\": null, \"took_ms\": 32.515}"} | PASS |
| Событие выгружено в ClickHouse | 1 | 1 | PASS |
| Аналитический запрос видит событие | n>=1 | [{"type":"booking_created","n":1}] | PASS |
| AI резюме существующей записи | 200 | 200 | PASS |
| Ответ привязан к теме | contains title | Резюме: «Сквозноесовещание eeea2d» запланировано на 2030-01-15 с 10:00–11:00. Статус: завершено. | PASS |
| AI-кеш | HIT | HIT | PASS |
| RAG найдёт собственную запись | source id 6 | [6] | PASS |
| Резюме комнаты обычным участником | 202 | 202 | PASS |
| Защита чужой AI-заявки | 403 | 403 | PASS |
| Воркер AI завершает задачу | done | done | PASS |
| CSV-отчёт заказан | 202 | 202 | PASS |
| CSV-отчёт готов | 200 + тема в CSV | [200,true] | PASS |
| Постраничный список переговорной | 1 запись, total>=2 | ["2",1] | PASS |
| Защита комнаты с бронированиями | 409 | 409 | PASS |
| Безопасный повторный init-db | unchanged data | [6,6,"Database already initialized; data untouched."] | PASS |
| Без Redis вход и чтение | 200 BYPASS | [200,"BYPASS"] | PASS |
| Без Redis изменение не лжёт об очереди | 200, no X-Job-Id, unavailable | [200,null,"unavailable"] | PASS |
| Без Redis отчёт возвращает 503 | 503 | 503 | PASS |
| Без Redis AI не расходует бюджет | 502 | 502 | PASS |
| При отказе OpenSearch поиск PostgreSQL | 200 postgres | [200,"postgres"] | PASS |
| При отказе PostgreSQL честный 503 | 503 safe message | [503,"База данных или сервис недоступны. Повторите позже."] | PASS |
| Отказ ClickHouse сохраняет событие в PG/outbox | 200 + pending | [200,26,1] | PASS |
| Воркер при отказе ClickHouse не падает | exit 0; delayed export | Возвращено в очередь: 0 START cc980ec054a47a21 events_export attempt=1 DONE cc980ec054a47a21 0.02 s Worker stopped e недоступен | PASS |
| Классификация остаётся советом | priority + исходный статус | ["medium","active"] | PASS |
| Нет совпадений | 200 empty results | [200,0] | PASS |
| Пакетное оборудование N+1 | 201, <=12 SQL | [201,"10"] | PASS |
| Индексы в действительной схеме | all 7 present | ["idx_bookings_subject_trgm","idx_bookings_starts_id","idx_bookings_room_id","idx_auth_tokens_expires","idx_report_requests_user","idx_auth_tokens_user","idx_ai_jobs_user"] | PASS |
