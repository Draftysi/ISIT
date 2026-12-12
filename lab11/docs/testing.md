# Проверка очереди и фоновых операций

Дата: 2026-12-12T19:27:31+00:00

| Проверка | Ожидаемый результат | Фактический результат | Итог |
|---|---|---|---|
| Постановка в очередь | 2 задачи | {"queued":2,"processing":0,"delayed":0,"dead":0,"oldest_queued_age_seconds":0} | PASS |
| FIFO и BLMOVE | первая задача, queued=1 processing=1 | ["0175642769605275",{"queued":1,"processing":1,"delayed":0,"dead":0,"oldest_queued_age_seconds":0}] | PASS |
| ACK и FIFO | вторая задача | 0e48317aa3c12d64 | PASS |
| Очередь после ACK | queued=0 processing=0 | {"queued":0,"processing":0,"delayed":0,"dead":0,"oldest_queued_age_seconds":null} | PASS |
| Смена статуса | HTTP 200, X-Job-Id | [200,"3606b58293a5b5fb"] | PASS |
| Остановленный воркер | queued=1, уведомлений=0 | [{"queued":1,"processing":0,"delayed":0,"dead":0,"oldest_queued_age_seconds":0},0] | PASS |
| Повтор того же статуса | без X-Job-Id, очередь не растёт | [200,null,1] | PASS |
| Правка без смены статуса | без новой задачи | [200,null] | PASS |
| Уведомление руководителю | HTTP 200, одно уведомление с темой | [200,[{"id":1,"job_id":"3606b58293a5b5fb","message":"Бронирование №2 «Встреча отдела продаж»: статус done","created_at":"2026-12-12 19:26:21.681376+00"}]] | PASS |
| Автор не получает уведомление | пустой список | {"data":[]} | PASS |
| Повтор задачи уведомления | одна запись | 1 | PASS |
| Синхронный режим | HTTP 200, уведомление готово | [200,"5600a3d2811a2131",1,2040.48] | PASS |
| Заказ CSV | 202, queued, Location | [202,{"id":1,"user_id":2,"status":"queued","rows_count":null,"error":null,"created_at":"2026-12-12 19:26:30.085987+00","finished_at":null},"\/api\/reports\/1"] | PASS |
| Статус до воркера | queued | {"id":1,"user_id":2,"status":"queued","rows_count":null,"error":null,"created_at":"2026-12-12 19:26:30.085987+00","finished_at":null} | PASS |
| Скачивание до готовности | 409 | 409 | PASS |
| Чужой отчёт | 403 | 403 | PASS |
| Доступ руководителя | 200 | 200 | PASS |
| Несуществующий отчёт | 404 | 404 | PASS |
| Готовность отчёта | done, 5 строк | {"id":1,"user_id":2,"status":"done","rows_count":5,"error":null,"created_at":"2026-12-12 19:26:30.085987+00","finished_at":"2026-12-12 19:26:30.200225+00"} | PASS |
| CSV UTF-8 BOM | 200, BOM, кириллица | [200,"efbbbf",true] | PASS |
| Идемпотентность отчёта | тот же SHA-256 | 63d3c26f03ebb1c88b994aee7d2d748dd9c850934ebc3dbee6a4d42ae7351780 | PASS |
| Три неудачные попытки | dead=1, attempts=3 | [{"id":"df54c8c7da207104","type":"demo","payload":{"mode":"fail"},"attempts":3,"created_at":"2026-12-12T19:26:34+00:00","error":"Учебная ошибка: fail"},{"queued":0,"processing":0,"delayed":0,"dead":1,"oldest_queued_age_seconds":null}] | PASS |
| Временная ошибка | flaky выполнена, 1 запись | 1 | PASS |
| Аварийная остановка kill -9 | processing=1, результат отсутствует | [{"queued":0,"processing":1,"delayed":0,"dead":1,"oldest_queued_age_seconds":null},0] | PASS |
| Восстановление после сбоя | processing=0, одна запись | [{"queued":0,"processing":0,"delayed":0,"dead":1,"oldest_queued_age_seconds":null},1] | PASS |
| Корректная остановка SIGTERM | exit=0, задача завершена, processing=0 | [0,1,{"queued":0,"processing":0,"delayed":0,"dead":1,"oldest_queued_age_seconds":null}] | PASS |
| Метрики очереди | 200, dead=1, processing=0 | [200,{"queued":0,"processing":0,"delayed":0,"dead":1,"oldest_queued_age_seconds":null}] | PASS |
| Метрики только руководителю | 403 | 403 | PASS |
| Авторизация | 401 | 401 | PASS |

Выполнено проверок: 29. Все пройдены.
