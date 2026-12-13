# Запуск ЛР14

Требуется Docker Desktop / Compose, Git. Docker желательно выделить не менее 4 ГБ памяти и обеспечить свободное место для 5 млн строк в PostgreSQL, его индексов, ClickHouse и Docker-образов. ЛР13 и её данные не удаляются. Если ранее запущены контейнеры ЛР13, их можно остановить командой `docker ps` и `docker stop <точные имена контейнеров>`; не применять `down -v` к другим работам.

## 1. Проверка запуска

Из корня репозитория:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\lab14\verify.ps1 -Phase Setup
```

Используется локальный `isit-lab11-php-base:local`, если образ есть; иначе официальный PHP 8.4. `-FreshBase` явно выбирает официальный образ и требует сети для Debian/PECL. ClickHouse 25.8 и Grafana 11.6.1 с плагином 4.8.2 скачиваются при первом запуске. Для установки плагина требуется интернет. Оригинальные тесты преподавателя отсутствуют в архиве, используются собственные проверки и регрессия предыдущих работ.

| Сервис | Адрес |
|---|---|
| Приложение | http://127.0.0.1:8019/client/ |
| Grafana | http://127.0.0.1:3002/d/lab14-events (admin / admin) |
| ClickHouse | http://127.0.0.1:8125 (app / secret) |
| PostgreSQL | 127.0.0.1:5443 |
| Redis | 127.0.0.1:6389 |
| OpenSearch (опционально) | 127.0.0.1:9205 |

Учетные данные — только для изолированного учебного стенда, порты опубликованы на loopback. Не использовать эти пароли в реальной системе. При входе в Grafana можно пропустить смену пароля учебного администратора; автоматизированная проверка использует admin/admin.

## 2. Полная проверка

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\lab14\verify.ps1
```

Скрипт сбрасывает только данные ЛР14, запускает регрессию API, кеша, очередей и журнала, проверяет ClickHouse и его реальный отказ, сверяет SQL, готовит 22 000 учебных событий, проверяет живые запросы Grafana и сравнивает 5 млн одинаковых строк в обеих базах. Программные тесты и замеры пишутся в `docs`, SVG в `images`. `-WithSearch` дополнительно запускает OpenSearch и 52 проверки поиска (может потребовать дополнительной памяти). Итоговая база сохраняет данные для панели. Повторный запуск перезаписывает экспериментальные файлы, поэтому после снятия скриншотов не запускать без необходимости.

## 3. Команды для демонстрации

В основном окружении, после запуска:

```powershell
docker exec isit-lab14-own-app-1 php bin/export-events.php --status
docker exec isit-lab14-own-app-1 php bin/analytics-ch.php --only=1
docker exec isit-lab14-own-app-1 php bin/worker.php --queue=events --until-empty
```

Для длительной работы можно запустить отдельный воркер в другом терминале (Ctrl+C для завершения):

```powershell
docker exec -it isit-lab14-own-app-1 php bin/worker.php --queue=events
```

Режим Outbox (вместо `max(id)`):

```powershell
docker exec -e EVENT_EXPORT_MODE=outbox -it isit-lab14-own-app-1 php bin/worker.php --queue=events
```

Не запускайте одновременно два воркера одной очереди. Для сброса остановите воркеры. Для TTL — `docker exec isit-lab14-own-app-1 php bin/retention.php --enable`; для выключения `--disable`. TTL удаляет данные фоновыми слияниями, не мгновенно; не включать на данных, которые надо сохранить полностью.

## 4. Диагностика

```powershell
docker compose -p isit-lab14-own -f .\lab14\src\docker-compose.yml ps
docker logs --tail 80 isit-lab14-own-clickhouse-1
docker logs --tail 80 isit-lab14-own-grafana-1
```

Если Grafana не видит плагин, проверить журнал контейнера, доступ к grafana.com и наличие `grafana-clickhouse-datasource` 4.8.2. Если нет данных, проверить `export-events.php --status`, диапазон 30 дней и выбранный тип `All`. При занятых портах передать параметры `-AppPort`, `-DbPort`, `-RedisPort`, `-ClickHousePort`, `-GrafanaPort`, `-SearchPort`. При проверке чистого клона использовать отдельный проект, например `-ProjectName isit-lab14-clean-check -AppPort 8020 -DbPort 5444 -RedisPort 6390 -ClickHousePort 8126 -GrafanaPort 3003 -SearchPort 9206`. Подсети основного и проверочного проектов различаются.
