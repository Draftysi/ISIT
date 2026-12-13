# Аналитика запросов

Только реальные запросы учебного прогона API, не продукционная статистика.

## Популярные запросы

```sql
-- Популярные запросы (только записи журнала, не автодополнение).
SELECT details->>'query' AS query, count(*) AS requests,
       round(avg((details->>'took_ms')::numeric),3) AS mean_ms
FROM events WHERE type='search' AND details->>'query' <> '[redacted]'
GROUP BY 1 ORDER BY requests DESC,query LIMIT 20;
```

| query | requests | mean_ms |
| --- | --- | --- |
| договор | 4 | 25.232 |
| договоры | 4 | 23.233 |
| договоров обсуждение | 2 | 39.451 |
| панорамный | 2 | 19.801 |
| переговорная | 2 | 28.233 |
| экспедиция | 2 | 18.342 |
| 101 | 1 | 10.200 |
| абракадабра | 1 | 12.451 |
| Встреча | 1 | 1006.427 |
| договры | 1 | 22.965 |
| кристалл | 1 | 21.575 |
| совещание | 1 | 20.158 |
| уточнена | 1 | 60.348 |

## Запросы без результата

```sql
-- Запросы без результата: отдельный список для улучшения словаря.
SELECT details->>'query' AS query, count(*) AS requests
FROM events WHERE type='search' AND details->>'query' <> '[redacted]' AND (details->>'found')::int=0
GROUP BY 1 ORDER BY requests DESC,query LIMIT 20;
```

| query | requests |
| --- | --- |
| договоры | 2 |
| абракадабра | 1 |
| договор | 1 |
| экспедиция | 1 |
