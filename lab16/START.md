# Запуск и проверка ЛР16

Открыть Docker Desktop. Репозиторий уже содержит ветку lab15 и папку lab16. Работать в новом контексте lab16, предыдущая лабораторная не сбрасывается.

## Предпочтительный полный набор (для защиты)

В CMD на Windows из корня репозитория:

```cmd
powershell -NoProfile -ExecutionPolicy Bypass -File .\lab16\verify.ps1 -Mode Full -Phase All
```

Скрипт запускает отдельный Compose-проект isit-lab16-own, который использует прежние Docker-образы по возможности. Настройки: app 8023, PostgreSQL 5445, Redis 6391, OpenSearch 9207, ClickHouse 8127, Grafana 3004. Docker Desktop потребуется достаточно памяти (примерно 4 ГБ по заданию) и место для учебных данных.

Этапы: запуск → все тесты → загрузка синтетических данных → сравнение → нагрузочная проверка → сброс только БД lab16 → запуск воркеров → строгая smoke-проверка. Для повторного запуска БД без тестов: `-Phase Setup`. Отдельно выполнить тесты: `-Phase Tests`. Только оптимизацию: `-Phase Profile`.

Скрипт не останавливает и не удаляет контейнеры предыдущих лабораторных. Если они занимают ресурсы, остановить именно их отдельно (пример: `docker compose -p isit-lab15-own -f lab15/src/docker-compose.yml --profile background stop`). Данные сохраняются.

## Лёгкий набор

```cmd
powershell -NoProfile -ExecutionPolicy Bypass -File .\lab16\verify.ps1 -Mode Light -Phase All
```

Работают PostgreSQL, Redis, app и обычный worker. Поиск PostgreSQL, аналитическая копия и Grafana пропускаются. Для полного набора позже выполнить Full.

## Демонстрация

- Клиент http://127.0.0.1:8023/client/
- Вход: anna@example.com / 123456 (учебные учётные данные).
- Grafana при Full: http://127.0.0.1:3004/d/lab16-events (учебный admin/admin).
- Для показа состояния: `docker compose -p isit-lab16-own -f lab16/src/docker-compose.yml --profile full --profile app ps`.

Реальные API-ключи не используются.

## Команды внутри app

```bash
php bin/init-db.php
php bin/smoke.php --strict
php tests/run-all.php
php bin/profile.php --n=5 --explain
php bin/load-test.php
```

Лёгкие тесты: `php tests/run-all.php --skip-search --skip-analytics`. Если запускаете тесты вручную, перед ними остановите воркеры данного проекта. Для нагрузки используется учебный fixture, если нужен повторный сравнительный замер, сначала сбросить только БД lab16, затем запустить `php bin/load-bigdata.php`, `php bin/compare-profile.php`.

**Внимание:** reset-db.php стирает только отдельную учебную базу room_booking_lab16. Не подключайте к сбросу реальные данные. Для остановки контейнеров без удаления томов: `docker compose -p isit-lab16-own -f lab16/src/docker-compose.yml --profile full --profile app stop`. Не используйте down -v без осознанного удаления учебной базы.

## Скриншоты для сдачи
После полного локального запуска выполните по отдельности (сделать скриншот каждого вывода):
```cmd
powershell -NoProfile -File .\lab16\evidence.ps1 -Show Services
powershell -NoProfile -File .\lab16\evidence.ps1 -Show Smoke
powershell -NoProfile -File .\lab16\evidence.ps1 -Show Results
powershell -NoProfile -File .\lab16\evidence.ps1 -Show Profile
powershell -NoProfile -File .\lab16\evidence.ps1 -Show Load
```
Если Windows блокирует выполнение, добавить `-ExecutionPolicy Bypass` перед `-File`. Сохранить реальные снимки в `lab16/images/`: 02_docker_services.png, 01_smoke_full.png, 05_full_tests.png, 06_profile.png, load.png (дополнительный). В браузере открыть клиент (вход под учебной учётной записью, список бронирований, поиск) и панель Grafana; сохранить 03_client.png и 04_grafana.png. Не добавлять скриншоты, имитирующие не выполненную проверку. Ссылки на локальные снимки от 25.12.2026 добавлены в README.
