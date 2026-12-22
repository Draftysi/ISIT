# Компоненты перед ЛР16

| Компонент | Проверка |
|---|---|
| Клиент | Войти, создать бронирование, увидеть список, нажать «Резюме» и «Спросить помощника» |
| API / авторизация | tests/api-tests.php, проверка 200/401/403/404/422 |
| PostgreSQL | bin/reset-db.php (только учебная БД), CRUD и связи |
| Redis | bin/redis-check.php, tests/cache-tests.php; MISS/HIT |
| Очередь | tests/queue-tests.php, bin/worker.php --until-empty |
| Журнал | tests/events-unit.php, tests/events-tests.php, GET /api/events |
| OpenSearch | при включении профиля search: bin/search-check.php, tests/search-tests.php; при выключении — PostgreSQL |
| ClickHouse | при включении analytics: bin/clickhouse-check.php, tests/analytics-tests.php |
| Grafana | при включении analytics: tests/grafana-tests.php |
| AI | bin/ai-check.php --stub, tests/ai-tests.php, фоновая заявка и клиент |

В ЛР15 AI проверяется в режиме mock и заглушки, без запуска тяжёлых сервисов OpenSearch/ClickHouse/Grafana. Их файлы сохранены для финальной интеграции. Результаты полной ЛР14 не выдаются за повторную проверку этих сервисов в ЛР15.
