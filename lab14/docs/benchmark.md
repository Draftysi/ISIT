# Сравнение PostgreSQL и ClickHouse

UTC: 2026-12-13T08:22:34+00:00. В каждой базе 5000000 одинаковых синтетических строк. Якорь UTC: 2026-12-13 00:00:00. Один прогрев и три замера с получением результата. PostgreSQL: индексы по времени и типу/времени; размер включает индексы. ClickHouse: MergeTree; размер активных частей, без отдельной агрегированной таблицы. Время клиентское, с HTTP для ClickHouse.

| query | PG ms | CH ms | PG/CH | PG samples | CH samples | equal |
| --- | --- | --- | --- | --- | --- | --- |
| События по типам | 170.805 | 7.124 | 23.98 | 168.309, 169.043, 175.064 | 7.381, 7.099, 6.891 | PASS |
| Дни последней недели | 214.349 | 9.032 | 23.73 | 216.531, 214.487, 212.03 | 9.537, 9.303, 8.257 | PASS |
| Пять участников | 178.923 | 5.413 | 33.05 | 172.479, 166.383, 197.906 | 5.294, 5.461, 5.484 | PASS |
| Категории | 182.199 | 6.496 | 28.05 | 181.926, 182.195, 182.476 | 6.899, 6.058, 6.531 | PASS |
| Часы суток | 839.962 | 12.358 | 67.97 | 841.947, 846.444, 831.494 | 12.837, 12.267, 11.97 | PASS |
| Сумма времени поиска | 137.879 | 25.054 | 5.5 | 136.804, 140.228, 136.604 | 19.778, 20.179, 35.206 | PASS |

Размер PostgreSQL: 753147904 байт; ClickHouse: 48699643 байт.

Материализованное представление: исходная таблица 60.613 мс, агрегаты 4.166 мс, результаты совпали.

Максимальное отношение PG/CH — 67.97 для «Часы суток», минимальное — 5.5 для «Сумма времени поиска». Значение меньше 1 означает преимущество PostgreSQL. Чтение отдельных сжатых столбцов, сортировка и пропуск гранул помогают ClickHouse; индекс PostgreSQL и HTTP-накладные расходы могут уменьшать разницу. Плата за скорость — отдельная копия, задержка выгрузки, ограниченные транзакции и дорогие точечные изменения. Материализованная агрегация ускоряет повторные отчёты, но требует места и вычислений при вставке.

## События по типам

PostgreSQL:
```sql
SELECT type,count(*) AS total FROM events_big GROUP BY type ORDER BY type
```
ClickHouse:
```sql
SELECT type,count() AS total FROM events_big GROUP BY type ORDER BY type
```
| type | total |
| --- | --- |
| booking_created | 1000000 |
| booking_updated | 1000000 |
| login | 1000000 |
| search | 1000000 |
| server_error | 1000000 |

## Дни последней недели

PostgreSQL:
```sql
SELECT (occurred_at AT TIME ZONE 'UTC')::date AS day,count(*) AS total FROM events_big WHERE occurred_at >= '2026-12-06 00:00:00+00' GROUP BY day ORDER BY day
```
ClickHouse:
```sql
SELECT toDate(occurred_at) AS day,count() AS total FROM events_big WHERE occurred_at >= toDateTime('2026-12-06 00:00:00','UTC') GROUP BY day ORDER BY day
```
| day | total |
| --- | --- |
| 2026-12-06 | 168130 |
| 2026-12-07 | 168130 |
| 2026-12-08 | 168130 |
| 2026-12-09 | 168130 |
| 2026-12-10 | 168130 |
| 2026-12-11 | 168130 |
| 2026-12-12 | 168128 |

## Пять участников

PostgreSQL:
```sql
SELECT user_id,count(*) AS total FROM events_big GROUP BY user_id ORDER BY total DESC,user_id LIMIT 5
```
ClickHouse:
```sql
SELECT user_id,count() AS total FROM events_big GROUP BY user_id ORDER BY total DESC,user_id LIMIT 5
```
| user_id | total |
| --- | --- |
| 1 | 49505 |
| 2 | 49505 |
| 3 | 49505 |
| 4 | 49505 |
| 5 | 49505 |

## Категории

PostgreSQL:
```sql
SELECT category,count(*) AS total FROM events_big GROUP BY category ORDER BY category
```
ClickHouse:
```sql
SELECT category,count() AS total FROM events_big GROUP BY category ORDER BY category
```
| category | total |
| --- | --- |
| auth | 1000000 |
| data | 2000000 |
| search | 1000000 |
| system | 1000000 |

## Часы суток

PostgreSQL:
```sql
SELECT extract(hour FROM occurred_at AT TIME ZONE 'UTC')::int AS hour,count(*) AS total FROM events_big GROUP BY hour ORDER BY hour
```
ClickHouse:
```sql
SELECT toHour(occurred_at) AS hour,count() AS total FROM events_big GROUP BY hour ORDER BY hour
```
| hour | total |
| --- | --- |
| 0 | 208315 |
| 1 | 208313 |
| 2 | 208313 |
| 3 | 208314 |
| 4 | 208314 |
| 5 | 208313 |
| 6 | 208313 |
| 7 | 208315 |
| 8 | 208313 |
| 9 | 208313 |
| 10 | 208314 |
| 11 | 208314 |
| 12 | 208312 |
| 13 | 208314 |
| 14 | 208314 |
| 15 | 208313 |
| 16 | 208313 |
| 17 | 208315 |
| 18 | 208313 |
| 19 | 208399 |
| 20 | 208411 |
| 21 | 208412 |
| 22 | 208410 |
| 23 | 208410 |

## Сумма времени поиска

PostgreSQL:
```sql
SELECT sum((details->>'took_ms')::bigint) AS total FROM events_big WHERE type='search'
```
ClickHouse:
```sql
SELECT sum(JSONExtractUInt(details,'took_ms')) AS total FROM events_big WHERE type='search'
```
| total |
| --- |
| 105500000 |
