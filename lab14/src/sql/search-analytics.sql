-- Популярные запросы (только записи журнала, не автодополнение).
SELECT details->>'query' AS query, count(*) AS requests,
       round(avg((details->>'took_ms')::numeric),3) AS mean_ms
FROM events WHERE type='search' AND details->>'query' <> '[redacted]'
GROUP BY 1 ORDER BY requests DESC,query LIMIT 20;

-- Запросы без результата: отдельный список для улучшения словаря.
SELECT details->>'query' AS query, count(*) AS requests
FROM events WHERE type='search' AND details->>'query' <> '[redacted]' AND (details->>'found')::int=0
GROUP BY 1 ORDER BY requests DESC,query LIMIT 20;
