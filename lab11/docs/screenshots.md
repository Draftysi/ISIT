# Визуальные подтверждения для сдачи

Снимки должны быть сделаны с фактически работающего приложения/терминала. До запуска их нет. Автотесты сохраняют текстовые журналы, которые можно открыть в VS Code и сделать снимки вместе с именами файлов и командами. Не заменять результаты вымышленными скриншотами.

| Имя файла в images | Что показать |
|---|---|
| queue-check.png | `docs/queue-check.txt` — push, reserve, ack |
| dispatch.png | PATCH статуса, X-Job-Id и запись очереди до воркера |
| worker.png | `docs/worker-notification.txt` — START/DONE |
| retries.png | `docs/worker-retries.txt` и строка теста о dead |
| recovery.png | `docs/worker-killed.txt`, `docs/worker-recovered.txt`, строка теста processing |
| stopped-worker.png | `docs/testing.md` — очередь ждёт, после запуска уведомление есть |
| graceful.png | `docs/worker-graceful.txt` — завершение задачи и остановка |
| api-tests.png | Фактический результат автотестов |
| benchmark.png | Таблица фактических замеров |

Для ручного показа постановки (после успешной проверки, воркер остановлен), из `lab11/src`:

```powershell
$env:DB_PORT='5437'; $env:REDIS_PORT='6383'
$token = (Invoke-RestMethod -Method Post -Uri 'http://127.0.0.1:8013/api/login' -ContentType 'application/json' -Body '{"email":"ivan@example.com","password":"123456"}').token
curl.exe -si -X PATCH 'http://127.0.0.1:8013/api/bookings/2' -H "Authorization: Bearer $token" -H 'Content-Type: application/json' --data '{\"status\":\"done\"}'
docker compose -p isit-lab11-own exec -T app php bin/queue-stats.php
docker compose -p isit-lab11-own exec -T redis redis-cli LRANGE roomqueue11:queue:default 0 -1
docker compose -p isit-lab11-own exec -T app php bin/worker.php --until-empty
```

При необходимости сбросить тестовые данные командой `docker compose -p isit-lab11-own exec -T app php bin/reset-db.php` (только ЛР11 и только при остановленном воркере). Скриншоты добавить в README после их получения.
